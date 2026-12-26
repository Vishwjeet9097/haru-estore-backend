<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_posts', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('slug', 160)->unique();
            $table->string('title', 200);
            $table->string('excerpt', 500);
            $table->string('category', 80);
            $table->string('read_time', 40);
            $table->string('published_at_label', 40);
            $table->string('author', 120);
            $table->string('art', 60)->default('planner-daily');
            $table->string('image_url', 500)->nullable();
            $table->json('body');
            $table->string('meta_title', 200)->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->boolean('published')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('question', 255);
            $table->text('answer');
            $table->string('category', 80);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('legal_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('title', 160);
            $table->json('sections');
            $table->timestamps();
        });

        Schema::create('seo_entries', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('page_key', 100);
            $table->string('slug', 160)->index();
            $table->string('meta_title', 200);
            $table->string('meta_description', 500);
            $table->string('canonical_url', 500);
            $table->string('og_image', 500)->nullable();
            $table->string('schema_type', 60)->default('Organization');
            $table->boolean('noindex')->default(false);
            $table->timestamps();
        });

        Schema::create('redirect_rules', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('from_path', 255)->unique();
            $table->string('to_path', 255);
            $table->unsignedSmallInteger('status_code')->default(301);
            $table->timestamps();
        });

        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('redirect_rules');
        Schema::dropIfExists('seo_entries');
        Schema::dropIfExists('legal_pages');
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('journal_posts');
    }
};
