<?php

namespace App\Modules\Checks\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Checks\Definition;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Checks\Models\CheckVersion;
use App\Modules\Checks\Scorer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CheckAdminController
{
    public function index(): Response
    {
        $finished = CheckResult::query()->join('check_versions as v', 'v.id', '=', 'check_version_id')->groupBy('v.check_id')->selectRaw('v.check_id, count(*) as finished, count(enquiry_id) as reports')->get()->keyBy('check_id');
        $steps = DB::table('check_steps')->get()->groupBy('check_id');

        return Inertia::render('hq/checks', ['checks' => Check::query()->with(['service', 'version'])->get()->sortBy('service.position')->values()->map(function (Check $c) use ($finished, $steps): array {
            $questions = ($c->version->definition ?? $c->definition)['questions'];
            $reached = ($steps[$c->id] ?? collect())->pluck('reached', 'question');
            $row = $finished->get($c->id);

            return ['id' => $c->id, 'name' => $c->name, 'service' => $c->service->name, 'questions' => count($c->definition['questions']), 'problems' => count(Definition::problems($c->definition)),
                'version' => $c->version?->number, 'changed' => $c->version !== null && $c->version->definition != $c->definition, 'live' => $c->version !== null && $c->service->live_at !== null, 'href' => "/checks/{$c->slug}",
                'started' => (int) ($reached[$questions[0]['id'] ?? ''] ?? 0), 'finished' => (int) ($row?->getAttribute('finished') ?? 0), 'reports' => (int) ($row?->getAttribute('reports') ?? 0),
                'steps' => array_map(fn (array $q): array => ['text' => $q['text'], 'reached' => (int) ($reached[$q['id']] ?? 0), 'some' => $q['sectors'] !== [] || $q['showIf']['question'] !== ''], $questions)];
        })]);
    }

    public function edit(Check $check): Response
    {
        return Inertia::render('hq/check-editor', [
            'check' => ['id' => $check->id, 'name' => $check->name, 'service' => $check->service->name, 'definition' => $check->definition, 'revision' => $check->revision, 'problems' => Definition::problems($check->definition),
                'version' => $check->version ? ['number' => $check->version->number, 'by' => $check->version->approver_name, 'role' => $check->version->approver_role, 'when' => $check->version->created_at->toIso8601String(), 'same' => $check->version->definition == $check->definition] : null],
            'areas' => Scorer::AREAS, 'sectors' => Sector::query()->orderBy('position')->get(['slug', 'name']),
        ]);
    }

    public function save(Request $request, Check $check): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:60', 'definition' => 'required|array', 'revision' => 'required|integer']);
        $saved = Check::query()->whereKey($check->id)->where('revision', $data['revision'])->update(['name' => $data['name'], 'definition' => json_encode(Definition::clean($data['definition']), JSON_THROW_ON_ERROR), 'revision' => $data['revision'] + 1, 'updated_by' => $request->user()?->getKey(), 'updated_at' => now()]);
        if (! $saved) {
            throw ValidationException::withMessages(['name' => 'Someone else changed this check while you were editing. Copy anything you need, then reload.']);
        }

        return back()->with('success', 'Saved. Visitors still see the approved version.');
    }

    /** Scores the draft without saving anything. */
    public function try(Request $request, Check $check): JsonResponse
    {
        $data = $request->validate(['definition' => 'required|array', 'answers' => 'present|array', 'sector' => 'nullable|string']);
        $d = Definition::clean($data['definition']);
        $sector = $data['sector'] ?? null;

        return response()->json(['result' => Scorer::score($d, Scorer::accept($d, $data['answers'], $sector), $sector), 'problems' => Definition::problems($d)]);
    }

    public function approve(Request $request, Check $check): RedirectResponse
    {
        $data = $request->validate(['role' => 'required|string|min:3|max:120', 'sure' => 'accepted', 'revision' => 'required|integer'], ['role.required' => 'Say what qualifies you to approve this.', 'sure.accepted' => 'Tick this to approve the scoring.']);
        if ($data['revision'] !== $check->revision) {
            throw ValidationException::withMessages(['approve' => 'This check changed since you opened it. Reload and read it again.']);
        }
        Definition::mustBeReady($check->definition);
        if ($check->version && $check->version->definition == $check->definition) {
            throw ValidationException::withMessages(['approve' => 'This scoring is already approved.']);
        }
        /** @var User $user */
        $user = $request->user();
        DB::transaction(function () use ($check, $user, $data): void {
            $n = (int) CheckVersion::query()->where('check_id', $check->id)->max('number') + 1;
            CheckVersion::create(['check_id' => $check->id, 'number' => $n, 'definition' => $check->definition, 'approved_by' => $user->id, 'approver_name' => $user->name, 'approver_role' => $data['role'], 'created_at' => now()]);
            $check->service->update(['scoring_approved_at' => now()]);
            Audit::record('Checks', 'approved', "Approved scoring version {$n} of {$check->name}, as {$data['role']}", $check);
        });

        return back()->with('success', $check->service->live_at ? 'Approved. Visitors use it from now.' : 'Approved. Visitors can use it once the service is live.');
    }
}
