<?php

namespace Tests\Feature;

use App\Livewire\Admin\Orders;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminOrdersTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;

    private PaymentMethod $cbe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContent(false);
        Storage::fake('local');
        $this->plan = Plan::query()->where('slug', 'semester')->first();
        $this->plan->update(['price' => 899, 'is_active' => true]);
        $this->cbe = PaymentMethod::query()->create(['name' => 'CBE', 'account_name' => 'MedAlbumin PLC', 'account_number' => '1000123456789', 'is_active' => true]);
    }

    private function submitted(string $tx = 'FT26286XK31', ?string $email = null): Order
    {
        $user = User::query()->forceCreate(['name' => 'Selam Bekele', 'email' => $email ?? 'selam'.random_int(1, 99999).'@example.com', 'phone' => $email ? '+2519'.random_int(10000000, 99999999) : '+251911223344', 'email_verified_at' => now()]);
        $orders = app(OrderService::class);

        return $orders->submit($orders->openFor($user, $this->plan), $this->cbe, $tx, UploadedFile::fake()->image('pay.jpg'));
    }

    private function staff(string $role): User
    {
        $u = User::query()->forceCreate(['name' => $role.' person', 'email' => str()->slug($role).random_int(1, 9999).'@test.local', 'password' => 'secret-password', 'is_staff' => true, 'two_factor_confirmed_at' => now()]);
        $u->assignRole($role);

        return $u;
    }

    public function test_students_and_other_staff_cannot_open_payment_orders(): void
    {
        $order = $this->submitted();

        // A student signed in on the website.
        $this->actingAs($order->user);
        $this->get('/admin/orders')->assertRedirect();
        $this->get(route('admin.orders.screenshot', $order))->assertRedirect();

        // Staff without "approve payments".
        $this->actingAs($this->staff('Content editor'));
        $this->get('/admin/orders')->assertForbidden();
        $this->get(route('admin.orders.screenshot', $order))->assertForbidden();

        // Finance can.
        $this->actingAs($this->staff('Finance'));
        $this->get('/admin/orders')->assertOk();
        $this->get(route('admin.orders.screenshot', $order))->assertOk();
    }

    public function test_pending_list_shows_what_the_payment_team_checks(): void
    {
        $order = $this->submitted();
        $this->actingAs($this->superAdmin());

        $this->get('/admin/orders')->assertOk()
            ->assertSee('Selam Bekele')->assertSee($order->user->email)->assertSee('+251911223344')
            ->assertSee('ETB 899.00')->assertSee('CBE')->assertSee('FT26286XK31')->assertSee($order->code)
            ->assertSee(route('admin.orders.screenshot', $order), false)
            ->assertSee('Confirm the money is in the account first.')
            ->assertSee('Approve')->assertSee('Reject');
    }

    public function test_approve_twice_gives_one_plan_and_logs_the_admin(): void
    {
        $order = $this->submitted();
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        Livewire::test(Orders::class)->call('approve', $order->id)->call('approve', $order->id);

        $order->refresh();
        $this->assertSame(Order::APPROVED, $order->status);
        $this->assertSame($admin->id, $order->reviewed_by);
        $this->assertSame(1, $order->user->subscriptions()->count());
        $this->assertTrue($order->user->isPremium());
    }

    public function test_reject_needs_a_reason(): void
    {
        $order = $this->submitted();
        $this->actingAs($this->superAdmin());

        Livewire::test(Orders::class)->call('startReject', $order->id)->set('reason', '')->call('reject')->assertHasErrors('reason');
        $this->assertSame(Order::PENDING, $order->fresh()->status);

        Livewire::test(Orders::class)->call('startReject', $order->id)->set('reason', 'Amount received was ETB 500.')->call('reject')->assertHasNoErrors();
        $this->assertSame('Amount received was ETB 500.', $order->fresh()->reject_reason);
        $this->assertSame(Order::REJECTED, $order->fresh()->status);
    }

    public function test_search_and_status_filters(): void
    {
        $a = $this->submitted('FTAAA111', 'first@example.com');
        $b = $this->submitted('FTBBB222', 'second@example.com');
        app(OrderService::class)->approve($b, $this->superAdmin());
        $this->actingAs($this->superAdmin());

        Livewire::test(Orders::class)->assertSee($a->code)->assertDontSee($b->code)
            ->set('status', 'approved')->assertSee($b->code)->assertDontSee($a->code)
            ->set('status', 'all')->set('q', 'ftbbb')->assertSee($b->code)->assertDontSee($a->code)
            ->set('q', 'first@')->assertSee($a->code)->assertDontSee($b->code)
            ->set('q', $b->code)->assertSee('second@example.com');
    }

    public function test_finance_manages_payment_methods_and_hours(): void
    {
        $this->actingAs($this->staff('Finance'));
        Livewire::test(Orders::class)
            ->call('editMethod')->set('method.name', 'Telebirr')->set('method.account_number', '0911000000')->call('saveMethod')->assertHasNoErrors()
            ->set('reviewHours', 'We check payments within 2 hours, 8:00–20:00.')->call('saveReviewHours')->assertHasNoErrors();

        $this->assertDatabaseHas('payment_methods', ['name' => 'Telebirr', 'account_number' => '0911000000', 'is_active' => true]);
        $this->assertSame('We check payments within 2 hours, 8:00–20:00.', \App\Models\Setting::get('payment_review_hours'));
    }
}
