<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiResearchJob;
use App\Models\Product;
use App\Models\ProductIdeaReport;
use App\Services\HaruResearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminResearchController extends Controller
{
    public function settings(HaruResearchService $service): JsonResponse
    {
        return response()->json($service->getSettings());
    }

    public function updateSettings(Request $request, HaruResearchService $service): JsonResponse
    {
        $data = $request->validate([
            'monthlyLimitInr' => ['required', 'numeric', 'min:0', 'max:500000'],
            'minPriceInr' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        return response()->json($service->updateSettings((float) $data['monthlyLimitInr'], (int) $data['minPriceInr']));
    }

    public function jobsIndex(): JsonResponse
    {
        $jobs = AiResearchJob::latest()
            ->limit(25)
            ->get()
            ->map(fn (AiResearchJob $j) => $j->toApiArray())
            ->values();

        return response()->json(['jobs' => $jobs]);
    }

    public function showJob(string $uuid): JsonResponse
    {
        $job = AiResearchJob::where('job_uuid', $uuid)->first();
        if (! $job) {
            return response()->json(['error' => 'Job not found.'], 404);
        }

        return response()->json(['job' => $job->toApiArray()]);
    }

    public function createPdfSuggestJob(Request $request, HaruResearchService $service): JsonResponse
    {
        $data = $request->validate([
            'pdfFilename' => ['nullable', 'string', 'max:255'],
            'productId' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:60'],
            'language' => ['nullable', 'string', 'max:40'],
            'minPriceInr' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'manualCompetitors' => ['nullable', 'array', 'max:30'],
            'manualCompetitors.*.title' => ['nullable', 'string', 'max:200'],
            'manualCompetitors.*.url' => ['nullable', 'string', 'max:500'],
            'manualCompetitors.*.price' => ['required', 'numeric', 'gt:0'],
            'manualCompetitors.*.currency' => ['nullable', 'string', 'max:8'],
        ]);

        $filename = $data['pdfFilename'] ?? null;
        if (! $filename && ! empty($data['productId'])) {
            $prod = Product::where('external_id', $data['productId'])->first();
            $filename = $prod?->pdf_filename;
        }
        if (! $filename) {
            return response()->json(['error' => 'Upload or select a PDF first to start AI Suggest.'], 422);
        }

        $settings = $service->getSettings();
        $job = AiResearchJob::create([
            'job_uuid' => 'job-' . Str::lower(Str::random(14)),
            'type' => 'pdf_suggest',
            'product_id' => $data['productId'] ?? null,
            'pdf_filename' => basename($filename),
            'status' => 'queued',
            'current_step' => 0,
            'total_steps' => 4,
            'step_label' => 'Queued — waiting to read PDF (Step 1/4)',
            'progress_percent' => 0,
            'country' => trim((string) ($data['country'] ?? 'WORLDWIDE')) ?: 'WORLDWIDE',
            'language' => trim((string) ($data['language'] ?? 'en')) ?: 'en',
            'min_price_inr' => (int) ($data['minPriceInr'] ?? $settings['minPriceInr']),
            'manual_competitors' => $data['manualCompetitors'] ?? [],
            'created_by' => $request->user()?->id,
        ]);

        return response()->json(['job' => $job->toApiArray()], 201);
    }

    public function createProductIdeasJob(Request $request, HaruResearchService $service): JsonResponse
    {
        $data = $request->validate([
            'country' => ['nullable', 'string', 'max:60'],
            'language' => ['nullable', 'string', 'max:40'],
            'season' => ['nullable', 'string', 'max:80'],
        ]);

        $settings = $service->getSettings();
        $job = AiResearchJob::create([
            'job_uuid' => 'job-' . Str::lower(Str::random(14)),
            'type' => 'product_ideas',
            'status' => 'queued',
            'current_step' => 0,
            'total_steps' => 3,
            'step_label' => 'Queued — gathering demand signals (Step 1/3)',
            'progress_percent' => 0,
            'country' => trim((string) ($data['country'] ?? 'WORLDWIDE')) ?: 'WORLDWIDE',
            'language' => trim((string) ($data['language'] ?? 'en')) ?: 'en',
            'season' => trim((string) ($data['season'] ?? 'All Year')) ?: 'All Year',
            'min_price_inr' => $settings['minPriceInr'],
            'created_by' => $request->user()?->id,
        ]);

        return response()->json(['job' => $job->toApiArray()], 201);
    }

    /**
     * Client-driven step worker (safe for shared hosting with no cron).
     * Acquires an atomic row lock so concurrent polls cannot overlap.
     */
    public function advanceJob(string $uuid, HaruResearchService $service): JsonResponse
    {
        $locked = DB::transaction(function () use ($uuid) {
            $job = AiResearchJob::where('job_uuid', $uuid)->lockForUpdate()->first();
            if (! $job) {
                return ['error' => 'Job not found.', 'status' => 404];
            }
            if (in_array($job->status, ['completed', 'cancelled', 'failed'], true)) {
                return ['job' => $job, 'skip' => true];
            }
            // Prevent overlap unless lock is stale (> 60s)
            if ($job->locked_at && $job->locked_at->gt(Carbon::now()->subSeconds(60))) {
                return ['job' => $job, 'skip' => true];
            }
            $job->status = 'running';
            $job->locked_at = Carbon::now();
            $job->save();

            return ['job' => $job, 'skip' => false];
        });

        if (isset($locked['error'])) {
            return response()->json(['error' => $locked['error']], $locked['status']);
        }
        if ($locked['skip']) {
            return response()->json(['job' => $locked['job']->toApiArray()]);
        }

        $updated = $service->runNextStep($locked['job']);

        return response()->json(['job' => $updated->toApiArray()]);
    }

    public function retryJob(string $uuid): JsonResponse
    {
        $job = AiResearchJob::where('job_uuid', $uuid)->first();
        if (! $job) {
            return response()->json(['error' => 'Job not found.'], 404);
        }
        if ($job->status === 'completed') {
            return response()->json(['job' => $job->toApiArray()]);
        }
        $job->status = 'queued';
        $job->error_message = null;
        $job->locked_at = null;
        $job->step_label = 'Retrying step ' . ($job->current_step + 1) . "/{$job->total_steps}…";
        $job->save();

        return response()->json(['job' => $job->toApiArray()]);
    }

    public function cancelJob(string $uuid): JsonResponse
    {
        $job = AiResearchJob::where('job_uuid', $uuid)->first();
        if (! $job) {
            return response()->json(['error' => 'Job not found.'], 404);
        }
        $job->status = 'cancelled';
        $job->cancelled_at = Carbon::now();
        $job->locked_at = null;
        $job->step_label = 'Cancelled by admin';
        $job->save();

        return response()->json(['job' => $job->toApiArray()]);
    }

    public function reportsIndex(): JsonResponse
    {
        $reports = ProductIdeaReport::latest()
            ->limit(25)
            ->get()
            ->map(fn (ProductIdeaReport $r) => $r->toApiArray())
            ->values();

        return response()->json(['reports' => $reports]);
    }

    public function deleteReport(string $uuid): JsonResponse
    {
        ProductIdeaReport::where('report_uuid', $uuid)->delete();

        return response()->json(['ok' => true]);
    }
}
