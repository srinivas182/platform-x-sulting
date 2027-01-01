<?php

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $slug
 * @property string $problem
 * @property string $name
 * @property string $question
 * @property string $summary
 * @property string $first_step
 * @property string $check_name
 * @property string $delivery
 * @property bool $earns_commission
 * @property array{for: list<string>, gets: list<string>, not: list<string>, steps: list<array{title: string, text: string}>, faqs: list<array{title: string, text: string}>} $content
 * @property string|null $lead_name
 * @property int|null $partner_id
 * @property string|null $duration
 * @property int|null $price_cents
 * @property Carbon|null $price_approved_at
 * @property Carbon|null $scoring_approved_at
 * @property Carbon|null $live_at
 * @property-read Partner|null $partner
 */
class Service extends Model
{
    public const array PROBLEMS = ['profit' => 'Grow profit', 'project' => 'Fix a project', 'costs' => 'Cut costs', 'funding' => 'Get funded', 'people' => 'Strengthen the business'];

    protected $guarded = [];

    protected $attributes = ['lead_name' => null, 'partner_id' => null, 'duration' => null, 'price_cents' => null, 'price_approved_at' => null, 'scoring_approved_at' => null, 'live_at' => null];

    protected function casts(): array
    {
        return ['content' => 'array', 'earns_commission' => 'boolean', 'price_cents' => 'integer', 'price_approved_at' => 'datetime', 'scoring_approved_at' => 'datetime', 'live_at' => 'datetime'];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @param Builder<self> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNotNull('live_at');
    }

    /** @return list<array{label: string, done: bool, help: string}> */
    public function gate(): array
    {
        $signed = $this->partner?->agreement_signed_on !== null && ! $this->partner->agreement_signed_on->isFuture();
        $gate = [
            ['label' => 'A named lead', 'done' => filled($this->lead_name), 'help' => 'The qualified person who answers for this work.'],
            ['label' => 'An approved price and time', 'done' => $this->price_approved_at !== null && filled($this->duration), 'help' => 'Set the price and time, then approve them.'],
            ['label' => 'Approved scoring', 'done' => $this->scoring_approved_at !== null, 'help' => 'A specialist approves the free check’s questions and scoring.'],
            ['label' => 'A complete page', 'done' => $this->content['for'] !== [] && $this->content['gets'] !== [] && $this->content['steps'] !== [] && filled($this->summary), 'help' => 'Who it is for, what they get and how it works.'],
        ];
        if ($this->delivery === 'partner') {
            $gate[] = ['label' => 'A signed partner', 'done' => $signed, 'help' => 'This work needs a qualified partner with a signed agreement.'];
        }

        return $gate;
    }

    public function ready(): bool
    {
        return ! in_array(false, array_column($this->gate(), 'done'), true);
    }

    public function priceText(): ?string
    {
        return $this->price_approved_at && $this->price_cents ? 'From R'.number_format($this->price_cents / 100, 0, '.', ',') : null;
    }
}
