<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin → Languages switch: off hides the language choice in every app version. */
class LanguagePickerTest extends TestCase
{
    use RefreshDatabase;

    public function test_switch_off_lists_only_the_default_language(): void
    {
        $this->seedContent();
        Language::query()->updateOrCreate(['code' => 'am'], ['name' => 'Amharic', 'native_name' => 'አማርኛ', 'direction' => 'ltr', 'is_active' => true]);
        Language::flush();

        $this->getJson('/api/v1/config')->assertOk()->assertJsonPath('language_picker', true)->assertJsonCount(2, 'languages');

        Setting::put('language_picker', false);
        $this->getJson('/api/v1/config')->assertOk()
            ->assertJsonPath('language_picker', false)
            ->assertJsonCount(1, 'languages')
            ->assertJsonPath('languages.0.code', Language::DEFAULT);
    }
}
