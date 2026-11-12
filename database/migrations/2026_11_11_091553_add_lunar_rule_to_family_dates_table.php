<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional lunar rule (amanta masa, paksha, tithi) for shraddhams and other tithi-based dates.
     * A lunar date may omit the civil month and day; its next civil date is calculated.
     */
    public function up(): void
    {
        Schema::table('family_dates', function (Blueprint $table) {
            $table->unsignedTinyInteger('month')->nullable()->change();
            $table->unsignedTinyInteger('day')->nullable()->change();
            $table->unsignedTinyInteger('lunar_masa')->nullable()->after('tithi_note');
            $table->string('lunar_paksha', 8)->nullable()->after('lunar_masa');
            $table->unsignedTinyInteger('lunar_tithi')->nullable()->after('lunar_paksha');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('family_dates', function (Blueprint $table) {
            $table->dropColumn(['lunar_masa', 'lunar_paksha', 'lunar_tithi']);
        });
    }
};
