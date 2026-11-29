<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

/**
 * Whether the reader-facing lists (start page, Einträge, Die Route) include
 * entries that are not out yet. Logged in, they do unless switched off in the
 * navigation, so the site can also be read exactly as a guest sees it. The
 * switch lives in the session and starts on again after the next login.
 *
 * It only steers the lists: an entry opened by its address stays viewable
 * for anyone logged in, switch or not.
 */
final class DraftPreview
{
    private const SESSION_KEY = 'lists_drafts';

    public static function inLists(): bool
    {
        return Auth::check() && (bool) session(self::SESSION_KEY, true);
    }

    public static function set(bool $on): void
    {
        session([self::SESSION_KEY => $on]);
    }
}
