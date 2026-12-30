<?php

namespace App\Livewire\Admin;

use App\Models\Announcement;
use App\Support\Audience;
use App\Support\Translations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\WithFileUploads;

/** Home-screen announcement carousel: cards with an optional image, shown in the app and web app. */
#[Title('Home announcements')]
class Announcements extends AdminPage
{
    use WithFileUploads;

    protected ?string $permission = 'send notifications';

    public ?int $editingId = null;
    public array $title = ['en' => ''];
    public array $body = ['en' => ''];
    public array $actionLabel = ['en' => ''];
    public string $link = '';
    public string $audience = '';
    public string $tone = 'navy';
    public bool $isActive = true;
    public ?string $startsAt = null;
    public ?string $endsAt = null;
    public int $sort = 0;
    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $image = null;
    public bool $removeImage = false;

    public function save(): void
    {
        $this->validate([
            ...Translations::rules('title', 80),
            ...Translations::rules('body', 200, required: false),
            ...Translations::rules('actionLabel', 24, required: false),
            'link' => ['nullable', 'in:'.implode(',', array_keys(Announcement::LINKS))],
            'audience' => ['nullable', 'in:'.implode(',', array_keys(Audience::ALL))],
            'tone' => ['required', 'in:'.implode(',', array_keys(Announcement::TONES))],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
            'sort' => ['integer', 'min:0', 'max:999'],
        ]);

        // Store rule: no prices, buying or upgrade wording inside the app (App Store 3.1.1 / 3.1.3, Play Payments).
        if ($word = Announcement::blockedWordIn($this->title, $this->body, $this->actionLabel)) {
            $this->addError('title.en', '“'.$word.'” can’t appear on a card: the app stores don’t allow prices or buying inside the app. Keep cards to news and study updates.');

            return;
        }

        $card = $this->editingId ? Announcement::query()->findOrFail($this->editingId) : new Announcement(['created_by' => auth()->id()]);
        $path = $card->image_path;
        if ($this->image) {
            $path && Storage::disk('public')->delete($path);
            $path = $this->image->store('announcements', 'public');
        } elseif ($this->removeImage && $path) {
            Storage::disk('public')->delete($path);
            $path = null;
        }

        $card->fill([
            'title' => Translations::clean($this->title),
            'body' => Translations::clean($this->body) ?: null,
            'action_label' => Translations::clean($this->actionLabel) ?: null,
            'image_path' => $path,
            'link' => $this->link ?: null,
            'audience' => $this->audience ?: null,
            'tone' => $this->tone,
            'is_active' => $this->isActive,
            'starts_at' => $this->startsAt ? Carbon::parse($this->startsAt) : null,
            'ends_at' => $this->endsAt ? Carbon::parse($this->endsAt) : null,
            'sort' => $this->sort,
        ])->save();
        activity()->performedOn($card)->causedBy(auth()->user())->log(($this->editingId ? 'Updated' : 'Created').' announcement “'.$card->getTranslation('title', 'en').'”');

        $this->toast($this->editingId ? 'Card updated.' : 'Card added to the Home carousel.');
        $this->resetForm();
    }

    public function edit(int $id): void
    {
        $a = Announcement::query()->findOrFail($id);
        $this->editingId = $a->id;
        $this->title = $a->getTranslations('title') + ['en' => ''];
        $this->body = ($a->getTranslations('body') ?: []) + ['en' => ''];
        $this->actionLabel = ($a->getTranslations('action_label') ?: []) + ['en' => ''];
        $this->link = (string) $a->link;
        $this->audience = (string) $a->audience;
        $this->tone = $a->tone;
        $this->isActive = $a->is_active;
        $this->startsAt = $a->starts_at?->format('Y-m-d\TH:i');
        $this->endsAt = $a->ends_at?->format('Y-m-d\TH:i');
        $this->sort = $a->sort;
        $this->image = null;
        $this->removeImage = false;
    }

    public function toggle(int $id): void
    {
        $a = Announcement::query()->findOrFail($id);
        $a->update(['is_active' => ! $a->is_active]);
        $this->toast($a->is_active ? 'Card is showing.' : 'Card hidden.');
    }

    public function delete(int $id): void
    {
        $a = Announcement::query()->findOrFail($id);
        $a->image_path && Storage::disk('public')->delete($a->image_path);
        $a->delete();
        if ($this->editingId === $id) {
            $this->resetForm();
        }
        $this->toast('Card deleted.');
    }

    public function resetForm(): void
    {
        $this->reset(['editingId', 'title', 'body', 'actionLabel', 'link', 'audience', 'tone', 'isActive', 'startsAt', 'endsAt', 'sort', 'image', 'removeImage']);
        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.admin.announcements', [
            'cards' => Announcement::query()->orderByDesc('is_active')->orderBy('sort')->orderByDesc('id')->get(),
            'links' => Announcement::LINKS,
            'tones' => Announcement::TONES,
            'audiences' => Audience::ALL,
            'editing' => $this->editingId ? Announcement::query()->find($this->editingId) : null,
        ]);
    }
}
