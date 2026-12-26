<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            if (! Schema::hasColumn('coupons', 'is_welcome')) {
                $table->boolean('is_welcome')->default(false)->index()->after('active');
            }
        });

        if (! Schema::hasTable('welcome_coupon_claims')) {
            Schema::create('welcome_coupon_claims', function (Blueprint $table) {
                $table->id();
                $table->string('coupon_code', 50)->index();
                $table->string('email', 191)->nullable()->index();
                $table->string('phone', 40)->nullable()->index();
                $table->string('country_code', 10)->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->boolean('sent_email')->default(false);
                $table->timestamp('claimed_at')->useCurrent();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('welcome_coupon_claims');
        Schema::table('coupons', function (Blueprint $table) {
            if (Schema::hasColumn('coupons', 'is_welcome')) {
                $table->dropColumn('is_welcome');
            }
        });
    }
};
