<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When a fee is charged: every term (tuition) or once a year (books),
     * and whether it can differ from term to term.
     */
    public function up(): void
    {
        Schema::table('fee_categories', function (Blueprint $table) {
            $table->string('charged', 20)->default('term')->after('description'); // constants.fee_charged
            $table->boolean('varies_by_term')->default(false)->after('is_optional');
            // Taken off the list but kept for the bills that have it.
            $table->timestamp('retired_at')->nullable();
        });

        Schema::table('fee_structure_items', function (Blueprint $table) {
            // {term_id: amount} when the fee differs from term to term.
            $table->json('term_amounts')->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('fee_structure_items', fn (Blueprint $table) => $table->dropColumn('term_amounts'));
        Schema::table('fee_categories', fn (Blueprint $table) => $table->dropColumn(['charged', 'varies_by_term', 'retired_at']));
    }
};
