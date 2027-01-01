<?php

namespace App\Modules\Health\Http;

use App\Modules\Audit\Audit;
use App\Modules\Health\Export;
use App\Modules\Health\Health;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HealthController
{
    private const array NAMES = ['EnquiryMail' => 'Email about a new website message', 'InvitationMail' => 'Invitation email', 'BookingMail' => 'Meeting email', 'ReportMail' => 'Email with a check report', 'BillingMail' => 'Email with a proposal or invoice', 'StaffNotice' => 'Email to your team', 'PortalMail' => 'Email to a client or partner', 'PersonMail' => 'Campaign or workflow email', 'SendMessage' => 'Campaign or workflow message', 'ConfirmPayment' => 'Check of an online payment', 'WorkPayment' => 'Commission from a payment', 'Advance' => 'Step of a workflow', 'LeadAlertMail' => 'Alert about a hot lead', 'ReportMailer' => 'Report by email', 'PrivacyMail' => 'Email about a privacy request', 'Export' => 'Copy of your data', 'Beat' => 'Test of the worker'];

    public function index(Health $health): Response
    {
        $file = Export::ready();

        return Inertia::render('hq/health', [
            'checks' => $health->all(),
            'failed' => DB::table('failed_jobs')->latest('failed_at')->limit(30)->get(['uuid', 'payload', 'failed_at'])->map(function (object $j): array {
                $class = class_basename((string) (json_decode($j->payload, true)['displayName'] ?? 'Work'));

                return ['id' => $j->uuid, 'name' => self::NAMES[$class] ?? Str::headline($class), 'when' => $j->failed_at];
            }),
            'troubles' => DB::table('troubles')->where('last_at', '>=', now()->subDays(7))->whereIn('kind', ['error', 'slow'])->selectRaw('kind, what, sum(times) as times, max(last_at) as last')->groupBy('kind', 'what')->orderByDesc('times')->limit(15)->get(),
            'copy' => $file ? ['when' => now()->setTimestamp(Storage::disk('local')->lastModified($file))->toIso8601String(), 'mb' => round(Storage::disk('local')->size($file) / 1048576, 1)] : null,
        ]);
    }

    public function again(string $id): RedirectResponse
    {
        abort_unless(DB::table('failed_jobs')->where('uuid', $id)->exists(), 404);
        Artisan::call('queue:retry', ['id' => [$id]]);
        Audit::record('Health', 'tried again', 'Started a piece of stuck work again');

        return back()->with('success', 'It is trying again. Reload this page in a minute.');
    }

    public function drop(string $id): RedirectResponse
    {
        abort_unless(DB::table('failed_jobs')->where('uuid', $id)->exists(), 404);
        Artisan::call('queue:forget', ['id' => $id]);
        Audit::record('Health', 'dropped', 'Removed a piece of stuck work');

        return back()->with('success', 'Removed. It will not run.');
    }

    public function export(Request $request): RedirectResponse
    {
        $request->validate(['password' => 'required|current_password'], ['password.current_password' => 'That is not your password.']);
        Audit::record('Health', 'exported', 'Asked for a full copy of the company’s data');
        Export::dispatch();

        return back()->with('success', 'We are making the copy. Reload this page in a few minutes.');
    }

    public function download(): StreamedResponse
    {
        $file = Export::ready();
        abort_if($file === null, 404);
        Audit::record('Health', 'exported', 'Downloaded a full copy of the company’s data');

        return Storage::disk('local')->download($file, 'company-data-'.now()->format('Y-m-d').'.zip', ['Cache-Control' => 'private, no-store']);
    }
}
