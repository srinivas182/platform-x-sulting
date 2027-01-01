<?php

namespace App\Modules\Workflows;

use App\Models\User;
use App\Modules\Campaigns\Places;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Identity\Permission;
use App\Modules\Messaging\Models\WhatsAppTemplate;
use App\Modules\Messaging\Words;

/**
 * Everything a workflow can be made of. What is not in these lists cannot be built, and
 * there is nothing here that touches prices, proposals, invoices, commission or payouts.
 */
final class Rules
{
    public const array TRIGGERS = [
        'lead' => 'A new lead arrives', 'stage' => 'A lead moves to a stage', 'check' => 'Someone finishes a free check', 'quiet' => 'A lead is quiet',
        'booked' => 'Someone books a call', 'missed' => 'Someone misses a call', 'held' => 'A call took place',
        'signed' => 'A client signs a proposal', 'late' => 'An invoice is late', 'paid' => 'A client pays', 'closed' => 'Client work is finished',
    ];

    public const array STEPS = ['task' => 'Make a task', 'alert' => 'Tell someone in our team', 'email' => 'Send them an email', 'whatsapp' => 'Send them a WhatsApp', 'wait' => 'Wait', 'only' => 'Continue only if', 'assign' => 'Choose who looks after them', 'ask' => 'Ask a person to decide', 'stage' => 'Move the lead', 'note' => 'Add a note'];

    /** Yes and no in a full sentence. */
    public const array SAID = ['owner' => ['Nobody looks after them', 'Someone looks after them'], 'call' => ['No call is planned', 'A call is planned'], 'market' => ['They did not agree to marketing emails', 'They agreed to marketing emails'], 'public' => ['They are not in the public sector', 'They are in the public sector']];

    public const array ENDS = ['reply' => 'They reply or we speak to them', 'booked' => 'They book a call', 'closed' => 'The lead is won or lost', 'paid' => 'The invoice is paid'];

    /** A workflow may only move a lead to these. Winning and losing stay with people. */
    public const array STAGES = ['contacted' => 'Contacted', 'qualified' => 'Good fit'];

    public const int MOST = 20;

    /** @return array<string, array{label: string, is: array<string, string>, values: array<int|string, string>|null}> */
    public static function fields(): array
    {
        $is = ['yes' => 'is', 'no' => 'is not'];
        $yes = ['1' => 'Yes', '0' => 'No'];

        return [
            'score' => ['label' => 'Score', 'is' => ['min' => 'is at least', 'max' => 'is at most'], 'values' => null],
            'service' => ['label' => 'Service', 'is' => $is, 'values' => self::text(Service::query()->orderBy('position')->pluck('name', 'id')->all())],
            'sector' => ['label' => 'Sector', 'is' => $is, 'values' => self::text(Sector::query()->orderBy('position')->pluck('name', 'id')->all())],
            'size' => ['label' => 'Company size', 'is' => $is, 'values' => Company::SIZES],
            'stage' => ['label' => 'Stage', 'is' => $is, 'values' => Lead::STAGES],
            'owner' => ['label' => 'Someone looks after them', 'is' => ['yes' => 'is'], 'values' => $yes],
            'call' => ['label' => 'A call is planned', 'is' => ['yes' => 'is'], 'values' => $yes],
            'market' => ['label' => 'They agreed to marketing emails', 'is' => ['yes' => 'is'], 'values' => $yes],
            'public' => ['label' => 'They are in the public sector', 'is' => ['yes' => 'is'], 'values' => $yes],
        ];
    }

