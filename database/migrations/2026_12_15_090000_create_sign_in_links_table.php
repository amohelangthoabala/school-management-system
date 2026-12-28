<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Links a school sends a parent (on WhatsApp, or by SMS) so they can
     * choose their own password. Parents rarely have email, so this is
     * also how they get back in after forgetting it.
     */
    public function up(): void
    {
        Schema::create('sign_in_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('token_hash', 64)->unique(); // sha256, for lookups
            $table->text('token'); // encrypted, so the office can copy it again
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_in_links');
    }
};
