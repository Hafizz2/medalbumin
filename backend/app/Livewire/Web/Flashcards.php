<?php

namespace App\Livewire\Web;

use App\Http\Controllers\Api\V1\FlashcardController;
use App\Models\Flashcard;
use App\Web\ApiBridge;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Flashcards, the same as the phone app: decks with due / new counts, then a review session
 * (flip the card, rate Again / Hard / Good / Easy; spaced repetition decides when it comes back).
 */
#[Layout('components.layouts.webapp')]
#[Title('Flashcards')]
class Flashcards extends Component
{
    /** Deck being studied; 0 = all due cards across decks. Null = deck list. */
    #[Url] public ?int $deck = null;

    #[Url] public bool $study = false;

    /** Cards of the current review session, loaded once when it starts. */
    public array $cards = [];

    public int $i = 0;

    public int $reviewed = 0;

    public ?string $message = null;

    public function mount(): void
    {
        if ($this->study || $this->deck !== null) {
            $this->start($this->deck ?? 0);
        }
    }

    public function start(int $deck = 0): void
    {
        $this->deck = $deck ?: null;
        $this->study = true;
        $res = ApiBridge::call(FlashcardController::class, 'study', array_filter(['deck_id' => $deck ?: null, 'new' => 10]));
        $this->cards = $res['data'] ?? [];
        $this->i = 0;
        $this->reviewed = 0;
        $this->message = null;
    }

    public function rate(int $rating): void
    {
        $card = $this->cards[$this->i] ?? null;
        if (! $card || $rating < 1 || $rating > 4) {
            return;
        }
        ApiBridge::attempt(FlashcardController::class, 'review', ['rating' => $rating], ['flashcard' => Flashcard::query()->findOrFail($card['id'])], 'POST');
        $this->reviewed++;
        $this->i++;
    }

    public function backToDecks(): void
    {
        $this->study = false;
        $this->deck = null;
        $this->cards = [];
    }

    public function fromMistakes(): void
    {
        $res = ApiBridge::attempt(FlashcardController::class, 'fromMistakes', verb: 'POST');
        $this->message = $res['ok'] ? $res['data']['message'] : $res['message'];
    }

    public function render()
    {
        return view('livewire.web.flashcards', [
            'decks' => $this->study ? null : ApiBridge::call(FlashcardController::class, 'decks'),
            'card' => $this->study ? ($this->cards[$this->i] ?? null) : null,
        ]);
    }
}
