<div class="flex flex-col gap-[22px]">
    <header class="flex flex-wrap items-center justify-between gap-3.5">
        <div class="flex flex-col gap-1">
            <span class="eyebrow">Website payments · manual check</span>
            <h1 class="h-title">Payment orders</h1>
        </div>
    </header>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="seg w-full sm:w-fit overflow-x-auto" role="tablist" aria-label="Status">
            @foreach ([\App\Models\Order::PENDING => 'Pending', \App\Models\Order::AWAITING => 'Not paid yet', \App\Models\Order::APPROVED => 'Approved', \App\Models\Order::REJECTED => 'Rejected', 'all' => 'All'] as $k => $label)
                <button type="button" role="tab" class="seg-btn whitespace-nowrap" aria-selected="{{ $status === $k ? 'true' : 'false' }}" wire:click="$set('status', '{{ $k }}')">
                    {{ $label }}@if ($k !== 'all' && ($counts[$k] ?? 0))<span class="ml-1 text-xs opacity-70">{{ $counts[$k] }}</span>@endif
                </button>
            @endforeach
        </div>
        <label class="relative w-full sm:w-[300px]">
            <span class="sr-only">Search</span>
            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-muted"><x-icon name="search" size="16"/></span>
            <input type="search" class="field pl-9" placeholder="Order code, transaction, name, email, phone" wire:model.live.debounce.400ms="q">
        </label>
    </div>

    <section class="flex flex-col gap-3" aria-label="Orders">
        @forelse ($orders as $o)
            @php
                $badge = ['pending_review' => 'badge-warn', 'approved' => 'badge-ok', 'rejected' => 'badge-stop', 'awaiting_payment' => 'badge-muted'][$o->status] ?? 'badge-muted';
                $shot = $o->screenshot_path ? route('admin.orders.screenshot', $o) : null;
            @endphp
            <article class="card p-4 sm:p-5 flex flex-col gap-3" wire:key="order-{{ $o->id }}">
                <div class="flex items-start gap-3">
                    <div class="flex-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="mono font-semibold">{{ $o->code }}</span>
                            <span class="badge {{ $badge }}">{{ $o->statusLabel() }}</span>
                        </div>
                        <h2 class="font-semibold mt-1 truncate">{{ $o->user?->name ?? 'Unnamed student' }}</h2>
                        <p class="text-sm text-muted break-all">{{ collect([$o->user?->email, $o->user?->phone])->filter()->implode(' · ') ?: '—' }}</p>
                    </div>
                    @if ($shot)
                        <a href="{{ $shot }}" target="_blank" rel="noopener" class="shrink-0 block w-[72px] h-[72px] sm:w-24 sm:h-24 rounded-xl overflow-hidden border border-line bg-page" title="Open the screenshot">
                            <img src="{{ $shot }}" alt="Payment screenshot for {{ $o->code }}" class="w-full h-full object-cover" loading="lazy">
                        </a>
                    @endif
                </div>

                <dl class="grid grid-cols-2 sm:grid-cols-4 gap-x-4 gap-y-2 text-sm">
                    <div><dt class="text-xs text-muted">Amount</dt><dd class="font-semibold mono">{{ $o->currency }} {{ number_format((float) $o->amount, 2) }}</dd></div>
                    <div><dt class="text-xs text-muted">Method</dt><dd class="font-medium">{{ $o->method?->name ?? '—' }}</dd></div>
                    <div class="col-span-2 sm:col-span-1"><dt class="text-xs text-muted">Transaction</dt><dd class="mono break-all">{{ $o->transaction_number ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-muted">{{ $o->submitted_at ? 'Sent' : 'Created' }}</dt><dd title="{{ ($o->submitted_at ?? $o->created_at)->format('d/m/Y H:i') }}">{{ ($o->submitted_at ?? $o->created_at)->format('j M, H:i') }} · {{ ($o->submitted_at ?? $o->created_at)->diffForHumans(short: true) }}</dd></div>
                    <div><dt class="text-xs text-muted">Plan</dt><dd>{{ $o->plan?->name }}</dd></div>
                    @if ($o->reviewer)<div class="col-span-2 sm:col-span-3"><dt class="text-xs text-muted">{{ $o->status === 'approved' ? 'Approved' : 'Reviewed' }} by</dt><dd>{{ $o->reviewer->shortName() }} · {{ $o->reviewed_at?->format('j M, H:i') }}</dd></div>@endif
                    @if ($o->reject_reason)<div class="col-span-2 sm:col-span-4"><dt class="text-xs text-muted">Reason</dt><dd>{{ $o->reject_reason }}</dd></div>@endif
                </dl>

                @if ($o->status === \App\Models\Order::PENDING)
                    @if ($rejecting === $o->id)
                        <form wire:submit="reject" class="flex flex-col gap-2">
                            <label class="label">Why is it rejected? The student gets this by email.
                                <input class="field" wire:model="reason" maxlength="500" placeholder="e.g. We received ETB 500, the plan is ETB 899." autofocus>
                            </label>
                            @error('reason')<span class="error">{{ $message }}</span>@enderror
                            <div class="flex flex-col-reverse sm:flex-row gap-2 sm:justify-end">
                                <button type="button" class="btn btn-light" wire:click="$set('rejecting', null)">Cancel</button>
                                <button class="btn btn-danger" wire:loading.attr="disabled">Reject and email the student</button>
                            </div>
                        </form>
                    @else
                        <div class="flex flex-col sm:flex-row sm:items-center gap-2 pt-1 border-t border-divider">
                            <span class="flex items-center gap-2 text-sm text-warn flex-1 pt-2 sm:pt-0"><x-icon name="flag" size="16" class="shrink-0"/>Confirm the money is in the account first.</span>
                            <div class="grid grid-cols-2 sm:flex gap-2">
                                <button type="button" class="btn btn-danger" wire:click="startReject({{ $o->id }})">Reject</button>
                                <button type="button" class="btn btn-teal" wire:click="approve({{ $o->id }})" wire:loading.attr="disabled" wire:target="approve({{ $o->id }})"
                                        wire:confirm="Approve {{ $o->code }} for {{ $o->currency }} {{ number_format((float) $o->amount, 2) }}?&#10;&#10;Confirm the money is in the account first.">Approve</button>
                            </div>
                        </div>
                    @endif
                @endif

                @if ($o->events->isNotEmpty())
                    <button type="button" class="text-xs text-teal self-start" wire:click="toggleHistory({{ $o->id }})">{{ $open === $o->id ? 'Hide history' : 'History ('.$o->events->count().')' }}</button>
                    @if ($open === $o->id)
                        <ol class="text-xs text-slate flex flex-col gap-1 border-l-2 border-line pl-3">
                            @foreach ($o->events as $e)
                                <li><span class="font-semibold">{{ str_replace('_', ' ', ucfirst($e->action)) }}</span> · {{ $e->actor?->shortName() ?? 'System' }} · {{ $e->created_at?->format('j M Y, H:i') }}@if ($e->note) — “{{ $e->note }}”@endif</li>
                            @endforeach
                        </ol>
                    @endif
                @endif
            </article>
        @empty
            <p class="card px-5 py-12 text-center text-sm text-muted">{{ $q !== '' ? 'No orders match “'.$q.'”.' : 'Nothing here.' }}</p>
        @endforelse
        <div>{{ $orders->links('pagination.admin', ['scrollTo' => false]) }}</div>
    </section>

    @can('manage plans')
        <section class="card overflow-hidden" aria-label="Payment methods">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-4 pb-3">
                <div>
                    <h2 class="h-section">Payment methods</h2>
                    <p class="text-xs text-muted">Shown on the payment page with a copy button. Only active ones are shown.</p>
                </div>
                <button type="button" class="btn btn-light btn-sm" wire:click="editMethod"><x-icon name="plus" size="14"/>Add method</button>
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Name</th><th>Account name</th><th>Account number</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($methods as $m)
                        <tr wire:key="method-{{ $m->id }}">
                            <td class="font-semibold">{{ $m->name }}</td>
                            <td>{{ $m->account_name ?? '—' }}</td>
                            <td class="mono">{{ $m->account_number ?? '—' }}</td>
                            <td><span class="badge {{ $m->is_active ? 'badge-ok' : 'badge-muted' }}">{{ $m->is_active ? 'Shown' : 'Hidden' }}</span></td>
                            <td class="text-right"><button type="button" class="btn btn-light btn-sm" wire:click="editMethod({{ $m->id }})"><x-icon name="edit" size="14"/>Edit</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-6">No payment methods yet. Students can't pay until you add one.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <form wire:submit="saveReviewHours" class="px-5 py-4 border-t border-divider flex flex-col sm:flex-row gap-2 sm:items-end">
                <label class="label flex-1">Approval hours shown to students
                    <input class="field" wire:model="reviewHours" maxlength="200">
                    @error('reviewHours')<span class="error">{{ $message }}</span>@enderror
                </label>
                <button class="btn btn-light">Save</button>
            </form>
        </section>

        {{-- Who gets a Telegram message for each new payment to review. --}}
        <section class="card overflow-hidden">
            <div class="px-5 pt-4 pb-3 flex flex-col gap-1">
                <h2 class="h-section">Telegram alerts for new payments</h2>
                <p class="text-sm text-muted">Each chat here gets a message with a review link as soon as a student sends a payment.
                    To find a chat ID: open {{ $botUsername ? '@'.$botUsername : 'the MedAlbumin bot' }} in Telegram, press <b>Start</b>, then send <code>/id</code>.
                    For a group: add the bot to the group and send <code>/id</code> there.</p>
                @unless ($botReady)<p class="text-sm text-stop">The bot is not set up yet: add TELEGRAM_BOT_TOKEN to the server .env.</p>@endunless
            </div>
            <ul class="divide-y divide-divider border-t border-divider">
                @forelse ($alertChats as $chat)
                    <li class="px-5 py-3 flex items-center gap-3" wire:key="alert-{{ $chat['chat_id'] }}">
                        <div class="flex-1 min-w-0">
                            <div class="font-semibold truncate">{{ $chat['label'] }}</div>
                            <div class="text-xs text-muted mono">{{ $chat['chat_id'] }}</div>
                        </div>
                        <button type="button" class="btn btn-light btn-sm" wire:click="testAlertChat('{{ $chat['chat_id'] }}')" wire:loading.attr="disabled">Send test</button>
                        <button type="button" class="text-xs font-semibold text-stop" wire:click="removeAlertChat('{{ $chat['chat_id'] }}')" wire:confirm="Stop sending payment alerts to {{ $chat['label'] }}?">Remove</button>
                    </li>
                @empty
                    @unless ($envAlertChat)<li class="px-5 py-3 text-sm text-muted">No chats yet. Payment staff still get an email for each new payment.</li>@endunless
                @endforelse
                @if ($envAlertChat)
                    <li class="px-5 py-3 flex items-center gap-3">
                        <div class="flex-1 min-w-0">
                            <div class="font-semibold">Set in the server .env</div>
                            <div class="text-xs text-muted mono">{{ $envAlertChat }} · TELEGRAM_ADMIN_CHAT_ID</div>
                        </div>
                        <button type="button" class="btn btn-light btn-sm" wire:click="testAlertChat('{{ $envAlertChat }}')">Send test</button>
                    </li>
                @endif
            </ul>
            <form wire:submit="addAlertChat" class="px-5 py-4 border-t border-divider flex flex-col sm:flex-row gap-2 sm:items-start">
                <label class="label flex-1">Name
                    <input class="field" wire:model="alertLabel" maxlength="60" placeholder="Abebe (payments) or Payments group">
                    @error('alertLabel')<span class="error">{{ $message }}</span>@enderror
                </label>
                <label class="label flex-1">Telegram chat ID
                    <input class="field mono" wire:model="alertChat" maxlength="40" placeholder="123456789">
                    @error('alertChat')<span class="error">{{ $message }}</span>@enderror
                </label>
                <button class="btn btn-primary sm:mt-6">Add</button>
            </form>
        </section>
    @endcan

    @if ($methodId !== null)
        <div class="fixed inset-0 z-50 bg-navy/40 flex items-end sm:items-center justify-center sm:p-4">
            <form wire:submit="saveMethod" class="card card-pad w-full max-w-lg flex flex-col gap-3 rounded-b-none sm:rounded-b-[22px] max-h-[92vh] overflow-y-auto">
                <div class="flex items-center justify-between"><h2 class="h-section">{{ $methodId ? 'Edit payment method' : 'New payment method' }}</h2><button type="button" wire:click="$set('methodId', null)" aria-label="Close"><x-icon name="x"/></button></div>
                <label class="label">Name<input class="field" wire:model="method.name" placeholder="CBE, Telebirr…">@error('method.name')<span class="error">{{ $message }}</span>@enderror</label>
                <label class="label">Account name<input class="field" wire:model="method.account_name" placeholder="MedAlbumin PLC"></label>
                <label class="label">Account / phone number<input class="field mono" wire:model="method.account_number">@error('method.account_number')<span class="error">{{ $message }}</span>@enderror</label>
                <label class="label">Instructions (optional)<textarea class="field" rows="3" wire:model="method.instructions" placeholder="Use “Transfer to other account”, then put the order code in the reason."></textarea></label>
                <div class="grid grid-cols-2 gap-3 items-end">
                    <label class="label">Order<input type="number" class="field" wire:model="method.sort"></label>
                    <label class="flex items-center gap-2.5 text-sm font-medium h-11"><input type="checkbox" class="accent-teal w-4 h-4" wire:model="method.is_active"> Show on the payment page</label>
                </div>
                <div class="flex justify-end gap-2"><button type="button" class="btn btn-light" wire:click="$set('methodId', null)">Cancel</button><button class="btn btn-primary">Save</button></div>
            </form>
        </div>
    @endif
</div>
