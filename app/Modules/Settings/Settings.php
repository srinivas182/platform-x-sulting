<?php

namespace App\Modules\Settings;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Settings\Models\SettingValue;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Business settings. Each change is a new row with a start date, so work done under
 * an old rate keeps the old rate. Resolved once per request.
 *
 * Commission terms default to zero here because this repository is public. Agreed or
 * sample terms are loaded from a private file with `php artisan settings:import`.
 */
class Settings
{
    /** @var Collection<int, SettingValue>|null */
    private ?Collection $rows = null;

    /** @return array<string, Definition> */
    public function definitions(): array
    {
        $share = 'Share and Earn';
        $money = 'Proposals and invoices';
        $list = [
            new Definition('brand.name', 'Company', 'Company name', 'Shown on the website, emails and documents.', 'text', config('brand.name')),
            new Definition('brand.slogan', 'Company', 'Slogan', 'Shown in the footer and on share cards.', 'text', config('brand.slogan')),
            new Definition('brand.email', 'Company', 'Contact email', 'Where website visitors can write to you.', 'email', config('brand.email')),
            new Definition('leads.reply_minutes', 'Company', 'Reply to a hot lead within', 'HQ warns the owner after this time, in working hours.', 'minutes', 60, max: 1440),
            new Definition('billing.legal_name', $money, 'Registered company name', 'The full name on your registration papers. It is printed on every invoice.', 'optional', ''),
            new Definition('billing.registration', $money, 'Company registration number', 'Printed on invoices.', 'optional', ''),
            new Definition('billing.address', $money, 'Company address', 'Printed on invoices. Use a new line for each part.', 'notes', ''),
            new Definition('billing.vat_number', $money, 'VAT number', 'Leave empty if you are not registered for VAT. Then no VAT is charged.', 'vat', ''),
            new Definition('billing.vat_rate', $money, 'VAT rate', 'Used only when a VAT number is filled in.', 'percent', 15, false, true, 30),
            new Definition('billing.bank', $money, 'Bank details for clients', 'Bank, account name, account number and branch code. Clients see this on invoices.', 'notes', '', false, true),
            new Definition('billing.due_days', $money, 'Clients pay within', 'Counted from the day an invoice goes out.', 'days', 7, false, true, 90),
            new Definition('billing.valid_days', $money, 'A proposal stays open for', 'After this, the client can no longer accept it.', 'days', 14, false, false, 120),
            new Definition('billing.max_discount', $money, 'Discount allowed without approval', 'Anything higher needs an administrator.', 'percent', 0, false, true),
            new Definition('billing.max_value', $money, 'Proposal value allowed without approval', 'Anything higher needs an administrator. At zero, every proposal is checked.', 'money', 0, false, true),
            new Definition('marketing.per_month', 'Marketing', 'Marketing messages one person may get', 'Counted over 30 days, for email and WhatsApp together. Anyone above it is left out.', 'number', 4, max: 31),
            new Definition('marketing.approve_above', 'Marketing', 'Campaign size allowed without approval', 'Larger campaigns need an administrator. At zero, every campaign is checked.', 'number', 0, max: 10000),
            new Definition('assistant.site', 'Assistant', 'Assistant on the website', 'It answers only from pages that are live and answers you approved. Read a few test talks before you switch it on.', 'switch', 'off'),
            new Definition('assistant.notes', 'Assistant', 'Let Claude read notes on leads', 'Only for the HQ assistant. Names, addresses and numbers are replaced by codes first, but free text can hold other private details.', 'switch', 'off'),
            new Definition('assistant.keep_days', 'Assistant', 'Keep talks with the assistant for', 'After this they are deleted.', 'days', 90, max: 730),
            new Definition('insights.minimum', 'Reports', 'Companies needed for a sector insight', 'Smaller groups stay closed, because they could point to one company. Never less than 5.', 'number', 10, max: 500),
            new Definition('privacy.keep_months', 'Privacy', 'Delete contacts we have not heard from after', 'In months. Only people who owe nothing, are owed nothing and gave no permission. At zero, nothing is deleted by itself. Ask your lawyer which time to choose.', 'number', 0, max: 120),
            new Definition('payout.bank_wait', $share, 'Wait after someone changes their bank details', 'Gives the real owner time to object before we pay a new account.', 'days', 3, false, true, 30),
            new Definition('affiliate.rate', $share, 'Affiliate commission', 'Share of what the client has paid, excluding VAT.', 'percent', 0, true, true, 50),
            new Definition('affiliate.cap', $share, 'Most an affiliate can earn on one engagement', 'Stops very large projects from paying out of proportion.', 'money', 0, true, true),
            new Definition('agent.full_rate', $share, 'Agent finds and closes the client', 'Share of what the client has paid, excluding VAT.', 'percent', 0, true, true, 50),
            new Definition('agent.close_rate', $share, 'Agent closes a client someone else referred', 'Paid as well as the affiliate commission.', 'percent', 0, true, true, 50),
            new Definition('referral.days', $share, 'A referral stays valid for', 'Counted from the first visit through the link.', 'days', 0, true, true, 730),
            new Definition('referral.repeat_months', $share, 'Repeat work keeps earning for', 'Counted from the client’s first payment.', 'months', 0, true, true, 60),
            new Definition('commission.hold_days', $share, 'Waiting time before approval', 'Leaves time for refunds and checks.', 'days', 0, true, true, 180),
            new Definition('payout.minimum', $share, 'Smallest payout', 'Smaller amounts carry over to the next month.', 'money', 0, true, true),
        ];

        return array_column(array_map(fn (Definition $d): array => [$d->key, $d], $list), 1, 0);
    }

