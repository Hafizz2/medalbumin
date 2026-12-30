<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

class Department extends Model
{
    use HasTranslations;

    public array $translatable = ['name'];

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'grade' => 'integer'];

    /** Icons the apps know how to draw for a department / subject tile. */
    public const ICONS = ['steth', 'blade', 'baby', 'female', 'globe', 'eye', 'heart', 'brain', 'kidney', 'ear', 'xray', 'siren', 'mind', 'calc', 'atom', 'flask', 'leaf', 'lang', 'book'];

    public function subcategories(): HasMany
    {
        return $this->hasMany(Subcategory::class)->orderBy('sort');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true)->orderBy('sort');
    }

    /** ?audience=resident|medical|highschool (&grade=9–12). No audience = every department. */
    public function scopeForAudience(Builder $q, ?string $audience, ?int $grade = null): Builder
    {
        return $q->when($audience, fn ($w) => $w->where('departments.audience', $audience))
            ->when($grade, fn ($w) => $w->where('departments.grade', $grade));
    }
}
