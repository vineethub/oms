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
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('organization_id')
                    ->constrained('organizations')
                    ->restrictOnDelete();
    
                $table->index([
                    'organization_id',
                    'status',
                    'order_date',
                ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex([
                'organization_id',
                'status',
                'order_date',
            ]);

            $table->dropForeign(['organization_id']);
            $table->dropColumn('organization_id');
        });
    }
};
