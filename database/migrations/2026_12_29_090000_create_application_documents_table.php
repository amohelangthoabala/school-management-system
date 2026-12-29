<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Photos or PDFs of the documents the school asks for (birth
     * certificate, last report…), uploaded by the parent with the
     * application. Files stay on the private disk.
     */
    public function up(): void
    {
        Schema::create('application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->string('document', 120); // the name on the school's list
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->timestamps();

            $table->index(['application_id', 'document']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_documents');
    }
};
