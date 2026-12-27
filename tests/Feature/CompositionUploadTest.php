<?php

namespace Tests\Feature;

use App\Models\Composition;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompositionUploadTest extends TestCase
{
    use RefreshDatabase;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->actingAs(User::factory()->create());
        $this->post = Post::create(['title' => 'Lima', 'slug' => 'lima', 'status' => Post::STATUS_DRAFT]);
    }

    /**
     * Real file headers: the type is read from the content, and that is exactly
     * where ordinary recordings used to be turned away.
     *
     * @return array<string, array{string, string}>
     */
    public static function recordings(): array
    {
        $frames = str_repeat("\xFF\xFB\x90\x00".str_repeat("\0", 413), 20);

        return [
            'wav' => ['stueck.wav', 'RIFF'.pack('V', 136).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 44100, 88200, 2, 16).'data'.pack('V', 100).str_repeat("\0", 100)],
            'm4a' => ['stueck.m4a', pack('N', 24).'ftypM4A '.pack('N', 0).'M4A mp42'.str_repeat("\0", 64)],
            'm4a that looks like a video' => ['stueck.m4a', pack('N', 24).'ftypmp42'.pack('N', 0).'mp42isom'.str_repeat("\0", 64)],
            'mp3' => ['stueck.MP3', $frames],
            'mp3 with padding in front' => ['stueck.mp3', str_repeat("\0", 3000).$frames],
        ];
    }

    #[DataProvider('recordings')]
    public function test_ordinary_recordings_are_accepted(string $name, string $content): void
    {
        $this->save(['audio' => $this->upload($name, $content)])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $path = Composition::sole()->audio_path;
        $this->assertSame(strtolower(pathinfo($name, PATHINFO_EXTENSION)), pathinfo($path, PATHINFO_EXTENSION));
        Storage::disk('public')->assertExists($path);
    }

    public function test_anything_else_is_turned_away_with_a_readable_message(): void
    {
        $message = 'Bitte eine Audiodatei hochladen (MP3, M4A, OGG oder WAV).';

        $this->save(['audio' => $this->upload('boese.php', str_repeat("\0", 50))])
            ->assertSessionHasErrors(['audio' => $message]);
        $this->save(['audio' => $this->upload('boese.mp3', '<?php echo 1;')])
            ->assertSessionHasErrors(['audio' => $message]);
        $this->save(['title' => ''])->assertSessionHasErrors(['title' => '„Titel“ fehlt noch.']);

        $this->assertSame(0, Composition::count());
    }

    public function test_a_new_recording_replaces_the_old_file(): void
    {
        [$name, $content] = self::recordings()['wav'];

        $this->save(['audio' => $this->upload($name, $content)]);
        $old = Composition::sole()->audio_path;
        $this->save(['audio' => $this->upload($name, $content)]);

        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists(Composition::sole()->audio_path);
    }

    public function test_php_accepts_files_as_large_as_the_form_promises(): void
    {
        $ini = parse_ini_file(public_path('.user.ini'));

        $this->assertGreaterThan(40, (int) $ini['upload_max_filesize']);
    }

    public function test_every_validation_rule_has_a_german_message(): void
    {
        $english = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        unset($english['custom'], $english['attributes']);

        $this->assertSame([], array_diff(array_keys($english), array_keys(require lang_path('de/validation.php'))));
    }

    /** Not UploadedFile::fake(): that one guesses the type from the name instead of reading the file. */
    private function upload(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return new UploadedFile($path, $name, test: true);
    }

    private function save(array $data): TestResponse
    {
        return $this->post("/admin/eintraege/{$this->post->id}/komposition", ['title' => 'Stück', ...$data]);
    }
}
