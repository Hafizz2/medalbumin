<?php

namespace App\Events;

use App\Models\Order;
use App\Models\Subscription;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderApproved
{
    use Dispatchable, SerializesModels;

    public function __construct(public Order $order, public Subscription $subscription) {}
}
