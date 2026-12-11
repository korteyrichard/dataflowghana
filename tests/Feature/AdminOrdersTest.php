<?php

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('cancelling an order from today removes it from daily sales', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $customer = User::factory()->create(['role' => 'customer']);

    $cancelledOrder = Order::create([
        'user_id' => $customer->id,
        'total' => 25,
        'network' => 'MTN',
    ]);
    Order::create([
        'user_id' => $customer->id,
        'total' => 10,
        'network' => 'MTN',
    ]);
    $yesterdayOrder = Order::create([
        'user_id' => $customer->id,
        'total' => 100,
        'network' => 'MTN',
    ]);
    DB::table('orders')
        ->where('id', $yesterdayOrder->id)
        ->update(['created_at' => now()->subDay()]);

    $this->actingAs($admin)
        ->put(route('admin.orders.updateStatus', $cancelledOrder), ['status' => 'cancelled'])
        ->assertRedirect();

    $this->get(route('admin.orders'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Orders')
            ->where('dailyTotalSales', 10));
});
