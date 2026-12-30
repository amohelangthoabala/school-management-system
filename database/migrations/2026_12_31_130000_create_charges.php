<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One-off charges for chosen learners: a camp, holiday classes, a trip.
     * Each learner gets their own bill for it.
     */
    public function up(): void
    {
        Schema::create('charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->decimal('amount', 12, 2);
            $table->date('due_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('charge_id')->nullable()->after('term_id')->constrained()->nullOnDelete();
        });

        Schema::table('payments', function (Blueprint $table) {
            // The bill a payment is for (a camp, say); it goes there first,
            // anything over to the oldest bills.
            $table->foreignId('for_invoice_id')->nullable()->after('student_id')->constrained('invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('for_invoice_id'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropConstrainedForeignId('charge_id'));
        Schema::dropIfExists('charges');
    }
};
