<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 120);
            $table->string('korean', 80)->nullable();
            $table->text('description')->nullable();
            $table->string('bg_class', 80)->default('bg-[#F8E7E4]');
            $table->string('art', 60)->default('planner-daily');
            $table->string('image_url', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('slug', 160)->unique();
            $table->string('product_key', 10)->nullable();
            $table->string('title', 200);
            $table->string('subtitle', 500)->default('');
            $table->string('category', 80)->index();
            $table->unsignedInteger('price')->default(0);
            $table->unsignedInteger('compare_at_price')->nullable();
            $table->unsignedInteger('sale_price')->nullable();
            $table->string('format', 120)->default('PDF (A4 + US Letter)');
            $table->string('file_size', 40)->default('0 MB');
            $table->unsignedInteger('pages')->default(1);
            $table->string('language', 80)->default('English');
            $table->string('age_group', 30)->nullable()->index();
            $table->json('skills')->nullable();
            $table->json('learning_outcomes')->nullable();
            $table->text('how_to_use')->nullable();
            $table->json('product_faqs')->nullable();
            $table->string('licence', 80)->default('Personal Use');
            $table->string('age_note', 255)->default('Buyers 18+');
            $table->string('image_url', 500)->nullable();
            $table->string('square_thumb_url', 500)->nullable();
            $table->string('banner_url', 500)->nullable();
            $table->string('portrait_banner_url', 500)->nullable();
            $table->string('social_poster_url', 500)->nullable();
            $table->json('gallery_urls')->nullable();
            $table->string('pdf_filename', 255)->nullable();
            $table->string('pdf_storage_path', 500)->nullable();
            $table->unsignedBigInteger('pdf_size_bytes')->nullable();
            $table->string('pdf_mime_type', 100)->nullable();
            $table->json('month_illustrations')->nullable();
            $table->boolean('has_real_pdf')->default(false);
            $table->json('pdf_sizes')->nullable();
            $table->json('preview_pages')->nullable();
            $table->string('short_description', 500)->nullable();
            $table->string('meta_title', 200)->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->string('image_alt', 255)->nullable();
            $table->boolean('is_new')->default(false)->index();
            $table->boolean('is_best_seller')->default(false)->index();
            $table->boolean('is_bundle')->default(false);
            $table->boolean('is_free')->default(false)->index();
            $table->boolean('is_demo')->default(false);
            $table->string('publish_status', 30)->default('draft')->index();
            $table->timestamp('scheduled_at')->nullable();
            $table->string('art', 60)->default('planner-daily');
            $table->string('accent_bg', 80)->default('bg-[#F3DFD6]');
            $table->text('description');
            $table->json('whats_included')->nullable();
            $table->json('tags')->nullable();
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author', 120);
            $table->string('author_email', 160)->nullable()->index();
            $table->unsignedTinyInteger('rating');
            $table->string('date_label', 40);
            $table->text('comment');
            $table->boolean('verified_buyer')->default(false);
            $table->boolean('approved')->default(false)->index();
            $table->boolean('reported')->default(false)->index();
            $table->string('report_reason', 255)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->unsignedTinyInteger('discount_percent');
            $table->unsignedInteger('min_order')->default(0);
            $table->string('description', 255)->default('');
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('product_reviews');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
