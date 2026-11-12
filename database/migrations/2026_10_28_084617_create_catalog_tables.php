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
        Schema::create('policy_versions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);
            $table->string('slug')->index();
            $table->string('title');
            $table->unsignedInteger('version');
            $table->longText('body');
            $table->text('summary')->nullable();
            $table->json('rules')->nullable();
            $table->json('translations')->nullable();
            $table->string('status', 24)->default('draft');
            $table->string('hash', 64)->nullable();
            $table->timestamp('effective_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['slug', 'version']);
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->id();
            $table->string('type', 24);
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('headline')->nullable();
            $table->text('bio')->nullable();
            $table->json('languages')->nullable();
            $table->json('specializations')->nullable();
            $table->json('traditions')->nullable();
            $table->json('credentials')->nullable();
            $table->unsignedSmallInteger('experience_years')->nullable();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->json('service_city_ids')->nullable();
            $table->json('delivery_modes')->nullable();
            $table->string('timezone')->default('Asia/Kolkata');
            $table->string('photo_path')->nullable();
            $table->string('accent', 16)->nullable();
            $table->string('verification_status', 24)->default('draft');
            $table->text('verification_scope')->nullable();
            $table->string('verification_method')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('verification_expires_at')->nullable();
            $table->text('evidence_notes')->nullable();
            $table->text('private_notes')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->timestamp('consent_recorded_at')->nullable();
            $table->boolean('is_published')->default(false);
            $table->json('translations')->nullable();
            $table->timestamps();

            $table->index(['type', 'is_published']);
        });

        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 24);
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->string('icon', 48)->nullable();
            $table->json('translations')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['domain', 'slug']);
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 24);
            $table->foreignId('service_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('summary', 500)->nullable();
            $table->text('description')->nullable();
            $table->json('steps')->nullable();
            $table->json('preparation')->nullable();
            $table->json('inclusions')->nullable();
            $table->json('exclusions')->nullable();
            $table->json('materials')->nullable();
            $table->json('deliverables')->nullable();
            $table->text('limitations')->nullable();
            $table->json('delivery_modes');
            $table->json('languages')->nullable();
            $table->string('tradition')->nullable();
            $table->string('property_type', 24)->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->unsignedSmallInteger('lead_time_hours')->default(48);
            $table->string('pricing_type', 16)->default('fixed');
            $table->unsignedBigInteger('price_minor')->nullable();
            $table->string('currency', 3)->default('INR');
            $table->string('price_note')->nullable();
            $table->string('assignment_model', 16)->default('assigned');
            $table->boolean('accepts_attachments')->default(false);
            $table->boolean('requires_birth_details')->default(false);
            $table->json('service_city_ids')->nullable();
            $table->foreignId('policy_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('draft');
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('current_version')->default(1);
            $table->string('image_path')->nullable();
            $table->string('accent', 16)->nullable();
            $table->json('translations')->nullable();
            $table->timestamps();

            $table->index(['domain', 'status']);
        });

        Schema::create('provider_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('price_minor')->nullable();
            $table->timestamps();

            $table->unique(['provider_id', 'service_id']);
        });

        Schema::create('service_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['service_id', 'version']);
        });

        Schema::create('availability_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('timezone')->default('Asia/Kolkata');
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->unsignedSmallInteger('buffer_minutes')->default(30);
            $table->string('mode', 16)->nullable();
            $table->string('status', 16)->default('open');
            $table->string('note')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['provider_id', 'starts_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('availability_slots');
        Schema::dropIfExists('service_versions');
        Schema::dropIfExists('provider_service');
        Schema::dropIfExists('services');
        Schema::dropIfExists('service_categories');
        Schema::dropIfExists('providers');
        Schema::dropIfExists('policy_versions');
    }
};
