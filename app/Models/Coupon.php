<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Coupon extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'discount_percent',
        'min_order',
        'description',
        'active',
        'is_welcome',
        'starts_at',
        'ends_at',
        'usage_limit',
        'used_count',
        'per_user_limit',
        'applicable_product_ids',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'is_welcome' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
            'per_user_limit' => 'integer',
            'applicable_product_ids' => 'array',
        ];
    }

    public static function normalizeCode(?string $code): string
    {
        $clean = strtoupper(trim((string) $code));

        return preg_replace('/\s+/', '', $clean) ?? $clean;
    }

    /**
     * Evaluate coupon eligibility against authoritative cart data.
     *
     * @param  array<string, int>  $productSubtotals  Map of product external_id => effective price
     * @return array{ok: bool, status: int, reasonCode: string|null, error: string|null, discount: int, eligibleSubtotal: int}
     */
    public function evaluateForCart(int $subtotal, array $productSubtotals = [], ?int $userId = null): array
    {
        if ($this->trashed()) {
            return [
                'ok' => false,
                'status' => 410,
                'reasonCode' => 'deleted',
                'error' => "Coupon {$this->code} has been removed and is no longer valid.",
                'discount' => 0,
                'eligibleSubtotal' => 0,
            ];
        }

        if (! $this->active) {
            return [
                'ok' => false,
                'status' => 422,
                'reasonCode' => 'inactive',
                'error' => "Coupon {$this->code} is currently paused or inactive.",
                'discount' => 0,
                'eligibleSubtotal' => 0,
            ];
        }

        $now = Carbon::now('Asia/Kolkata');
        if ($this->starts_at && $now->lt($this->starts_at)) {
            $startLabel = $this->starts_at->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A \I\S\T');

            return [
                'ok' => false,
                'status' => 422,
                'reasonCode' => 'not_started',
                'error' => "Coupon {$this->code} is not active yet. It starts on {$startLabel}.",
                'discount' => 0,
                'eligibleSubtotal' => 0,
            ];
        }

        if ($this->ends_at && $now->gt($this->ends_at)) {
            $endLabel = $this->ends_at->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A \I\S\T');

            return [
                'ok' => false,
                'status' => 422,
                'reasonCode' => 'expired',
                'error' => "Coupon {$this->code} expired on {$endLabel}.",
                'discount' => 0,
                'eligibleSubtotal' => 0,
            ];
        }

        if ($this->usage_limit !== null && (int) $this->used_count >= (int) $this->usage_limit) {
            return [
                'ok' => false,
                'status' => 422,
                'reasonCode' => 'usage_limit_reached',
                'error' => "Coupon {$this->code} has reached its maximum usage limit ({$this->usage_limit} uses).",
                'discount' => 0,
                'eligibleSubtotal' => 0,
            ];
        }

        if ($userId !== null && $this->is_welcome) {
            $hasPaidOrder = Order::where('user_id', $userId)
                ->where('status', 'paid')
                ->exists();
            if ($hasPaidOrder) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'reasonCode' => 'first_time_only',
                    'error' => "Welcome coupon {$this->code} is reserved for first-time buyers only.",
                    'discount' => 0,
                    'eligibleSubtotal' => 0,
                ];
            }
        }

        if ($userId !== null && ($this->per_user_limit !== null || $this->is_welcome)) {
            $maxPerUser = $this->is_welcome ? 1 : (int) $this->per_user_limit;
            $userUses = Order::where('user_id', $userId)
                ->where('coupon_code', $this->code)
                ->where('status', 'paid')
                ->count();
            if ($userUses >= $maxPerUser) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'reasonCode' => 'per_user_limit_reached',
                    'error' => "You have already used coupon {$this->code} the maximum number of times ({$maxPerUser}).",
                    'discount' => 0,
                    'eligibleSubtotal' => 0,
                ];
            }
        }

        $eligibleSubtotal = $subtotal;
        $allowedIds = is_array($this->applicable_product_ids)
            ? array_values(array_filter($this->applicable_product_ids, fn ($v) => is_string($v) && trim($v) !== ''))
            : [];

        if (! empty($allowedIds) && ! empty($productSubtotals)) {
            $eligibleSubtotal = 0;
            foreach ($productSubtotals as $pid => $price) {
                if (in_array($pid, $allowedIds, true)) {
                    $eligibleSubtotal += (int) $price;
                }
            }
            if ($eligibleSubtotal <= 0) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'reasonCode' => 'product_not_eligible',
                    'error' => "Coupon {$this->code} does not apply to the items in your bag.",
                    'discount' => 0,
                    'eligibleSubtotal' => 0,
                ];
            }
        }

        if ($subtotal < (int) $this->min_order) {
            $needed = (int) $this->min_order - $subtotal;

            return [
                'ok' => false,
                'status' => 422,
                'reasonCode' => 'min_order',
                'error' => "Minimum order for {$this->code} is ₹{$this->min_order}. Add ₹{$needed} more to use it.",
                'discount' => 0,
                'eligibleSubtotal' => $eligibleSubtotal,
            ];
        }

        $discount = (int) round(($eligibleSubtotal * (int) $this->discount_percent) / 100);
        $discount = max(0, min($discount, $subtotal));

        return [
            'ok' => true,
            'status' => 200,
            'reasonCode' => null,
            'error' => null,
            'discount' => $discount,
            'eligibleSubtotal' => $eligibleSubtotal,
        ];
    }

    public function toApiArray(): array
    {
        $now = Carbon::now('Asia/Kolkata');

        return [
            'code' => $this->code,
            'discountPercent' => (int) $this->discount_percent,
            'minOrder' => (int) $this->min_order,
            'description' => $this->description,
            'active' => (bool) $this->active,
            'isWelcome' => (bool) ($this->is_welcome ?? false),
            'startsAt' => $this->starts_at?->toIso8601String(),
            'endsAt' => $this->ends_at?->toIso8601String(),
            'usageLimit' => $this->usage_limit,
            'usedCount' => (int) ($this->used_count ?? 0),
            'perUserLimit' => $this->per_user_limit,
            'applicableProductIds' => is_array($this->applicable_product_ids) ? array_values($this->applicable_product_ids) : [],
            'isExpired' => $this->ends_at ? $now->gt($this->ends_at) : false,
            'isScheduled' => $this->starts_at ? $now->lt($this->starts_at) : false,
        ];
    }
}
