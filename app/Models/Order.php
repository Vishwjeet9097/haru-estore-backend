<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'external_id', 'order_number', 'user_id', 'customer_name', 'customer_email',
        'is_guest', 'is_demo', 'subtotal', 'discount', 'coupon_code', 'gst_amount',
        'total', 'gstin', 'company_name', 'billing_state', 'payment_method',
        'razorpay_payment_id', 'razorpay_order_id', 'status', 'order_type', 'marketing_consent',
    ];

    protected function casts(): array
    {
        return [
            'is_guest' => 'boolean',
            'is_demo' => 'boolean',
            'marketing_consent' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function downloads(): HasMany
    {
        return $this->hasMany(DownloadGrant::class);
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'orderNumber' => $this->order_number,
            'createdAt' => $this->created_at?->toIso8601String() ?? now()->toIso8601String(),
            'customerName' => $this->customer_name,
            'customerEmail' => $this->customer_email,
            'isGuest' => (bool) $this->is_guest,
            'isDemo' => (bool) $this->is_demo,
            'items' => $this->items->map(fn (OrderItem $item) => [
                'productId' => $item->product_external_id,
                'title' => $item->title,
                'price' => (int) $item->price,
                'quantity' => (int) $item->quantity,
                'format' => $item->format,
            ])->values()->all(),
            'subtotal' => (int) $this->subtotal,
            'discount' => (int) $this->discount,
            'couponCode' => $this->coupon_code,
            'gstAmount' => (int) $this->gst_amount,
            'total' => (int) $this->total,
            'gstin' => $this->gstin,
            'companyName' => $this->company_name,
            'billingState' => $this->billing_state,
            'paymentMethod' => $this->payment_method,
            'razorpayPaymentId' => $this->razorpay_payment_id ?? '',
            'razorpayOrderId' => $this->razorpay_order_id ?? '',
            'status' => $this->status,
            'orderType' => $this->order_type ?: 'paid',
            'marketingConsent' => (bool) ($this->marketing_consent ?? false),
            'downloads' => $this->downloads->map(fn (DownloadGrant $g) => $g->toApiArray())->values()->all(),
        ];
    }
}
