<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'slug', 'name', 'korean', 'description', 'bg_class', 'art', 'image_url', 'sort_order',
    ];

    public function toApiArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'korean' => $this->korean ?? '',
            'description' => $this->description ?? '',
            'bgClass' => $this->bg_class,
            'art' => $this->art,
            'imageUrl' => $this->image_url,
        ];
    }
}
