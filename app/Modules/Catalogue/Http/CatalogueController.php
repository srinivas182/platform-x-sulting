<?php

namespace App\Modules\Catalogue\Http;

use App\Modules\Audit\Audit;
use App\Modules\Catalogue\Models\Partner;
use App\Modules\Catalogue\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CatalogueController
{
    public function index(): Response
    {
        return Inertia::render('hq/services', [
            'services' => Service::query()->with('partner')->orderBy('position')->get()->map(fn (Service $s): array => [
                'id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'problem' => Service::PROBLEMS[$s->problem], 'firstStep' => $s->first_step, 'href' => "/services/{$s->slug}", 'delivery' => $s->delivery, 'earns' => $s->earns_commission,
                'lead' => $s->lead_name, 'partner' => $s->partner_id, 'duration' => $s->duration, 'price' => $s->price_cents ? $s->price_cents / 100 : null, 'priceApproved' => $s->price_approved_at !== null,
                'gate' => $s->gate(), 'ready' => $s->ready(), 'live' => $s->live_at !== null,
            ]),
            'partners' => Partner::query()->orderBy('name')->get()->map(fn (Partner $p): array => [...$p->only('id', 'name', 'field', 'summary', 'website', 'may_name'), 'signed' => $p->agreement_signed_on?->format('Y-m-d')]),
        ]);
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $data = $request->validate(['lead' => 'nullable|string|max:120', 'partner' => 'nullable|exists:partners,id', 'duration' => 'nullable|string|max:60', 'price' => 'nullable|numeric|min:1|max:10000000', 'approve' => 'boolean']);
        $service->fill(['lead_name' => $data['lead'] ?? null, 'partner_id' => $data['partner'] ?? null, 'duration' => $data['duration'] ?? null, 'price_cents' => isset($data['price']) ? (int) round($data['price'] * 100) : null]);
        $moved = $service->isDirty(['price_cents', 'duration']);
        if (! empty($data['approve'])) {
            if (! $service->price_cents || ! $service->duration) {
                throw ValidationException::withMessages(['price' => 'Set both the price and the time before you approve them.']);
            }
            $service->price_approved_at = now();
        } elseif ($moved) {
            $service->price_approved_at = null;
        }
        $changes = Audit::diff($service, ['lead_name' => 'Lead', 'duration' => 'Time', 'price_cents' => 'Price (cents)']);
        $wasLive = $service->live_at !== null;
        $service->unsetRelation('partner');
        $service->save();
        if ($wasLive && ! $service->load('partner')->ready()) {
            $service->update(['live_at' => null]);
        }
        if ($changes || ! empty($data['approve'])) {
            Audit::record('Services', 'changed', ! empty($data['approve']) ? "Approved price and time for {$service->name}" : "Changed {$service->name}", $service, $changes, $moved || ! empty($data['approve']));
        }

        return back()->with('success', $wasLive && $service->live_at === null ? 'Saved. The service is hidden until every check passes again.' : 'Saved.');
    }

    public function live(Service $service): RedirectResponse
    {
        if ($service->live_at) {
            $service->update(['live_at' => null]);
            Audit::record('Services', 'hidden', "Hid {$service->name} from the website", $service);

            return back()->with('success', "{$service->name} is hidden from visitors.");
        }
        if (! $service->ready()) {
            $open = array_values(array_filter($service->gate(), fn (array $g): bool => ! $g['done']));
            throw ValidationException::withMessages(['live' => 'Not ready yet. Still needed: '.mb_strtolower(implode(', ', array_column($open, 'label'))).'.']);
        }
        $service->update(['live_at' => now()]);
        Audit::record('Services', 'live', "Put {$service->name} on the website", $service);

        return back()->with('success', "{$service->name} is live.");
    }

    public function savePartner(Request $request, ?Partner $partner = null): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'field' => 'required|string|max:120', 'summary' => 'required|string|max:400', 'website' => 'nullable|url:https|max:200', 'signed' => 'nullable|date_format:Y-m-d|before_or_equal:today', 'may_name' => 'boolean'], ['signed.before_or_equal' => 'Use the date it was signed, not a future date.', 'website.url' => 'Paste the full address, starting with https://']);
        if (! empty($data['may_name']) && empty($data['signed'])) {
            throw ValidationException::withMessages(['may_name' => 'Add the date the agreement was signed before you name them in public.']);
        }
        $partner ??= new Partner;
        $partner->fill(['name' => $data['name'], 'field' => $data['field'], 'summary' => $data['summary'], 'website' => $data['website'] ?? null, 'agreement_signed_on' => $data['signed'] ?? null, 'may_name' => $data['may_name'] ?? false])->save();
        Audit::record('Partners', 'saved', "Saved the partner {$partner->name}", $partner);
        foreach (Service::query()->with('partner')->where('partner_id', $partner->id)->live()->get() as $s) {
            if (! $s->ready()) {
                $s->update(['live_at' => null]);
            }
        }

        return back()->with('success', $partner->may_name ? "{$partner->name} now shows on the Partners page." : "{$partner->name} is saved. Visitors cannot see them.");
    }
}
