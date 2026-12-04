<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('supplier_receiving_orders')) Schema::create('supplier_receiving_orders', function (Blueprint $table) {
            $table->id();
            $table->string('supplier_order_number')->unique();
            $table->string('supplier_order_id')->nullable();
            $table->string('supplier_id')->nullable();
            $table->string('supplier_name')->nullable();
            $table->string('status')->default('acknowledged');
            $table->date('expected_delivery_date')->nullable();
            $table->decimal('total_amount', 15, 2)->nullable();
            $table->json('payload');
            $table->timestamps();
        });
        if (!Schema::hasTable('supplier_receiving_order_items')) Schema::create('supplier_receiving_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receiving_order_id')->constrained('supplier_receiving_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->string('supplier_product_code');
            $table->unsignedInteger('quantity_ordered');
            $table->unsignedInteger('quantity_accepted')->default(0);
            $table->timestamps();
            $table->unique(['receiving_order_id', 'supplier_product_code'], 'sro_items_order_product_unique');
        });
        if (!Schema::hasTable('supplier_receiving_deliveries')) Schema::create('supplier_receiving_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receiving_order_id')->constrained('supplier_receiving_orders')->cascadeOnDelete();
            $table->string('delivery_id');
            $table->date('delivery_date');
            $table->json('payload');
            $table->timestamps();
            $table->unique(['receiving_order_id', 'delivery_id'], 'sro_deliveries_order_delivery_unique');
        });
        if (!Schema::hasTable('supplier_receiving_delivery_items')) Schema::create('supplier_receiving_delivery_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained('supplier_receiving_deliveries')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->string('supplier_product_code');
            $table->unsignedInteger('quantity_delivered');
            $table->unsignedInteger('quantity_accepted');
            $table->unsignedInteger('quantity_damaged')->default(0);
            $table->unsignedInteger('quantity_rejected')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_receiving_delivery_items');
        Schema::dropIfExists('supplier_receiving_deliveries');
        Schema::dropIfExists('supplier_receiving_order_items');
        Schema::dropIfExists('supplier_receiving_orders');
    }
};
