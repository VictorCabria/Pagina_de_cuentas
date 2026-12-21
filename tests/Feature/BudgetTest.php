<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Models\BudgetItem;
use App\Models\Purchase;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::put(['rate_mode' => 'manual', 'usd_to_cop' => '4000', 'default_currency' => 'COP']);
    }

    public function test_guests_cannot_see_the_budget(): void
    {
        $this->get(route('admin.budget.index'))->assertRedirect(route('login'));
    }

    public function test_budget_totals_quantities_in_one_currency_without_touching_finances(): void
    {
        $this->actingAs(User::factory()->create());
        Purchase::factory()->create(['amount' => 10000]);
        BudgetItem::factory()->create(['quantity' => 3, 'unit_amount' => 20000]);
        BudgetItem::factory()->create(['quantity' => 2, 'unit_amount' => 5, 'currency' => Currency::USD]);

        // 3 × 20.000 + 2 × 5 USD (40.000) = 100.000.
        $this->get(route('admin.budget.index'))->assertOk()
            ->assertViewHas('total', 100000.0)
            ->assertViewHas('accounts', 5);
        $this->get(route('admin.finances'))
            ->assertViewHas('totals', fn (array $totals) => $totals['investment'] === 10000.0 && $totals['profit'] === -10000.0);
    }

    public function test_items_are_listed_by_date_with_undated_ones_last(): void
    {
        $this->actingAs(User::factory()->create());
        BudgetItem::factory()->create(['description' => 'Sin fecha aún']);
        BudgetItem::factory()->create(['description' => 'Enero', 'planned_on' => '2027-01-10']);
        BudgetItem::factory()->create(['description' => 'Diciembre', 'planned_on' => '2026-12-28']);

        $this->get(route('admin.budget.index'))->assertSeeInOrder(['Diciembre', 'Enero', 'Sin fecha aún']);
    }

    public function test_admin_manages_budget_items(): void
    {
        $this->actingAs(User::factory()->create());
        $data = ['service_id' => Service::create(['name' => 'Netflix'])->id, 'quantity' => 2, 'unit_amount' => 25000, 'currency' => 'COP'];

        $this->get(route('admin.budget.create'))->assertOk();
        $this->post(route('admin.budget.store'), $data)->assertRedirect(route('admin.budget.index'));
        $item = BudgetItem::sole();
        $this->assertSame(50000.0, $item->total());

        $this->get(route('admin.budget.edit', $item))->assertOk();
        $this->put(route('admin.budget.update', $item), [...$data, 'service_id' => '', 'description' => 'Dominio'])->assertSessionHasNoErrors();
        $this->assertSame('Dominio', $item->refresh()->label());

        $this->delete(route('admin.budget.destroy', $item));
        $this->assertModelMissing($item);
    }

    public function test_budget_item_needs_what_to_buy_and_a_positive_amount(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.budget.store'), ['quantity' => 0, 'unit_amount' => 0, 'currency' => 'COP'])
            ->assertSessionHasErrors(['service_id', 'quantity', 'unit_amount']);
    }
}
