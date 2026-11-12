<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Trip reschedules move between departures of the same package: the devotee's requested
     * departure and the departure in the pending proposal.
     */
    public function up(): void
    {
        Schema::table('pilgrimage_trips', function (Blueprint $table) {
            $table->foreignId('requested_departure_id')->nullable()->after('pilgrimage_departure_id')->constrained('pilgrimage_departures')->nullOnDelete();
            $table->foreignId('proposed_departure_id')->nullable()->after('requested_departure_id')->constrained('pilgrimage_departures')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pilgrimage_trips', function (Blueprint $table) {
            $table->dropConstrainedForeignId('proposed_departure_id');
            $table->dropConstrainedForeignId('requested_departure_id');
        });
    }
};
