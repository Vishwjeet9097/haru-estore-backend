<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $softDeleteTables = [
        'users',
        'categories',
        'products',
        'product_reviews',
        'coupons',
        'orders',
        'order_items',
        'download_grants',
        'razorpay_webhooks',
        'crm_customers',
        'newsletter_leads',
        'support_tickets',
        'email_logs',
        'deletion_requests',
        'activity_logs',
        'journal_posts',
        'faqs',
        'legal_pages',
        'seo_entries',
        'redirect_rules',
        'site_settings',
    ];

    public function up(): void
    {
        foreach ($this->softDeleteTables as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'deleted_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->softDeletes();
                });
            }
        }

        if (Schema::hasTable('journal_posts') && ! Schema::hasColumn('journal_posts', 'featured')) {
            Schema::table('journal_posts', function (Blueprint $table) {
                $table->boolean('featured')->default(false)->index()->after('published');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('journal_posts') && Schema::hasColumn('journal_posts', 'featured')) {
            Schema::table('journal_posts', function (Blueprint $table) {
                $table->dropColumn('featured');
            });
        }

        foreach ($this->softDeleteTables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'deleted_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropSoftDeletes();
                });
            }
        }
    }
};
