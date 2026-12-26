<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('order_number', 60)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name', 120);
            $table->string('customer_email', 160)->index();
            $table->boolean('is_guest')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->unsignedInteger('subtotal');
            $table->unsignedInteger('discount')->default(0);
            $table->string('coupon_code', 50)->nullable();
            $table->unsignedInteger('gst_amount')->default(0);
            $table->unsignedInteger('total');
            $table->string('gstin', 30)->nullable();
            $table->string('company_name', 160)->nullable();
            $table->string('billing_state', 100)->nullable();
            $table->string('payment_method', 30)->default('upi');
            $table->string('razorpay_payment_id', 120)->nullable()->index();
            $table->string('razorpay_order_id', 120)->nullable()->index();
            $table->string('status', 30)->default('pending')->index();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('product_external_id', 100);
            $table->string('title', 200);
            $table->unsignedInteger('price');
            $table->unsignedInteger('quantity')->default(1);
            $table->string('format', 120)->default('PDF');
            $table->timestamps();
        });

        Schema::create('download_grants', function (Blueprint $table) {
            $table->id();
            $table->string('token', 120)->unique();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('product_external_id', 100);
            $table->string('product_title', 200);
            $table->string('format', 120)->default('PDF');
            $table->string('file_size', 40)->default('0 MB');
            $table->timestamp('expires_at');
            $table->unsignedInteger('max_downloads')->default(5);
            $table->unsignedInteger('downloads_used')->default(0);
            $table->string('art', 60)->default('planner-daily');
            $table->timestamps();
        });

        Schema::create('razorpay_webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 120)->unique();
            $table->string('event', 80);
            $table->string('razorpay_order_id', 120)->nullable()->index();
            $table->json('payload');
            $table->timestamp('processed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('razorpay_webhooks');
        Schema::dropIfExists('download_grants');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
