<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Support\Audience;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Departments for residents and Grade 9–12 subjects for high school students.
 * Safe to run again (php artisan db:seed --class=AudienceSeeder --force): it only adds
 * what is missing and never touches content, names or colours an admin has edited.
 * Existing departments stay with the medical students (the migration default).
 */
class AudienceSeeder extends Seeder
{
    /** [name, short, icon, tile, ink, subcategories] */
    private const RESIDENT = [
        ['Internal Medicine', 'IM', 'steth', '#DDF3F5', '#017F8E', ['Cardiology', 'Pulmonology', 'Gastroenterology', 'Nephrology', 'Endocrinology', 'Infectious diseases', 'Hematology & oncology']],
        ['Surgery', 'Surgery', 'blade', '#E4ECFB', '#2550A8', ['General surgery', 'Trauma', 'Urology', 'Orthopedics', 'Neurosurgery', 'Pediatric surgery']],
        ['Pediatrics', 'Peds', 'baby', '#FFF3D6', '#7A5A12', ['Neonatology', 'Pediatric infectious diseases', 'Growth & nutrition', 'Pediatric emergencies']],
        ['Obstetrics and Gynecology', 'OB/GYN', 'female', '#F0E9FB', '#6B3FB8', ['Obstetrics', 'Gynecology', 'Reproductive health', 'Gynecologic oncology']],
        ['Emergency Medicine', 'EM', 'siren', '#FFE8D6', '#B4441A', ['Resuscitation', 'Toxicology', 'Trauma care', 'Environmental emergencies']],
        ['Psychiatry', 'Psych', 'mind', '#F0E9FB', '#5A3399', ['Mood disorders', 'Psychotic disorders', 'Anxiety disorders', 'Substance use', 'Child psychiatry']],
        ['Neurology', 'Neuro', 'brain', '#E4ECFB', '#12407F', ['Stroke', 'Epilepsy', 'Neuromuscular disease', 'Headache', 'Movement disorders']],
        ['ENT', 'ENT', 'ear', '#DDF3F5', '#015A66', ['Otology', 'Rhinology', 'Laryngology', 'Head & neck']],
        ['Ophthalmology', 'Ophtho', 'eye', '#E6EBF2', '#475569', ['Anterior segment', 'Retina', 'Glaucoma', 'Pediatric ophthalmology']],
        ['Radiology', 'Radiology', 'xray', '#E6EBF2', '#062A5E', ['Chest imaging', 'Abdominal imaging', 'Neuroradiology', 'Musculoskeletal imaging', 'Ultrasound']],
        // Added 2027-01 with the department question files (database/content/exams/departments).
        ['Dermatology', 'Derm', 'leaf', '#FFE8D6', '#B4441A', ['Infectious skin', 'Inflammatory skin', 'Skin tumors', 'STIs']],
        ['Medical Ethics', 'Ethics', 'book', '#E4ECFB', '#2550A8', ['Confidentiality', 'End-of-life care', 'Patient autonomy & consent', 'Professionalism', 'Research ethics']],
        ['NGAT', 'NGAT', 'calc', '#DDF3F5', '#017F8E', ['Analytical reasoning', 'Quantitative reasoning', 'Verbal reasoning']],
    ];

    /** Subjects taught in every grade, Grade 9–12. [name, icon, tile, ink] */
    private const SUBJECTS = [
        ['Mathematics', 'calc', '#E4ECFB', '#2550A8'],
        ['English', 'lang', '#FFF3D6', '#7A5A12'],
        ['Biology', 'leaf', '#DDF3F5', '#017F8E'],
        ['Chemistry', 'flask', '#F0E9FB', '#6B3FB8'],
        ['Physics', 'atom', '#FFE8D6', '#B4441A'],
    ];

    public function run(): void
    {
        foreach (self::RESIDENT as $i => [$name, $short, $icon, $bg, $ink, $subs]) {
            $dept = Department::query()->firstOrCreate(['slug' => 'resident-'.Str::slug($name)], [
                'audience' => Audience::RESIDENT, 'name' => ['en' => $name], 'short_name' => $short,
                'icon' => $icon, 'color_bg' => $bg, 'color_ink' => $ink, 'sort' => 100 + $i,
            ]);
            foreach ($subs as $s => $sub) {
                $dept->subcategories()->firstOrCreate(['slug' => Str::slug($sub)], ['name' => ['en' => $sub], 'sort' => $s]);
            }
        }

        foreach (Audience::GRADES as $grade) {
            foreach (self::SUBJECTS as $i => [$name, $icon, $bg, $ink]) {
                Department::query()->firstOrCreate(['slug' => "grade-{$grade}-".Str::slug($name)], [
                    'audience' => Audience::HIGHSCHOOL, 'grade' => $grade, 'name' => ['en' => $name], 'short_name' => $name,
                    'icon' => $icon, 'color_bg' => $bg, 'color_ink' => $ink, 'sort' => 200 + $grade * 10 + $i,
                ]);
            }
        }
    }
}
