<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('customer')->after('password')->index();
            $table->string('phone', 30)->nullable()->after('role');
            $table->string('city', 100)->nullable()->after('phone');
            $table->string('state', 100)->nullable()->after('city');
            $table->boolean('age_confirmed_18_plus')->default(false)->after('state');
            $table->string('auth_provider', 30)->default('email')->after('age_confirmed_18_plus');
            $table->string('google_id', 120)->nullable()->unique()->after('auth_provider');
            $table->date('joined_at')->nullable()->after('google_id');
            $table->string('staff_role', 60)->nullable()->after('joined_at');
            $table->string('staff_permissions', 255)->nullable()->after('staff_role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'role',
                'phone',
                'city',
                'state',
                'age_confirmed_18_plus',
                'auth_provider',
                'google_id',
                'joined_at',
                'staff_role',
                'staff_permissions',
            ]);
        });
    }
};
