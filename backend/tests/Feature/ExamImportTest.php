<?php

namespace Tests\Feature;

use App\Livewire\Admin\Questions;
use App\Models\Paper;
use App\Models\Question;
use App\Services\Importers\ExamFileParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class ExamImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The exam files are paid content and kept out of git; these tests run where they exist.
        foreach (['2019-part-1.txt', '2023-part-1.docx'] as $file) {
            if (! is_file(database_path('content/exams/'.$file))) {
                $this->markTestSkipped('Exam files are not in this checkout (they are kept out of git).');
            }
        }
        $this->seedContent();
    }

    /** A manifest with just the two reference papers, so the test doesn't import the whole library. */
    private function smallManifest(): string
    {
        $path = database_path('content/exams/test-manifest.json');
        file_put_contents($path, json_encode(['papers' => [
            ['file' => '2019-part-1.txt', 'category' => 'exit', 'name' => 'Exit Exam', 'year' => 2019, 'description' => 'Part 1', 'audience' => 'medical', 'free' => 10],
            ['file' => '2023-part-1.docx', 'category' => 'exit', 'name' => 'Exit Exam', 'year' => 2023, 'description' => 'Part 1', 'audience' => 'medical', 'free' => 10],
        ]]));
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return $path;
    }

    public function test_both_export_layouts_parse_cleanly(): void
    {
        $parser = new ExamFileParser;

        $txt = $parser->parse(database_path('content/exams/2019-part-1.txt'));
        $this->assertCount(93, $txt['questions']);             // 99 minus Q16 (no choices) and 6 repeats
        $q2 = collect($txt['questions'])->firstWhere('number', 2);
        $this->assertSame('B', $q2['correct']);
        $this->assertSame(['A' => 'Every 5 minutes', 'B' => 'Every 15 minutes', 'C' => 'Every 30 minutes', 'D' => 'Every 1 hour'], $q2['options']);
        $this->assertStringContainsString("Why the other options are wrong\nA. Every 5 minutes: ", $q2['explanation']);
        $this->assertStringContainsString('• Listen for ≥60 seconds', $q2['explanation']);
        $this->assertStringNotContainsString('your answer', implode(' ', array_column($txt['questions'], 'explanation')));
        $this->assertTrue(collect($txt['warnings'])->contains(fn ($w) => str_contains($w, 'Question 16 has no answer choices')));

        $docx = $parser->parse(database_path('content/exams/2023-part-1.docx'));
        $this->assertCount(92, $docx['questions']);
        $first = $docx['questions'][0];
        $this->assertSame(1, $first['number']);
        $this->assertStringStartsWith('A 43-year-old male', $first['stem']);
        $this->assertSame('C', $first['correct']);
        $this->assertCount(4, $first['options']);
        $this->assertStringNotContainsString('You chose', $first['explanation']);
    }

    public function test_manifest_import_is_safe_to_run_twice(): void
    {
        $manifest = $this->smallManifest();
        $this->artisan('medalbumin:import-exams', ['--manifest' => $manifest])->assertSuccessful();
        $paper = Paper::query()->where(['name' => 'Exit Exam', 'year' => 2019])->sole();
        $this->assertSame(93, $paper->questions()->count());
        $this->assertSame(10, $paper->questions()->where('is_free', true)->count());
        $this->assertSame('published', $paper->questions()->first()->status);
        $total = Question::query()->count();

        $this->artisan('medalbumin:import-exams', ['--manifest' => $manifest])->assertSuccessful();
        $this->assertSame($total, Question::query()->count());
    }

    public function test_admin_uploads_a_word_export_into_a_new_paper(): void
    {
        $this->actingAs($this->superAdmin());
        $file = UploadedFile::fake()->createWithContent('2023 Exam Part 1.docx', file_get_contents(database_path('content/exams/2023-part-1.docx')));

        Livewire::test(Questions::class)
            ->set('importFile', $file)
            ->set('importStatus', 'draft')
            ->set('importYear', 2023)
            ->set('importPart', 'Part 1')
            ->call('import')
            ->assertHasNoErrors()
            ->assertSet('importResult.created', 92);

        $paper = Paper::query()->where(['year' => 2023, 'description' => 'Part 1'])->sole();
        $this->assertSame('draft', $paper->status);
        $this->assertSame(92, $paper->questions()->where('status', 'draft')->count());
    }
}
