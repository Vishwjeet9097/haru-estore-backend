<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_posts', function (Blueprint $table) {
            if (! Schema::hasColumn('journal_posts', 'status')) {
                $table->string('status', 20)->default('published')->index()->after('published');
            }
            if (! Schema::hasColumn('journal_posts', 'scheduled_at')) {
                $table->timestamp('scheduled_at')->nullable()->index()->after('status');
            }
            if (! Schema::hasColumn('journal_posts', 'linked_product_ids')) {
                $table->json('linked_product_ids')->nullable()->after('body');
            }
            if (! Schema::hasColumn('journal_posts', 'cover_suggestion')) {
                $table->text('cover_suggestion')->nullable()->after('image_url');
            }
            if (! Schema::hasColumn('journal_posts', 'image_alt')) {
                $table->string('image_alt', 255)->nullable()->after('cover_suggestion');
            }
            if (! Schema::hasColumn('journal_posts', 'keywords_used')) {
                $table->json('keywords_used')->nullable()->after('meta_description');
            }
            if (! Schema::hasColumn('journal_posts', 'faqs')) {
                $table->json('faqs')->nullable()->after('keywords_used');
            }
            if (! Schema::hasColumn('journal_posts', 'internal_links')) {
                $table->json('internal_links')->nullable()->after('faqs');
            }
            if (! Schema::hasColumn('journal_posts', 'target_country')) {
                $table->string('target_country', 60)->default('WORLDWIDE')->after('internal_links');
            }
            if (! Schema::hasColumn('journal_posts', 'views_count')) {
                $table->unsignedInteger('views_count')->default(0)->after('target_country');
            }
            if (! Schema::hasColumn('journal_posts', 'reads_completed_count')) {
                $table->unsignedInteger('reads_completed_count')->default(0)->after('views_count');
            }
            if (! Schema::hasColumn('journal_posts', 'ad_clicks_count')) {
                $table->unsignedInteger('ad_clicks_count')->default(0)->after('reads_completed_count');
            }
        });

        if (! Schema::hasTable('journal_post_versions')) {
            Schema::create('journal_post_versions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('journal_post_id')->index();
                $table->string('note', 160)->default('Saved draft');
                $table->json('snapshot');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_post_versions');
        Schema::table('journal_posts', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('journal_posts', 'status') ? 'status' : null,
                Schema::hasColumn('journal_posts', 'scheduled_at') ? 'scheduled_at' : null,
                Schema::hasColumn('journal_posts', 'linked_product_ids') ? 'linked_product_ids' : null,
                Schema::hasColumn('journal_posts', 'cover_suggestion') ? 'cover_suggestion' : null,
                Schema::hasColumn('journal_posts', 'image_alt') ? 'image_alt' : null,
                Schema::hasColumn('journal_posts', 'keywords_used') ? 'keywords_used' : null,
                Schema::hasColumn('journal_posts', 'faqs') ? 'faqs' : null,
                Schema::hasColumn('journal_posts', 'internal_links') ? 'internal_links' : null,
                Schema::hasColumn('journal_posts', 'target_country') ? 'target_country' : null,
                Schema::hasColumn('journal_posts', 'views_count') ? 'views_count' : null,
                Schema::hasColumn('journal_posts', 'reads_completed_count') ? 'reads_completed_count' : null,
                Schema::hasColumn('journal_posts', 'ad_clicks_count') ? 'ad_clicks_count' : null,
            ]);
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
