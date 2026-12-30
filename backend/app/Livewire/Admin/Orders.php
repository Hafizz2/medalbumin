<?php

namespace App\Livewire\Admin;

use App\Http\Controllers\PayController;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Setting;
use App\Services\Payments\OrderService;
use App\Services\Telegram\PaymentAlerts;
use App\Services\Telegram\TelegramBot;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Website payments waiting for a human check. Built for a phone first: the
 * payment team often checks the bank app and approves from the same phone.
 */
#[Title('Payment orders')]
class Orders extends AdminPage
{
    use WithPagination;

    protected ?string $permission = 'approve payments';

    #[Url] public string $status = Order::PENDING;
    #[Url] public string $q = '';

    public ?int $rejecting = null;
    public string $reason = '';
    public ?int $open = null;   // order whose history is expanded

    // Payment methods and page text (needs "manage plans")
    public ?int $methodId = null;
    public array $method = [];
    public string $reviewHours = '';

    // Telegram alerts for new payments (needs "manage plans")
    public string $alertLabel = '';
    public string $alertChat = '';

    public function mount(): void
    {
        $this->reviewHours = (string) (Setting::get('payment_review_hours') ?: PayController::DEFAULT_REVIEW_HOURS);
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
        $this->rejecting = null;
    }

    public function updatingQ(): void
    {
        $this->resetPage();
    }

    public function approve(int $id, OrderService $orders): void
    {
        try {
            $sub = $orders->approve(Order::query()->findOrFail($id), auth()->user());
            $this->toast('Approved. Full access until '.$sub->ends_at->format('j M Y').'. The student gets an email and a notification.');
        } catch (ValidationException $e) {
            $this->toast(collect($e->errors())->flatten()->first(), 'error');
        }
    }

    public function startReject(int $id): void
    {
        $this->rejecting = $id;
        $this->reason = '';
        $this->resetValidation();
    }

