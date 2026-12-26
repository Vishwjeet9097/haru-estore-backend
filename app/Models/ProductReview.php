<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductReview extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'external_id', 'product_id', 'user_id', 'author', 'author_email',
        'rating', 'date_label', 'comment', 'verified_buyer', 'approved',
        'reported', 'report_reason', 'is_demo',
    ];

    protected function casts(): array
    {
        return [
            'verified_buyer' => 'boolean',
            'approved' => 'boolean',
            'reported' => 'boolean',
            'is_demo' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'author' => $this->author,
            'authorEmail' => $this->author_email,
            'rating' => (int) $this->rating,
            'date' => $this->date_label,
            'comment' => $this->comment,
            'verifiedBuyer' => (bool) $this->verified_buyer,
            'approved' => (bool) $this->approved,
            'reported' => (bool) $this->reported,
            'reportReason' => $this->report_reason,
            'isDemo' => (bool) $this->is_demo,
        ];
    }
}
