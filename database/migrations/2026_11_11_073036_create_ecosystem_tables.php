<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Curated cross-links between public content, the devotee family hub and saved items.
     *
     * Cross-links are JSON id arrays on each record (like services.service_city_ids) so they travel
     * through the existing content versions and review flow; links are read in both directions.
     */
    public function up(): void
    {
        Schema::table('temples', function (Blueprint $table) {
            $table->json('related_festival_ids')->nullable();
            $table->json('related_service_ids')->nullable();
            $table->json('related_article_ids')->nullable();
        });

        Schema::table('festivals', function (Blueprint $table) {
            $table->json('related_service_ids')->nullable();
            $table->json('related_temple_ids')->nullable();
            $table->json('related_article_ids')->nullable();
        });

        Schema::table('articles', function (Blueprint $table) {
            $table->json('related_service_ids')->nullable();
            $table->json('related_temple_ids')->nullable();
            $table->json('related_festival_ids')->nullable();
        });

        Schema::table('services', function (Blueprint $table) {
            $table->json('related_festival_ids')->nullable();
            $table->json('related_temple_ids')->nullable();
            $table->json('related_article_ids')->nullable();
        });

        Schema::table('participants', function (Blueprint $table) {
            $table->text('nakshatra')->nullable();
            $table->text('rashi')->nullable();
        });

        Schema::create('family_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 24);
            $table->text('label');
            $table->unsignedTinyInteger('month');
            $table->unsignedTinyInteger('day');
            $table->unsignedSmallInteger('year')->nullable();
            $table->text('tithi_note')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'month']);
        });

        Schema::create('saved_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->unsignedBigInteger('item_id');
            $table->timestamps();

            $table->unique(['user_id', 'type', 'item_id']);
            $table->index(['type', 'item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('saved_items');
        Schema::dropIfExists('family_dates');

        Schema::table('participants', function (Blueprint $table) {
            $table->dropColumn(['nakshatra', 'rashi']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['related_festival_ids', 'related_temple_ids', 'related_article_ids']);
        });

        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn(['related_service_ids', 'related_temple_ids', 'related_festival_ids']);
        });

        Schema::table('festivals', function (Blueprint $table) {
            $table->dropColumn(['related_service_ids', 'related_temple_ids', 'related_article_ids']);
        });

        Schema::table('temples', function (Blueprint $table) {
            $table->dropColumn(['related_festival_ids', 'related_service_ids', 'related_article_ids']);
        });
    }
};
