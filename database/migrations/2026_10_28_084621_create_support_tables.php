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
        Schema::create('support_cases', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('reference', 16)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('category', 32);
            $table->string('subject');
            $table->foreignUlid('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 24)->default('open');
            $table->string('priority', 16)->default('normal');
            $table->string('source', 24)->default('account');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->boolean('contact_permission')->default(true);
            $table->string('submission_key', 64)->nullable()->unique();
            $table->timestamps();

            $table->index(['status', 'priority']);
        });

        Schema::create('case_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('support_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_type', 16)->default('user');
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestamps();
        });

        Schema::create('correction_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->morphs('subject');
            $table->string('field');
            $table->text('proposed_text');
            $table->string('source_url')->nullable();
            $table->string('contact_email')->nullable();
            $table->boolean('contact_permission')->default(false);
            $table->string('status', 24)->default('submitted');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_reason')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('privacy_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('reference', 16)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16);
            $table->string('status', 24)->default('requested');
            $table->text('scope_note')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('export_path')->nullable();
            $table->timestamp('export_expires_at')->nullable();
            $table->json('retained_categories')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 48);
            $table->foreignId('policy_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject_type')->nullable();
            $table->string('subject_id')->nullable();
            $table->string('source', 48)->nullable();
            $table->boolean('granted')->default(true);
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('consents');
        Schema::dropIfExists('privacy_requests');
        Schema::dropIfExists('correction_requests');
        Schema::dropIfExists('case_messages');
        Schema::dropIfExists('support_cases');
    }
};
