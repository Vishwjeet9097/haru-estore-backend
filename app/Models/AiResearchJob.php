<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AiResearchJob extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'job_uuid',
        'type',
        'product_id',
        'pdf_filename',
        'status',
        'current_step',
        'total_steps',
        'step_label',
        'progress_percent',
        'country',
        'language',
        'season',
        'min_price_inr',
        'manual_competitors',
        'payload',
        'result',
        'error_message',
        'attempts',
        'estimated_cost_inr',
        'locked_at',
        'completed_at',
        'cancelled_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'current_step' => 'integer',
            'total_steps' => 'integer',
            'progress_percent' => 'integer',
            'min_price_inr' => 'integer',
            'manual_competitors' => 'array',
            'payload' => 'array',
            'result' => 'array',
            'attempts' => 'integer',
            'estimated_cost_inr' => 'float',
            'locked_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function toApiArray(): array
    {
        return [
            'jobUuid' => $this->job_uuid,
            'type' => $this->type,
            'productId' => $this->product_id,
            'pdfFilename' => $this->pdf_filename,
            'status' => $this->status,
            'currentStep' => (int) $this->current_step,
            'totalSteps' => (int) $this->total_steps,
            'stepLabel' => $this->step_label,
            'progressPercent' => (int) $this->progress_percent,
            'country' => $this->country,
            'language' => $this->language,
            'season' => $this->season,
            'minPriceInr' => (int) $this->min_price_inr,
            'manualCompetitors' => $this->manual_competitors ?? [],
            'result' => $this->result,
            'errorMessage' => $this->error_message,
            'attempts' => (int) $this->attempts,
            'estimatedCostInr' => round((float) $this->estimated_cost_inr, 2),
            'completedAt' => $this->completed_at?->toIso8601String(),
            'cancelledAt' => $this->cancelled_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
