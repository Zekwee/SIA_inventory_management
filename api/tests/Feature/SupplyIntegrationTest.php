<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplyIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_users_can_read_supplier_products(): void
    {
        Http::fake([
            'https://supplier.petcareplus.tech/openboxes/api/integration/inventory/products*' => Http::response([
                'data' => [['id' => 123, 'productCode' => 'ITEM-001']],
                'totalCount' => 1,
            ]),
        ]);

        config()->set('services.erp.supply.url', 'https://supplier.petcareplus.tech/openboxes/api');
        config()->set('services.erp.supply.token', 'test-token');

        $user = \App\Models\User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/integrations/supply/products')
            ->assertOk()
            ->assertJsonPath('totalCount', 1);

        Http::assertSent(fn ($request) =>
            $request->hasHeader('Authorization', 'Bearer test-token')
            && str_ends_with($request->url(), '/integration/inventory/products')
        );
    }
}
