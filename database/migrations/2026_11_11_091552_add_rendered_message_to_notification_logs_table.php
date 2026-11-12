<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keep the fully rendered message (encrypted) on every delivery log so the admin outbox and
     * the non-production dev inbox can show exactly what was sent on each channel.
     */
    public function up(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->text('subject')->nullable()->after('destination');
            $table->text('body')->nullable()->after('subject');
            $table->string('recipient_hash', 64)->nullable()->after('body');
            $table->boolean('is_sensitive')->default(false)->after('recipient_hash');
            $table->string('provider', 32)->nullable()->after('is_sensitive');
            $table->string('provider_message_id', 64)->nullable()->after('provider');

            $table->index('recipient_hash');
            $table->index(['channel', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropIndex(['recipient_hash']);
            $table->dropIndex(['channel', 'created_at']);
            $table->dropIndex(['user_id', 'created_at']);
            $table->dropColumn(['subject', 'body', 'recipient_hash', 'is_sensitive', 'provider', 'provider_message_id']);
        });
    }
};
