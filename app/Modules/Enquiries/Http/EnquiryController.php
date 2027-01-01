<?php

namespace App\Modules\Enquiries\Http;

use App\Modules\Audit\Audit;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Enquiries\EnquiryMail;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class EnquiryController
{
    public const string CONSENT = 'Send me useful tips and news by email. I can stop at any time.';

    public function store(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'email' => 'required|email|max:190', 'phone' => 'nullable|string|max:40|regex:/^[0-9 +()\-]+$/', 'company' => 'nullable|string|max:160',
            'message' => 'required|string|min:5|max:4000', 'service' => 'nullable|string|exists:services,code', 'sector' => 'nullable|string|exists:sectors,slug', 'may_market' => 'boolean', 'page' => 'nullable|string|max:200',
        ], ['message.min' => 'Tell us a little more, so the right person replies.', 'phone.regex' => 'Use numbers only, for example 082 123 4567.']);

        // A hidden field that people never see. Robots fill it in, so their entry is quietly dropped.
        if (! $request->filled('website')) {
            // Saved first. A mail problem can never lose an enquiry.
            $enquiry = Enquiry::create([
                'reference' => 'E-'.Str::upper(Str::random(6)), 'name' => $data['name'], 'email' => mb_strtolower($data['email']), 'phone' => $data['phone'] ?? null, 'company' => $data['company'] ?? null, 'message' => $data['message'],
                'service_id' => isset($data['service']) ? Service::query()->where('code', $data['service'])->value('id') : null,
                'sector_id' => isset($data['sector']) ? Sector::query()->where('slug', $data['sector'])->value('id') : null,
                'source' => [...$request->session()->get('source', []), 'page' => $data['page'] ?? null], 'may_market' => $data['may_market'] ?? false, 'consent_text' => self::CONSENT,
            ]);
            try {
                Mail::to($settings->text('brand.email'))->queue(new EnquiryMail($enquiry->id));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return back()->with('success', 'Thank you. We have your message, and a person will reply.');
    }

    public function index(Request $request): Response
    {
        $status = $request->string('status')->value();

        return Inertia::render('hq/enquiries', [
            'enquiries' => Enquiry::query()->with(['service', 'sector', 'result'])->when(isset(Enquiry::STATUSES[$status]), fn ($q) => $q->where('status', $status))->latest()->latest('id')->paginate(30)->withQueryString()->through(fn (Enquiry $e): array => [
                'id' => $e->id, 'reference' => $e->reference, 'name' => $e->name, 'email' => $e->email, 'phone' => $e->phone, 'company' => $e->company, 'message' => $e->message, 'service' => $e->service?->name, 'sector' => $e->sector?->name,
                'result' => $e->result ? ['href' => "/results/{$e->result->token}", 'score' => $e->result->result['score']] : null, 'source' => $e->source, 'mayMarket' => $e->may_market, 'status' => $e->status, 'when' => $e->created_at->toIso8601String(), 'replied' => $e->first_reply_at?->toIso8601String(),
            ]),
            'counts' => Enquiry::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'statuses' => Enquiry::STATUSES, 'status' => $status,
        ]);
    }

    public function update(Request $request, Enquiry $enquiry): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Enquiry::STATUSES))]]);
        $from = Enquiry::STATUSES[$enquiry->status];
        $enquiry->status = $data['status'];
        if ($data['status'] !== 'new' && $enquiry->first_reply_at === null) {
            $enquiry->first_reply_at = now();
        }
        $enquiry->save();
        Audit::record('Enquiries', 'changed', "Moved {$enquiry->reference} to ".Enquiry::STATUSES[$enquiry->status], $enquiry, ['Status' => ['from' => $from, 'to' => Enquiry::STATUSES[$enquiry->status]]]);

        return back()->with('success', 'Saved.');
    }
}
