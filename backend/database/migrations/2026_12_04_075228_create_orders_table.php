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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();

            $table->string('order_number')->nullable()->unique();

            $table->foreignId('customer_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('assigned_to')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->date('order_date');

            $table->string('status', 30)->default('pending');
            $table->string('priority', 20)->default('normal');

            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(10.00);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);

            $table->unsignedInteger('version')->default(1);

            $table->timestamp('stock_deducted_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // Dashboard and filtering
            $table->index(['status', 'order_date']);

            // Staff assigned-order queries
            $table->index(['assigned_to', 'status', 'order_date']);

            // Customer order history
            $table->index(['customer_id', 'order_date']);

            // Recent order queries
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
