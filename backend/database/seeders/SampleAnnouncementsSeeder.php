<?php

namespace Database\Seeders;

use App\Models\Announcement;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Starter Home announcements with illustrations (database/content/announcements/*.png).
 * The migration 2027_01_01_000100 adds them once, on a fresh table, so Home never starts empty.
 * Text stays general and true for every install (no counts that may not exist, no prices: store rule 1).
 * Edit, replace or delete them in Admin → Home announcements. Re-running skips cards that already exist:
 *   php artisan db:seed --class=SampleAnnouncementsSeeder
 */
class SampleAnnouncementsSeeder extends Seeder
{
    public const SAMPLES = [
        [
            'image' => 'past-papers.png',
            'title' => ['en' => 'Past exam papers, explained', 'am' => 'ያለፉ ፈተናዎች ከማብራሪያ ጋር'],
            'body' => ['en' => 'Real national papers with an explanation for every answer. Try one as a timed mock exam.', 'am' => 'ለእያንዳንዱ መልስ ማብራሪያ ያላቸው ብሔራዊ ፈተናዎች። በጊዜ የተገደበ ሞክ ፈተና ይሞክሩ።'],
            'action_label' => ['en' => 'Open past papers', 'am' => 'ያለፉ ፈተናዎችን ክፈት'],
            'link' => 'PastPapers', 'audience' => 'medical', 'tone' => 'navy', 'sort' => 1,
        ],
        [
            'image' => 'biology.png',
            'title' => ['en' => 'Notes for every subject', 'am' => 'ለሁሉም ትምህርቶች ማስታወሻ'],
            'body' => ['en' => 'Short, exam-focused notes by grade. Read, then practise the questions.', 'am' => 'በክፍል የተደራጁ አጭር ማስታወሻዎች። ያንብቡ፣ ከዚያ ጥያቄዎቹን ይለማመዱ።'],
            'action_label' => ['en' => 'Read notes', 'am' => 'ማስታወሻ አንብብ'],
            'link' => 'Notes', 'audience' => 'highschool', 'tone' => 'teal', 'sort' => 2,
        ],
        [
            'image' => 'study-plan.png',
            'title' => ['en' => 'Exam coming up?', 'am' => 'ፈተና ቀርቧል?'],
            'body' => ['en' => 'Make a day-by-day study plan and get a reminder each day. Small steps add up.', 'am' => 'የዕለት ጥናት ዕቅድ ያውጡ፣ በየቀኑ ማስታወሻ ይደርስዎታል።'],
            'action_label' => ['en' => 'Make my plan', 'am' => 'ዕቅዴን አውጣ'],
            'link' => 'StudyPlan', 'audience' => null, 'tone' => 'sand', 'sort' => 3,
        ],
    ];

    public function run(): void
    {
        foreach (self::SAMPLES as $s) {
            if (Announcement::query()->where('title->en', $s['title']['en'])->exists()) {
                continue;
            }
            $source = database_path('content/announcements/'.$s['image']);
            $path = null;
            if (is_file($source)) {
                $path = 'announcements/samples/'.$s['image'];
                Storage::disk('public')->put($path, (string) file_get_contents($source));
            }
            unset($s['image']);
            Announcement::query()->create($s + ['image_path' => $path, 'is_active' => true]);
        }
    }
}
