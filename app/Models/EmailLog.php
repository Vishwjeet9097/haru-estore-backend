<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmailLog extends Model
{
    use SoftDeletes;
    protected $fillable = ['external_id', 'to', 'subject', 'category', 'body_preview', 'sent_at_label'];

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'to' => $this->to,
            'subject' => $this->subject,
            'category' => $this->category,
            'bodyPreview' => $this->body_preview,
            'sentAt' => $this->sent_at_label,
        ];
    }
}