    /**
     * What is wrong with a workflow, by place. Empty means it can be tested.
     *
     * @param  list<array<string, mixed>>  $conditions
     * @param  list<array<string, mixed>>  $steps
     * @return array<string, string>
     */
    public static function problems(string $trigger, ?string $value, array $conditions, array $steps): array
    {
        $out = [];
        $fields = self::fields();
        if (! isset(self::TRIGGERS[$trigger])) {
            $out['trigger'] = 'Choose what starts it.';
        }
        if ($trigger === 'stage' && ! isset(Lead::STAGES[$value ?? ''])) {
            $out['trigger_value'] = 'Choose the stage.';
        }
        if (in_array($trigger, ['quiet', 'late'], true) && (! ctype_digit((string) $value) || (int) $value < 1 || (int) $value > 365)) {
            $out['trigger_value'] = 'Use a number of days from 1 to 365.';
        }
        $check = function (array $c) use ($fields): ?string {
            $f = $fields[$c['field'] ?? ''] ?? null;
            $v = (string) ($c['value'] ?? '');

            return match (true) {
                $f === null || ! isset($f['is'][$c['is'] ?? '']) => 'Choose what to compare.',
                $f['values'] === null ? (! ctype_digit($v) || (int) $v > 100) : ! isset($f['values'][$v]) => $f['values'] === null ? 'Use a number from 0 to 100.' : 'Choose a value.',
                default => null,
            };
        };
        foreach ($conditions as $n => $c) {
            if ($why = $check($c)) {
                $out["conditions.{$n}"] = $why;
            }
        }
        if ($steps === [] || count($steps) > self::MOST) {
            $out['steps'] = $steps === [] ? 'Add at least one step.' : 'Use at most '.self::MOST.' steps.';
        }
        foreach ($steps as $n => $s) {
            $text = trim((string) ($s['text'] ?? ''));
            $why = match ($s['do'] ?? '') {
                'task' => $text === '' ? 'Say what must be done.' : ((int) ($s['days'] ?? 0) < 0 || (int) ($s['days'] ?? 0) > 90 ? 'Use 0 to 90 days.' : null),
                'alert', 'note', 'ask' => $text === '' ? 'Write a short text.' : null,
                'email' => match (true) {
                    trim((string) ($s['subject'] ?? '')) === '' || trim((string) ($s['body'] ?? '')) === '' => 'Write a subject and a message.',
                    ! in_array($s['kind'] ?? '', ['service', 'marketing'], true) => 'Say why they get this email.',
                    (bool) ($s['button'] ?? '') !== (bool) ($s['link'] ?? '') => 'A button needs a word and a page.',
                    ! empty($s['link']) && ! Places::live($s['link']) => 'The page behind the button is not live yet.',
                    default => null,
                },
                'whatsapp' => WhatsAppTemplate::query()->usable()->whereKey((int) ($s['template'] ?? 0))->exists() ? null : 'Choose a template that WhatsApp approved.',
                'wait' => (int) ($s['n'] ?? 0) < 1 || (int) ($s['n'] ?? 0) > 90 || ! in_array($s['unit'] ?? '', ['hours', 'days', 'workdays'], true) ? 'Use 1 to 90.' : null,
                'only' => $check($s),
                'assign' => ($s['who'] ?? '') === 'turn' || self::seller((int) ($s['who'] ?? 0)) !== null ? null : 'Choose a person.',
                'stage' => isset(self::STAGES[$s['stage'] ?? '']) ? null : 'Choose a stage.',
                default => 'We do not know this step.',
            };
            if ($why === null && ($bad = Words::wrong(implode(' ', array_map(strval(...), array_filter([$s['text'] ?? '', $s['subject'] ?? '', $s['body'] ?? '']))), true))) {
                $why = 'We do not know this blank: '.implode(', ', $bad).'.';
            }
            if ($why !== null) {
                $out["steps.{$n}"] = $why;
            }
        }

        return $out;
    }

    /**
     * Keeps only the parts each step uses, so nothing unexpected is ever stored.
     *
     * @param  array<int, mixed>  $steps
     * @return list<array<string, mixed>>
     */
    public static function clean(array $steps): array
    {
        $keep = ['task' => ['text', 'days'], 'alert' => ['text', 'who'], 'note' => ['text'], 'ask' => ['text'], 'email' => ['subject', 'body', 'button', 'link', 'kind'], 'whatsapp' => ['template'], 'wait' => ['n', 'unit'], 'only' => ['field', 'is', 'value'], 'assign' => ['who'], 'stage' => ['stage']];
        $out = [];
        foreach (array_slice(array_values($steps), 0, 40) as $s) {
            $do = is_array($s) && is_string($s['do'] ?? null) ? $s['do'] : '';
            if (isset($keep[$do])) {
                $row = ['do' => $do];
                foreach ($keep[$do] as $k) {
                    $v = $s[$k] ?? null;
                    $row[$k] = is_scalar($v) ? mb_substr((string) $v, 0, $k === 'body' ? 5000 : 300) : '';
                }
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return list<array{field: string, is: string, value: string}>
     */
    public static function conditions(array $rows): array
    {
        $one = fn (mixed $v): string => is_scalar($v) ? mb_substr((string) $v, 0, 60) : '';

        return array_values(array_map(fn (array $c): array => ['field' => $one($c['field'] ?? ''), 'is' => $one($c['is'] ?? ''), 'value' => $one($c['value'] ?? '')], array_filter(array_slice($rows, 0, 10), is_array(...))));
    }

    public static function seller(int $id): ?User
    {
        $u = User::query()->whereKey($id)->whereNull('suspended_at')->first();

        return $u?->allows(Permission::LeadsEdit) ? $u : null;
    }

    /**
     * @param  array<int|string, mixed>  $a
     * @return array<int|string, string>
     */
    private static function text(array $a): array
    {
        $out = [];
        foreach ($a as $k => $v) {
            $out[(string) $k] = (string) $v;
        }

        return $out;
    }
}
