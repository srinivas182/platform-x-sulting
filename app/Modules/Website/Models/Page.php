<?php

namespace App\Modules\Website\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $title
 * @property string $description
 * @property list<array<string, mixed>> $blocks
 * @property int $revision
 * @property Carbon|null $review_asked_at
 * @property Carbon $updated_at
 * @property-read User|null $reviewAsker
 */
class Page extends Model
{
    protected $guarded = [];

    protected $attributes = ['revision' => 1, 'description' => '', 'review_asked_at' => null];

    protected function casts(): array
    {
        return ['blocks' => 'array', 'review_asked_at' => 'datetime'];
    }

    /** @return HasMany<PageVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(PageVersion::class)->orderByDesc('live_from')->orderByDesc('id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewAsker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'review_asked_by');
    }

    public function live(): ?PageVersion
    {
        return $this->versions()->where('live_from', '<=', now())->first();
    }

    /** Pages the site links to everywhere. Their address cannot change and they cannot be deleted. */
    public function isCore(): bool
    {
        return in_array($this->slug, ['home', 'how-we-work', 'about', 'partners', 'governance', 'refer', 'privacy', 'terms'], true);
    }

    public function path(): string
    {
        return $this->slug === 'home' ? '/' : '/'.$this->slug;
    }
}
