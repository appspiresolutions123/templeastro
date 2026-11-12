<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pilgrimage & travel: tour operator compliance, packages linked to temples, dated departures
     * with seats, and the trip details behind each pilgrimage booking.
     */
    public function up(): void
    {
        Schema::create('tour_operator_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('licence_number', 80)->nullable();
            $table->string('tax_registration', 40)->nullable();
            $table->text('insurance_note')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('verification_note')->nullable();
            $table->timestamps();
        });

        Schema::create('pilgrimage_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('summary', 500)->nullable();
            $table->text('description')->nullable();
            $table->json('departure_city_ids')->nullable();
            $table->unsignedTinyInteger('duration_days');
            $table->unsignedTinyInteger('duration_nights');
            $table->json('itinerary')->nullable();
            $table->json('inclusions')->nullable();
            $table->json('exclusions')->nullable();
            $table->string('transport_mode', 24)->nullable();
            $table->string('stay_category', 24)->nullable();
            $table->unsignedSmallInteger('group_size_min')->nullable();
            $table->unsignedSmallInteger('group_size_max')->nullable();
            $table->boolean('elderly_friendly')->default(false);
            $table->text('accessibility_notes')->nullable();
            $table->string('cover_image_path')->nullable();
            $table->unsignedBigInteger('price_adult_minor');
            $table->unsignedBigInteger('price_child_minor')->nullable();
            $table->string('currency', 3)->default('INR');
            $table->text('cancellation_terms')->nullable();
            $table->string('status', 16)->default('draft');
            $table->json('translations')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'provider_id']);
        });

        Schema::create('pilgrimage_package_temple', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pilgrimage_package_id')->constrained()->cascadeOnDelete();
            $table->foreignId('temple_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);

            $table->unique(['pilgrimage_package_id', 'temple_id']);
        });

        Schema::create('pilgrimage_departures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pilgrimage_package_id')->constrained()->cascadeOnDelete();
            $table->foreignId('departure_city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->date('starts_on');
            $table->string('reporting_time', 5)->default('06:00');
            $table->string('boarding_point')->nullable();
            $table->unsignedSmallInteger('seats_total');
            $table->unsignedSmallInteger('seats_left');
            $table->unsignedBigInteger('price_adult_minor')->nullable();
            $table->unsignedBigInteger('price_child_minor')->nullable();
            $table->string('status', 16)->default('open');
            $table->string('note')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['pilgrimage_package_id', 'starts_on']);
        });

        Schema::create('pilgrimage_trips', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('pilgrimage_package_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pilgrimage_departure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operator_provider_id')->constrained('providers')->cascadeOnDelete();
            $table->unsignedSmallInteger('adults');
            $table->unsignedSmallInteger('children')->default(0);
            $table->unsignedSmallInteger('seniors')->default(0);
            $table->json('needs')->nullable();
            $table->foreignUlid('pooja_booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->foreignId('pooja_temple_id')->nullable()->constrained('temples')->nullOnDelete();
            $table->timestamp('seats_committed_at')->nullable();
            $table->timestamp('seats_released_at')->nullable();
            $table->timestamps();

            $table->index(
                ['operator_provider_id', 'pilgrimage_departure_id'],
                'pilgrimage_trips_operator_departure_idx',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pilgrimage_trips');
        Schema::dropIfExists('pilgrimage_departures');
        Schema::dropIfExists('pilgrimage_package_temple');
        Schema::dropIfExists('pilgrimage_packages');
        Schema::dropIfExists('tour_operator_profiles');
    }
};
