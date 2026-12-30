<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The WhatsApp outbox: messages wait here until WhatsApp sending is
     * switched on. Some carry a parent's sign-in details, so the contents
     * are stored encrypted (text, not JSON).
     */
    public function up(): void
    {
        Schema::table('notification_messages', function (Blueprint $table) {
            $table->string('template', 60)->nullable()->after('channel');
            $table->text('payload')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('notification_messages', function (Blueprint $table) {
            $table->dropColumn('template');
        });
    }
};
