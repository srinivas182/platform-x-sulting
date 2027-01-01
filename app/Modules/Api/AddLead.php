<?php

namespace App\Modules\Api;

use App\Modules\Api\Models\ApiKey;
use App\Modules\Audit\Audit;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Crm\Models\Lead;
use App\Modules\Enquiries\EnquiryMail;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Privacy\Eraser;
use App\Modules\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** A lead from another system takes the same road as one from our website, so nothing is counted or stored twice. */
final class AddLead
{
    public function __construct(private Settings $settings) {}

    /**
     * @param  array<string, mixed>  $d
     * @return array{Lead|null, bool} no lead when the same repeat key came with other details
     */
    public function take(ApiKey $key, array $d, ?string $repeat): array
    {
        ksort($d);
        $hash = hash('sha256', json_encode($d, JSON_THROW_ON_ERROR));
        [$lead, $new, $enquiry] = DB::transaction(function () use ($key, $d, $repeat, $hash): array {
            if ($repeat !== null && DB::table('api_repeats')->insertOrIgnore(['api_key_id' => $key->id, 'repeat_key' => $repeat, 'hash' => $hash, 'created_at' => now()]) === 0) {
                $old = DB::table('api_repeats')->where(['api_key_id' => $key->id, 'repeat_key' => $repeat])->first();

                return [$old?->hash === $hash ? Lead::query()->where('reference', $old->reference)->first() : null, false, null];
            }
            // Someone who asked us to delete them comes back only by their own hand.
            if (Eraser::erased($d['email'])) {
                throw ValidationException::withMessages(['email' => 'This person asked us to delete their information. They can contact us themselves.']);
            }
            $before = Lead::query()->max('id');
            $e = Enquiry::create([
                'reference' => 'E-'.Str::upper(Str::random(6)), 'name' => $d['name'], 'email' => mb_strtolower($d['email']), 'phone' => $d['phone'] ?? null, 'company' => $d['company'] ?? null, 'message' => $d['message'],
                'service_id' => isset($d['service']) ? Service::query()->where('code', $d['service'])->value('id') : null,
                'source' => ['channel' => mb_strtolower($d['source'] ?? $key->name), 'via' => $key->name], 'may_market' => $d['may_email_marketing'] ?? false, 'consent_text' => $d['permission_text'] ?? '',
            ]);
            $lead = Lead::query()->findOrFail($e->lead_id);
            if ($repeat !== null) {
                DB::table('api_repeats')->where(['api_key_id' => $key->id, 'repeat_key' => $repeat])->update(['reference' => $lead->reference]);
            }
            Audit::record('Clients', 'added', "{$key->name} sent a message for lead {$lead->reference}", $lead);

            return [$lead, $lead->id > (int) $before, $e];
        });
        if ($enquiry) {
            rescue(fn () => Mail::to($this->settings->text('brand.email'))->queue(new EnquiryMail($enquiry->id)));
        }

        return [$lead, $new];
    }
}
