<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Faq extends Model
{
    use SoftDeletes;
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
