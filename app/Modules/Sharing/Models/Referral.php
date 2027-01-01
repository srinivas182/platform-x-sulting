<?php

namespace App\Modules\Sharing\Models;

use App\Modules\Checks\Models\CheckResult;
use App\Modules\Crm\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Someone who came through a person's link and did something useful.
 *
 * @property int $id
 * @property string $reference
 * @property int $link_id
 * @property int|null $card_id
 * @property string $channel
 * @property int|null $check_result_id
 * @property int|null $lead_id
 * @property Carbon $first_visit_at
 * @property Carbon|null $expires_at
 * @property 'clear'|'review'|'allowed'|'refused' $review
 * @property list<string> $flags
 * @property string|null $review_note
 * @property string|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property array{works_there: bool, public_sector: bool, at: string}|null $declaration
 * @property Carbon $created_at
 * @property-read Link $link
 * @property-read Card|null $card
 * @property-read Lead|null $lead
 */
class Referral extends Model
{
    public const array STATES = ['check' => 'Finished a check', 'contact' => 'Got in touch', 'meeting' => 'Meeting', 'client' => 'Client', 'closed' => 'Closed', 'expired' => 'Expired'];

    protected $guarded = [];

    protected $attributes = ['card_id' => null, 'check_result_id' => null, 'lead_id' => null, 'expires_at' => null, 'review' => 'clear', 'flags' => '[]', 'review_note' => null, 'reviewed_by' => null, 'reviewed_at' => null, 'declaration' => null];

    protected function casts(): array
    {
        return ['first_visit_at' => 'datetime', 'expires_at' => 'datetime', 'flags' => 'array', 'reviewed_at' => 'datetime', 'declaration' => 'array'];
    }

    /** @return BelongsTo<Link, $this> */
    public function link(): BelongsTo
    {
        return $this->belongsTo(Link::class);
    }

    /** @return BelongsTo<Card, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<CheckResult, $this> */
    public function result(): BelongsTo
    {
        return $this->belongsTo(CheckResult::class, 'check_result_id');
    }

    public function state(): string
    {
        return match (true) {
            $this->lead === null => $this->expires_at?->isPast() === true ? 'expired' : 'check',
            $this->lead->stage === 'won' => 'client',
            $this->lead->stage === 'lost' => 'closed',
            in_array($this->lead->stage, ['meeting', 'proposal'], true) => 'meeting',
            default => 'contact',
        };
    }
}
