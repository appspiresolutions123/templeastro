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
        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('display_name');
            $table->string('relation', 48)->nullable();
            $table->text('birth_date')->nullable();
            $table->text('birth_time')->nullable();
            $table->string('birth_time_certainty', 16)->default('unknown');
            $table->text('birth_place')->nullable();
            $table->text('gotra')->nullable();
            $table->timestamp('permission_confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('reference', 16)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained();
            $table->string('domain', 24);
            $table->string('status', 32)->default('draft');
            $table->foreignId('requested_provider_id')->nullable()->constrained('providers')->nullOnDelete();
            $table->foreignId('assigned_provider_id')->nullable()->constrained('providers')->nullOnDelete();
            $table->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('mode', 16)->nullable();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->string('postcode', 12)->nullable();
            $table->text('address')->nullable();
            $table->string('language', 32)->nullable();
            $table->date('preferred_date')->nullable();
            $table->string('preferred_window', 16)->nullable();
            $table->string('timezone')->default('Asia/Kolkata');
            $table->text('intake')->nullable();
            $table->text('participants')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->timestamp('participant_consent_at')->nullable();
            $table->timestamp('data_use_consent_at')->nullable();
            $table->foreignId('policy_version_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('accepted_quote_id')->nullable();
            $table->foreignId('slot_id')->nullable()->constrained('availability_slots')->nullOnDelete();
            $table->dateTime('scheduled_start')->nullable();
            $table->dateTime('scheduled_end')->nullable();
            $table->text('meeting_url')->nullable();
            $table->text('meeting_instructions')->nullable();
            $table->text('clarification_request')->nullable();
            $table->string('submission_key', 64)->nullable()->unique();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->string('cancelled_by', 16)->nullable();
            $table->string('exception_reason')->nullable();
            $table->timestamp('draft_expires_at')->nullable();
            $table->ulid('replaces_booking_id')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['domain', 'status']);
            $table->index('scheduled_start');
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('booking_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('provider_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('slot_id')->nullable()->constrained('availability_slots')->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('mode', 16)->nullable();
            $table->unsignedBigInteger('base_minor');
            $table->unsignedBigInteger('materials_minor')->default(0);
            $table->unsignedBigInteger('travel_minor')->default(0);
            $table->unsignedBigInteger('platform_fee_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->string('currency', 3)->default('INR');
            $table->text('notes')->nullable();
            $table->foreignId('policy_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('issued');
            $table->timestamp('expires_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(['booking_id', 'version']);
        });

        Schema::create('slot_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('availability_slot_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('booking_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('active');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['availability_slot_id', 'status']);
        });

        Schema::create('booking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('booking_id')->constrained()->cascadeOnDelete();
            $table->string('type', 24)->default('status');
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_type', 16)->default('system');
            $table->string('visibility', 16)->default('public');
            $table->text('message')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('booking_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 24)->default('floor_plan');
            $table->string('disk', 24)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 64);
            $table->unsignedInteger('size');
            $table->string('scan_status', 16)->default('pending');
            $table->string('rejected_reason')->nullable();
            $table->boolean('visible_to_owner')->default(true);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('retention_expires_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('booking_events');
        Schema::dropIfExists('slot_holds');
        Schema::dropIfExists('quotes');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('participants');
    }
};
