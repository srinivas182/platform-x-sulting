<?php

namespace App\Modules\Crm;

use App\Modules\Booking\Models\Booking;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Enquiries\Http\EnquiryController;
use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Support\Str;

/** Turns everything that arrives from the website into one person, one company and one open lead. */
final class Intake
{
    public function take(Enquiry $e): Lead
    {
        $person = Person::query()->withEmail($e->email)->first();
        $company = $this->company($e->company, $e->email, $e->sector_id);
        if ($person === null) {
            $person = Person::create(['name' => $e->name, 'email' => $e->email, 'phone' => $e->phone, 'company_id' => $company?->id]);
        } else {
            // Fill blanks only. What staff typed is never replaced by a form.
            $person->fill(array_filter(['phone' => $person->phone ?? $e->phone, 'company_id' => $person->company_id ?? $company?->id]))->save();
        }
        if ($e->may_market && ! $person->may_market && $person->email === mb_strtolower($e->email)) {
            $person->update(['may_market' => true, 'permission_note' => (isset($e->source['via']) ? "Agreed through {$e->source['via']}" : 'Ticked the box on the website')." on {$e->created_at->timezone('Africa/Johannesburg')->format('j F Y')}: “{$e->consent_text}”"]);
        }
        // WhatsApp is its own yes, and only for the number they gave with it.
        if ($e->may_whatsapp && ! $person->may_whatsapp && $e->phone && $person->phone_key === Keys::phone($e->phone)) {
            $person->update(['may_whatsapp' => true, 'whatsapp_note' => "Ticked the box on the website on {$e->created_at->timezone('Africa/Johannesburg')->format('j F Y')}: “".EnquiryController::WHATSAPP.'”']);
        }
        // The same need stays one lead. A new need becomes a new one.
        $lead = Lead::query()->open()->where('person_id', $person->id)->where(fn ($q) => $q->where('service_id', $e->service_id)->orWhereNull('service_id')->when($e->service_id === null, fn ($w) => $w->orWhereNotNull('service_id')))->latest('id')->first();
        if ($lead === null) {
            $lead = Lead::create(['reference' => 'L-'.Str::upper(Str::random(6)), 'person_id' => $person->id, 'company_id' => $person->company_id, 'service_id' => $e->service_id, 'stage_at' => now(), 'source' => $e->source]);
        } else {
            $lead->update(['service_id' => $lead->service_id ?? $e->service_id, 'company_id' => $lead->company_id ?? $person->company_id]);
        }
        $e->lead_id = $lead->id;
        $e->person_id = $person->id;
        $e->saveQuietly();
        LeadScore::refresh($lead);

        return $lead;
    }

    public function booked(Booking $b): void
    {
        $lead = $this->leadOf($b);
        if ($lead === null) {
            return;
        }
        if ($lead->owner_id === null && $b->status === 'booked') {
            $lead->owner_id = $b->host()->value('user_id');
        }
        if (in_array($b->status, ['booked', 'attended'], true) && in_array($lead->stage, ['new', 'contacted', 'qualified'], true)) {
            $lead->fill(['stage' => 'meeting', 'stage_at' => now()]);
        }
        if ($b->status === 'attended') {
            $lead->first_reply_at ??= now();
        }
        $lead->save();
        LeadScore::refresh($lead);
    }

    /** The step agreed in a call becomes the lead's next task. */
    public function agreed(Booking $b): void
    {
        $lead = $this->leadOf($b);
        if ($lead && $b->next_step) {
            Activity::query()->updateOrCreate(['lead_id' => $lead->id, 'kind' => 'task', 'file->booking' => $b->id], [
                'person_id' => $lead->person_id, 'company_id' => $lead->company_id, 'body' => $b->next_step, 'due_on' => $b->next_on ?? now()->addWeekdays(2), 'file' => ['booking' => $b->id], 'user_id' => auth()->id(), 'by_name' => auth()->user()->name ?? 'System', 'happened_at' => now(),
            ]);
        }
    }

    public function company(?string $name, ?string $email, ?int $sector = null): ?Company
    {
        $domain = Keys::domain($email);
        $name = trim((string) $name);
        $found = ($domain ? Company::query()->current()->where('domain', $domain)->first() : null)
            ?? ($name !== '' ? Company::query()->current()->where('name_key', Keys::company($name))->first() : null);
        if ($found) {
            $found->fill(array_filter(['domain' => $found->domain ?? $domain, 'sector_id' => $found->sector_id ?? $sector]))->save();

            return $found;
        }

        return $name !== '' ? Company::create(['name' => $name, 'domain' => $domain, 'sector_id' => $sector]) : null;
    }

    private function leadOf(Booking $b): ?Lead
    {
        $id = Enquiry::query()->whereKey($b->enquiry_id)->value('lead_id');

        return Lead::query()->whereKey($id)->first();
    }
}
