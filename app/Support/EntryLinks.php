<?php

namespace App\Support;

use App\Models\Post;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Links from one entry to another.
 *
 * The editor stores such a link as `<a data-post-id="12" href="/blog/…">`.
 * The id is what counts: the href is only a snapshot of the slug at the time
 * of writing, and is rewritten here every time the text goes out, so a link
 * keeps working after the target entry has been given a new address.
 *
 * A guest never gets a link to an entry they cannot open: while the target is
 * not out yet, or after it is gone, only the words stay. Logged in, a link to
 * a draft stays, since a draft can be read under its address. In the editor
 * nothing is unwrapped, so saving never silently drops a link.
 */
final class EntryLinks
{
    private const ANCHOR = '~<a\b([^>]*)>(.*?)</a>~is';

    private const POST_ID = '~\bdata-post-id\s*=\s*["\']?(\d+)~i';

    /**
     * The ids of every entry the given texts link to.
     *
     * @param  iterable<string>  $htmls
     * @return list<int>
     */
    public static function postIds(iterable $htmls): array
    {
        $ids = [];

        foreach ($htmls as $html) {
            preg_match_all(self::ANCHOR, $html, $anchors);
            foreach ($anchors[1] as $attributes) {
                if (preg_match(self::POST_ID, $attributes, $match)) {
                    $ids[(int) $match[1]] = true;
                }
            }
        }

        return array_keys($ids);
    }

    /**
     * @param  Collection<int, Post>  $targets  keyed by id
     */
    public static function resolve(string $html, Collection $targets, bool $editing = false): string
    {
        if (! str_contains($html, 'data-post-id')) {
            return $html;
        }

        $withUnpublished = $editing || Auth::check();

        return preg_replace_callback(self::ANCHOR, function (array $anchor) use ($targets, $editing, $withUnpublished) {
            [$whole, $attributes, $inner] = $anchor;

            if (! preg_match(self::POST_ID, $attributes, $match)) {
                return $whole;
            }

            $post = $targets->get((int) $match[1]);

            if ($post === null) {
                return $editing ? $whole : $inner;
            }

            if (! $withUnpublished && ! $post->isPublished()) {
                return $inner;
            }

            $href = e(route('posts.show', $post->slug, false));
            $attributes = preg_match('~\bhref\s*=~i', $attributes)
                ? preg_replace_callback('~\bhref\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', fn () => 'href="'.$href.'"', $attributes, 1)
                : $attributes.' href="'.$href.'"';

            return '<a'.$attributes.'>'.$inner.'</a>';
        }, $html) ?? $html;
    }
}
