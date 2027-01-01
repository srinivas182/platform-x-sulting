<?php

namespace App\Modules\Checks\Http;

use App\Modules\Catalogue\Models\Sector;
use App\Modules\Checks\Definition;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Checks\Report;
use App\Modules\Checks\ReportMail;
use App\Modules\Checks\Scorer;
use App\Modules\Enquiries\EnquiryMail;
use App\Modules\Enquiries\Http\EnquiryController;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Integrations\Connection;
use App\Modules\Settings\Settings;
use App\Modules\Website\SiteData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CheckController
{
    public function __construct(private SiteData $site) {}

    public function index(): Response
    {
        return Inertia::render('site/checks', ['checks' => $this->site->checks(), 'meta' => $this->site->meta('Free checks', 'A few questions, a clear score and the one thing to look at first. No sign-up to see your result.', '/checks')]);
    }

    public function show(string $slug): Response
    {
        $check = $this->live($slug);

        return $this->page($check, $this->site->meta($check->name, $check->version->definition['intro'] ?? '', "/checks/{$check->slug}"));
    }

    /**
     * The same page for someone who came by themselves and someone who opened a shared link.
     *
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>|null  $from
     */
    public function page(Check $check, array $meta, ?array $from = null): Response
    {
        $v = $check->version ?? abort(404);

        return Inertia::render('site/check', [
            'check' => ['name' => $check->name, 'slug' => $check->slug, 'question' => $check->service->question, 'version' => $v->number, ...Definition::forVisitor($v->definition)],
            'sectors' => Sector::query()->orderBy('position')->get(['slug', 'name']),
            'from' => $from, 'meta' => $meta,
        ]);
    }

    public function finish(Request $request, string $slug): RedirectResponse
    {
        $check = $this->live($slug);
        $v = $check->version ?? abort(404);
        $data = $request->validate(['answers' => 'required|array|max:30', 'sector' => 'nullable|string|exists:sectors,slug']);
        $sector = $data['sector'] ?? null;
        $answers = Scorer::accept($v->definition, $data['answers'], $sector);
        $r = CheckResult::create([
            'token' => Str::random(40), 'check_version_id' => $v->id, 'sector_id' => $sector ? Sector::query()->where('slug', $sector)->value('id') : null,
            'answers' => $answers, 'result' => Scorer::score($v->definition, $answers, $sector), 'source' => $request->session()->get('source', []), 'created_at' => now(),
        ]);

        return to_route('result', $r->token);
    }

    public function sample(string $slug, Report $report): HttpResponse
    {
        $v = $this->live($slug)->version ?? abort(404);
        $pdf = Cache::remember("sample:{$v->id}:".now()->format('Y-m-d'), now()->addDay(), fn (): string => base64_encode($report->sample($v)));

        return response((string) base64_decode($pdf), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"sample-{$slug}.pdf\""]);
    }

    /** Counts how many people reach each question. Nothing about the person is stored. */
    public function reached(Request $request, string $slug): HttpResponse
    {
        $check = $this->live($slug);
        $q = $request->validate(['question' => 'required|string|max:40'])['question'];
        if (in_array($q, array_column($check->version->definition['questions'] ?? [], 'id'), true)) {
            DB::statement('INSERT INTO check_steps (check_id, question, reached) VALUES (?, ?, 1) ON CONFLICT (check_id, question) DO UPDATE SET reached = check_steps.reached + 1', [$check->id, $q]);
        }

        return response()->noContent();
    }

    public function result(string $token): Response
    {
        $r = $this->find($token);
        $check = $r->version->check;
        // Staff looking at a result must not make the person look keen.
        if (! auth()->check()) {
            $r->increment('opens');
        }

        return Inertia::render('site/result', [
            'result' => $r->result, 'token' => $r->token, 'claimed' => $r->enquiry_id !== null,
            'emailed' => $r->enquiry_id !== null && Connection::query()->where('provider', 'email')->where('status', 'on')->exists(),
            'check' => ['name' => $check->name, 'url' => url("/checks/{$check->slug}"), 'question' => $check->service->question],
            'service' => $check->service->live_at ? $this->site->card($check->service) : null,
            'meta' => $this->site->meta("Your {$check->name} result", 'A private result.', "/results/{$token}", false),
        ]);
    }

    public function claim(Request $request, Settings $settings, string $token): RedirectResponse
    {
        $r = $this->find($token);
        $data = $request->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:190', 'company' => 'nullable|string|max:160', 'phone' => 'nullable|string|max:40|regex:/^[0-9 +()\-]+$/', 'call' => 'boolean', 'may_market' => 'boolean', 'may_whatsapp' => 'boolean'], ['phone.regex' => 'Use numbers only, for example 082 123 4567.']);
        if ($request->filled('website') || $r->enquiry_id !== null) {
            return back();
        }
        DB::transaction(function () use ($r, $data): void {
            $check = $r->version->check;
            $e = Enquiry::create([
                'reference' => 'E-'.Str::upper(Str::random(6)), 'name' => $data['name'], 'email' => mb_strtolower($data['email']), 'company' => $data['company'] ?? null, 'phone' => $data['phone'] ?? null,
                'message' => "Finished the {$check->name} and scored {$r->result['score']} out of 100.".(isset($r->result['gap']['label']) ? " Biggest gap: {$r->result['gap']['label']}." : '').(! empty($data['call']) ? ' Asked us to get in touch.' : ' Asked for the report only.'),
                'service_id' => $check->service_id, 'sector_id' => $r->sector?->id, 'source' => [...$r->source, 'page' => "/checks/{$check->slug}"], 'may_market' => $data['may_market'] ?? false, 'may_whatsapp' => $data['may_whatsapp'] ?? false, 'consent_text' => EnquiryController::CONSENT,
            ]);
            $r->update(['enquiry_id' => $e->id]);
        });
        try {
            Mail::to($data['email'])->queue(new ReportMail($r->id));
            Mail::to($settings->text('brand.email'))->queue(new EnquiryMail((int) $r->enquiry_id));
        } catch (Throwable $e) {
            report($e);
        }

        return back()->with('success', 'Your report is ready.');
    }

    public function report(Report $report, string $token): HttpResponse
    {
        $r = $this->find($token);
        abort_if($r->enquiry_id === null, 404);

        return response($report->pdf($r), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.Str::slug($r->version->check->name).'-report.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    private function live(string $slug): Check
    {
        return Check::query()->live()->with(['service', 'version'])->where('slug', $slug)->firstOrFail();
    }

    private function find(string $token): CheckResult
    {
        return CheckResult::query()->with(['version.check.service.partner', 'sector'])->where('token', $token)->firstOrFail();
    }
}
