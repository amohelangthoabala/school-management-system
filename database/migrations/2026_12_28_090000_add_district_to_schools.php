<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The school's district (a code from constants.lesotho_district). The
     * admission form starts with it, since most families live nearby.
     */
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->string('district', 30)->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn('district');
        });
    }
};
