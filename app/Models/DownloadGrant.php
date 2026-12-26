<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DownloadGrant extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'token', 'order_id', 'product_id', 'product_external_id', 'product_title',
        'format', 'file_size', 'expires_at', 'max_downloads', 'downloads_used', 'art',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function toApiArray(): array
    {
        return [
            'token' => $this->token,
            'productId' => $this->product_external_id,
            'productTitle' => $this->product_title,
            'format' => $this->format,
            'fileSize' => $this->file_size,
            'expiresAt' => $this->expires_at->toIso8601String(),
            'maxDownloads' => (int) $this->max_downloads,
            'downloadsUsed' => (int) $this->downloads_used,
            'art' => $this->art,
        ];
    }
}
