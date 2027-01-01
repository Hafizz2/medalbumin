<?php

namespace Tests\Feature;

use App\Livewire\Web;
use App\Models\Department;
use App\Models\Paper;
use App\Models\Question;
use App\Models\User;
use App\Services\Importers\ExamFileImporter;
use App\Services\Importers\LooseExamLayout;
use Database\Seeders\AudienceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

/** Department question files, the loose file layout, and limits on how fast questions can be pulled. */
class QuestionImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent();
        $this->seed(AudienceSeeder::class);
    }

    private function file(string $text, string $ext = 'txt'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'q').'.'.$ext;
        file_put_contents($path, $text);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return $path;
    }

    private const Q1 = "Q1\nA 30-year-old man has fever and a new murmur. What is the most likely diagnosis?\nA. Endocarditis\nB. Pericarditis\nC. Myocarditis\nD. Rheumatic fever\nCorrect Answer: A — Endocarditis\nExplanation\nFever plus a new murmur is endocarditis until proven otherwise.\nWhy the Other Options are Incorrect\nB. Pericarditis — gives a rub, not a murmur.\nC. Myocarditis — gives heart failure.\nD. Rheumatic fever — follows strep throat.\nEducational Objective\n•  Take three blood cultures\n";

    public function test_loose_layout_reads_q_blocks_and_skips_what_it_cannot_show(): void
    {
        $lines = explode("\n", self::Q1."Internal Medicine\n2 questions · Q1, 2\nQ2\nRefer to the figure below. Which curve shows the drug?\nA. 1\nB. 2\nC. 3\nD. 4\nCorrect Answer: B\nQ3\nCompare Column A: 2+2. Column B: 4.\nA. A\nB. B\nC. C\nD. D\nCorrect Answer: C\n");
        [$questions, $warnings] = (new LooseExamLayout)->parse($lines);

        $this->assertCount(2, $questions);
        $this->assertSame('A', $questions[0]['correct']);
        $this->assertSame(['A' => 'Endocarditis', 'B' => 'Pericarditis', 'C' => 'Myocarditis', 'D' => 'Rheumatic fever'], $questions[0]['options']);
        $this->assertStringContainsString("Why the other options are wrong\nB. Pericarditis: gives a rub", $questions[0]['explanation']);
        $this->assertStringContainsString('• Take three blood cultures', $questions[0]['explanation']);
        $this->assertStringNotContainsString('Internal Medicine', $questions[0]['explanation']);
        // Bare letters as choices in a column comparison become the standard choices.
        $this->assertSame(LooseExamLayout::COLUMN_CHOICES, $questions[1]['options']);
        $this->assertTrue(collect($warnings)->contains(fn ($w) => str_contains($w, 'Question 2 needs a figure')));
    }

    public function test_department_file_gives_residents_their_own_copy_once(): void
    {
        $importer = app(ExamFileImporter::class);
        $path = $this->file(self::Q1);
        $paper = Paper::query()->create(['category' => 'exit', 'name' => 'Exit Exam', 'year' => 2030, 'audience' => 'medical', 'status' => 'published']);

        $this->assertSame(1, $importer->import($path, $paper, null, [])['created']);
        $options = ['audience' => 'resident', 'department' => 'resident-internal-medicine', 'subcategory' => 'Rheumatology'];
        $this->assertSame(1, $importer->import($path, null, null, $options)['created']);
        // Again, and with the choices shuffled: nothing new.
        $this->assertSame(0, $importer->import($path, null, null, $options)['created']);
        $shuffled = $this->file(str_replace(["A. Endocarditis\nB. Pericarditis", 'Correct Answer: A — Endocarditis'], ["A. Pericarditis\nB. Endocarditis", 'Correct Answer: B — Endocarditis'], self::Q1));
        $this->assertSame(0, $importer->import($shuffled, null, null, $options)['created']);

        $copy = Question::query()->whereNull('paper_id')->sole();
        $this->assertSame('resident-internal-medicine', $copy->department->slug);
        $this->assertSame('Rheumatology', $copy->subcategory->name);
    }

    public function test_a_file_of_repeats_leaves_no_empty_subcategory(): void
    {
        $importer = app(ExamFileImporter::class);
        $path = $this->file(self::Q1);
        $importer->import($path, null, null, ['audience' => 'resident', 'department' => 'resident-ngat', 'subcategory' => 'Analytical reasoning']);
        $importer->import($path, null, null, ['audience' => 'resident', 'department' => 'resident-ngat', 'subcategory' => 'Mock exam 1']);

        $this->assertFalse(Department::query()->where('slug', 'resident-ngat')->sole()->subcategories()->where('slug', 'mock-exam-1')->exists());
    }

    public function test_department_page_offers_study_and_exam_mode_that_start_straight_away(): void
    {
        $user = User::query()->forceCreate(['name' => 'Hana', 'email' => 'hana@example.com', 'email_verified_at' => now(), 'password' => Hash::make('secret123'), 'audience' => 'medical']);
        app(\App\Services\SubscriptionService::class)->grant($user, null, 'admin', days: 30);
        Livewire::test(Web\Login::class)->set('email', 'hana@example.com')->set('password', 'secret123')->call('signIn');
        $dept = Department::query()->where('audience', 'medical')->whereHas('questions')->first();

        $page = Livewire::test(Web\Department::class, ['department' => $dept])->assertSee('Study mode')->assertSee('Exam mode')->call('startMode', 'timed');
        $session = \App\Models\QuizSession::query()->latest('id')->first();
        $this->assertSame('timed', $session->mode);
        $page->assertRedirect(route('webapp.quiz', $session->id));
    }

    public function test_pulling_questions_too_fast_is_stopped_and_staff_are_alerted_once(): void
    {
        Log::spy();
        $user = User::query()->forceCreate(['name' => 'Hana', 'email' => 'hana@example.com', 'email_verified_at' => now(), 'password' => Hash::make('secret123'), 'audience' => 'medical']);
        Livewire::test(Web\Login::class)->set('email', 'hana@example.com')->set('password', 'secret123')->call('signIn');
        $dept = Department::query()->where('audience', 'medical')->whereHas('questions')->first();
        RateLimiter::increment('web:quiz-day:'.$user->id, 86400, 3000);

        Livewire::test(Web\Department::class, ['department' => $dept])->call('startMode', 'practice')->assertSee('Take a break')->call('startMode', 'practice');
        Log::shouldHaveReceived('error')->once()->withArgs(fn ($message) => str_contains($message, 'question scraping'));
    }
}
