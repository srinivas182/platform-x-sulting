<?php

namespace App\Modules\Audit;

use App\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HistoryController
{
    public function index(Request $request): Response
    {
        return Inertia::render('hq/history', [
            'entries' => $this->query($request)->paginate(30)->withQueryString()->through(fn (AuditEntry $e): array => [
                'id' => $e->id,
                'when' => $e->occurred_at->toIso8601String(),
                'who' => $e->actor_name,
                'area' => $e->area,
                'summary' => $e->summary,
                'changes' => $e->changes,
                'money' => $e->is_money,
            ]),
            'filters' => $request->only('q', 'area', 'from', 'to'),
            'areas' => AuditEntry::query()->distinct()->orderBy('area')->pluck('area'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->query($request);
        Audit::record('History', 'exported', 'Downloaded history as a spreadsheet');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['When (UTC)', 'Who', 'Area', 'What happened', 'Details'], escape: '');
            foreach ($query->lazy(500) as $e) {
                $row = [$e->occurred_at->toDateTimeString(), $e->actor_name, $e->area, $e->summary, $e->changes ? json_encode($e->changes, JSON_THROW_ON_ERROR) : ''];
                // A leading = + - @ would run as a formula when opened in a spreadsheet.
                fputcsv($out, array_map(fn (string $v): string => preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $row), escape: '');
            }
            fclose($out);
        }, 'history-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return Builder<AuditEntry> */
    private function query(Request $request): Builder
    {
        $request->validate(['q' => 'nullable|string|max:100', 'area' => 'nullable|string|max:60', 'from' => 'nullable|date', 'to' => 'nullable|date']);
        /** @var User $user */
        $user = $request->user();

        return AuditEntry::query()
            ->when(! $user->allows(Permission::HistoryView), fn (Builder $q) => $q->where('is_money', true))
            ->when($request->string('q')->trim()->value(), fn (Builder $q, string $t) => $q->where(fn (Builder $w) => $w->whereLike('summary', "%{$t}%")->orWhereLike('actor_name', "%{$t}%")))
            ->when($request->string('area')->value(), fn (Builder $q, string $a) => $q->where('area', $a))
            ->when($request->date('from'), fn (Builder $q, $d) => $q->where('occurred_at', '>=', $d->startOfDay()))
            ->when($request->date('to'), fn (Builder $q, $d) => $q->where('occurred_at', '<=', $d->endOfDay()))
            ->latest('occurred_at')->latest('id');
    }
}
