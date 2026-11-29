<?php

namespace App\Http\Middleware;

use App\Support\DraftPreview;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                ] : null,
                'listsDrafts' => DraftPreview::inLists(),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            // Rendered into the document head server-side, so crawlers and
            // messenger link previews get real HTML even though the body is
            // client-rendered (no SSR - that would need a Node daemon).
            'seo' => fn () => $request->attributes->get('seo', []),
        ];
    }
}
