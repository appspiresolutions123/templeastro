<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
            $table->string('phone', 32)->nullable()->after('email');
            $table->string('preferred_locale', 8)->default('en')->after('phone');
            $table->foreignId('city_id')->nullable()->after('preferred_locale');
            $table->boolean('is_staff')->default(false)->after('city_id');
            $table->string('status', 24)->default('active')->after('is_staff');
            $table->boolean('marketing_opt_in')->default(false)->after('status');
            $table->boolean('service_notices')->default(true)->after('marketing_opt_in');
            $table->timestamp('terms_accepted_at')->nullable()->after('service_notices');
            $table->foreignId('terms_policy_version_id')->nullable()->after('terms_accepted_at');
            $table->timestamp('last_login_at')->nullable()->after('terms_policy_version_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'phone', 'preferred_locale', 'city_id', 'is_staff', 'status', 'marketing_opt_in',
                'service_notices', 'terms_accepted_at', 'terms_policy_version_id', 'last_login_at',
            ]);
        });
    }
};
