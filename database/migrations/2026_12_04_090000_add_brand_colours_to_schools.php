<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            // "#1a9b47": the school's own colours. Null means Leseli's.
            $table->string('brand_color', 7)->nullable()->after('logo_path');
            $table->string('accent_color', 7)->nullable()->after('brand_color');
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn(['brand_color', 'accent_color']);
        });
    }
};
