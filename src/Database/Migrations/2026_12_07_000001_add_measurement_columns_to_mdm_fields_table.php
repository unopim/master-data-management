<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('mdm_fields', 'measurement_family')) {
            return;
        }

        Schema::table('mdm_fields', function (Blueprint $table): void {
            $table->string('measurement_family', 191)->nullable();
            $table->string('measurement_unit', 191)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mdm_fields', function (Blueprint $table): void {
            $table->dropColumn(['measurement_family', 'measurement_unit']);
        });
    }
};
