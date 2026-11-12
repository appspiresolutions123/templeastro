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
        Schema::table('providers', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->after('id')->constrained()->nullOnDelete();
            $table->boolean('portal_enabled')->default(false)->after('is_published');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('owner_provider_id')->nullable()->after('service_category_id')->constrained('providers')->nullOnDelete();
        });

        Schema::create('partner_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject_type', 24);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('action', 16);
            $table->json('data');
            $table->string('summary')->nullable();
            $table->string('status', 16)->default('pending');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['provider_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('partner_submissions');

        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_provider_id');
        });

        Schema::table('providers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn('portal_enabled');
        });
    }
};
