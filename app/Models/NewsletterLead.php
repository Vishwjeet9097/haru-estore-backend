<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class NewsletterLead extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'external_id', 'name', 'email', 'source', 'consent_18_plus',
        'marketing_consent', 'unlocked_product', 'date_label',
    ];

    protected function casts(): array
    {
        return [
            'consent_18_plus' => 'boolean',
            'marketing_consent' => 'boolean',
        ];
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'name' => $this->name,
            'email' => $this->email,
            'source' => $this->source,
            'consent18Plus' => (bool) $this->consent_18_plus,
            'marketingConsent' => (bool) $this->marketing_consent,
            'unlockedProduct' => $this->unlocked_product,
            'createdAt' => $this->date_label,
        ];
    }
}
