<?php

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Crm\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $reference
 * @property string $token
 * @property int $lead_id
 * @property int|null $template_id
 * @property int|null $drafter_id
 * @property string $title
 * @property string $status
 * @property int $revision
 * @property array{summary: string, scope: list<string>, exclusions: list<string>, assumptions: list<string>, timeline: list<array{title: string, text: string}>, lines: list<array{text: string, qty: int, each: int}>, stages: list<array{label: string, percent: float|int, when: string, on: string|null, months: int}>} $content
 * @property string $terms
 * @property float $discount
 * @property float $vat_rate
 * @property int $subtotal_cents
 * @property int $discount_cents
 * @property int $vat_cents
 * @property int $total_cents
 * @property int $valid_days
 * @property Carbon|null $valid_until
 * @property int $created_by
 * @property string|null $review_note
 * @property int|null $approved_by
 * @property string|null $approved_hash
 * @property Carbon|null $sent_at
 * @property Carbon|null $opened_at
 * @property int $opens
 * @property Carbon|null $accepted_at
 * @property array{name: string, role: string, ip: string, agent: string, at: string}|null $signature
 * @property string|null $signed_hash
 * @property string|null $signed_path
 * @property string|null $declined_reason
 * @property Carbon $updated_at
 * @property-read Lead $lead
 * @property-read ProposalTemplate|null $template
 * @property-read User $author
 * @property-read User|null $approver
 */
class Proposal extends Model
{
    public const array STATUSES = ['draft' => 'Draft', 'review' => 'Waiting for approval', 'sent' => 'Sent', 'accepted' => 'Accepted', 'declined' => 'Declined', 'expired' => 'Expired'];

    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'revision' => 1, 'template_id' => null, 'drafter_id' => null, 'discount' => 0, 'vat_rate' => 0, 'subtotal_cents' => 0, 'discount_cents' => 0, 'vat_cents' => 0, 'total_cents' => 0, 'valid_until' => null, 'review_note' => null, 'approved_by' => null, 'approved_hash' => null, 'sent_at' => null, 'opened_at' => null, 'opens' => 0, 'accepted_at' => null, 'signature' => null, 'signed_hash' => null, 'signed_path' => null, 'declined_reason' => null];

    protected function casts(): array
    {
        return ['content' => 'array', 'discount' => 'float', 'vat_rate' => 'float', 'valid_until' => 'date', 'sent_at' => 'datetime', 'opened_at' => 'datetime', 'accepted_at' => 'datetime', 'signature' => 'array'];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<ProposalTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ProposalTemplate::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasMany<ProposalComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(ProposalComment::class)->orderBy('id');
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('id');
    }

    /** A fingerprint of everything the client agrees to. Any change gives a new one. */
    public function fingerprint(): string
    {
        $sorted = function (mixed $v) use (&$sorted): mixed {
            if (! is_array($v)) {
                return is_numeric($v) && ! is_string($v) ? (float) $v : $v;
            }
            if (! array_is_list($v)) {
                ksort($v);
            }

            return array_map($sorted, $v);
        };

        return hash('sha256', json_encode($sorted([$this->title, $this->content, $this->terms, $this->discount, $this->vat_rate, $this->total_cents, $this->valid_days]), JSON_THROW_ON_ERROR));
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->format('Y-m-d') < now('Africa/Johannesburg')->format('Y-m-d');
    }
}
