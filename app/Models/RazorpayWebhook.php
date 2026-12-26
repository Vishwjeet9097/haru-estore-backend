<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RazorpayWebhook extends Model
{
    protected $fillable = ['event_id', 'event', 'razorpay_order_id', 'payload', 'processed_at'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
