<?php

namespace App\Modules\Website\Models;

use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property string $kind
 * @property string $title
 * @property string $summary
 * @property string $body
 * @property string|null $author_name
 * @property string|null $author_role
 * @property list<array{title: string, url: string}> $sources
 * @property int|null $sector_id
 * @property int|null $service_id
 * @property bool $client_approved
 * @property string|null $reviewer_name
 * @property int|null $created_by
 * @property Carbon|null $published_at
 * @property Carbon $updated_at
 */
class Article extends Model
{
    public const array KINDS = ['article' => 'Article', 'research' => 'Research', 'paper' => 'Paper', 'guide' => 'Guide', 'case_study' => 'Case study', 'project' => 'Project'];

    protected $guarded = [];

    protected $attributes = ['sources' => '[]', 'client_approved' => false, 'author_name' => null, 'author_role' => null, 'published_at' => null, 'reviewer_name' => null, 'sector_id' => null, 'service_id' => null];

    protected function casts(): array
    {
        return ['sources' => 'array', 'client_approved' => 'boolean', 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<Sector, $this> */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @param Builder<self> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /**
     * What is still missing before this can be published.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        $about = in_array($this->kind, ['case_study', 'project'], true);

        return array_values(array_filter([
            $this->author_name ? null : 'Name the author.',
            mb_strlen($this->body) >= 300 ? null : 'Write at least a few paragraphs.',
            in_array($this->kind, ['research', 'paper'], true) && $this->sources === [] ? 'Add at least one source. Research and papers need them.' : null,
            $about && ! $this->client_approved ? 'Get the client’s written approval, then tick the box.' : null,
        ]));
    }
}
