<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mdm_code_list_attribute_links')) {
            return;
        }

        Schema::create('mdm_code_list_attribute_links', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('code_list_id');
            $table->unsignedInteger('attribute_id');
            $table->boolean('sync_enabled')->default(true);
            $table->string('status', 16)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->unsignedInteger('option_count')->default(0);
            $table->unsignedInteger('retired_count')->default(0);
            $table->timestamps();

            $table->unique('code_list_id', 'mdm_clal_code_list_unique');
            $table->unique('attribute_id', 'mdm_clal_attribute_unique');

            $table->foreign('code_list_id', 'mdm_clal_code_list_foreign')
                ->references('id')
                ->on('mdm_code_lists')
                ->cascadeOnDelete();

            $table->foreign('attribute_id', 'mdm_clal_attribute_foreign')
                ->references('id')
                ->on('attributes')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mdm_code_list_attribute_links');
    }
};
