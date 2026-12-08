<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mdm_code_list_option_states')) {
            return;
        }

        Schema::create('mdm_code_list_option_states', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('attribute_id');
            $table->unsignedBigInteger('code_list_id');
            $table->string('code', 128);
            $table->timestamp('synced_at');
            $table->timestamp('retired_at')->nullable();

            $table->unique(['attribute_id', 'code'], 'mdm_clos_attribute_code_unique');
            $table->index(['attribute_id', 'retired_at'], 'mdm_clos_attribute_retired_index');
            $table->index('code_list_id', 'mdm_clos_code_list_index');

            $table->foreign('attribute_id', 'mdm_clos_attribute_foreign')
                ->references('id')
                ->on('attributes')
                ->cascadeOnDelete();

            $table->foreign('code_list_id', 'mdm_clos_code_list_foreign')
                ->references('id')
                ->on('mdm_code_lists')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mdm_code_list_option_states');
    }
};
