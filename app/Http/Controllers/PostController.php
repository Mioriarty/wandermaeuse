<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Stop;
use App\Support\DraftPreview;
use App\Support\Seo;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class PostController extends Controller
{
    public function index(): Response
    {
        $posts = Post::listed(DraftPreview::inLists())
            ->with(['stop', 'coverMedia'])
            ->reverseChronological()
            ->get();

        // A heading per stretch of the trip, not per country: coming back to a
        // country opens a new group under the same name, so the order of the
        // entries is never broken for the sake of a heading.
        $country = fn (Post $post): string => $post->stop?->country ?? 'Unterwegs';

        $groups = $posts
            ->chunkWhile(fn (Post $post, int $key, $chunk) => $country($post) === $country($chunk->last()))
            ->map(fn ($group) => [
                'country' => $country($group->first()),
                'posts' => $group->map->toCardProps()->values()->all(),
            ])
            ->values()
            ->all();

        Seo::set('Einträge', 'Alle Einträge aus unserem Reisetagebuch, nach Ländern sortiert.');

        return Inertia::render('Blog/Index', [
            'groups' => $groups,
            'total' => $posts->count(),
        ]);
    }

    public function show(string $slug): Response
    {
        $query = Post::query()
            ->where('slug', $slug)
            ->with(['stop', 'coverMedia', 'composition', 'blocks']);

        // Angemeldet heisst Vorschau: ein Entwurf laesst sich unter seiner
        // spaeteren Adresse ansehen, bevor er jemand anderem gehoert. Fuer
        // alle uebrigen bleibt er, als gaebe es ihn nicht.
        if (! Auth::check()) {
            $query->published();
        }

        $post = $query->firstOrFail();
        $isPreview = ! $post->isPublished();

        // Ein Entwurf hat oft noch gar kein Datum; ohne das ergibt "davor" und
        // "danach" nichts, und der Vergleich mit null faende ohnehin nichts.
        $previous = $post->published_at === null ? null : Post::published()
            ->where('published_at', '<', $post->published_at)
            ->latest('published_at')
            ->first();

        $next = $post->published_at === null ? null : Post::published()
            ->where('published_at', '>', $post->published_at)
            ->oldest('published_at')
            ->first();

        Seo::set(
            title: $post->title,
            description: $post->excerpt,
            image: $post->coverMedia?->url(),
            type: 'article',
            publishedAt: $post->published_at?->toIso8601String(),
            noindex: $isPreview,
        );

        return Inertia::render('Blog/Show', [
            'post' => [
                'id' => $post->id,
                'title' => $post->title,
                'slug' => $post->slug,
                'excerpt' => $post->excerpt,
                'publishedAt' => $post->published_at?->toIso8601String(),
                'readingMinutes' => $post->reading_minutes,
                'period' => $post->periodProps(),
                'stop' => $post->stop?->toMapProps(),
                'previewLabel' => $post->previewLabel(),
            ],
            'isPreview' => $isPreview,
            'blocks' => $post->blocksWithMedia(),
            'composition' => $post->composition?->toPlayerProps(),
            // Threads, not a flat list: each first comment carries its replies.
            'comments' => $post->comments()
                ->whereNull('parent_id')
                ->with(['images', 'replies.images', 'replies.replyTo'])
                ->get()
                ->map->toPublicProps()
                ->all(),
            // The whole path, so the reader always sees where this entry sits.
            'stops' => Stop::started()->orderBy('position')->get()->map->toMapProps()->all(),
            'neighbours' => [
                'previous' => $previous?->toCardProps(),
                'next' => $next?->toCardProps(),
            ],
        ]);
    }
}
