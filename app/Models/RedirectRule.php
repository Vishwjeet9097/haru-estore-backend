<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RedirectRule extends Model
{
    protected $fillable = ['external_id', 'from_path', 'to_path', 'status_code'];

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'fromPath' => $this->from_path,
            'toPath' => $this->to_path,
            'statusCode' => (int) $this->status_code,
        ];
    }
}
