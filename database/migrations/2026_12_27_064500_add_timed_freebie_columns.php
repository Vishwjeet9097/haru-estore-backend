<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'free_starts_at')) {
                $table->timestamp('free_starts_at')->nullable()->index()->after('is_free');
            }
            if (! Schema::hasColumn('products', 'free_ends_at')) {
                $table->timestamp('free_ends_at')->nullable()->index()->after('free_starts_at');
            }
            if (! Schema::hasColumn('products', 'free_countries')) {
                $table->json('free_countries')->nullable()->after('free_ends_at');
            }
            if (! Schema::hasColumn('products', 'free_claims_count')) {
                $table->unsignedInteger('free_claims_count')->default(0)->after('free_countries');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'order_type')) {
                $table->string('order_type', 16)->default('paid')->index()->after('status');
            }
            if (! Schema::hasColumn('orders', 'marketing_consent')) {
                $table->boolean('marketing_consent')->default(false)->after('order_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('products', 'free_starts_at') ? 'free_starts_at' : null,
                Schema::hasColumn('products', 'free_ends_at') ? 'free_ends_at' : null,
                Schema::hasColumn('products', 'free_countries') ? 'free_countries' : null,
                Schema::hasColumn('products', 'free_claims_count') ? 'free_claims_count' : null,
            ]);
            if ($cols) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('orders', 'order_type') ? 'order_type' : null,
                Schema::hasColumn('orders', 'marketing_consent') ? 'marketing_consent' : null,
            ]);
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
