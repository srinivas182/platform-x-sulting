<?php

namespace App\Modules\Messaging;

use App\Modules\Crm\Models\Person;
use App\Modules\Messaging\Models\Outbox;
use App\Modules\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Decides whether a message may go to a person. Asked when people are counted, and again just before sending. */
final class Gate
{
    public const array WHY = ['merged' => 'The same person is in the list twice', 'stopped' => 'They asked us to stop', 'never' => 'They have not agreed to this', 'address' => 'No address or number', 'limit' => 'They already had enough messages this month'];

    /** @var Collection<int, int>|null */
    private ?Collection $recent = null;

    public function __construct(private Settings $settings) {}

    /** Why this person must be left out, or null when the message may go. */
    public function stop(Person $p, string $channel, string $kind): ?string
    {
        if ($p->merged_into_id !== null) {
            return 'merged';
        }
        if (($channel === 'email' ? $p->email : $p->phone_key) === null) {
            return 'address';
        }
        // An answer to their own request needs no marketing permission. WhatsApp always needs a yes.
        if ($kind === 'service' && $channel === 'email') {
            return null;
        }
        [$ok, $note] = $channel === 'email' ? [$p->may_market, $p->permission_note] : [$p->may_whatsapp, $p->whatsapp_note];
        if (! $ok) {
            return str_starts_with((string) $note, 'Asked us to stop') ? 'stopped' : 'never';
        }

        return $kind === 'marketing' && $this->recent((int) $p->id) >= $this->limit() ? 'limit' : null;
    }

    public function limit(): int
    {
        return (int) $this->settings->get('marketing.per_month');
    }

    /** Counts everyone at once, for a long list. Always call it again for a new list. */
    public function load(): void
    {
        $this->recent = $this->had()->selectRaw('person_id, count(*) as n')->groupBy('person_id')->pluck('n', 'person_id');
    }

    /** Marketing messages this person had in the last 30 days, and those on their way. */
    private function recent(int $person): int
    {
        return (int) ($this->recent ? $this->recent->get($person, 0) : $this->had()->where('person_id', $person)->count());
    }

    /** @return Builder<Outbox> */
    private function had(): Builder
    {
        return Outbox::query()->where('kind', 'marketing')->where(fn ($q) => $q->where('sent_at', '>=', now()->subDays(30))->orWhere('status', 'sending'));
    }
}
