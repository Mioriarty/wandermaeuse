<?php

namespace Tests\Feature;

use App\Enums\BlockType;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class EntryLinksTest extends TestCase
{
    use RefreshDatabase;

    private function entry(string $slug, string $status = Post::STATUS_PUBLISHED): Post
    {
        return Post::create([
            'title' => ucfirst($slug),
            'slug' => $slug,
            'status' => $status,
            'published_at' => $status === Post::STATUS_PUBLISHED ? now()->subDay() : null,
        ]);
    }

    private function linkingTo(Post $target, string $type = 'text'): Post
    {
        $post = $this->entry('von-hier');
        $html = '<p>Siehe <a data-post-id="'.$target->id.'" href="/blog/alt">den <strong>Vulkan</strong></a> und '
            .'<a target="_blank" rel="noopener" href="https://example.org">das</a>.</p>';

        $post->blocks()->create([
            'type' => $type,
            'position' => 0,
            'data' => $type === BlockType::ImageText->value ? ['media_ids' => [], 'html' => $html] : ['html' => $html],
        ]);

        return $post;
    }

    private function html(string $url): string
    {
        $html = null;
        $this->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$html) {
            $html = $page->toArray()['props']['blocks'][0]['data']['html'];
        });

        return $html;
    }

    public function test_a_link_to_an_entry_follows_its_new_slug(): void
    {
        $target = $this->entry('vulkan');
        $this->linkingTo($target);

        $target->update(['slug' => 'der-vulkan-masaya']);

        $html = $this->html('/blog/von-hier');

        $this->assertStringContainsString('<a data-post-id="'.$target->id.'" href="/blog/der-vulkan-masaya">den <strong>Vulkan</strong></a>', $html);
        $this->assertStringNotContainsString('/blog/alt', $html);
        // Links elsewhere stay as written.
        $this->assertStringContainsString('<a target="_blank" rel="noopener" href="https://example.org">das</a>', $html);
    }

    public function test_image_text_blocks_are_resolved_too(): void
    {
        $target = $this->entry('vulkan');
        $this->linkingTo($target, BlockType::ImageText->value);

        $this->assertStringContainsString('href="/blog/vulkan"', $this->html('/blog/von-hier'));
    }

    public function test_guests_get_only_the_words_while_the_target_is_not_out(): void
    {
        $target = $this->entry('bald', Post::STATUS_DRAFT);
        $this->linkingTo($target);

        $guest = $this->html('/blog/von-hier');
        $this->assertStringContainsString('Siehe den <strong>Vulkan</strong> und', $guest);
        $this->assertStringNotContainsString('data-post-id', $guest);

        // Logged in, a draft can be read under its address, so the link stays.
        $this->actingAs(User::factory()->create());
        $this->assertStringContainsString('href="/blog/bald"', $this->html('/blog/von-hier'));
    }

    public function test_a_deleted_target_leaves_the_words_but_the_editor_keeps_the_link(): void
    {
        $target = $this->entry('weg');
        $post = $this->linkingTo($target);
        $target->delete();

        $this->assertStringNotContainsString('<a data-post-id', $this->html('/blog/von-hier'));

        $this->actingAs(User::factory()->create());
        $this->assertStringContainsString(
            '<a data-post-id="'.$target->id.'" href="/blog/alt">',
            $this->html("/admin/eintraege/{$post->id}"),
        );
    }

    public function test_the_editor_offers_every_other_entry_to_link_to(): void
    {
        $draft = $this->entry('entwurf', Post::STATUS_DRAFT);
        $other = $this->entry('anderer');
        $post = $this->entry('dieser');

        $this->actingAs(User::factory()->create())
            ->get("/admin/eintraege/{$post->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('linkablePosts', 2)
                ->where('linkablePosts', fn ($posts) => collect($posts)->pluck('id')->sort()->values()->all() === [$draft->id, $other->id])
                ->where('linkablePosts.0.previewLabel', 'Entwurf'));
    }
}
