<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Composition;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class CompositionController extends Controller
{
    /**
     * What PHP makes of ordinary recordings, which is not always audio/*: a WAV
     * is audio/x-wav, an M4A may pass for video/mp4, and an MP3 with padding in
     * front is just bytes. The extension therefore has to match as well.
     */
    private const AUDIO_TYPES = 'audio/mpeg,audio/mp4,audio/x-m4a,video/mp4,audio/ogg,video/ogg,application/ogg,'
        .'audio/wav,audio/x-wav,audio/vnd.wave,application/octet-stream';

    public function save(Request $request, Post $post): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:1000'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:36000'],
            'audio' => ['nullable', 'file', 'extensions:mp3,m4a,ogg,oga,wav', 'mimetypes:'.self::AUDIO_TYPES, 'max:40960'],
            'score' => ['nullable', 'file', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:20480'],
        ], [
            'audio.extensions' => 'Bitte eine Audiodatei hochladen (MP3, M4A, OGG oder WAV).',
            'audio.max' => 'Die Audiodatei ist größer als 40 MB. Als MP3 oder M4A wird sie viel kleiner.',
            'score.max' => 'Die Noten sind größer als 20 MB.',
            'audio.mimetypes' => 'Bitte eine Audiodatei hochladen (MP3, M4A, OGG oder WAV).',
            'score.mimetypes' => 'Die Noten müssen ein PDF, JPG oder PNG sein.',
        ]);

        $composition = $post->composition ?? new Composition(['post_id' => $post->id]);

        $composition->title = $validated['title'];
        $composition->description = $validated['description'] ?? null;
        $composition->duration_seconds = $validated['duration_seconds'] ?? $composition->duration_seconds ?? 0;

        // The old files go last, so a failed upload never costs the piece it
        // was meant to replace.
        $replaced = [];

        if ($file = $request->file('audio')) {
            $replaced[] = $composition->audio_path;
            $composition->audio_path = $this->keep($file, 'compositions/audio', strtolower($file->getClientOriginalExtension()));
        }

        if ($file = $request->file('score')) {
            $replaced[] = $composition->score_path;
            $composition->score_path = $this->keep($file, 'compositions/scores', $file->extension());
            $composition->score_mime = $file->getMimeType();
        }

        $composition->post_id = $post->id;
        $composition->save();

        array_map($this->forget(...), $replaced);

        return back()->with('success', 'Komposition gespeichert.');
    }

    public function destroy(Post $post): RedirectResponse
    {
        if ($composition = $post->composition) {
            $this->forget($composition->audio_path);
            $this->forget($composition->score_path);
            $composition->delete();
        }

        return back()->with('success', 'Komposition entfernt.');
    }

    /** The extension is given, because the web server derives the type it sends from it. */
    private function keep(UploadedFile $file, string $folder, string $extension): string
    {
        $path = $file->storeAs($folder, Str::random(40).'.'.$extension, 'public');

        return $path ?: throw new RuntimeException("Could not write an upload to {$folder}.");
    }

    private function forget(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}
