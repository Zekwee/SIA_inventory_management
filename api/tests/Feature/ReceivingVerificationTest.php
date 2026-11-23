<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceivingVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_inspected_and_accepted_quantity_enters_stock_once(): void
    {
        $user = User::factory()->create(['role' => 'manager']);
        $supplier = Supplier::create(['name' => 'Materials Supplier']);
        $category = Category::create(['name' => 'Cement']);
        $product = Product::create([
            'name' => 'Cement bag', 'sku' => 'CEM-1', 'category_id' => $category->id,
            'unit_price' => 200, 'cost_price' => 150, 'quantity' => 5,
        ]);
        $order = PurchaseOrder::create([
            'supplier_id' => $supplier->id, 'user_id' => $user->id,
            'status' => 'approved', 'subtotal' => 800, 'total' => 800,
        ]);
        $item = $order->items()->create([
            'product_id' => $product->id, 'quantity' => 4, 'unit_price' => 200, 'total' => 800,
        ]);
        $url = "/api/purchase-orders/{$order->id}/status";
        $payload = [
            'status' => 'received', 'inspection_notes' => 'Four delivered; one damaged.',
            'items' => [[
                'id' => $item->id, 'delivered_quantity' => 4, 'accepted_quantity' => 3,
                'condition' => 'damaged', 'inspection_notes' => 'One bag torn.',
            ]],
        ];

        $this->actingAs($user)->patchJson($url, ['status' => 'received'])->assertStatus(422);
        $this->patchJson($url, [
            ...$payload,
            'items' => [[...$payload['items'][0], 'accepted_quantity' => 5]],
        ])->assertStatus(422);
        $this->assertSame(5, $product->fresh()->quantity);
        $this->patchJson($url, $payload)->assertOk()
            ->assertJsonPath('data.receiving_report_number', 'RR-'.$order->order_number);
        $this->patchJson($url, $payload)->assertStatus(422);

        $this->assertSame(8, $product->fresh()->quantity);
        $this->assertSame(3, $item->fresh()->received_quantity);
        $this->assertSame(4, $item->fresh()->delivered_quantity);
        $this->assertSame(1, StockMovement::where('reference_type', 'purchase_order')
            ->where('reference_id', $order->id)->count());
    }
}
