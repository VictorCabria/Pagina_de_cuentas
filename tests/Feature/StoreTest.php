<?php

namespace Tests\Feature;

use App\Enums\PlanTier;
use App\Models\Plan;
use App\Models\Promotion;
use App\Models\Service;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);
        Setting::put(['rate_mode' => 'manual', 'usd_to_cop' => '4000', 'default_currency' => 'COP', 'whatsapp' => '573001234567']);
    }

    public function test_home_lists_active_services_with_their_starting_price(): void
    {
        Service::where('name', 'Max')->update(['is_active' => false]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Netflix')
            ->assertSee('$15.900') // precio real del plan de 1 mes
            ->assertDontSee('$13.300') // no el promedio del plan de 12 meses (159.900 / 12)
            ->assertSee('1 USD = $4.000 COP')
            ->assertDontSee('HBO, Warner y DC');
    }

    public function test_service_without_monthly_plan_shows_its_real_price_and_period(): void
    {
        // Autodesk solo tiene licencia de 12 meses: 14.99 USD × 4000 ≈ $60.000 al año, no $5.000 al mes.
        $this->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder(['AutoCAD, Revit, 3ds Max y más', '1 año', '$60.000'], false)
            ->assertDontSee('$5.000');
    }

    public function test_home_shows_the_discount_badge_of_a_running_promotion(): void
    {
        Promotion::create(['name' => 'Black Friday', 'percent' => 30, 'service_id' => Service::where('name', 'Spotify')->value('id'), 'is_active' => true]);

        $this->get(route('home'))->assertSee('-30%');
    }

    public function test_home_shows_the_licenses_section_only_when_there_are_active_licenses(): void
    {
        $this->get(route('home'))
            ->assertSee('id="licencias"', false)
            ->assertSeeInOrder(['Software profesional original', 'Adobe Creative Cloud', 'Elige tu plataforma']);

        Service::whereHas('category', fn ($query) => $query->where('slug', 'licencias'))->update(['is_active' => false]);

        $this->get(route('home'))->assertDontSee('id="licencias"', false);
    }

    public function test_service_page_shows_plans_and_add_to_cart_form(): void
    {
        $this->get(route('store.service', 'netflix'))
            ->assertOk()
            ->assertSee('$43.900')
            ->assertSee('action="'.route('cart.store').'"', false)
            ->assertSee('Agregar al carrito');
    }

    public function test_card_lists_each_plan_type_from_lowest_to_highest(): void
    {
        $disney = $this->disneyWithStandardAndPremium();
        $premium = $disney->plans()->where('tier', 'premium')->where('duration_months', 1)->sole();
        $yearly = $disney->plans()->where('tier', 'premium')->where('duration_months', 12)->sole();

        $this->get(route('home'))
            ->assertSeeInOrder(['Disney, Pixar, Marvel y Star Wars', 'Estándar', '$9.900', 'Premium', '$14.900'])
            ->assertSee(route('store.service', ['service' => $disney, 'plan' => $premium->id]))
            ->assertDontSee(route('store.service', ['service' => $disney, 'plan' => $yearly->id]));
    }

    public function test_card_of_plans_without_type_lists_durations_with_their_savings(): void
    {
        // 43.900 / 3 = 14.600 al mes (8% menos que 15.900); 159.900 / 12 = 13.300 (16% menos).
        $this->get(route('home'))->assertSeeInOrder([
            'Series y películas en 4K', '1 mes', '$15.900', '3 meses', 'Ahorra 8%', '$43.900', '1 año', 'Ahorra 16%', '$159.900',
        ]);
    }

    public function test_card_marks_only_the_sold_out_plan(): void
    {
        $disney = $this->disneyWithStandardAndPremium();
        $disney->plans()->where('tier', 'premium')->update(['is_available' => false]);

        $this->get(route('home'))
            ->assertSeeInOrder(['Disney, Pixar, Marvel y Star Wars', 'Estándar', '$9.900', 'Premium', 'Agotado'])
            ->assertDontSee('$14.900');
    }

    public function test_service_page_preselects_the_plan_chosen_in_the_card(): void
    {
        $disney = $this->disneyWithStandardAndPremium();
        $premium = $disney->plans()->where('tier', 'premium')->where('duration_months', 1)->sole();
        $url = route('store.service', ['service' => $disney, 'plan' => $premium->id]);

        $this->get($url)->assertViewHas('selectedPlan', fn (Plan $plan) => $plan->is($premium));

        // Si se agotó entre tanto, queda elegido uno que sí se pueda comprar.
        $disney->plans()->where('tier', 'premium')->update(['is_available' => false]);
        $this->get($url)->assertViewHas('selectedPlan', fn (Plan $plan) => $plan->tier === PlanTier::Standard);
    }

    public function test_service_page_groups_durations_by_plan_type_from_lowest_to_highest(): void
    {
        $disney = $this->disneyWithStandardAndPremium();
        $disney->plans()->create(['name' => 'Perfil', 'tier' => 'basic', 'duration_months' => 1, 'price_usd' => 1.99, 'price_cop' => 6900, 'sort_order' => 9]);
        $disney->plans()->create(['name' => 'Cuenta completa', 'duration_months' => 3, 'price_usd' => 9, 'price_cop' => 33300, 'sort_order' => 0]);

        $this->get(route('store.service', $disney))
            ->assertSeeInOrder(['Básico', 'Estándar', 'Premium', 'Otros', '$6.900', '$9.900', '$14.900', '$149.900', 'Cuenta completa', '$33.300', 'Total a pagar', '$6.900'])
            ->assertViewHas('selectedPlan', fn (Plan $plan) => $plan->tier === PlanTier::Basic);
    }

    public function test_sold_out_plan_type_cannot_be_chosen_in_the_service_page(): void
    {
        $disney = $this->disneyWithStandardAndPremium();
        $disney->plans()->where('tier', 'premium')->update(['is_available' => false]);

        $html = $this->get(route('store.service', $disney))->getContent();

        $this->assertMatchesRegularExpression('/data-tier-tab="premium"[^>]*\sdisabled[\s>]/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-tier-tab="standard"[^>]*\sdisabled[\s>]/', $html);
    }

    private function disneyWithStandardAndPremium(): Service
    {
        $disney = Service::where('slug', 'disney')->sole();
        $disney->plans()->delete();
        $disney->plans()->createMany([
            ['name' => 'Perfil', 'tier' => 'standard', 'duration_months' => 1, 'price_usd' => 2.99, 'price_cop' => 9900, 'sort_order' => 5],
            ['name' => 'Perfil', 'tier' => 'premium', 'duration_months' => 1, 'price_usd' => 3.99, 'price_cop' => 14900, 'sort_order' => 1],
            ['name' => 'Perfil', 'tier' => 'premium', 'duration_months' => 12, 'price_usd' => 39.99, 'price_cop' => 149900, 'sort_order' => 2],
        ]);

        return $disney;
    }

    public function test_sold_out_service_is_clearly_marked(): void
    {
        Service::where('slug', 'netflix')->update(['is_available' => false]);

        $this->get(route('home'))->assertDontSee('/servicio/netflix?plan=', false);
        $this->get(route('store.service', 'netflix'))
            ->assertSee('Este servicio no tiene cupos en este momento')
            ->assertDontSee('Agregar al carrito');
    }

    public function test_floating_whatsapp_support_button_shows_the_number(): void
    {
        $this->get(route('home'))
            ->assertSee('¡Hola! 👋 ¿Tienes dudas?')
            ->assertSee('+57 300 123 4567')
            ->assertSee('https://wa.me/573001234567?text=', false);
    }

    public function test_store_shows_open_during_business_hours_and_closed_outside_them(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00', 'America/Bogota'));
        $this->get(route('home'))->assertSee('8:00 a. m. a 11:00 p. m.')->assertSee('Abierto')->assertDontSee('Cerrado');

        $this->travelTo(CarbonImmutable::parse('2026-11-30 23:30', 'America/Bogota'));
        $this->get(route('home'))->assertSee('Cerrado')->assertDontSee('Abierto');
    }

    public function test_store_links_to_instagram(): void
    {
        $this->get(route('home'))
            ->assertSee('href="https://www.instagram.com/viconventas/"', false)
            ->assertSee('Síguenos en Instagram');
    }

    public function test_no_support_button_without_whatsapp(): void
    {
        Setting::put(['whatsapp' => '']);

        $this->get(route('home'))->assertDontSee('data-wa-toggle', false);
    }

    public function test_inactive_service_page_is_not_found(): void
    {
        Service::where('slug', 'netflix')->update(['is_active' => false]);

        $this->get(route('store.service', 'netflix'))->assertNotFound();
    }

    public function test_visitor_can_switch_currency(): void
    {
        $this->from(route('store.service', 'netflix'))
            ->get(route('store.currency', 'USD'))
            ->assertRedirect(route('store.service', 'netflix'))
            ->assertSessionHas('currency', 'USD');

        $this->get(route('store.service', 'netflix'))->assertSee('US$10.99');
    }

    public function test_unknown_currency_is_not_found(): void
    {
        $this->get('/moneda/EUR')->assertNotFound();
    }
}
