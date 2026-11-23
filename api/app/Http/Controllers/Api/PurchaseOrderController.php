<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePurchaseOrderRequest;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = PurchaseOrder::with(['supplier', 'user'])->withCount('items');

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        if ($supplierId = $request->get('supplier_id')) {
            $query->where('supplier_id', $supplierId);
        }

        $orders = $query->latest()->paginate($request->get('per_page', 15));

        return response()->json($orders);
    }

    public function store(StorePurchaseOrderRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $order = DB::transaction(function () use ($validated, $request) {
            $subtotal = 0;
            $itemsData = [];

            foreach ($validated['items'] as $item) {
                $itemTotal = $item['quantity'] * $item['unit_price'];
                $subtotal += $itemTotal;
                $itemsData[] = [
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'total' => $itemTotal,
                ];
            }

            $tax = $validated['tax'] ?? 0;
            $total = $subtotal + $tax;

            $order = PurchaseOrder::create([
                'supplier_id' => $validated['supplier_id'],
                'user_id' => $request->user()->id,
                'status' => 'draft',
                'subtotal' => $subtotal,
                'tax' => $tax,
                'total' => $total,
                'notes' => $validated['notes'] ?? null,
                'expected_date' => $validated['expected_date'] ?? null,
            ]);

            $order->items()->createMany($itemsData);

            return $order;
        });

        return response()->json([
            'data' => $order->load(['items.product', 'supplier', 'user']),
        ], 201);
    }

    public function show(PurchaseOrder $purchaseOrder): JsonResponse
    {
        $purchaseOrder->load(['items.product', 'supplier', 'user']);

        return response()->json(['data' => $purchaseOrder]);
    }

    public function update(StorePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        if (!in_array($purchaseOrder->status, ['draft', 'pending'])) {
            return response()->json([
                'message' => 'Only draft or pending orders can be updated.',
            ], 422);
        }

        $validated = $request->validated();

        $order = DB::transaction(function () use ($validated, $purchaseOrder) {
            $purchaseOrder->items()->delete();

            $subtotal = 0;
            $itemsData = [];

            foreach ($validated['items'] as $item) {
                $itemTotal = $item['quantity'] * $item['unit_price'];
                $subtotal += $itemTotal;
                $itemsData[] = [
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'total' => $itemTotal,
                ];
            }

            $tax = $validated['tax'] ?? 0;
            $total = $subtotal + $tax;

            $purchaseOrder->update([
                'supplier_id' => $validated['supplier_id'],
                'subtotal' => $subtotal,
                'tax' => $tax,
                'total' => $total,
                'notes' => $validated['notes'] ?? null,
                'expected_date' => $validated['expected_date'] ?? null,
            ]);

            $purchaseOrder->items()->createMany($itemsData);

            return $purchaseOrder;
        });

        return response()->json([
            'data' => $order->load(['items.product', 'supplier', 'user']),
        ]);
    }

    public function destroy(PurchaseOrder $purchaseOrder): JsonResponse
    {
        if ($purchaseOrder->status !== 'draft') {
            return response()->json([
                'message' => 'Only draft orders can be deleted.',
            ], 422);
        }

        $purchaseOrder->delete();

        return response()->json(['message' => 'Purchase order deleted successfully.']);
    }

    public function updateStatus(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:draft,pending,approved,received,cancelled',
            'items' => 'required_if:status,received|array|min:1',
            'items.*.id' => 'required_if:status,received|integer|distinct',
            'items.*.delivered_quantity' => 'required_if:status,received|integer|min:0',
            'items.*.accepted_quantity' => 'required_if:status,received|integer|min:0',
            'items.*.condition' => 'required_if:status,received|in:good,damaged',
            'items.*.inspection_notes' => 'nullable|string|max:1000',
            'inspection_notes' => 'required_if:status,received|string|max:2000',
        ]);

        $newStatus = $validated['status'];
        $allowed = [
            'draft' => ['pending', 'cancelled'],
            'pending' => ['approved', 'cancelled'],
            'approved' => ['received', 'cancelled'],
        ];

        return DB::transaction(function () use ($purchaseOrder, $request, $validated, $newStatus, $allowed) {
            $order = PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();
            if (!in_array($newStatus, $allowed[$order->status] ?? [], true)) {
                return response()->json(['message' => 'Invalid purchase order status transition.'], 422);
            }

            if ($newStatus === 'received') {
                $order->load('items.product');
                $received = collect($validated['items'])->keyBy('id');
                if ($received->count() !== $order->items->count()
                    || $order->items->contains(fn ($item) => !$received->has($item->id))) {
                    return response()->json(['message' => 'Provide inspection details for every order item.'], 422);
                }

                foreach ($order->items as $item) {
                    $check = $received[$item->id];
                    if ($check['accepted_quantity'] > $item->quantity
                        || $check['accepted_quantity'] > $check['delivered_quantity']) {
                        return response()->json(['message' => 'Accepted quantity exceeds delivered or ordered quantity.'], 422);
                    }
                    if ($check['condition'] === 'damaged' && empty($check['inspection_notes'])) {
                        return response()->json(['message' => 'Describe damaged items in inspection notes.'], 422);
                    }
                }

                foreach ($order->items as $item) {
                    $check = $received[$item->id];
                    $quantity = $check['accepted_quantity'];
                    if ($quantity > 0) {
                        StockMovement::create([
                            'product_id' => $item->product_id,
                            'user_id' => $request->user()->id,
                            'type' => 'in',
                            'quantity' => $quantity,
                            'reference_type' => 'purchase_order',
                            'reference_id' => $order->id,
                            'reason' => 'Receiving report for ' . $order->order_number,
                        ]);

                        $item->product->increment('quantity', $quantity);
                    }
                    $item->update([
                        'received_quantity' => $quantity,
                        'delivered_quantity' => $check['delivered_quantity'],
                        'received_condition' => $check['condition'],
                        'inspection_notes' => $check['inspection_notes'] ?? null,
                    ]);
                }

                $order->update([
                    'status' => 'received',
                    'received_date' => now(),
                    'receiving_report_number' => 'RR-' . $order->order_number,
                    'received_by_user_id' => $request->user()->id,
                    'inspection_notes' => $validated['inspection_notes'],
                ]);
            } else {
                $order->update(['status' => $newStatus]);
            }

            return response()->json([
                'data' => $order->fresh()->load(['items.product', 'supplier', 'user']),
            ]);
        });
    }
}
