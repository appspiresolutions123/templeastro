<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Provider blackout ranges (AD S07): no open slots may exist inside them.
     */
    public function up(): void
    {
        Schema::create('provider_blackouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('timezone')->default('Asia/Kolkata');
            $table->string('reason', 300);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['provider_id', 'starts_at', 'ends_at']);
        });

        Schema::table('availability_slots', function (Blueprint $table) {
            $table->foreignId('provider_blackout_id')->nullable()->after('status')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('availability_slots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('provider_blackout_id');
        });

        Schema::dropIfExists('provider_blackouts');
    }
};
