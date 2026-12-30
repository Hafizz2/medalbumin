<?php

namespace App\Services\Payments;

use App\Models\User;
use Illuminate\Support\Facades\URL;

/**
 * Personal links to the website payment page, sent by email. A link opens only that
 * student's payment page for 7 days; it never signs them in to the account itself.
 */
class PayLink
{
    public const DAYS = 7;

    public const SESSION_KEY = 'pay_user_id';

    public static function for(User $user): string
    {
        return URL::temporarySignedRoute('pay.link', now()->addDays(self::DAYS), ['user' => $user->id]);
    }
}
