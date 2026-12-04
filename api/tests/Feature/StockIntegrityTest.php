<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_edits_cannot_change_stock_without_a_movement(): void
    {
        $user = User::factory()->create(['role' => 'manager']);
        $category = Category::create(['name' => 'Construction materials']);
        $data = [
            'name' => 'Cement bag', 'sku' => 'CEM-001', 'category_id' => $category->id,
            'unit_price' => 220, 'cost_price' => 180,
        ];

        $this->actingAs($user)->postJson('/api/products', [...$data, 'quantity' => 5])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson('/api/products', $data)->assertCreated();
        $product = Product::where('sku', 'CEM-001')->firstOrFail();
        $this->assertSame(0, $product->quantity);

        $this->putJson("/api/products/{$product->id}", [...$data, 'quantity' => 99])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->assertSame(0, $product->fresh()->quantity);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_physical_count_records_signed_difference_and_rejects_overselling(): void
    {
        $user = User::factory()->create(['role' => 'manager']);
        $category = Category::create(['name' => 'Construction materials']);
        $product = Product::create([
            'name' => 'Cement bag', 'sku' => 'CEM-002', 'category_id' => $category->id,
            'unit_price' => 220, 'cost_price' => 180, 'quantity' => 5,
            'min_stock_level' => 3,
        ]);
        $url = "/api/products/{$product->id}/adjust-stock";

        $this->actingAs($user)->postJson($url, [
            'type' => 'adjustment', 'counted_quantity' => 2, 'reason' => 'Physical count',
        ])->assertOk();
        $this->assertSame(2, $product->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id, 'type' => 'adjustment', 'quantity' => -3,
            'reference_type' => 'physical_count',
        ]);

        $this->postJson($url, [
            'type' => 'out', 'quantity' => 3, 'reason' => 'Released to customer',
            'sales_order_reference' => 'SO-001',
        ])->assertUnprocessable();
        $this->assertSame(2, $product->fresh()->quantity);
        $this->assertSame(1, StockMovement::count());
        $this->deleteJson("/api/products/{$product->id}")->assertUnprocessable();
        $this->assertNotNull($product->fresh());

        $this->postJson($url, [
            'type' => 'out', 'quantity' => 1, 'reason' => 'Released to customer',
            'sales_order_reference' => 'SO-001',
        ])->assertOk();
        $this->assertSame(1, $product->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id, 'type' => 'out', 'quantity' => -1,
            'reference_type' => 'manual_sales_release',
        ]);

        $this->postJson($url, [
            'type' => 'adjustment', 'counted_quantity' => 0, 'reason' => 'Physical count',
        ])->assertOk();
        $this->assertSame(0, $product->fresh()->quantity);

        $this->getJson('/api/products/low-stock')->assertOk()
            ->assertJsonFragment(['sku' => 'CEM-002']);
    }
}
