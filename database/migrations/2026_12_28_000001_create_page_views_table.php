<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('page_views')) {
            Schema::create('page_views', function (Blueprint $table) {
                $table->id();
                $table->string('path', 255)->index();
                $table->string('page_type', 24)->default('other')->index(); // home, product, journal, shop, other
                $table->string('slug', 180)->nullable()->index();
                $table->string('referrer_host', 120)->default('direct')->index();
                $table->string('device', 16)->default('desktop')->index(); // mobile, tablet, desktop
                $table->unsignedInteger('lcp_ms')->nullable();
                $table->date('view_date')->index();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('page_views');
    }
};
