
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Remove the existing global unique constraint.
            $table->dropUnique(['order_number']);

            // Allow duplicate order numbers across different organizations.
            $table->unique(
                ['organization_id', 'order_number'],
                'orders_org_order_number_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique('orders_org_order_number_unique');

            // Restore the original global unique constraint.
            $table->unique('order_number');
        });
    }
};
