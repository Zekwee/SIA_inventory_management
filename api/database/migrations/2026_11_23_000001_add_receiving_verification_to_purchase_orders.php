<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL DDL can persist even when a later statement in this migration fails.
        // Check each piece so a partially applied migration can be resumed safely.
        if (!Schema::hasColumn('purchase_orders', 'receiving_report_number')) {
            Schema::table('purchase_orders', fn (Blueprint $table) =>
                $table->string('receiving_report_number')->nullable());
        }
        if (!Schema::hasIndex('purchase_orders', 'purchase_orders_receiving_report_number_unique')) {
            Schema::table('purchase_orders', fn (Blueprint $table) =>
                $table->unique('receiving_report_number'));
        }
        if (!Schema::hasColumn('purchase_orders', 'inspection_notes')) {
            Schema::table('purchase_orders', fn (Blueprint $table) =>
                $table->text('inspection_notes')->nullable());
        }
        if (!Schema::hasColumn('purchase_orders', 'received_by_user_id')) {
            Schema::table('purchase_orders', fn (Blueprint $table) =>
                $table->foreignId('received_by_user_id')->nullable());
        }
        if (!collect(Schema::getForeignKeys('purchase_orders'))->contains(
            fn (array $key) => $key['name'] === 'purchase_orders_received_by_user_id_foreign'
        )) {
            Schema::table('purchase_orders', fn (Blueprint $table) =>
                $table->foreign('received_by_user_id')->references('id')->on('users')->nullOnDelete());
        }

        if (!Schema::hasColumn('purchase_order_items', 'delivered_quantity')) {
            Schema::table('purchase_order_items', fn (Blueprint $table) =>
                $table->unsignedInteger('delivered_quantity')->nullable());
        }
        if (!Schema::hasColumn('purchase_order_items', 'received_condition')) {
            Schema::table('purchase_order_items', fn (Blueprint $table) =>
                $table->string('received_condition')->nullable());
        }
        if (!Schema::hasColumn('purchase_order_items', 'inspection_notes')) {
            Schema::table('purchase_order_items', fn (Blueprint $table) =>
                $table->text('inspection_notes')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn(['delivered_quantity', 'received_condition', 'inspection_notes']);
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('received_by_user_id');
            $table->dropColumn(['receiving_report_number', 'inspection_notes']);
        });
    }
};
