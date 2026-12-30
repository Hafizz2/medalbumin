<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Makes a ready-to-use account: a student (email + password, already confirmed) or an
 * admin (Super admin by default). Use it for your own admin, a test student, or the
 * App Review / Play "App access" demo account. Prints the password once.
 *
 *   php artisan medalbumin:create-account student@example.com --name="Test Student"
 *   php artisan medalbumin:create-account you@example.com --admin --name="Your Name"
 */
class CreateAccount extends Command
{
    protected $signature = 'medalbumin:create-account
        {email : Email to sign in with}
        {--name= : Full name}
        {--admin : Make a staff account for /admin}
        {--role=Super admin : Staff role (Super admin, Finance, Content editor, Support, Faculty)}
        {--password= : Password (a strong one is generated if left out)}
        {--audience=medical : Study category for a student (resident, medical, highschool)}';

    protected $description = 'Create a student or admin account with email + password';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not a valid email.');

            return self::FAILURE;
        }
        if (User::withTrashed()->where('email', $email)->exists()) {
            $this->error('An account with this email already exists.');

            return self::FAILURE;
        }
        $admin = (bool) $this->option('admin');
        $password = (string) ($this->option('password') ?: Str::password(14, symbols: false));
        if (strlen($password) < 10) {
            $this->error('Use a password of at least 10 characters.');

            return self::FAILURE;
        }

        $user = User::query()->forceCreate([
            'name' => $this->option('name') ?: ($admin ? 'MedAlbumin admin' : 'MedAlbumin student'),
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Hash::make($password),
            'is_staff' => $admin,
            'audience' => $admin ? null : $this->option('audience'),
            'app_locale' => 'en',
            'content_locale' => 'en',
        ]);
        if ($admin) {
            $user->assignRole((string) $this->option('role'));
        }

        $this->info(($admin ? 'Admin' : 'Student').' account created.');
        $this->line('  Email:    '.$email);
        $this->line('  Password: '.$password);
        $this->line('  Sign in:  '.($admin ? url('/admin') : url('/app/login').' (or the phone app)'));
        $this->warn('Save the password now; it is not shown again.');

        return self::SUCCESS;
    }
}
