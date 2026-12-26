<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ActivityLog extends Model
{
    use SoftDeletes;
    protected $fillable = ['external_id', 'actor', 'action', 'timestamp_label'];

    public function toApiArray(): array
    {
        return [
            'id' => $this->external_id,
            'actor' => $this->actor,
            'action' => $this->action,
            'timestamp' => $this->timestamp_label,
        ];
    }

    public static function record(string $actor, string $action): self
    {
        return self::create([
            'external_id' => 'act-' . time() . '-' . substr(bin2hex(random_bytes(3)), 0, 5),
            'actor' => $actor,
            'action' => mb_substr($action, 0, 250),
            'timestamp_label' => now('Asia/Kolkata')->format('d M, H:i'),
        ]);
    }
}
