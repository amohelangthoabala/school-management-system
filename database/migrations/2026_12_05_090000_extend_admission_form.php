<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The full admission form: parents save it step by step (a "draft"
     * reached by a private link), answers beyond the main columns live in
     * `details`, and each school chooses which questions it asks.
     */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->string('token', 64)->nullable()->unique()->after('reference');
            $table->json('details')->nullable()->after('message');
            $table->timestamp('submitted_at')->nullable()->after('details');
            $table->timestamp('reminded_at')->nullable()->after('submitted_at');
        });

        // Everything sent before drafts existed was sent when it was made.
        DB::table('applications')->whereNull('submitted_at')->update(['submitted_at' => DB::raw('created_at')]);

        Schema::table('schools', function (Blueprint $table) {
            $table->json('admission_form')->nullable();
        });

        Schema::table('students', function (Blueprint $table) {
            // The answers from the application, as the parent gave them.
            $table->json('admission_details')->nullable();
        });

        Schema::table('guardians', function (Blueprint $table) {
            $table->json('details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('guardians', fn (Blueprint $table) => $table->dropColumn('details'));
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn('admission_details'));
        Schema::table('schools', fn (Blueprint $table) => $table->dropColumn('admission_form'));
        Schema::table('applications', function (Blueprint $table) {
            $table->dropUnique(['token']);
            $table->dropColumn(['token', 'details', 'submitted_at', 'reminded_at']);
        });
    }
};
