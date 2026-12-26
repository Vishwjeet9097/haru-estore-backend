<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SeoEntry extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'external_id', 'page_key', 'slug', 'meta_title', 'meta_description',
        'canonical_url', 'og_image', 'schema_type', 'noindex',
    ];

    protected function casts(): array
    {
        return ['noindex' => 'boolean'];
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'pageKey' => $this->page_key,
            'slug' => $this->slug,
            'metaTitle' => $this->meta_title,
            'metaDescription' => $this->meta_description,
            'canonicalUrl' => $this->canonical_url,
            'ogImage' => $this->og_image ?? '',
            'schemaType' => $this->schema_type,
            'noindex' => (bool) $this->noindex,
        ];
    }
}
