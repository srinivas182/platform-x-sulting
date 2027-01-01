<?php

namespace App\Modules\Enquiries\Http;

use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Enquiries\EnquiryMail;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class EnquiryController
{
    public const string CONSENT = 'Send me useful tips and news by email. I can stop at any time.';

    public const string WHATSAPP = 'You may also send me tips and news on WhatsApp. I can stop at any time.';

    public function store(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'email' => 'required|email|max:190', 'phone' => 'nullable|string|max:40|regex:/^[0-9 +()\-]+$/', 'company' => 'nullable|string|max:160',
            'message' => 'required|string|min:5|max:4000', 'service' => 'nullable|string|exists:services,code', 'sector' => 'nullable|string|exists:sectors,slug', 'may_market' => 'boolean', 'may_whatsapp' => 'boolean', 'page' => 'nullable|string|max:200',
        ], ['message.min' => 'Tell us a little more, so the right person replies.', 'phone.regex' => 'Use numbers only, for example 082 123 4567.']);

        // A hidden field that people never see. Robots fill it in, so their entry is quietly dropped.
        if (! $request->filled('website')) {
            // Saved first. A mail problem can never lose an enquiry.
            $enquiry = Enquiry::create([
                'reference' => 'E-'.Str::upper(Str::random(6)), 'name' => $data['name'], 'email' => mb_strtolower($data['email']), 'phone' => $data['phone'] ?? null, 'company' => $data['company'] ?? null, 'message' => $data['message'],
                'service_id' => isset($data['service']) ? Service::query()->where('code', $data['service'])->value('id') : null,
                'sector_id' => isset($data['sector']) ? Sector::query()->where('slug', $data['sector'])->value('id') : null,
                'source' => [...$request->session()->get('source', []), 'page' => $data['page'] ?? null], 'may_market' => $data['may_market'] ?? false, 'may_whatsapp' => $data['may_whatsapp'] ?? false, 'consent_text' => self::CONSENT,
            ]);
            try {
                Mail::to($settings->text('brand.email'))->queue(new EnquiryMail($enquiry->id));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return back()->with('success', 'Thank you. We have your message, and a person will reply.');
    }
}
