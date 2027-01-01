<?php

namespace App\Modules\Crm\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line on the timeline.
 *
 * @property int $id
 * @property int|null $lead_id
 * @property int|null $person_id
 * @property int|null $company_id
 * @property string $kind
 * @property string $body
 * @property array{path: string, name: string, size: int, mime: string}|null $file
 * @property Carbon|null $due_on
 * @property Carbon|null $done_at
 * @property int|null $user_id
 * @property string $by_name
 * @property Carbon $happened_at
 * @property-read Lead|null $lead
 */
class Activity extends Model
{
    /** What a person can add by hand. The first four count as a reply to the lead. */
    public const array KINDS = ['call' => 'Phone call', 'email' => 'Email', 'whatsapp' => 'WhatsApp', 'met' => 'Met in person', 'note' => 'Note'];

    public const array REPLIES = ['call', 'email', 'whatsapp', 'met'];

    protected $guarded = [];

    protected $attributes = ['lead_id' => null, 'person_id' => null, 'company_id' => null, 'file' => null, 'due_on' => null, 'done_at' => null, 'user_id' => null];

    protected function casts(): array
    {
        return ['file' => 'array', 'due_on' => 'date', 'done_at' => 'datetime', 'happened_at' => 'datetime'];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @param array<string, mixed> $more */
    public static function log(?Lead $lead, string $kind, string $body, array $more = []): self
    {
        $user = auth()->user();

        return self::create(['lead_id' => $lead?->id, 'person_id' => $lead?->person_id, 'company_id' => $lead?->company_id, 'kind' => $kind, 'body' => $body, 'user_id' => $user?->getKey(), 'by_name' => $user instanceof User ? $user->name : 'Website', 'happened_at' => now(), ...$more]);
    }
}
