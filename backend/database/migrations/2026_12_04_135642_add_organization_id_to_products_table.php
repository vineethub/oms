<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
           // Remove globally unique SKU constraint.
           $table->dropUnique(['sku']);

           $table->foreignId('organization_id')
               ->constrained('organizations')
               ->restrictOnDelete();

           // SKU must be unique within an organization.
           $table->unique(['organization_id', 'sku']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'sku']);
            $table->dropForeign(['organization_id']);
            $table->dropColumn('organization_id');

            $table->unique('sku');
        });
    }
};
