<?php

namespace Tests\Feature;

use App\Livewire\Admin\Announcements;
use App\Models\Announcement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent();
    }

    public function test_api_lists_only_live_cards_for_the_category(): void
    {
        Announcement::query()->create(['title' => ['en' => 'For everyone'], 'sort' => 2]);
        Announcement::query()->create(['title' => ['en' => 'Residents only'], 'audience' => 'resident', 'sort' => 1]);
        Announcement::query()->create(['title' => ['en' => 'Hidden'], 'is_active' => false]);
        Announcement::query()->create(['title' => ['en' => 'Expired'], 'ends_at' => now()->subHour()]);
        Announcement::query()->create(['title' => ['en' => 'Later'], 'starts_at' => now()->addDay()]);

        $this->getJson('/api/v1/announcements?audience=resident')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Residents only')
            ->assertJsonPath('data.1.title', 'For everyone');
        $this->getJson('/api/v1/announcements?audience=medical')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/announcements?audience=nope')->assertStatus(422);
    }

    public function test_admin_adds_a_card_but_not_one_about_prices(): void
    {
        $this->actingAs($this->superAdmin());

        Livewire::test(Announcements::class)
            ->set('title.en', 'Get premium for 300 birr')
            ->call('save')
            ->assertHasErrors('title.en');
        $this->assertSame(0, Announcement::query()->count());

        Livewire::test(Announcements::class)
            ->set('title.en', '2025 exit exam paper is live')
            ->set('link', 'PastPapers')
            ->set('audience', 'medical')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('PastPapers', Announcement::query()->sole()->link);

        // Payment screens can't be linked from a card.
        Livewire::test(Announcements::class)
            ->set('title.en', 'New notes')
            ->set('link', 'Plans')
            ->call('save')
            ->assertHasErrors('link');
    }
}