    public function reject(OrderService $orders): void
    {
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], [], ['reason' => 'reason']);
        try {
            $orders->reject(Order::query()->findOrFail($this->rejecting), auth()->user(), $this->reason);
            $this->toast('Rejected. The student was emailed the reason and can send it again.');
            $this->rejecting = null;
            $this->reason = '';
        } catch (ValidationException $e) {
            $this->addError('reason', collect($e->errors())->flatten()->first());
        }
    }

    public function toggleHistory(int $id): void
    {
        $this->open = $this->open === $id ? null : $id;
    }

    // ---- Payment methods ----

    public function editMethod(?int $id = null): void
    {
        abort_unless(auth()->user()->can('manage plans'), 403);
        $m = $id ? PaymentMethod::query()->findOrFail($id) : null;
        $this->methodId = $m?->id ?? 0;
        $this->method = [
            'name' => $m?->name ?? '',
            'account_name' => $m?->account_name ?? '',
            'account_number' => $m?->account_number ?? '',
            'instructions' => $m?->instructions ?? '',
            'is_active' => $m?->is_active ?? true,
            'sort' => $m?->sort ?? (int) PaymentMethod::query()->max('sort') + 1,
        ];
    }

    public function saveMethod(): void
    {
        abort_unless(auth()->user()->can('manage plans'), 403);
        $this->validate([
            'method.name' => ['required', 'string', 'max:60'],
            'method.account_name' => ['nullable', 'string', 'max:120'],
            'method.account_number' => ['required', 'string', 'max:60'],
            'method.instructions' => ['nullable', 'string', 'max:500'],
            'method.sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [], ['method.name' => 'name', 'method.account_number' => 'account number']);

        $model = $this->methodId ? PaymentMethod::query()->findOrFail($this->methodId) : new PaymentMethod;
        $model->fill([
            'name' => trim($this->method['name']),
            'account_name' => trim((string) $this->method['account_name']) ?: null,
            'account_number' => trim($this->method['account_number']),
            'instructions' => trim((string) $this->method['instructions']) ?: null,
            'is_active' => (bool) $this->method['is_active'],
            'sort' => (int) ($this->method['sort'] ?? 0),
        ])->save();
        activity()->causedBy(auth()->user())->performedOn($model)->log('Saved payment method '.$model->name);

        $this->methodId = null;
        $this->toast('Payment method saved.');
    }

    public function saveReviewHours(): void
    {
        abort_unless(auth()->user()->can('manage plans'), 403);
        $this->validate(['reviewHours' => ['required', 'string', 'min:10', 'max:200']], [], ['reviewHours' => 'approval hours']);
        Setting::put('payment_review_hours', trim($this->reviewHours));
        $this->toast('Saved. The payment page shows the new text.');
    }

    public function addAlertChat(): void
    {
        abort_unless(auth()->user()->can('manage plans'), 403);
        $this->alertChat = trim($this->alertChat);
        $this->validate([
            'alertLabel' => ['required', 'string', 'max:60'],
            'alertChat' => ['required', 'regex:'.PaymentAlerts::CHAT_ID_RULE],
        ], ['alertChat.regex' => 'Use the number the bot replies to /id with, e.g. 123456789 or -1001234567890.'], ['alertLabel' => 'name', 'alertChat' => 'chat ID']);

        $rows = PaymentAlerts::saved();
        if (in_array($this->alertChat, array_column($rows, 'chat_id'), true)) {
            throw ValidationException::withMessages(['alertChat' => 'This chat already gets the alerts.']);
        }
        if (count($rows) >= 20) {
            throw ValidationException::withMessages(['alertChat' => 'Up to 20 chats. Use a Telegram group for a bigger team.']);
        }
        $rows[] = ['chat_id' => $this->alertChat, 'label' => trim($this->alertLabel)];
        PaymentAlerts::save($rows);
        $this->reset('alertLabel', 'alertChat');
        $this->toast('Added. Send a test to check the bot can reach this chat.');
    }

    public function removeAlertChat(string $chatId): void
    {
        abort_unless(auth()->user()->can('manage plans'), 403);
        PaymentAlerts::save(array_values(array_filter(PaymentAlerts::saved(), fn ($r) => $r['chat_id'] !== $chatId)));
        $this->toast('Removed. This chat no longer gets payment alerts.');
    }

    public function testAlertChat(string $chatId, TelegramBot $bot): void
    {
        abort_unless(auth()->user()->can('manage plans'), 403);
        if (! in_array($chatId, PaymentAlerts::chatIds(), true)) {
            return;
        }
        if (! $bot->isConfigured()) {
            $this->toast('The Telegram bot is not set up yet (TELEGRAM_BOT_TOKEN in the server .env).', 'error');

            return;
        }
        $bot->send($chatId, "✅ <b>MedAlbumin test</b>\n\nNew payments to review will arrive in this chat.")
            ? $this->toast('Test sent. Check Telegram.')
            : $this->toast('Telegram refused. The person must press Start on the bot first, or the bot must be added to the group.', 'error');
    }

    public function render()
    {
        $term = trim($this->q);
        $orders = Order::query()->with(['user', 'plan', 'method', 'reviewer', 'events.actor'])
            ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('code', 'like', $like)
                    ->orWhere('transaction_number', 'like', '%'.addcslashes(\App\Models\Order::normalizeTransaction($term) ?? $term, '%_\\').'%')
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)));
            })
            ->when($this->status === Order::PENDING, fn ($q) => $q->orderBy('submitted_at'), fn ($q) => $q->latest('updated_at'))
            ->paginate(20);

        $counts = Order::query()->groupBy('status')->selectRaw('status, COUNT(*) n')->pluck('n', 'status');

        return view('livewire.admin.orders', [
            'orders' => $orders,
            'counts' => $counts,
            'methods' => PaymentMethod::query()->orderBy('sort')->orderBy('id')->get(),
            'alertChats' => PaymentAlerts::saved(),
            'envAlertChat' => config('services.telegram.admin_chat_id'),
            'botUsername' => config('services.telegram.bot_username'),
            'botReady' => (bool) config('services.telegram.bot_token'),
        ]);
    }
}
