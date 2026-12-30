<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/** Makes the key pair that signs web-app push notifications. Run once, then keep the keys. */
class VapidKeys extends Command
{
    protected $signature = 'medalbumin:vapid-keys';

    protected $description = 'Generate VAPID keys for web app push notifications (put them in .env)';

    public function handle(): int
    {
        try {
            $keys = VAPID::createVapidKeys();
        } catch (\Throwable $e) {
            // Windows PHP builds often lack openssl.cnf for EC keys. Node makes the same pair:
            $this->error('PHP could not make the keys here ('.$e->getMessage().'). Run this instead and use its two values:');
            $this->line("node -e \"const e=require('crypto').createECDH('prime256v1');e.generateKeys();console.log('VAPID_PUBLIC_KEY='+e.getPublicKey('base64url')+'\\nVAPID_PRIVATE_KEY='+e.getPrivateKey('base64url'))\"");

            return self::FAILURE;
        }
        $this->line('Add these lines to .env (keep the private key secret; changing the keys signs every browser out of push):');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);

        return self::SUCCESS;
    }
}
