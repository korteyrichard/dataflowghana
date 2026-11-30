<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\MaxDataOrderPusherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MaxDataOrderPusherTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_pushes_a_regular_mtn_order_to_max_data(): void
    {
        config([
            'services.maxdata.base_url' => 'https://maxdata-test.test/api/v1',
            'services.maxdata.api_key' => 'test-key',
        ]);

        Http::fake([
            'https://maxdata-test.test/api/v1/packages' => Http::response([
                'data' => [
                    'packages' => [
                        ['id' => 42, 'network' => 'MTN', 'size_mb' => 2048],
                    ],
                ],
            ]),
            'https://maxdata-test.test/api/v1/purchases' => Http::response([
                'success' => true,
                'data' => ['id' => 'purchase-123', 'status' => 'submitted'],
            ]),
        ]);

        $user = User::factory()->create();
        $product = Product::create([
            'name' => 'MTN',
            'network' => 'MTN',
            'product_type' => 'agent_product',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'price' => 10,
            'quantity' => '1',
            'variant_attributes' => ['size' => '2GB'],
        ]);
        $order = Order::create([
            'user_id' => $user->id,
            'total' => 10,
            'network' => 'MTN',
            'beneficiary_number' => '0241234567',
        ]);
        $order->products()->attach($product->id, [
            'quantity' => 1,
            'price' => 10,
            'beneficiary_number' => '0241234567',
            'product_variant_id' => $variant->id,
        ]);

        $this->assertTrue((new MaxDataOrderPusherService)->pushOrderToApi($order));

        $this->assertSame('MAXDATA:purchase-123', $order->fresh()->reference_id);
        $this->assertSame('success', $order->fresh()->api_status);
        Http::assertSent(fn ($request) => $request->url() === 'https://maxdata-test.test/api/v1/purchases'
            && $request['bundle_id'] === 42
            && $request['recipient'] === '0241234567');
    }
}
