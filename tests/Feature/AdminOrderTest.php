<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Renewal;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Finances;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_see_orders(): void
    {
        $order = Order::factory()->create();

        $this->get(route('admin.orders.index'))->assertRedirect(route('login'));
        $this->patch(route('admin.orders.update', $order), ['status' => 'paid'])->assertRedirect(route('login'));
        $this->get(route('admin.orders.create'))->assertRedirect(route('login'));
        $this->post(route('admin.orders.store'), [])->assertRedirect(route('login'));

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_orders_list_filters_by_status(): void
    {
        $pending = Order::factory()->create(['customer_name' => 'Cliente Pendiente']);
        $paid = Order::factory()->status(OrderStatus::Paid)->create(['customer_name' => 'Cliente Pagado']);

        $this->actingAs(User::factory()->create());

        $this->get(route('admin.orders.index'))->assertOk()->assertSee($pending->number())->assertSee($paid->number());
        $this->get(route('admin.orders.index', ['estado' => 'paid']))
            ->assertSee('Cliente Pagado')
            ->assertDontSee('Cliente Pendiente');
        $this->get(route('admin.orders.show', $pending))->assertOk()->assertSee('Cliente Pendiente');
    }

    public function test_admin_updates_status_and_notes(): void
    {
        $order = Order::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->patch(route('admin.orders.update', $order), ['status' => 'delivered', 'notes' => 'Pagó por Nequi'])
            ->assertRedirect()
            ->assertSessionHas('status', "Orden {$order->number()}: Entregada.");

        $order->refresh();
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertSame('Pagó por Nequi', $order->notes);

        $this->patch(route('admin.orders.update', $order), ['status' => 'lost'])->assertSessionHasErrors('status');
    }

    public function test_admin_deletes_an_order(): void
    {
        $order = Order::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->delete(route('admin.orders.destroy', $order))->assertRedirect(route('admin.orders.index'));

        $this->assertModelMissing($order);
    }

    public function test_deleting_an_order_deletes_its_accounts_but_keeps_their_renewals(): void
    {
        $order = Order::factory()->create();
        $account = Subscription::factory()->for($order)->create();
        $renewal = Renewal::factory()->forSubscription($account)->create();
        $otherAccount = Subscription::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->delete(route('admin.orders.destroy', $order))
            ->assertRedirect(route('admin.orders.index'))
            ->assertSessionHas('status', "Orden {$order->number()} eliminada junto con 1 cuenta.");

        $this->assertModelMissing($order);
        $this->assertModelMissing($account);
        $this->assertModelExists($renewal);
        $this->assertModelExists($otherAccount);
    }

    private function netflixMonthly(): Plan
    {
        $this->seed(CatalogSeeder::class);

        return Plan::whereRelation('service', 'slug', 'netflix')->where('duration_months', 1)->firstOrFail();
    }

    public function test_admin_creates_a_paid_order_at_catalog_price_that_counts_as_a_sale_and_adds_its_accounts(): void
    {
        $plan = $this->netflixMonthly();
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.orders.create'))->assertOk()->assertSee('Netflix – Perfil individual (1 mes)');

        $response = $this->post(route('admin.orders.store'), [
            'customer_name' => 'Laura Gómez',
            'customer_phone' => '300 123 4567',
            'currency' => 'COP',
            'status' => 'paid',
            'items' => [['product' => 'plan-'.$plan->id, 'quantity' => 2]],
        ]);

        $order = Order::sole();
        $response->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('status', "Orden {$order->number()} creada (\$31.800 COP). Cuenta como venta en Finanzas y se agregaron 2 cuentas en «Cuentas»: falta ponerles el correo.");
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame('573001234567', $order->customer_phone);
        $this->assertNotNull($order->paid_at);
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'plan_id' => $plan->id, 'quantity' => 2, 'unit_price' => 15900]);
        $this->assertSame(2, $order->subscriptions()->where('service_id', $plan->service_id)->where('customer_name', 'Laura Gómez')->count());
        $this->assertEquals(31800, app(Finances::class)->totals(Currency::COP)['sales']);
    }

    public function test_a_pending_admin_order_adds_no_accounts_nor_sale(): void
    {
        $plan = $this->netflixMonthly();
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.orders.store'), [
            'customer_name' => 'Laura Gómez',
            'customer_phone' => '3001234567',
            'currency' => 'COP',
            'status' => 'pending',
            'items' => [['product' => 'plan-'.$plan->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(OrderStatus::Pending, Order::sole()->status);
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertEquals(0, app(Finances::class)->totals(Currency::COP)['sales']);
    }

    public function test_admin_order_requires_customer_and_products(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.orders.store'), [])
            ->assertSessionHasErrors(['customer_name', 'customer_phone', 'currency', 'status', 'items' => 'Agrega al menos un producto.']);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_admin_order_rejects_a_product_that_does_not_exist(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.orders.store'), [
            'customer_name' => 'Laura Gómez',
            'customer_phone' => '3001234567',
            'currency' => 'COP',
            'status' => 'paid',
            'items' => [['product' => 'plan-999', 'quantity' => 1]],
        ])->assertSessionHasErrors(['items' => 'Uno de los productos ya no existe. Revisa la lista.']);

        $this->assertDatabaseCount('orders', 0);
    }
}