    public function definition(string $key): Definition
    {
        return $this->definitions()[$key] ?? throw new InvalidArgumentException("Unknown setting {$key}");
    }

    /** @return Collection<int, SettingValue> */
    private function rows(): Collection
    {
        return $this->rows ??= SettingValue::query()->with('author:id,name')->orderByDesc('starts_at')->orderByDesc('id')->get();
    }

    public function row(string $key, ?CarbonInterface $at = null): ?SettingValue
    {
        $at ??= now();

        return $this->rows()->first(fn (SettingValue $r): bool => $r->key === $key && $r->starts_at->lte($at));
    }

    /** The value in force at a moment. Pass the payment date to get the rate that applied then. */
    public function get(string $key, ?CarbonInterface $at = null): string|int|float
    {
        $value = $this->row($key, $at)->value ?? $this->definition($key)->default;

        // JSON turns 10.0 into 10, so give percentages one type everywhere.
        return $this->definition($key)->type === 'percent' ? (float) $value : $value;
    }

    public function text(string $key): string
    {
        return (string) $this->get($key);
    }

    /** @return array<string, string> */
    public function brand(): array
    {
        return [
            'name' => $this->text('brand.name'), 'slogan' => $this->text('brand.slogan'), 'email' => $this->text('brand.email'),
            'onDark' => (string) config('brand.logo_on_dark'), 'onLight' => (string) config('brand.logo_on_light'),
        ];
    }

    /** @return Collection<int, SettingValue> */
    public function history(string $key): Collection
    {
        return $this->rows()->where('key', $key)->values();
    }

    public function isSet(string $key): bool
    {
        return ! $this->definition($key)->needsApproval || $this->row($key) !== null;
    }

    public function isSample(string $key): bool
    {
        return $this->definition($key)->needsApproval && $this->row($key)?->approved_at === null;
    }

    /** @return list<Definition> */
    public function samples(): array
    {
        return array_values(array_filter($this->definitions(), fn (Definition $d): bool => $this->isSample($d->key)));
    }

    public function change(string $key, mixed $input, CarbonInterface $startsAt, ?string $reason, User $by): SettingValue
    {
        $definition = $this->definition($key);
        $old = $this->get($key);
        $wasSet = $this->isSet($key);
        $new = $definition->store($input);
        $row = SettingValue::create([
            'key' => $key, 'value' => $new, 'starts_at' => $startsAt, 'reason' => $reason,
            'approved_at' => $definition->needsApproval ? now() : null, 'created_by' => $by->id, 'created_at' => now(),
        ]);
        $when = $startsAt->isFuture() ? ' from '.$startsAt->timezone('Africa/Johannesburg')->format('j F Y') : '';
        Audit::record('Settings', 'changed', $wasSet && $old === $new ? "Approved {$definition->label}: {$definition->show($new)}{$when}" : "Changed {$definition->label} to {$definition->show($new)}{$when}", $row,
            array_filter([$definition->label => $wasSet && $old === $new ? null : ['from' => $wasSet ? $definition->show($old) : 'Not set', 'to' => $definition->show($new)], 'Reason' => $reason ? ['from' => null, 'to' => $reason] : null]), $definition->money);
        $this->rows = null;

        return $row;
    }
}
