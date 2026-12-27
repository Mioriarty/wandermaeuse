<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Stop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The listing runs backwards through the trip. Countries only head the
 * stretches of it and never pull entries out of that order.
 */
class BlogIndexTest extends TestCase
{
    use RefreshDatabase;

    private function stop(string $country): Stop
    {
        $position = Stop::count();

        return Stop::create([
            'name' => $country,
            'slug' => str($country)->slug().'-'.$position,
            'country' => $country,
            'lat' => 10,
            'lng' => -84,
            'position' => $position,
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function entry(string $slug, ?Stop $stop, array $attributes): Post
    {
        return Post::create([
            'title' => $slug,
            'slug' => $slug,
            'stop_id' => $stop?->id,
            'status' => Post::STATUS_PUBLISHED,
            ...$attributes,
        ]);
    }

    /** @return list<array{string, list<string>}> country and slugs of each group */
    private function listedGroups(): array
    {
        return collect($this->get('/blog')->assertOk()->inertiaProps('groups'))
            ->map(fn (array $group) => [$group['country'], array_column($group['posts'], 'slug')])
            ->all();
    }

    public function test_returning_to_a_country_opens_a_second_group_for_it(): void
    {
        $this->travelTo('2026-12-27 12:00:00');

        $firstVisit = $this->stop('Costa Rica');
        $nicaragua = $this->stop('Nicaragua');
        $secondVisit = $this->stop('Costa Rica');

        $this->entry('san-jose', $firstVisit, ['period_starts_on' => '2026-11-10', 'published_at' => '2026-11-13']);
        $this->entry('leon', $nicaragua, ['period_starts_on' => '2026-11-11', 'published_at' => '2026-11-28']);
        $this->entry('cabuya', $secondVisit, ['period_starts_on' => '2026-12-09', 'published_at' => '2026-12-23']);
        // Written up only after the border: still belongs to the stay before it.
        $this->entry('popoyo', $nicaragua, ['period_starts_on' => '2026-11-22', 'published_at' => '2026-12-26']);

        $this->assertSame([
            ['Costa Rica', ['cabuya']],
            ['Nicaragua', ['popoyo', 'leon']],
            ['Costa Rica', ['san-jose']],
        ], $this->listedGroups());
    }

    public function test_different_stops_in_one_country_share_a_group(): void
    {
        $this->travelTo('2026-12-27 12:00:00');

        $this->entry('eins', $this->stop('México'), ['published_at' => '2026-10-10']);
        $this->entry('zwei', $this->stop('México'), ['published_at' => '2026-10-20']);

        $this->assertSame([['México', ['zwei', 'eins']]], $this->listedGroups());
    }

    public function test_the_same_first_day_falls_back_to_the_publication(): void
    {
        $this->travelTo('2026-12-27 12:00:00');

        $this->entry('ankunft', $this->stop('México'), ['period_starts_on' => '2026-10-06', 'published_at' => '2026-10-11']);
        $this->entry('abschied', null, ['period_starts_on' => '2026-10-06', 'published_at' => '2026-10-07']);

        $this->assertSame([['México', ['ankunft']], ['Unterwegs', ['abschied']]], $this->listedGroups());
    }

    public function test_drafts_without_a_date_come_first(): void
    {
        $this->travelTo('2026-12-27 12:00:00');

        $mexico = $this->stop('México');
        $this->entry('undatiert', $mexico, ['status' => Post::STATUS_DRAFT]);
        $this->entry('erschienen', $mexico, ['published_at' => '2026-10-11']);

        $this->actingAs(User::factory()->create());

        $this->assertSame([['México', ['undatiert', 'erschienen']]], $this->listedGroups());
    }

    public function test_an_empty_blog_has_no_groups(): void
    {
        $this->assertSame([], $this->listedGroups());
    }
}
