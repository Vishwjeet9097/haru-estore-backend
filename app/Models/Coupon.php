<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = ['code', 'discount_percent', 'min_order', 'description', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function toApiArray(): array
    {
        return [
            'code' => $this->code,
            'discountPercent' => (int) $this->discount_percent,
            'minOrder' => (int) $this->min_order,
            'description' => $this->description,
            'active' => (bool) $this->active,
        ];
    }
}
