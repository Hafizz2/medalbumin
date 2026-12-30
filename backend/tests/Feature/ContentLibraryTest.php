<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\FlashcardDeck;
use App\Models\Note;
use App\Models\Question;
use App\Models\User;
use Database\Seeders\AudienceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_library_fills_every_visible_department_and_runs_again_without_duplicates(): void
    {
        $this->seedContent();
        $this->seed(AudienceSeeder::class);

        $this->artisan('medalbumin:import-content')->assertSuccessful();
        $questions = Question::query()->count();
        $notes = Note::query()->count();
        $decks = FlashcardDeck::query()->count();

        // Second run adds nothing.
        $this->artisan('medalbumin:import-content')->assertSuccessful();
        $this->assertSame($questions, Question::query()->count());
        $this->assertSame($notes, Note::query()->count());
        $this->assertSame($decks, FlashcardDeck::query()->count());

        // The right answer is spread over the letters, not always "A".
        $letters = Question::query()->whereNotNull('import_hash')->pluck('correct_option')->countBy();
        $this->assertGreaterThanOrEqual(4, $letters->count());
        $this->assertLessThan(0.4, $letters->max() / $letters->sum());

        // No visible department or subcategory is left empty (store rule 12).
        foreach (Department::query()->with('subcategories')->get() as $dept) {
            $label = "{$dept->audience} / {$dept->name} {$dept->grade}";
            $this->assertGreaterThan(0, Question::query()->where('department_id', $dept->id)->where('status', 'published')->count(), "No questions: {$label}");
            $this->assertGreaterThan(0, Note::query()->where('department_id', $dept->id)->where('status', 'published')->count(), "No notes: {$label}");
            foreach ($dept->subcategories as $sub) {
                $this->assertGreaterThan(0, $sub->questions()->where('status', 'published')->count(), "No questions: {$label} / {$sub->name}");
            }
        }

        // Each category has a full free set, and nothing says "sample" or "starter".
        foreach (['resident', 'highschool'] as $audience) {
            $this->assertGreaterThanOrEqual(20, Question::query()->where('is_free', true)
                ->whereHas('department', fn ($q) => $q->where('audience', $audience))->count());
        }
        foreach (glob(database_path('content/library/*.json')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/\b(starter|dummy|placeholder|lorem)\b|\bsample (question|note|content)/i', file_get_contents($file), basename($file));
        }
    }

    public function test_decks_follow_the_study_category(): void
    {
        $this->seedContent();
        $this->seed(AudienceSeeder::class);
        $this->artisan('medalbumin:import-content')->assertSuccessful();

        // Through the API (one user per test: the test client keeps the first token's user).
        $this->student(['audience' => 'highschool']);
        $api = collect($this->getJson('/api/v1/flashcards/decks')->assertOk()->json('data'))->pluck('title');
        $this->assertContains('Elements and their symbols', $api);
        $this->assertNotContains('Classic ECG findings', $api);
        $this->assertNotContains('Antidotes & toxicology', $api);

        $titles = fn (?string $audience) => FlashcardDeck::query()
            ->availableTo($user = User::query()->forceCreate(['name' => 'X', 'audience' => $audience]))->forAudience($user)
            ->get()->map(fn (FlashcardDeck $d) => $d->getTranslation('title', 'en'))->all();

        $this->assertContains('Classic ECG findings', $titles('resident'));
        $this->assertNotContains('Elements and their symbols', $titles('resident'));
        $this->assertContains('Antidotes & toxicology', $titles('medical'));
        $this->assertNotContains('Elements and their symbols', $titles('medical'));
        // No category chosen yet: every deck.
        $this->assertCount(FlashcardDeck::query()->count(), $titles(null));
    }
}
