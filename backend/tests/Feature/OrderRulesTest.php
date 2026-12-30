<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Order rules that hold whatever page or button calls them. */
class OrderRulesTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;

    private PaymentMethod $cbe;

    private PaymentMethod $telebirr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent(false);
        Storage::fake('local');
        $this->plan = Plan::query()->where('slug', 'semester')->first();
        $this->plan->update(['price' => 899, 'is_active' => true]);
        $this->cbe = PaymentMethod::query()->create(['name' => 'CBE', 'account_name' => 'MedAlbumin PLC', 'account_number' => '1000123456789']);
        $this->telebirr = PaymentMethod::query()->create(['name' => 'Telebirr', 'account_name' => 'MedAlbumin', 'account_number' => '0911000000']);
    }

    private function orders(): OrderService
    {
        return app(OrderService::class);
    }

    private function newStudent(): User
    {
        return User::query()->forceCreate(['name' => 'Hana', 'email' => 'hana'.random_int(1, 999999).'@example.com', 'email_verified_at' => now()]);
    }

    public function test_amount_and_code_come_from_the_server(): void
    {
        $user = $this->newStudent();
        $order = $this->orders()->openFor($user, $this->plan);

        $this->assertSame(Order::AWAITING, $order->status);
        $this->assertSame('899.00', $order->amount);
        $this->assertMatchesRegularExpression('/^MA-[2-9A-HJKMNP-Z]{6}$/', $order->code);
        // Opening the page again reuses the order; no duplicates.
        $this->assertSame($order->id, $this->orders()->openFor($user, $this->plan)->id);

        // A price change before paying is picked up at submission.
        $this->plan->update(['price' => 950]);
        $order = $this->orders()->submit($order, $this->cbe, ' ft 12ab 9 ', null);
        $this->assertSame('950.00', $order->amount);
        $this->assertSame('FT12AB9', $order->transaction_number);
        $this->assertSame(Order::PENDING, $order->status);
    }

    public function test_a_transaction_number_or_screenshot_is_required(): void
    {
        $order = $this->orders()->openFor($this->newStudent(), $this->plan);
        $this->expectException(ValidationException::class);
        $this->orders()->submit($order, $this->cbe, '   ', null);
    }

    public function test_duplicate_transaction_number_is_refused_by_the_database(): void
    {
        $a = $this->orders()->submit($this->orders()->openFor($this->newStudent(), $this->plan), $this->cbe, 'FT123', null);

        // Same method + same number (after normalising) on another order: refused.
        try {
            $this->orders()->submit($this->orders()->openFor($this->newStudent(), $this->plan), $this->cbe, ' ft 123 ', null);
            $this->fail('Duplicate accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('transaction_number', $e->errors());
        }

        // Even a raw write that skips the service hits the unique index.
        $b = $this->orders()->openFor($this->newStudent(), $this->plan);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('orders')->where('id', $b->id)->update(['tx_key' => $a->tx_key]);
    }

    public function test_same_number_on_another_method_or_after_rejection_is_allowed(): void
    {
        $admin = $this->superAdmin();
        $a = $this->orders()->submit($this->orders()->openFor($this->newStudent(), $this->plan), $this->cbe, 'TX1', null);
        $b = $this->orders()->submit($this->orders()->openFor($this->newStudent(), $this->plan), $this->telebirr, 'TX1', null);
        $this->assertSame(Order::PENDING, $b->status);

        // Once A is rejected its number is free again.
        $this->orders()->reject($a, $admin, 'Wrong amount sent');
        $c = $this->orders()->submit($this->orders()->openFor($this->newStudent(), $this->plan), $this->cbe, 'TX1', null);
        $this->assertSame(Order::PENDING, $c->status);
    }

    public function test_approval_is_one_transaction_and_safe_twice(): void
    {
        $admin = $this->superAdmin();
        $user = $this->newStudent();
        $order = $this->orders()->submit($this->orders()->openFor($user, $this->plan), $this->cbe, 'FT777', null);

        $first = $this->orders()->approve($order, $admin);
        $second = $this->orders()->approve($order->fresh(), $admin);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, $user->subscriptions()->count());
        $order->refresh();
        $this->assertSame(Order::APPROVED, $order->status);
        $this->assertSame($admin->id, $order->reviewed_by);
        $this->assertNotNull($order->approved_at);
        $this->assertTrue($user->fresh()->isPremium());
        $this->assertSame(1, $order->events()->where('action', 'approved')->where('actor_id', $admin->id)->count());

        // An approved order can't be rejected afterwards.
        $this->expectException(ValidationException::class);
        $this->orders()->reject($order, $admin, 'Changed my mind');
    }

    public function test_reject_needs_a_reason_and_the_student_can_resubmit(): void
    {
        $admin = $this->superAdmin();
        $order = $this->orders()->submit($this->orders()->openFor($this->newStudent(), $this->plan), $this->cbe, 'FT1', UploadedFile::fake()->image('pay.jpg'));

        try {
            $this->orders()->reject($order, $admin, ' ');
            $this->fail('Rejected without a reason');
        } catch (ValidationException) {
        }

        $order = $this->orders()->reject($order, $admin, 'Screenshot is unreadable');
        $this->assertSame(Order::REJECTED, $order->status);
        $this->assertNull($order->tx_key);
        $this->assertDatabaseHas('order_events', ['order_id' => $order->id, 'action' => 'rejected', 'actor_id' => $admin->id, 'note' => 'Screenshot is unreadable']);

        $order = $this->orders()->submit($order, $this->cbe, 'FT1', null);
        $this->assertSame(Order::PENDING, $order->status);
        $this->assertNull($order->reject_reason);
        $this->assertNotNull($order->screenshot_path); // kept from the first try
        $this->assertDatabaseHas('order_events', ['order_id' => $order->id, 'action' => 'resubmitted']);
    }

    public function test_a_pending_order_cannot_be_submitted_again(): void
    {
        $order = $this->orders()->submit($this->orders()->openFor($this->newStudent(), $this->plan), $this->cbe, 'FT9', null);
        $this->expectException(ValidationException::class);
        $this->orders()->submit($order, $this->cbe, 'FT10', null);
    }
}
