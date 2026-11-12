<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Provider acceptance, acknowledgement and completion evidence (REQ AD02, AD04).
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('provider_accepted_at')->nullable()->after('confirmed_at');
            $table->foreignId('provider_accepted_recorded_by')->nullable()->after('provider_accepted_at')->constrained('users')->nullOnDelete();
            $table->timestamp('provider_acknowledged_at')->nullable()->after('provider_accepted_recorded_by');
            $table->json('completion_evidence')->nullable()->after('completed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('provider_accepted_recorded_by');
            $table->dropColumn(['provider_accepted_at', 'provider_acknowledged_at', 'completion_evidence']);
        });
    }
};
