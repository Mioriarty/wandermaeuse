<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\DraftPreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DraftPreviewController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'show' => ['required', 'boolean'],
        ]);

        DraftPreview::set((bool) $validated['show']);

        return back();
    }
}
