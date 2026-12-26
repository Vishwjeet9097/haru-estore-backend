<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            if (! Schema::hasColumn('coupons', 'starts_at')) {
                $table->timestamp('starts_at')->nullable()->after('active');
            }
            if (! Schema::hasColumn('coupons', 'ends_at')) {
                $table->timestamp('ends_at')->nullable()->after('starts_at');
            }
            if (! Schema::hasColumn('coupons', 'usage_limit')) {
                $table->unsignedInteger('usage_limit')->nullable()->after('ends_at');
            }
            if (! Schema::hasColumn('coupons', 'used_count')) {
                $table->unsignedInteger('used_count')->default(0)->after('usage_limit');
            }
            if (! Schema::hasColumn('coupons', 'per_user_limit')) {
                $table->unsignedInteger('per_user_limit')->nullable()->after('used_count');
            }
            if (! Schema::hasColumn('coupons', 'applicable_product_ids')) {
                $table->json('applicable_product_ids')->nullable()->after('per_user_limit');
            }
        });
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('coupons', 'starts_at') ? 'starts_at' : null,
                Schema::hasColumn('coupons', 'ends_at') ? 'ends_at' : null,
                Schema::hasColumn('coupons', 'usage_limit') ? 'usage_limit' : null,
                Schema::hasColumn('coupons', 'used_count') ? 'used_count' : null,
                Schema::hasColumn('coupons', 'per_user_limit') ? 'per_user_limit' : null,
                Schema::hasColumn('coupons', 'applicable_product_ids') ? 'applicable_product_ids' : null,
            ]);
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
