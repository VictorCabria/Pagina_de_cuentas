<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Renewal;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::put(['rate_mode' => 'manual', 'usd_to_cop' => '4000', 'default_currency' => 'COP']);
    }

    public function test_guests_cannot_see_customers(): void
    {
        $this->get(route('admin.customers.index'))->assertRedirect(route('login'));
    }

    public function test_customers_are_grouped_by_phone_with_their_purchases_renewals_and_total(): void
    {
        $this->travelTo('2026-11-15');
        Order::factory()->status(OrderStatus::Paid)->create(['customer_name' => 'Laura', 'customer_phone' => '573001112233', 'total' => 40000]);
        Order::factory()->status(OrderStatus::Pending)->create(['customer_name' => 'Laura', 'customer_phone' => '573001112233', 'total' => 900000]);
        $laura = Subscription::factory()->create(['customer_name' => 'Laura G.', 'customer_phone' => '573001112233']);
        Renewal::factory()->forSubscription($laura)->create(['amount' => 15000]);
        Renewal::factory()->forSubscription($laura)->create(['amount' => 2, 'currency' => Currency::USD]);
        Order::factory()->status(OrderStatus::Delivered)->create(['customer_name' => 'Pedro', 'customer_phone' => '573009998877', 'total' => 90000]);
        $this->actingAs(User::factory()->create());

        $response = $this->get(route('admin.customers.index'))->assertOk();

        $customers = $response->viewData('customers')->values();
        $this->assertSame(['Pedro', 'Laura G.'], $customers->pluck('name')->all());
        // Laura: 40.000 + 15.000 + 2 USD (8.000).
        $this->assertSame(63000.0, $customers[1]['total']);
        $this->assertSame(1, $customers[1]['orders']);
        $this->assertSame(2, $customers[1]['renewals']);
        $this->assertSame(1, $customers[1]['subscriptions']->count());
        $response->assertSee('$153.000')->assertSee('$63.000');
    }

    public function test_renewals_of_a_deleted_account_still_count_for_the_customer(): void
    {
        $subscription = Subscription::factory()->create(['customer_name' => 'Ana', 'customer_phone' => '573004445566']);
        Renewal::factory()->forSubscription($subscription)->create(['amount' => 15000]);
        $subscription->delete();
        $this->actingAs(User::factory()->create());

        $response = $this->get(route('admin.customers.index'))->assertOk();

        $this->assertSame([15000.0], $response->viewData('customers')->pluck('total')->all());
    }

    public function test_accounts_without_phone_join_the_only_customer_with_that_name(): void
    {
        Subscription::factory()->create(['customer_name' => 'Celianeth', 'customer_phone' => '50764725095']);
        Subscription::factory()->create(['customer_name' => 'CELIANETH ', 'customer_phone' => null]);
        Subscription::factory()->create(['customer_name' => 'Ana', 'customer_phone' => '573001111111']);
        Subscription::factory()->create(['customer_name' => 'Ana', 'customer_phone' => '573002222222']);
        Subscription::factory()->create(['customer_name' => 'Ana', 'customer_phone' => null]);
        $this->actingAs(User::factory()->create());

        $customers = $this->get(route('admin.customers.index'))->assertOk()->viewData('customers');

        $this->assertSame(2, $customers['50764725095']['subscriptions']->count());
        $this->assertArrayNotHasKey('nombre:celianeth', $customers->all());
        // Dos Anas con número distinto: la que no tiene número queda aparte.
        $this->assertSame(1, $customers['nombre:ana']['subscriptions']->count());
    }

    public function test_search_filters_by_name_or_phone(): void
    {
        Subscription::factory()->create(['customer_name' => 'Laura', 'customer_phone' => '573001112233']);
        Subscription::factory()->create(['customer_name' => 'Pedro', 'customer_phone' => '573009998877']);
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.customers.index', ['q' => 'lau']))->assertOk()
            ->assertViewHas('customers', fn ($customers) => $customers->pluck('name')->all() === ['Laura']);
        $this->get(route('admin.customers.index', ['q' => '300 999']))->assertOk()
            ->assertViewHas('customers', fn ($customers) => $customers->pluck('name')->all() === ['Pedro']);
    }
}
