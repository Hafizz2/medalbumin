<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_page_shows_the_designed_404(): void
    {
        $this->get('/this-page-does-not-exist')
            ->assertNotFound()
            ->assertSee('Error 404')
            ->assertSee('Page not found')
            ->assertSee('Go to the homepage');
    }

    public function test_web_app_errors_link_back_to_the_web_app(): void
    {
        $this->get('/app/does-not-exist')
            ->assertNotFound()
            ->assertSee('Back to the web app');
    }

    public function test_each_code_has_its_own_page(): void
    {
        foreach ([401 => 'Please log in', 402 => 'This needs full access', 403 => 'You can’t open this page',
            419 => 'This page expired', 429 => 'Too many tries', 500 => 'Something went wrong',
            503 => 'Back in a minute', 418 => 'That didn’t work'] as $code => $title) {
            Route::get("/_err/{$code}", fn () => abort($code));
            $this->get("/_err/{$code}")->assertStatus($code)->assertSee($title, false)->assertSee("Error {$code}");
        }
    }

    public function test_api_errors_stay_json(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json');
    }
}
