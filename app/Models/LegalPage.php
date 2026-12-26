<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LegalPage extends Model
{
    protected $fillable = ['slug', 'title', 'sections'];

    protected function casts(): array
    {
        return ['sections' => 'array'];
    }

    public function toApiArray(): array
    {
        return [
            'slug' => $this->slug,
            'title' => $this->title,
            'sections' => $this->sections ?? [],
        ];
    }
}
