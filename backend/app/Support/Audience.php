<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/** The three groups of students the app serves. Every department and paper belongs to one. */
final class Audience
{
    public const RESIDENT = 'resident';
    public const MEDICAL = 'medical';
    public const HIGHSCHOOL = 'highschool';

    public const ALL = [
        self::RESIDENT => 'Residents / specialists',
        self::MEDICAL => 'Medical students',
        self::HIGHSCHOOL => 'High school students',
    ];

    public const GRADES = [9, 10, 11, 12];

    /** Validation rules for the optional ?audience=&grade= query on catalogue endpoints. */
    public static function rules(): array
    {
        return [
            'audience' => ['nullable', Rule::in(array_keys(self::ALL))],
            'grade' => ['nullable', 'integer', Rule::in(self::GRADES)],
        ];
    }
}
