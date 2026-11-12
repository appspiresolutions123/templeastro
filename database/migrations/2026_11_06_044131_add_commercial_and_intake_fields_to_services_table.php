<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fees, tax, service-specific intake questions and eligibility (AD S09).
     */
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->decimal('tax_percent', 5, 2)->default(0)->after('price_note');
            $table->unsignedBigInteger('platform_fee_minor')->default(0)->after('tax_percent');
            $table->unsignedBigInteger('materials_fee_minor')->nullable()->after('platform_fee_minor');
            $table->json('intake_questions')->nullable()->after('requires_birth_details');
            $table->json('eligibility')->nullable()->after('intake_questions');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['tax_percent', 'platform_fee_minor', 'materials_fee_minor', 'intake_questions', 'eligibility']);
        });
    }
};
