<?php

namespace App\Http\Controllers;

use App\Mail\PaymentLinkMail;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Services\Payments\OrderService;
use App\Services\Payments\PayLink;
use App\Services\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The website payment page (medalbumin.com/pay). Students reach it from the emailed
 * personal link, or while signed in on the website. Mobile-first and light: no
 * framework JavaScript, system fonts, inline CSS.
 */
class PayController extends Controller
{
    public const DEFAULT_REVIEW_HOURS = 'We usually check payments within 1–3 hours, every day from 8:00 to 22:00.';

    public function __construct(private readonly OrderService $orders) {}

    /** The student this page is for: from the emailed link, else the signed-in student. */
    private function payer(Request $request): ?User
    {
        $id = $request->session()->get(PayLink::SESSION_KEY);
        $user = $id ? User::query()->find($id) : $request->user();

        return $user && ! $user->is_staff && ! $user->is_guest && ! $user->isSuspended() ? $user : null;
    }

    /** Opening the emailed link: checks the signature, then remembers the student for this page only. */
    public function fromLink(Request $request, int $user): Response
    {
        if (! URL::hasCorrectSignature($request)) {
            return response()->view('pay.link-invalid', ['expired' => false], 403);
        }
        if (! URL::signatureHasNotExpired($request)) {
            return response()->view('pay.link-invalid', ['expired' => true], 403);
        }
        $model = User::query()->find($user);
        if (! $model || $model->is_staff || $model->is_guest) {
            return response()->view('pay.link-invalid', ['expired' => false], 403);
        }

        $request->session()->regenerate();
        $request->session()->put(PayLink::SESSION_KEY, $model->id);

        return redirect()->route('pay.show');
    }

    public function show(Request $request, SubscriptionService $subs): View|RedirectResponse
    {
        $user = $this->payer($request);
        if (! $user) {
            return redirect()->route('pay.new-link');
        }

        $plans = Plan::query()->active()->where('price', '>', 0)->get();
        $order = $user->orders()->with(['plan', 'method'])->whereIn('status', [Order::PENDING, Order::AWAITING, Order::REJECTED])->latest('id')->first();

        $wanted = $plans->firstWhere('id', (int) $request->query('plan')) ?? $order?->plan ?? $plans->first();
        if ($wanted && $plans->contains('id', $wanted->id) && (! $order || $order->isOpen())) {
            $order = $this->orders->openFor($user, $wanted)->load(['plan', 'method']);
        }

        return view('pay.show', [
            'user' => $user,
            'plans' => $plans,
            'order' => $order,
            'methods' => PaymentMethod::query()->active()->get(),
            'until' => $subs->premiumUntil($user),
            'lastApproved' => $user->orders()->where('status', Order::APPROVED)->latest('approved_at')->first(),
            'reviewHours' => (string) (Setting::get('payment_review_hours') ?: self::DEFAULT_REVIEW_HOURS),
            'fromLink' => (bool) $request->session()->get(PayLink::SESSION_KEY),
        ]);
    }

    public function submit(Request $request): RedirectResponse
    {
        $user = $this->payer($request);
        abort_unless($user, 403);

        $data = $request->validate([
            'order' => ['required', 'string', 'max:12'],
            'payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')->where('is_active', true)],
            'transaction_number' => ['nullable', 'string', 'max:100'],
            // Images only, at most 5 MB. Stored on the private disk.
            'screenshot' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'payment_method_id.required' => 'Choose how you paid.',
            'screenshot.image' => 'The screenshot must be a picture (JPG, PNG or WebP).',
            'screenshot.mimes' => 'The screenshot must be a picture (JPG, PNG or WebP).',
            'screenshot.max' => 'The screenshot must be 5 MB or smaller.',
        ]);

        // The order comes from the server, never from the form; the code only guards against an old tab.
        $order = $user->orders()->whereIn('status', [Order::AWAITING, Order::REJECTED])->latest('id')->first();
        if (! $order || $order->code !== $data['order']) {
            return redirect()->route('pay.show')->withErrors(['order' => 'This page was out of date. Check the details below and send again.']);
        }

        $this->orders->submit($order, PaymentMethod::query()->findOrFail($data['payment_method_id']), $data['transaction_number'] ?? null, $request->file('screenshot'));

        return redirect()->route('pay.show')->with('status', 'Thanks! Your payment was sent for review.');
    }

    /** The student's own screenshot (private disk). Admins use the admin route. */
    public function screenshot(Request $request, Order $order): Response
    {
        $user = $this->payer($request);
        abort_unless($user && $order->user_id === $user->id, 404);
        abort_unless($order->screenshot_path && Storage::disk('local')->exists($order->screenshot_path), 404);

        return Storage::disk('local')->response($order->screenshot_path, headers: ['Cache-Control' => 'private, max-age=600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function newLinkForm(): View
    {
        return view('pay.new-link', ['telegram' => app(\App\Services\Telegram\TelegramLogin::class)->isConfigured()]);
    }

    /** Always answers the same way, so nobody can find out which emails have accounts. */
    public function sendNewLink(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:190']]);
        $user = User::query()->where('email', Str::lower(trim($data['email'])))
            ->where('is_staff', false)->where('is_guest', false)->whereNotNull('email_verified_at')->first();

        if ($user && ! $user->isSuspended()) {
            Mail::to($user->email)->send(new PaymentLinkMail($user, 'new_link'));
        }

        return redirect()->route('pay.new-link')->with('status', 'If that email has a MedAlbumin account, a new link is on its way. It works for 7 days.');
    }

    /** Leave the payment page on this browser (only clears the emailed-link session). */
    public function leave(Request $request): RedirectResponse
    {
        $request->session()->forget(PayLink::SESSION_KEY);

        return redirect()->route('pay.new-link');
    }
}
