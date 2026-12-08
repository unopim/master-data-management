<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mdm_attribute_master_data_references')) {
            return;
        }

        Schema::create('mdm_attribute_master_data_references', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('attribute_id');
            $table->unsignedBigInteger('entity_type_id');
            $table->boolean('multiple')->default(false);
            $table->timestamps();

            $table->unique('attribute_id', 'mdm_amdr_attribute_unique');
            $table->index('entity_type_id', 'mdm_amdr_entity_type_index');

            $table->foreign('attribute_id', 'mdm_amdr_attribute_foreign')
                ->references('id')
                ->on('attributes')
                ->cascadeOnDelete();

            $table->foreign('entity_type_id', 'mdm_amdr_entity_type_foreign')
                ->references('id')
                ->on('mdm_entity_types')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mdm_attribute_master_data_references');
    }
};
