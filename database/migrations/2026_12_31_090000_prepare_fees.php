<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fees as the office works with them: amounts per grade per term,
     * extras only some learners pay, a learner's discount, how parents
     * pay, and parents' proof of a payment for the office to confirm.
     */
    public function up(): void
    {
        Schema::table('fee_categories', function (Blueprint $table) {
            // Optional: only learners who have it pay (transport, lunch).
            $table->boolean('is_optional')->default(false)->after('description');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('is_optional');
        });

        // Which learners take an optional fee.
        Schema::create('student_fee_extras', function (Blueprint $table) {
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_category_id')->constrained()->cascadeOnDelete();
            $table->primary(['student_id', 'fee_category_id']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->string('fee_discount_type', 10)->nullable(); // percent | amount
            $table->decimal('fee_discount', 12, 2)->nullable();
            $table->string('fee_discount_reason', 100)->nullable();
        });

        Schema::table('schools', function (Blueprint $table) {
            // How parents pay: M-Pesa and EcoCash numbers, bank details.
            $table->json('fee_settings')->nullable();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable()->after('status');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('receipt_number', 30)->nullable()->after('id');
            $table->string('proof_path')->nullable();
            $table->string('proof_name')->nullable();
            $table->string('proof_mime', 100)->nullable();
            $table->string('note', 500)->nullable(); // why the office turned it down
            $table->unique(['school_id', 'receipt_number']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['school_id', 'receipt_number']);
            $table->dropColumn(['receipt_number', 'proof_path', 'proof_name', 'proof_mime', 'note']);
        });
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('reminded_at'));
        Schema::table('schools', fn (Blueprint $table) => $table->dropColumn('fee_settings'));
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn(['fee_discount_type', 'fee_discount', 'fee_discount_reason']));
        Schema::dropIfExists('student_fee_extras');
        Schema::table('fee_categories', fn (Blueprint $table) => $table->dropColumn(['is_optional', 'sort_order']));
    }
};
