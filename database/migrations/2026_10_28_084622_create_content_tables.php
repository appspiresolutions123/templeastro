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
        Schema::create('temples', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('local_name')->nullable();
            $table->json('aliases')->nullable();
            $table->string('deity');
            $table->string('tradition')->nullable();
            $table->string('category')->nullable();
            $table->foreignId('city_id')->constrained();
            $table->string('address')->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->text('introduction')->nullable();
            $table->text('etiquette')->nullable();
            $table->text('accessibility_info')->nullable();
            $table->text('opening_notes')->nullable();
            $table->string('contact_phone', 48)->nullable();
            $table->string('official_url')->nullable();
            $table->boolean('official_url_verified')->default(false);
            $table->json('sources')->nullable();
            $table->string('relationship', 24)->default('informational');
            $table->string('image_path')->nullable();
            $table->string('accent', 16)->nullable();
            $table->string('status', 16)->default('draft');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->json('hidden_fields')->nullable();
            $table->json('translations')->nullable();
            $table->timestamps();

            $table->index(['city_id', 'status']);
        });

        Schema::create('panchangam_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained();
            $table->date('date');
            $table->string('convention', 24)->default('amanta');
            $table->string('timezone')->default('Asia/Kolkata');
            $table->string('weekday', 16);
            $table->time('sunrise')->nullable();
            $table->time('sunset')->nullable();
            $table->time('moonrise')->nullable();
            $table->string('samvatsara')->nullable();
            $table->string('ayana')->nullable();
            $table->string('ritu')->nullable();
            $table->string('masa')->nullable();
            $table->string('paksha')->nullable();
            $table->json('tithi');
            $table->json('nakshatra');
            $table->json('yoga');
            $table->json('karana');
            $table->json('windows')->nullable();
            $table->text('notes')->nullable();
            $table->string('source');
            $table->string('source_rights')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 16)->default('draft');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('data_import_id')->nullable();
            $table->timestamps();

            $table->unique(['city_id', 'date', 'convention']);
        });

        Schema::create('festivals', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('deity')->nullable();
            $table->string('summary', 500)->nullable();
            $table->text('significance')->nullable();
            $table->json('observances')->nullable();
            $table->string('image_path')->nullable();
            $table->string('accent', 16)->nullable();
            $table->string('status', 16)->default('draft');
            $table->json('translations')->nullable();
            $table->timestamps();
        });

        Schema::create('festival_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('festival_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('region', 48);
            $table->string('convention', 48)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('timing_note')->nullable();
            $table->json('sources')->nullable();
            $table->boolean('is_primary')->default(true);
            $table->string('status', 16)->default('draft');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('data_import_id')->nullable();
            $table->timestamps();

            $table->index(['year', 'region', 'status']);
        });

        Schema::create('library_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('icon', 48)->nullable();
            $table->string('accent', 16)->nullable();
            $table->json('translations')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('library_category_id')->constrained();
            $table->string('type', 16)->default('article');
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('summary', 500)->nullable();
            $table->json('body');
            $table->string('tradition')->nullable();
            $table->string('author_name')->nullable();
            $table->string('content_nature', 24)->default('editorial');
            $table->json('references')->nullable();
            $table->json('tags')->nullable();
            $table->unsignedSmallInteger('reading_minutes')->default(3);
            $table->json('rights')->nullable();
            $table->string('image_path')->nullable();
            $table->string('status', 16)->default('draft');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('review_due_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->json('translations')->nullable();
            $table->timestamps();
        });

        Schema::create('help_articles', function (Blueprint $table) {
            $table->id();
            $table->string('category', 32);
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('summary', 500)->nullable();
            $table->longText('body');
            $table->string('support_action', 32)->nullable();
            $table->string('status', 16)->default('draft');
            $table->timestamp('reviewed_at')->nullable();
            $table->json('translations')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('content_placements', function (Blueprint $table) {
            $table->id();
            $table->string('section', 48);
            $table->string('title')->nullable();
            $table->string('subtitle')->nullable();
            $table->json('items')->nullable();
            $table->json('settings')->nullable();
            $table->string('status', 16)->default('published');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->json('translations')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('content_versions', function (Blueprint $table) {
            $table->id();
            $table->morphs('versionable');
            $table->unsignedInteger('version');
            $table->string('locale', 8)->default('en');
            $table->json('data');
            $table->string('status', 16)->default('draft');
            $table->text('change_summary')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'submitted_at']);
        });

        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->string('disk', 24)->default('public');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 64);
            $table->unsignedInteger('size');
            $table->string('alt_text')->nullable();
            $table->boolean('is_decorative')->default(false);
            $table->string('rights_holder')->nullable();
            $table->string('license')->nullable();
            $table->string('credit')->nullable();
            $table->string('scan_status', 16)->default('pending');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('data_imports', function (Blueprint $table) {
            $table->id();
            $table->string('type', 24);
            $table->string('original_name');
            $table->string('path');
            $table->string('status', 16)->default('staged');
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('valid_count')->default(0);
            $table->json('rows')->nullable();
            $table->json('errors')->nullable();
            $table->string('source')->nullable();
            $table->string('source_rights')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('data_imports');
        Schema::dropIfExists('media_assets');
        Schema::dropIfExists('content_versions');
        Schema::dropIfExists('content_placements');
        Schema::dropIfExists('help_articles');
        Schema::dropIfExists('articles');
        Schema::dropIfExists('library_categories');
        Schema::dropIfExists('festival_occurrences');
        Schema::dropIfExists('festivals');
        Schema::dropIfExists('panchangam_days');
        Schema::dropIfExists('temples');
    }
};
