<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Locale variants for devotee-facing free text on departures (boarding point) and festival
     * occurrences (timing note), keyed by locale like other translatable records.
     */
    public function up(): void
    {
        Schema::table('pilgrimage_departures', function (Blueprint $table) {
            $table->json('translations')->nullable();
        });

        Schema::table('festival_occurrences', function (Blueprint $table) {
            $table->json('translations')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('festival_occurrences', function (Blueprint $table) {
            $table->dropColumn('translations');
        });

        Schema::table('pilgrimage_departures', function (Blueprint $table) {
            $table->dropColumn('translations');
        });
    }
};
