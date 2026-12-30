<?php

namespace App\Livewire\Web;

use App\Http\Controllers\Api\V1\NoteController;
use App\Livewire\Web\Concerns\StartsQuiz;
use App\Models\Note as NoteModel;
use App\Web\ApiBridge;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.webapp')]
class Note extends Component
{
    use StartsQuiz;

    public int $noteId;

    public ?string $error = null;

    public function mount(NoteModel $note): void
    {
        $this->noteId = $note->id;
    }

    /** "Practise these questions" under a note: same Practice / Mock exam choice as the phone. */
    public function practise(int $subcategoryId, string $title, int $available): void
    {
        $this->askMode(['source' => 'subcategory', 'subcategory_ids' => [$subcategoryId], 'size' => 20, 'title' => $title], $title, max(1, min(20, $available)));
    }

    public function render()
    {
        $res = ApiBridge::attempt(NoteController::class, 'show', args: ['note' => NoteModel::query()->findOrFail($this->noteId)]);

        return view('livewire.web.note', ['note' => $res['ok'] ? $res['data'] : null, 'loadError' => $res['message'] ?? null])
            ->title($res['ok'] ? $res['data']['title'] : 'Note');
    }
}
