<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The office's side of an application: which documents the school has
 * received, and its own notes. Parents never see the notes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->json('documents_received')->nullable()->after('details');
            $table->text('office_notes')->nullable()->after('documents_received');
            $table->timestamp('documents_requested_at')->nullable()->after('reminded_at');
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['documents_received', 'office_notes', 'documents_requested_at']);
        });
    }
};
