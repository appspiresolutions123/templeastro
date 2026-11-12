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
        /*
         * Manually entered Panchangam days wait here until a reviewer publishes them, so a
         * published panchangam_days row is never overwritten without review.
         */
        Schema::create('panchangam_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('panchangam_day_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('city_id')->constrained();
            $table->date('date');
            $table->string('convention', 24)->default('amanta');
            $table->json('data');
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 16)->default('draft');
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'updated_at']);
            $table->index(['city_id', 'date', 'convention']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('panchangam_drafts');
    }
};
