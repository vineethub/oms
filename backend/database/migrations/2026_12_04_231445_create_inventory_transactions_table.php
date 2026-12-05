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
        Schema::create('inventory_transactions', function (Blueprint $table) {
            $table->id();

        $table->foreignId('organization_id')
            ->constrained()
            ->restrictOnDelete();

        $table->foreignId('product_id')
            ->constrained()
            ->restrictOnDelete();

        $table->foreignId('user_id')
            ->nullable()
            ->constrained()
            ->nullOnDelete();

        $table->enum('type', ['addition', 'subtraction']);

        $table->unsignedInteger('quantity');

        $table->unsignedInteger('previous_quantity');

        $table->unsignedInteger('new_quantity');

        $table->string('reason')->nullable();

        $table->timestamps();

        $table->index(
            ['organization_id', 'product_id', 'created_at'],
            'inv_txn_org_product_created_idx'
        );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_transactions');
    }
};
