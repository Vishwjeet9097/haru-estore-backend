<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Faq extends Model
{
    protected $fillable = ['external_id', 'question', 'answer', 'category', 'sort_order'];

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'question' => $this->question,
            'answer' => $this->answer,
            'category' => $this->category,
        ];
    }
}
