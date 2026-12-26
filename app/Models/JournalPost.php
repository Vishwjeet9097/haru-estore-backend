<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JournalPost extends Model
{
    protected $fillable = [
        'external_id', 'slug', 'title', 'excerpt', 'category', 'read_time',
        'published_at_label', 'author', 'art', 'image_url', 'body',
        'meta_title', 'meta_description', 'published',
    ];

    protected function casts(): array
    {
        return [
            'body' => 'array',
            'published' => 'boolean',
        ];
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'slug' => $this->slug,
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'category' => $this->category,
            'readTime' => $this->read_time,
            'publishedAt' => $this->published_at_label,
            'author' => $this->author,
            'art' => $this->art,
            'imageUrl' => $this->image_url,
            'body' => $this->body ?? [],
            'metaTitle' => $this->meta_title,
            'metaDescription' => $this->meta_description,
        ];
    }
}
