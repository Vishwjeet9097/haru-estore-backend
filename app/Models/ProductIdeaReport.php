<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductIdeaReport extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'report_uuid',
        'job_uuid',
        'country',
        'language',
        'season',
        'ideas',
        'sources_summary',
        'confidence_note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'ideas' => 'array',
            'sources_summary' => 'array',
        ];
    }

    public function toApiArray(): array
    {
        return [
            'reportUuid' => $this->report_uuid,
            'jobUuid' => $this->job_uuid,
            'country' => $this->country,
            'language' => $this->language,
            'season' => $this->season,
            'ideas' => $this->ideas ?? [],
            'sourcesSummary' => $this->sources_summary ?? [],
            'confidenceNote' => $this->confidence_note,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
