<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeletionRequest extends Model
{
    protected $fillable = ['external_id', 'user_id', 'name', 'email', 'reason', 'status', 'requested_at_label'];

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'name' => $this->name,
            'email' => $this->email,
            'reason' => $this->reason,
            'status' => $this->status,
            'requestedAt' => $this->requested_at_label,
        ];
    }
}
