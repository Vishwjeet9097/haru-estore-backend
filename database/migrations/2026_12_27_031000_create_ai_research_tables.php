<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_research_jobs')) {
            Schema::create('ai_research_jobs', function (Blueprint $table) {
                $table->id();
                $table->string('job_uuid', 64)->unique();
                $table->string('type', 40)->index(); // pdf_suggest | product_ideas
                $table->string('product_id', 100)->nullable()->index();
                $table->string('pdf_filename', 255)->nullable();
                $table->string('status', 30)->default('queued')->index(); // queued | running | completed | failed | cancelled
                $table->unsignedTinyInteger('current_step')->default(0);
                $table->unsignedTinyInteger('total_steps')->default(4);
                $table->string('step_label', 160)->default('Queued');
                $table->unsignedTinyInteger('progress_percent')->default(0);
                $table->string('country', 60)->default('WORLDWIDE');
                $table->string('language', 40)->default('en');
                $table->string('season', 80)->nullable();
                $table->unsignedInteger('min_price_inr')->default(49);
                $table->json('manual_competitors')->nullable();
                $table->json('payload')->nullable();
                $table->json('result')->nullable();
                $table->text('error_message')->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->decimal('estimated_cost_inr', 10, 4)->default(0);
                $table->timestamp('locked_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('ai_research_cache')) {
            Schema::create('ai_research_cache', function (Blueprint $table) {
                $table->id();
                $table->string('cache_key', 191)->unique();
                $table->string('provider', 40)->index();
                $table->json('response_json');
                $table->timestamp('expires_at')->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('api_usage_logs')) {
            Schema::create('api_usage_logs', function (Blueprint $table) {
                $table->id();
                $table->string('job_uuid', 64)->nullable()->index();
                $table->string('provider', 40)->index();
                $table->string('endpoint', 120);
                $table->string('status', 30)->index(); // ok | error | cached | skipped
                $table->decimal('cost_usd', 10, 6)->default(0);
                $table->decimal('cost_inr', 10, 4)->default(0);
                $table->json('meta')->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }

        if (! Schema::hasTable('product_idea_reports')) {
            Schema::create('product_idea_reports', function (Blueprint $table) {
                $table->id();
                $table->string('report_uuid', 64)->unique();
                $table->string('job_uuid', 64)->nullable()->index();
                $table->string('country', 60)->default('WORLDWIDE');
                $table->string('language', 40)->default('en');
                $table->string('season', 80)->nullable();
                $table->json('ideas');
                $table->json('sources_summary')->nullable();
                $table->text('confidence_note')->nullable();
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_idea_reports');
        Schema::dropIfExists('api_usage_logs');
        Schema::dropIfExists('ai_research_cache');
        Schema::dropIfExists('ai_research_jobs');
    }
};
