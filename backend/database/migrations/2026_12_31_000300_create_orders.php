<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manual payments on the website: the student picks a method (CBE, Telebirr, …),
 * pays the exact amount with the order code, then submits the transaction number
 * or a screenshot. An admin approves or rejects it.
 *
 * orders.tx_key holds "method|NUMBER" only while the order is pending_review or
 * approved, and is NULL otherwise. Its unique index makes the database refuse the
 * same transaction number on two live orders, even for simultaneous requests
 * (MySQL has no partial unique indexes, and NULLs never collide).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);                    // "CBE", "Telebirr"
            $table->string('account_name', 120)->nullable();
            $table->string('account_number', 60)->nullable();
            $table->string('instructions', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();          // short code the student puts in the transfer note
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 10, 2);              // always set by the server from the plan
            $table->string('currency', 3)->default('ETB');
            $table->string('status', 20)->default('awaiting_payment'); // awaiting_payment|pending_review|approved|rejected
            $table->string('transaction_number', 100)->nullable();     // normalised: no spaces, upper case
            $table->string('tx_key', 140)->nullable()->unique();
            $table->string('screenshot_path')->nullable(); // private disk
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'submitted_at']);
            $table->index(['user_id', 'status']);
        });

        // Who did what to an order, when and why (approve, reject, resubmit…).
        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->string('note', 500)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['order_id', 'created_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('pay_link_sent_at')->nullable();
            $table->timestamp('free_done_reminded_at')->nullable();
        });

        // Bank accounts entered earlier in Admin → Settings become payment methods.
        $banks = DB::table('settings')->where('key', 'bank_accounts')->value('value');
        foreach (array_values((array) json_decode((string) $banks, true)) as $i => $b) {
            if (! empty($b['bank'])) {
                DB::table('payment_methods')->insert([
                    'name' => mb_substr((string) $b['bank'], 0, 60),
                    'account_name' => isset($b['account_name']) ? mb_substr((string) $b['account_name'], 0, 120) : null,
                    'account_number' => isset($b['account_number']) ? mb_substr((string) $b['account_number'], 0, 60) : null,
                    'sort' => $i,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pay_link_sent_at', 'free_done_reminded_at']);
        });
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('payment_methods');
    }
};
