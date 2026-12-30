<?php

namespace Tests\Feature;

use App\Livewire\Admin\Push;
use App\Models\PushCampaign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin pushes appear inside the store apps, so payment wording is refused (App Store 3.1.1, Play Payments). */
class AdminPushWordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_push_with_price_or_payment_words_is_refused(): void
    {
        $this->seedContent(false);
        $this->student();
        $this->actingAs($this->superAdmin());

        foreach (['50% off full access this week', 'Pay now with Telebirr', 'Only 899 ETB'] as $body) {
            Livewire::test(Push::class)->set('title', ['en' => 'News'])->set('body', ['en' => $body])->call('send')->assertHasErrors('body.en');
        }
        $this->assertSame(0, PushCampaign::query()->count());
        $this->assertArrayNotHasKey('Plans', Push::LINKS);

        Livewire::test(Push::class)->set('title', ['en' => 'New 2025 paper'])->set('body', ['en' => 'The 2025 exit exam questions are ready to practise.'])->call('send')->assertHasNoErrors();
        $this->assertSame(1, PushCampaign::query()->count());
    }
}
