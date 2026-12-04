<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierReceivingController extends Controller
{
    public function receiveOrder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'orderNumber' => 'required|string|max:100', 'action' => 'required|in:send',
            'expectedDeliveryDate' => 'nullable|date', 'notes' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1', 'items.*.productCode' => 'required|string|max:100',
            'items.*.productName' => 'required|string|max:255', 'items.*.quantityOrdered' => 'required|integer|min:1',
            'items.*.unitOfMeasure' => 'required|string|max:50', 'items.*.unitPrice' => 'required|numeric|min:0',
            'items.*.totalPrice' => 'required|numeric|min:0',
        ]);
        return DB::transaction(function () use ($data) {
            $existing = DB::table('supplier_receiving_orders')->where('supplier_order_number', $data['orderNumber'])->first();
            if ($existing) return response()->json(['message' => 'Purchase order already received.', 'duplicate' => true, 'data' => ['orderNumber' => $data['orderNumber'], 'status' => $existing->status]], 200);
            $resolved = [];
            foreach ($data['items'] as $line) {
                $product = Product::where('sku', $line['productCode'])->where('is_active', true)->first();
                if (!$product) return response()->json(['message' => "Product code {$line['productCode']} is not mapped in Inventory."], 422);
                $resolved[] = [$line, $product];
            }
            $id = DB::table('supplier_receiving_orders')->insertGetId([
                'supplier_order_number' => $data['orderNumber'], 'status' => 'acknowledged',
                'expected_delivery_date' => $data['expectedDeliveryDate'] ?? null,
                'total_amount' => collect($data['items'])->sum('totalPrice'), 'payload' => json_encode($data),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($resolved as [$line, $product]) DB::table('supplier_receiving_order_items')->insert([
                'receiving_order_id' => $id, 'product_id' => $product->id, 'supplier_product_code' => $line['productCode'],
                'quantity_ordered' => $line['quantityOrdered'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            return response()->json(['data' => ['orderNumber' => $data['orderNumber'], 'status' => 'ACKNOWLEDGED', 'receivingOrderId' => $id]], 201);
        });
    }

    public function recordDelivery(Request $request): JsonResponse
    {
        $data = $request->validate([
            'orderNumber' => 'required|string|max:100', 'deliveryId' => 'required|string|max:100', 'action' => 'required|in:update_delivery', 'deliveryDate' => 'required|date',
            'items' => 'required|array|min:1', 'items.*.productCode' => 'required|string|max:100', 'items.*.quantityDelivered' => 'required|integer|min:0', 'items.*.quantityAccepted' => 'required|integer|min:0', 'items.*.quantityDamaged' => 'required|integer|min:0', 'items.*.quantityRejected' => 'required|integer|min:0',
        ]);
        return DB::transaction(function () use ($data, $request) {
            $order = DB::table('supplier_receiving_orders')->where('supplier_order_number', $data['orderNumber'])->lockForUpdate()->first();
            if (!$order) return response()->json(['message' => 'Purchase order not found in receiving queue.'], 404);
            if (DB::table('supplier_receiving_deliveries')->where('receiving_order_id', $order->id)->where('delivery_id', $data['deliveryId'])->exists()) return response()->json(['message' => 'Delivery already recorded.', 'duplicate' => true], 200);
            $orderLines = DB::table('supplier_receiving_order_items')->where('receiving_order_id', $order->id)->get()->keyBy('supplier_product_code');
            $resolved = [];
            foreach ($data['items'] as $line) {
                if (!isset($orderLines[$line['productCode']]) || $line['quantityDelivered'] !== $line['quantityAccepted'] + $line['quantityDamaged'] + $line['quantityRejected']) return response()->json(['message' => 'Invalid delivery line or quantities.'], 422);
                $lineRecord = $orderLines[$line['productCode']];
                if ($lineRecord->quantity_accepted + $line['quantityAccepted'] > $lineRecord->quantity_ordered) return response()->json(['message' => 'Accepted quantity exceeds ordered quantity.'], 422);
                $resolved[] = [$line, $lineRecord];
            }
            $deliveryId = DB::table('supplier_receiving_deliveries')->insertGetId(['receiving_order_id' => $order->id, 'delivery_id' => $data['deliveryId'], 'delivery_date' => $data['deliveryDate'], 'payload' => json_encode($data), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($resolved as [$line, $lineRecord]) {
                $product = Product::lockForUpdate()->findOrFail($lineRecord->product_id);
                if ($line['quantityAccepted'] > 0) {
                    StockMovement::create(['product_id' => $product->id, 'user_id' => $request->user()->id, 'type' => 'in', 'quantity' => $line['quantityAccepted'], 'reference_type' => 'supplier_delivery', 'reference_id' => $deliveryId, 'reason' => 'Accepted Supplier delivery '.$data['deliveryId']]);
                    $product->increment('quantity', $line['quantityAccepted']);
                }
                DB::table('supplier_receiving_delivery_items')->insert(['delivery_id' => $deliveryId, 'product_id' => $product->id, 'supplier_product_code' => $line['productCode'], 'quantity_delivered' => $line['quantityDelivered'], 'quantity_accepted' => $line['quantityAccepted'], 'quantity_damaged' => $line['quantityDamaged'], 'quantity_rejected' => $line['quantityRejected'], 'created_at' => now(), 'updated_at' => now()]);
                DB::table('supplier_receiving_order_items')->where('id', $lineRecord->id)->update(['quantity_accepted' => $lineRecord->quantity_accepted + $line['quantityAccepted'], 'updated_at' => now()]);
            }
            return response()->json(['data' => ['orderNumber' => $data['orderNumber'], 'deliveryId' => $data['deliveryId'], 'status' => 'DELIVERY_RECORDED']], 201);
        });
    }

    public function cancel(Request $request): JsonResponse
    {
        $data = $request->validate(['orderNumber' => 'required|string|max:100', 'action' => 'required|in:cancel', 'reason' => 'required|string|max:1000', 'cancelledBy' => 'required|string|max:255']);
        $order = DB::table('supplier_receiving_orders')->where('supplier_order_number', $data['orderNumber'])->first();
        if (!$order) return response()->json(['message' => 'Purchase order not found.'], 404);
        if (DB::table('supplier_receiving_order_items')->where('receiving_order_id', $order->id)->where('quantity_accepted', '>', 0)->exists()) return response()->json(['message' => 'Cannot cancel an order with accepted deliveries.'], 422);
        DB::table('supplier_receiving_orders')->where('id', $order->id)->update(['status' => 'cancelled', 'updated_at' => now()]);
        return response()->json(['data' => ['orderNumber' => $data['orderNumber'], 'status' => 'CANCELLED', 'reason' => $data['reason'], 'cancelledBy' => $data['cancelledBy']]]);
    }

    public function acknowledge(Request $request): JsonResponse
    {
        $data = $request->validate(['orderNumber' => 'required|string|max:100', 'action' => 'required|in:acknowledge', 'acknowledgedBy' => 'required|string|max:255', 'notes' => 'nullable|string|max:1000']);
        $exists = DB::table('supplier_receiving_orders')->where('supplier_order_number', $data['orderNumber'])->exists();
        if (!$exists) return response()->json(['message' => 'Purchase order not found.'], 404);
        return response()->json(['data' => ['orderNumber' => $data['orderNumber'], 'status' => 'ACKNOWLEDGED', 'acknowledgedBy' => $data['acknowledgedBy'], 'notes' => $data['notes'] ?? null]]);
    }
}
