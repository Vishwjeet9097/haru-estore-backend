<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmCustomer extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'external_id', 'name', 'email', 'segment', 'tags', 'notes',
        'orders_count', 'lifetime_spend', 'last_active', 'newsletter_consent',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'newsletter_consent' => 'boolean',
        ];
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'name' => $this->name,
            'email' => $this->email,
            'segment' => $this->segment,
            'tags' => $this->tags ?? [],
            'notes' => $this->notes ?? '',
            'ordersCount' => (int) $this->orders_count,
            'lifetimeSpend' => (int) $this->lifetime_spend,
            'lastActive' => $this->last_active ?? '',
            'newsletterConsent' => (bool) $this->newsletter_consent,
        ];
    }
}
