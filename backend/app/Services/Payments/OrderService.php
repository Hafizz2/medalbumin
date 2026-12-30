<?php

namespace App\Services\Payments;

use App\Events\OrderApproved;
use App\Events\OrderRejected;
use App\Events\OrderSubmitted;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\ContentAccess;
use App\Services\SubscriptionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Website orders paid by manual transfer. The amount always comes from the plan on
 * the server; nothing the browser sends can change it.
 */
class OrderService
{
    public const SCREENSHOT_DIR = 'order-screenshots';

    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly ContentAccess $access,
    ) {}

    /**
     * The student's order for this plan: the one waiting for review, else their open
     * (unpaid or rejected) order switched to this plan, else a new one.
     */
    public function openFor(User $user, Plan $plan): Order
    {
        abort_unless($plan->is_active && (float) $plan->price > 0, 404);

        return DB::transaction(function () use ($user, $plan) {
            User::query()->whereKey($user->id)->lockForUpdate()->first(); // one open order per student, even on double clicks

            $pending = $user->orders()->where('status', Order::PENDING)->latest('id')->first();
            if ($pending) {
                return $pending;
            }

            $open = $user->orders()->whereIn('status', [Order::AWAITING, Order::REJECTED])->latest('id')->first();
            if ($open) {
                if ($open->plan_id !== $plan->id) {
                    $open->update(['plan_id' => $plan->id, 'amount' => $plan->price, 'currency' => $plan->currency ?: 'ETB']);
                    $open->log('plan_changed', $user, null, ['plan_id' => $plan->id]);
                }

                return $open;
            }

            $order = $user->orders()->create([
                'code' => Order::newCode(),
                'plan_id' => $plan->id,
                'amount' => $plan->price,
                'currency' => $plan->currency ?: 'ETB',
                'status' => Order::AWAITING,
            ]);
            $order->log('created', $user);

            return $order;
        });
    }

    /** The student sends the transaction number and/or a screenshot. */
    public function submit(Order $order, PaymentMethod $method, ?string $transaction, ?UploadedFile $screenshot): Order
    {
        $number = Order::normalizeTransaction($transaction);
        if ($number === null && ! $screenshot) {
            throw ValidationException::withMessages(['transaction_number' => 'Enter the transaction number or attach a screenshot of the payment.']);
        }
        if (! PaymentMethod::query()->whereKey($method->id)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['payment_method_id' => 'Choose one of the payment methods shown.']);
        }

        $path = $screenshot?->store(self::SCREENSHOT_DIR.'/'.$order->user_id, 'local');

        try {
            $order = DB::transaction(function () use ($order, $method, $number, $path) {
                /** @var Order $order */
                $order = Order::query()->with('plan')->lockForUpdate()->findOrFail($order->id);
                if (! $order->isOpen()) {
                    throw ValidationException::withMessages(['transaction_number' => $order->status === Order::PENDING
                        ? 'This order is already waiting for review.'
                        : 'This order is already approved.']);
                }

                $old = $order->screenshot_path;
                $resubmit = $order->status === Order::REJECTED;
                $order->forceFill([
                    'payment_method_id' => $method->id,
                    'transaction_number' => $number,
                    'tx_key' => $number ? Order::txKey($method->id, $number) : null,
                    'screenshot_path' => $path ?? ($resubmit ? $old : null),
                    'amount' => $order->plan->price, // the price at the time of payment, from the server
                    'status' => Order::PENDING,
                    'submitted_at' => now(),
                    'reject_reason' => null,
                ])->save();
                $order->log($resubmit ? 'resubmitted' : 'submitted', $order->user, null, [
                    'method' => $method->name,
                    'transaction_number' => $number,
                    'screenshot' => (bool) $order->screenshot_path,
                ]);
                if ($path && $old && $old !== $path) {
                    DB::afterCommit(fn () => Storage::disk('local')->delete($old));
                }

                return $order;
            });
        } catch (QueryException $e) {
            $path && Storage::disk('local')->delete($path);
            if ($this->isDuplicate($e)) {
                throw ValidationException::withMessages(['transaction_number' => 'This transaction number was already used for another payment. Check the number, or contact support if you think this is a mistake.']);
            }
            throw $e;
        } catch (\Throwable $e) {
            $path && Storage::disk('local')->delete($path);
            throw $e;
        }

        OrderSubmitted::dispatch($order);

        return $order;
    }

    /** Safe to click twice: the second call returns the same subscription. */
    public function approve(Order $order, User $admin): Subscription
    {
        $result = DB::transaction(function () use ($order, $admin) {
            /** @var Order $order */
            $order = Order::query()->with(['plan', 'user'])->lockForUpdate()->findOrFail($order->id);
            if ($order->status === Order::APPROVED && $order->subscription) {
                return [$order->subscription, false, $order];
            }
            if ($order->status !== Order::PENDING) {
                throw ValidationException::withMessages(['order' => 'Only orders waiting for review can be approved.']);
            }

            $sub = $this->subscriptions->grant($order->user, $order->plan, 'payment');
            $order->forceFill([
                'status' => Order::APPROVED,
                'approved_at' => now(),
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'reject_reason' => null,
                'subscription_id' => $sub->id,
            ])->save();
            $order->log('approved', $admin, null, ['until' => $sub->ends_at->toIso8601String()]);

            return [$sub, true, $order];
        });

        [$sub, $changed, $order] = $result;
        $this->access->forget($order->user);
        if ($changed) {
            OrderApproved::dispatch($order, $sub);
        }

        return $sub;
    }

    public function reject(Order $order, User $admin, string $reason): Order
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Write a short reason. The student sees it.']);
        }

        $order = DB::transaction(function () use ($order, $admin, $reason) {
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->status !== Order::PENDING) {
                throw ValidationException::withMessages(['order' => 'Only orders waiting for review can be rejected.']);
            }
            $order->forceFill([
                'status' => Order::REJECTED,
                'tx_key' => null, // the number may be used again on the resubmission
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'reject_reason' => mb_substr($reason, 0, 500),
            ])->save();
            $order->log('rejected', $admin, $reason);

            return $order;
        });

        OrderRejected::dispatch($order);

        return $order;
    }

    private function isDuplicate(QueryException $e): bool
    {
        $code = (string) ($e->errorInfo[1] ?? '');

        // MySQL/MariaDB 1062, SQLite 19 / "UNIQUE constraint failed", Postgres 23505
        return $code === '1062' || ($e->errorInfo[0] ?? '') === '23000' || ($e->errorInfo[0] ?? '') === '23505'
            || str_contains($e->getMessage(), 'UNIQUE constraint failed');
    }
}
