<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use App\Services\BundlePortalMtn2OrderPusherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BundlePortalMtn2OrderPusherTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_pushes_mtn_express_orders_to_bundle_portal_using_mtn_2(): void
    {
        config([
            'services.bundleportal.base_url' => 'https://bundleportal-test.test/v2',
            'services.bundleportal.api_key' => 'shared-test-key',
        ]);

        Http::fake([
            'https://bundleportal-test.test/v2' => Http::sequence()
                ->push(['success' => true, 'data' => ['can_order' => true]])
                ->push(['success' => true, 'data' => ['reference' => 'BP-123']]),
        ]);

        $user = User::factory()->create();
        $product = Product::create([
            'name' => 'MTN Express 2GB',
            'network' => 'MTN',
            'product_type' => 'agent_product',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'price' => 10,
            'quantity' => '2GB',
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

        (new BundlePortalMtn2OrderPusherService)->pushOrderToApi($order);

        $this->assertSame('success', $order->fresh()->api_status);
        $this->assertSame('SD2-'.$order->id, $order->fresh()->reference_id);
        Http::assertSent(fn ($request) => $request->hasHeader('x-api-key', 'shared-test-key')
            && $request['action'] === 'verify_number'
            && $request['network'] === 'mtn_2'
            && $request['recipient'] === '0241234567');
        Http::assertSent(fn ($request) => $request->hasHeader('x-api-key', 'shared-test-key')
            && $request['action'] === 'place_order'
            && $request['network'] === 'mtn_2'
            && $request['package_size'] === 2);
    }

    public function test_admin_can_toggle_the_mtn_2_order_pusher(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.bundleportal-mtn2-api.toggle'), ['enabled' => true])
            ->assertRedirect();

        $this->assertSame('1', Setting::get('bundleportal_mtn2_api_enabled'));
    }

    public function test_it_ignores_regular_mtn_orders(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $product = Product::create([
            'name' => 'MTN 2GB',
            'network' => 'MTN',
            'product_type' => 'agent_product',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'price' => 10,
            'quantity' => '2GB',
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

        (new BundlePortalMtn2OrderPusherService)->pushOrderToApi($order);

        Http::assertNothingSent();
        $this->assertNull($order->fresh()->reference_id);
    }
}
