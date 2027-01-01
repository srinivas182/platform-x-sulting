<?php

namespace App\Modules\Crm\Http;

use App\Modules\Audit\Audit;
use App\Modules\Crm\Intake;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Privacy\Eraser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Brings contacts in and takes them out. Both are limited to administrators and written in history. */
class TransferController
{
    private const int MAX = 2000;

    private const array COLUMNS = ['name' => ['name', 'full name', 'contact', 'contact name'], 'email' => ['email', 'email address', 'e-mail'], 'phone' => ['phone', 'phone number', 'mobile', 'cell', 'cellphone', 'telephone'], 'company' => ['company', 'company name', 'organisation', 'organization', 'business'], 'job' => ['job', 'job title', 'title', 'role', 'position']];

    public function index(): Response
    {
        return Inertia::render('hq/transfer', ['people' => Person::query()->current()->count(), 'preview' => session('preview')]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $request->validate(['file' => 'required|file|max:2048|mimes:csv,txt|extensions:csv,txt'], ['file.*' => 'Use a CSV file under 2 MB. In Excel, choose Save as, then CSV.']);
        $rows = $this->read((string) $request->file('file')?->getContent());
        $known = Person::query()->current()->whereIn('email', array_filter(array_column($rows, 'email')))->pluck('email')->flip();
        $seen = [];
        $good = $bad = $old = [];
        foreach ($rows as $n => $r) {
            $v = Validator::make($r, ['name' => 'required|string|max:120', 'email' => 'nullable|required_without:phone|email|max:190', 'phone' => 'nullable|max:40|regex:/^[0-9 +()\-]{7,}$/', 'company' => 'nullable|max:160', 'job' => 'nullable|max:120'], ['name.required' => 'No name', 'email.required_without' => 'No email or phone', 'email.email' => 'The email is not valid', 'phone.regex' => 'The phone number is not valid']);
            $key = $r['email'] ?: $r['phone'].$r['name'];
            if ($v->fails()) {
                $bad[] = ['row' => $n + 2, 'name' => $r['name'] ?: 'No name', 'why' => $v->errors()->first()];
            } elseif (isset($seen[$key])) {
                $bad[] = ['row' => $n + 2, 'name' => $r['name'], 'why' => 'Already higher up in this file'];
            } elseif ($r['email'] && $known->has($r['email'])) {
                $old[] = ['row' => $n + 2, 'name' => $r['name']];
            } else {
                $good[] = $r;
            }
            $seen[$key] = true;
        }
        $request->session()->put('import', $good);

        return back()->with('preview', ['good' => count($good), 'sample' => array_slice($good, 0, 5), 'bad' => array_slice($bad, 0, 50), 'badCount' => count($bad), 'old' => count($old)]);
    }

    public function import(Request $request, Intake $intake): RedirectResponse
    {
        $d = $request->validate(['basis' => 'required|string|min:10|max:300', 'sure' => 'accepted'], ['basis.required' => 'Say where these people come from.', 'basis.min' => 'Give a little more detail.', 'sure.accepted' => 'Confirm this before you import.']);
        /** @var list<array{name: string, email: string|null, phone: string|null, company: string|null, job: string|null}> $rows */
        $rows = $request->session()->pull('import', []);
        if ($rows === []) {
            throw ValidationException::withMessages(['basis' => 'Choose the file again. The last one has expired.']);
        }
        $made = DB::transaction(function () use ($rows, $intake, $d): int {
            $n = 0;
            foreach ($rows as $r) {
                // Someone who asked us to delete them does not come back through a list.
                if ($r['email'] && (Person::query()->withEmail($r['email'])->exists() || Eraser::erased($r['email']))) {
                    continue;
                }
                // Being on a list is not permission, so nobody imported can receive marketing.
                Person::create(['name' => $r['name'], 'email' => $r['email'], 'phone' => $r['phone'], 'job' => $r['job'], 'company_id' => $intake->company($r['company'], $r['email'])?->id, 'may_market' => false, 'permission_note' => "Imported. Source: {$d['basis']}"]);
                $n++;
            }

            return $n;
        });
        Audit::record('Clients', 'imported', "Imported {$made} people. Source: {$d['basis']}");

        return to_route('hq.clients', ['tab' => 'people'])->with('success', "{$made} people added. None of them can receive marketing until they agree.");
    }

    public function export(Request $request): StreamedResponse
    {
        $d = $request->validate(['what' => 'required|in:people,leads']);
        $count = $d['what'] === 'people' ? Person::query()->current()->count() : Lead::query()->count();
        Audit::record('Clients', 'exported', "Downloaded {$count} {$d['what']}");
        // A cell that starts like a formula could run when the file is opened, so it is made plain text.
        $safe = fn (mixed $v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'{$v}" : (string) $v;

        return response()->streamDownload(function () use ($d, $safe): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            if ($d['what'] === 'people') {
                fputcsv($out, ['Name', 'Email', 'Phone', 'Job', 'Company', 'Public sector', 'May receive marketing', 'Permission'], escape: '');
                foreach (Person::query()->current()->with('company')->lazyById(500) as $p) {
                    fputcsv($out, array_map($safe, [$p->name, $p->email, $p->phone, $p->job, $p->company?->name, $p->company?->is_public_sector ? 'Yes' : 'No', $p->may_market ? 'Yes' : 'No', $p->permission_note]), escape: '');
                }
            } else {
                fputcsv($out, ['Reference', 'Person', 'Company', 'Service', 'Stage', 'Score', 'Likely value (R)', 'Owner', 'Started', 'Why lost'], escape: '');
                foreach (Lead::query()->with(['person', 'company', 'service', 'owner'])->lazyById(500) as $l) {
                    fputcsv($out, array_map($safe, [$l->reference, $l->person->name, $l->company?->name, $l->service?->name, Lead::STAGES[$l->stage], $l->score, $l->value_cents !== null ? $l->value_cents / 100 : '', $l->owner?->name, $l->created_at->format('Y-m-d'), $l->lost_reason]), escape: '');
                }
            }
            fclose($out);
        }, "{$d['what']}-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    /** @return list<array{name: string, email: string|null, phone: string|null, company: string|null, job: string|null}> */
    private function read(string $text): array
    {
        $text = mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $first = strtok($text, "\n") ?: '';
        $by = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $h = fopen('php://temp', 'r+');
        if ($h === false) {
            return [];
        }
        fwrite($h, $text);
        rewind($h);
        $heads = array_map(fn (?string $c): string => mb_strtolower(trim((string) $c)), fgetcsv($h, null, $by, escape: '') ?: []);
        $at = [];
        foreach (self::COLUMNS as $field => $names) {
            foreach ($heads as $i => $head) {
                if (in_array($head, $names, true)) {
                    $at[$field] ??= $i;
                }
            }
        }
        if (! isset($at['name']) || (! isset($at['email']) && ! isset($at['phone']))) {
            throw ValidationException::withMessages(['file' => 'The first row needs the headings Name and Email or Phone.']);
        }
        $out = [];
        while (($r = fgetcsv($h, null, $by, escape: '')) !== false) {
            if (trim(implode('', $r)) === '') {
                continue;
            }
            $get = fn (string $f): ?string => isset($at[$f]) ? (trim((string) ($r[$at[$f]] ?? '')) ?: null) : null;
            $out[] = ['name' => (string) $get('name'), 'email' => $get('email') ? mb_strtolower((string) $get('email')) : null, 'phone' => $get('phone'), 'company' => $get('company'), 'job' => $get('job')];
            if (count($out) > self::MAX) {
                throw ValidationException::withMessages(['file' => 'Import up to '.number_format(self::MAX).' people at a time.']);
            }
        }

        return $out;
    }
}
