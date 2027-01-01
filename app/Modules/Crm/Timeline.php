<?php

namespace App\Modules\Crm;

use App\Modules\Booking\Models\Booking;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Lead;
use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Database\Eloquent\Builder;

/** Everything that happened with a lead, person or company, newest first, on one list. */
final class Timeline
{
    /**
     * @param  'lead_id'|'person_id'|'company_id'  $by
     * @return list<array<string, mixed>>
     */
    public function for(string $by, int $id): array
    {
        $leads = Lead::query()->where($by === 'lead_id' ? 'id' : $by, $id)->pluck('reference', 'id');
        $many = $by !== 'lead_id';
        $out = [];
        $enquiries = Enquiry::query()->with(['service', 'result.version.check'])->where(fn (Builder $q) => $q->whereIn('lead_id', $leads->keys())->when($by === 'person_id', fn ($w) => $w->orWhere('person_id', $id)))->get();
        foreach ($enquiries as $e) {
            $out[] = ['id' => "e{$e->id}", 'kind' => $e->result ? 'check' : 'enquiry', 'title' => $e->result ? "Finished the {$e->result->version->check->name}" : 'Wrote to us on the website', 'body' => $e->result ? trim((string) preg_replace('/^Finished the .*? out of 100\.\s*/', '', $e->message)) : $e->message, 'who' => $e->name, 'when' => $e->created_at, 'link' => $e->result ? ['href' => "/results/{$e->result->token}", 'label' => "See the result, {$e->result->result['score']} out of 100"] : null, 'lead' => $many ? $leads[$e->lead_id] ?? null : null];
        }
        foreach (Booking::query()->with('host.user')->whereIn('enquiry_id', $enquiries->modelKeys())->get() as $b) {
            $state = ['booked' => $b->ends_at->isPast() ? 'Call held. How did it go?' : 'Call booked', 'attended' => 'Spoke on a call', 'missed' => 'Missed a call', 'cancelled' => 'Cancelled a call'][$b->status];
            $out[] = ['id' => "b{$b->id}", 'kind' => 'call_booked', 'title' => $state, 'body' => "{$b->whenText()}, with {$b->host->user->name}".($b->cancel_reason ? ". Why: {$b->cancel_reason}" : ''), 'who' => null, 'when' => $b->created_at, 'link' => ['href' => '/hq/meetings', 'label' => 'Open meetings'], 'lead' => null];
        }
        foreach (Activity::query()->where(fn (Builder $q) => $q->where($by, $id)->orWhereIn('lead_id', $leads->keys()))->get() as $a) {
            if ($a->kind === 'task' && $a->done_at === null) {
                continue;
            }
            $file = $a->kind === 'file' && isset($a->file['name']);
            $out[] = ['id' => "a{$a->id}", 'kind' => $a->kind, 'title' => match ($a->kind) {
                'task' => 'Done', 'file' => 'Added a file', 'stage' => 'Moved', 'proposal' => 'Proposal', 'invoice' => 'Invoice', 'payment' => 'Payment', 'engagement' => 'Client work', 'change' => 'Changed', 'sent' => 'Automatic message', 'reply' => 'Replied on WhatsApp', default => Activity::KINDS[$a->kind] ?? 'Note'
            }, 'body' => $a->body, 'who' => $a->by_name, 'when' => $a->kind === 'task' ? $a->done_at : $a->happened_at, 'link' => $file ? ['href' => "/hq/files/{$a->id}", 'label' => $a->file['name']] : (isset($a->file['href']) ? ['href' => $a->file['href'], 'label' => $a->file['label'] ?? 'Open'] : null), 'lead' => $many && $a->lead_id ? $leads[$a->lead_id] ?? null : null];
        }
        usort($out, fn (array $x, array $y): int => $y['when'] <=> $x['when']);

        return array_map(fn (array $r): array => [...$r, 'when' => $r['when']->toIso8601String()], $out);
    }
}
