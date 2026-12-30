<?php

namespace App\Livewire\Web;

use App\Http\Controllers\Api\V1\MatchController;
use App\Models\Specialty;
use App\Support\Features;
use App\Web\ApiBridge;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Residency match predictor, same steps as the phone: score → specialty → chances → my list. */
#[Layout('components.layouts.webapp')]
#[Title('Residency match')]
class Matching extends Component
{
    #[Url] public ?int $specialty = null;

    public ?string $raw_score = null;
    public bool $is_female = false;
    public bool $has_managerial = false;
    /** University ids picked for the open specialty, in order. */
    public array $picked = [];
    public ?string $error = null;

    public function mount(): void
    {
        abort_unless(Features::on('match'), 404);
        $p = ApiBridge::call(MatchController::class, 'profileShow');
        $this->raw_score = $p['raw_score'] !== null ? (string) $p['raw_score'] : null;
        $this->is_female = (bool) $p['is_female'];
        $this->has_managerial = (bool) $p['has_managerial'];
        if ($this->specialty) {
            $this->openSpecialty($this->specialty);
        }
    }

    public function saveScore(): void
    {
        $this->validate(['raw_score' => ['required', 'numeric', 'between:0,100']]);
        $res = ApiBridge::attempt(MatchController::class, 'profileUpdate', ['raw_score' => (float) $this->raw_score, 'is_female' => $this->is_female, 'has_managerial' => $this->has_managerial], verb: 'PATCH');
        $this->error = $res['ok'] ? null : $res['message'];
    }

    public function openSpecialty(int $id): void
    {
        $this->specialty = $id;
        // Start from what is already saved for this specialty (the chances call itself happens in render).
        $group = collect(ApiBridge::call(MatchController::class, 'choices')['groups'] ?? [])->firstWhere('specialty.id', $id);
        $this->picked = collect($group['items'] ?? [])->sortBy('rank')->pluck('university_id')->map(fn ($v) => (int) $v)->values()->all();
        $this->error = null;
    }

    public function togglePick(int $universityId, int $max): void
    {
        if (in_array($universityId, $this->picked, true)) {
            $this->picked = array_values(array_diff($this->picked, [$universityId]));
        } elseif (count($this->picked) < $max) {
            $this->picked[] = $universityId;
        }
    }

    public function saveChoices(): void
    {
        abort_unless($this->specialty, 422);
        $specialty = Specialty::query()->findOrFail($this->specialty);
        $profile = ApiBridge::call(MatchController::class, 'profileShow');
        $ids = array_values(array_unique(array_merge($profile['specialty_ids'] ?? [], [$specialty->id])));
        $max = (int) ($profile['rules']['max_specialties'] ?? 2);
        if (count($ids) > $max && ! in_array($specialty->id, $profile['specialty_ids'] ?? [], true)) {
            $this->error = "You can choose up to {$max} specialties. Remove one from your list first.";

            return;
        }
        ApiBridge::call(MatchController::class, 'profileUpdate', ['specialty_ids' => $ids], verb: 'PATCH');
        $res = ApiBridge::attempt(MatchController::class, 'saveChoices', ['university_ids' => $this->picked], ['specialty' => $specialty], 'PUT');
        $this->error = $res['ok'] ? null : $res['message'];
        if ($res['ok']) {
            $this->specialty = null;
        }
    }

    public function removeSpecialty(int $id): void
    {
        $profile = ApiBridge::call(MatchController::class, 'profileShow');
        ApiBridge::call(MatchController::class, 'profileUpdate', ['specialty_ids' => array_values(array_diff($profile['specialty_ids'] ?? [], [$id]))], verb: 'PATCH');
    }

    public function render()
    {
        $profile = ApiBridge::call(MatchController::class, 'profileShow');
        $hasScore = $profile['final_score'] !== null;
        $chances = $hasScore && $this->specialty
            ? ApiBridge::attempt(MatchController::class, 'chances', args: ['specialty' => Specialty::query()->findOrFail($this->specialty)])
            : null;

        return view('livewire.web.matching', [
            'profile' => $profile,
            'hasScore' => $hasScore,
            'specialties' => $hasScore ? ApiBridge::call(MatchController::class, 'specialties') : null,
            'chances' => $chances && $chances['ok'] ? $chances['data'] : null,
            'list' => $hasScore ? ApiBridge::call(MatchController::class, 'choices') : null,
        ]);
    }
}
