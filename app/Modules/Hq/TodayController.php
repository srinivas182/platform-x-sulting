<?php

namespace App\Modules\Hq;

use App\Models\User;
use App\Modules\Audit\AuditEntry;
use App\Modules\Crm\Needs;
use App\Modules\Identity\Permission;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TodayController
{
    public function __invoke(Request $request, LaunchChecklist $checklist, Needs $needs): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('hq/today', [
            'steps' => $checklist->for($user),
            'needs' => $user->allows(Permission::LeadsEdit) ? $needs->for($user) : null,
            'recent' => $user->allows(Permission::HistoryView)
                ? AuditEntry::query()->latest('occurred_at')->latest('id')->limit(6)->get()->map(fn (AuditEntry $e): array => ['id' => $e->id, 'summary' => $e->summary, 'who' => $e->actor_name, 'when' => $e->occurred_at->toIso8601String()])
                : null,
        ]);
    }
}
