<?php

namespace Tests\Feature;

use App\Mail\VerificationCodeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DeleteAccountPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_is_deleted_with_a_code_sent_to_its_email(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'abebe@example.com']);

        $this->get('/delete-account')->assertOk()->assertSee('Email on your account')->assertDontSee('+251');
        $this->post('/delete-account/code', ['email' => ' Abebe@Example.com '])->assertRedirect()->assertSessionHas('status');

        $code = null;
        Mail::assertSent(VerificationCodeMail::class, function ($m) use (&$code) {
            $code = $m->code;

            return $m->purpose === 'delete' && $m->hasTo('abebe@example.com');
        });

        $this->post('/delete-account', ['code' => '000000', 'confirm' => '1'])->assertSessionHasErrors('code');
        $this->assertNotNull($user->fresh());

        $this->post('/delete-account', ['code' => $code, 'confirm' => '1'])->assertRedirect('/delete-account');
        $this->assertNull(User::query()->find($user->id));
    }

    public function test_unknown_email_gets_the_same_answer_and_no_mail(): void
    {
        Mail::fake();
        $staff = User::factory()->create(['email' => 'staff@example.com', 'is_staff' => true]);

        $this->post('/delete-account/code', ['email' => 'nobody@example.com'])->assertRedirect()->assertSessionHas('status');
        $this->post('/delete-account/code', ['email' => 'staff@example.com'])->assertRedirect()->assertSessionHas('status');

        Mail::assertNothingSent();
        $this->post('/delete-account', ['code' => '123456', 'confirm' => '1'])->assertSessionHasErrors('code');
        $this->assertNotNull($staff->fresh());
    }
}
