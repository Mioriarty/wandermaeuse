<?php

namespace App\Models;

use App\Support\EntryLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Post extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_PUBLISHED = 'published';

    protected $guarded = [];

    protected static function booted(): void
    {
        // The database cascades comments away on its own, but their photos
        // only leave the disk when Eloquent deletes them. See Comment::booted.
        static::deleting(function (Post $post) {
            $post->comments()->whereNull('parent_id')->get()->each->delete();
        });
    }

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'period_starts_on' => 'date',
            'period_ends_on' => 'date',
        ];
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(Stop::class);
    }

    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'cover_media_id');
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(PostBlock::class)->orderBy('position');
    }

    public function composition(): HasOne
    {
        return $this->hasOne(Composition::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class)->oldest();
    }

    /**
     * Published means: marked published and the publication moment has passed.
     * Scheduled posts flip over on their own via the scheduler.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /**
     * What the reader-facing lists show. Logged in, that is every entry, so
     * the site can be read as it will look once the drafts are out; feed,
     * sitemap and newsletter stick to published() regardless.
     */
    public function scopeListed(Builder $query, bool $withUnpublished): Builder
    {
        return $withUnpublished ? $query : $query->published();
    }

    /**
     * Newest first. An entry without a date has not gone out yet, so it is
     * newer than all of them.
     */
    public function scopeNewestFirst(Builder $query): Builder
    {
        return $query->orderByRaw('published_at is null desc')->latest('published_at');
    }

    /**
     * In the order the trip went: by the first day the entry tells of, or by
     * its publication when it has no period. Entries with neither come last.
     */
    public function scopeChronological(Builder $query): Builder
    {
        return $query->orderByRaw('coalesce(period_starts_on, published_at) is null')
            ->orderByRaw('coalesce(period_starts_on, published_at)')
            ->orderBy('id');
    }

    /**
     * The trip backwards: chronological() from its latest day to its first.
     * Entries with no date at all are still being written and come on top;
     * of two starting on the same day, the later published one comes first.
     */
    public function scopeReverseChronological(Builder $query): Builder
    {
        return $query->orderByRaw('coalesce(period_starts_on, published_at) is null desc')
            ->orderByRaw('coalesce(period_starts_on, published_at) desc')
            ->newestFirst()
            ->orderByDesc('id');
    }

    /** "Entwurf" or "Geplant" while readers cannot see the entry yet, else null. */
    public function previewLabel(): ?string
    {
        if ($this->isPublished()) {
            return null;
        }

        return $this->status === self::STATUS_DRAFT ? 'Entwurf' : 'Geplant';
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED
            && $this->published_at !== null
            && $this->published_at->lessThanOrEqualTo(Carbon::now());
    }

    /**
     * The days the entry tells of, as plain Y-m-d dates: they are calendar
     * days, not moments, and must not shift with the reader's time zone.
     *
     * @return array{from: string, until: string}|null
     */
    public function periodProps(): ?array
    {
        if ($this->period_starts_on === null) {
            return null;
        }

        return [
            'from' => $this->period_starts_on->toDateString(),
            'until' => ($this->period_ends_on ?? $this->period_starts_on)->toDateString(),
        ];
    }

    /**
     * Resolve every block's media ids into image props in a single query, so
     * rendering a post with six galleries is still two queries, not sixty.
     *
     * Links to other entries get their target's current address on the way
     * out (EntryLinks); `$editing` keeps every one of them for the editor.
     *
     * @return list<array<string, mixed>>
     */
    public function blocksWithMedia(bool $editing = false): array
    {
        $blocks = $this->relationLoaded('blocks') ? $this->blocks : $this->blocks()->get();

        $ids = $blocks->flatMap->mediaIds()->unique()->all();
        $media = Media::whereIn('id', $ids)->get()->keyBy('id');

        $htmls = $blocks->map(fn (PostBlock $block) => $block->data['html'] ?? null)->filter(fn ($html) => is_string($html));
        $linkIds = EntryLinks::postIds($htmls);
        $targets = $linkIds === [] ? collect() : Post::whereIn('id', $linkIds)->get()->keyBy('id');

        return $blocks->map(function (PostBlock $block) use ($media, $targets, $editing) {
            $images = [];
            foreach ($block->mediaIds() as $id) {
                if ($found = $media->get($id)) {
                    $images[] = $found->toImageProps();
                }
            }

            $data = $block->data ?? [];
            if (isset($data['html']) && is_string($data['html'])) {
                $data['html'] = EntryLinks::resolve($data['html'], $targets, $editing);
            }

            return [
                'id' => $block->id,
                'type' => $block->type->value,
                'data' => $data,
                'images' => $images,
            ];
        })->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function toCardProps(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'publishedAt' => $this->published_at?->toIso8601String(),
            'period' => $this->periodProps(),
            'readingMinutes' => $this->reading_minutes,
            'stop' => $this->stop ? [
                'name' => $this->stop->name,
                'country' => $this->stop->country,
            ] : null,
            'cover' => $this->coverMedia?->toImageProps(),
            'previewLabel' => $this->previewLabel(),
        ];
    }
}
