<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional dates for when a school takes applications, and a note
     * parents see while they're closed.
     */
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->date('applications_open_on')->nullable()->after('accepts_applications');
            $table->date('applications_close_on')->nullable()->after('applications_open_on');
            $table->string('applications_closed_note', 300)->nullable()->after('applications_close_on');
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn(['applications_open_on', 'applications_close_on', 'applications_closed_note']);
        });
    }
};
