<?php

namespace App\Modules\Api;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use Carbon\CarbonInterface;

/**
 * What version 1 shows of each record. Fields may be added. None is renamed or removed while version 1 exists.
 * Notes, scores' reasons, private links and bank details are never here.
 */
final class Show
{
    /** @return array<string, mixed> */
    public static function lead(Lead $l, bool $clients): array
    {
        return [
            'reference' => $l->reference, 'stage' => $l->stage, 'service' => $l->service?->code, 'score' => $l->score, 'value_cents' => $l->value_cents, 'currency' => 'ZAR',
            'source' => $l->source['channel'] ?? null, 'owner' => $l->owner?->name, 'person_id' => $l->person_id, 'company_id' => $l->company_id,
            // Contact details need their own right.
            'person' => $clients ? ['name' => $l->person->name, 'email' => $l->person->email, 'phone' => $l->person->phone] : null,
            'created_at' => self::at($l->created_at), 'updated_at' => self::at($l->updated_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function person(Person $p): array
    {
        return ['id' => $p->id, 'name' => $p->name, 'email' => $p->email, 'phone' => $p->phone, 'job' => $p->job, 'company_id' => $p->company_id, 'may_email_marketing' => $p->may_market, 'may_whatsapp_marketing' => $p->may_whatsapp, 'created_at' => self::at($p->created_at), 'updated_at' => self::at($p->updated_at)];
    }

    /** @return array<string, mixed> */
    public static function company(Company $c): array
    {
        return ['id' => $c->id, 'name' => $c->name, 'sector' => $c->sector?->name, 'town' => $c->town, 'size' => $c->size, 'vat_number' => $c->vat_number, 'public_sector' => $c->is_public_sector, 'created_at' => self::at($c->created_at), 'updated_at' => self::at($c->updated_at)];
    }

    /** @return array<string, mixed> */
    public static function invoice(Invoice $i): array
    {
        return [
            'number' => $i->number, 'status' => $i->shown(), 'label' => $i->label, 'lead' => $i->lead->reference, 'person_id' => $i->lead->person_id, 'company_id' => $i->lead->company_id, 'bill_to' => $i->bill_to['company'] ?? $i->bill_to['name'] ?? null,
            'net_cents' => $i->net_cents, 'vat_cents' => $i->vat_cents, 'total_cents' => $i->total_cents, 'balance_cents' => $i->balance_cents, 'currency' => 'ZAR',
            'lines' => array_map(fn (array $l): array => ['text' => $l['text'], 'quantity' => $l['qty'], 'each_cents' => $l['each']], $i->lines),
            'issued_on' => $i->issued_on?->toDateString(), 'due_on' => $i->due_on?->toDateString(), 'created_at' => self::at($i->created_at), 'updated_at' => self::at($i->updated_at),
        ];
    }

    private static function at(?CarbonInterface $d): ?string
    {
        return $d?->toIso8601ZuluString();
    }
}
