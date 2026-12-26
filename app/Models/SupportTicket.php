<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SupportTicket extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'external_id', 'subject', 'name', 'email', 'order_ref',
        'message', 'status', 'reply', 'follow_up_date', 'date_label',
    ];

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'subject' => $this->subject,
            'name' => $this->name,
            'email' => $this->email,
            'orderRef' => $this->order_ref,
            'message' => $this->message,
            'status' => $this->status,
            'reply' => $this->reply,
            'followUpDate' => $this->follow_up_date,
            'createdAt' => $this->date_label,
        ];
    }
}
