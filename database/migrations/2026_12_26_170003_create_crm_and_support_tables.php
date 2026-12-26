<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_customers', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('name', 120);
            $table->string('email', 160)->unique();
            $table->string('segment', 50)->default('New Customer')->index();
            $table->json('tags')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('orders_count')->default(0);
            $table->unsignedInteger('lifetime_spend')->default(0);
            $table->string('last_active', 40)->nullable();
            $table->boolean('newsletter_consent')->default(false);
            $table->timestamps();
        });

        Schema::create('newsletter_leads', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('name', 120);
            $table->string('email', 160)->index();
            $table->string('source', 60)->default('Footer Newsletter');
            $table->boolean('consent_18_plus')->default(true);
            $table->boolean('marketing_consent')->default(true);
            $table->string('unlocked_product', 200)->nullable();
            $table->string('date_label', 40);
            $table->timestamps();
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('subject', 200);
            $table->string('name', 120);
            $table->string('email', 160)->index();
            $table->string('order_ref', 80)->nullable();
            $table->text('message');
            $table->string('status', 30)->default('open')->index();
            $table->text('reply')->nullable();
            $table->string('follow_up_date', 30)->nullable();
            $table->string('date_label', 40);
            $table->timestamps();
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('to', 160)->index();
            $table->string('subject', 200);
            $table->string('category', 60)->index();
            $table->text('body_preview');
            $table->string('sent_at_label', 40);
            $table->timestamps();
        });

        Schema::create('deletion_requests', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('email', 160)->index();
            $table->text('reason');
            $table->string('status', 30)->default('pending')->index();
            $table->string('requested_at_label', 40);
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 100)->unique();
            $table->string('actor', 80);
            $table->string('action', 255);
            $table->string('timestamp_label', 40);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('deletion_requests');
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('newsletter_leads');
        Schema::dropIfExists('crm_customers');
    }
};
