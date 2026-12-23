<?php

namespace Tests\Feature;

use App\Enums\PlanTier;
use App\Models\Plan;
use App\Models\Promotion;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);
        $this->actingAs(User::factory()->create());
    }

    public function test_guests_are_redirected_to_login(): void
    {
        auth()->logout();

        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_panel_pages_are_never_cached_and_cannot_be_framed(): void
    {
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Pragma', 'no-cache')
            ->assertHeaderMissing('ETag');

        $this->assertStringContainsString('no-store', $this->get(route('admin.dashboard'))->headers->get('Cache-Control'));
    }

    public function test_all_panel_pages_render(): void
    {
        $service = Service::first();
        $plan = Plan::first();
        $promotion = Promotion::first();

        foreach ([
            '/admin', '/admin/servicios', '/admin/servicios/create', "/admin/servicios/{$service->slug}/edit",
            "/admin/servicios/{$service->slug}/planes/create", "/admin/planes/{$plan->id}/edit",
            '/admin/categorias', '/admin/categorias/create', '/admin/promociones', '/admin/promociones/create',
            "/admin/promociones/{$promotion->id}/edit", '/admin/ajustes',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_toggle_service_and_plan_availability(): void
    {
        $service = Service::where('name', 'Netflix')->first();
        $plan = $service->plans->first();

        $this->patch(route('admin.services.toggle', $service))->assertRedirect();
        $this->assertFalse($service->fresh()->is_available);

        $this->patch(route('admin.plans.toggle', $plan))->assertRedirect();
        $this->assertFalse($plan->fresh()->is_available);
    }

    public function test_create_service_with_plan(): void
    {
        $this->post(route('admin.services.store'), [
            'name' => 'Apple TV+',
            'color' => '#000000',
            'features' => "Originales de Apple\n\n  Calidad 4K  ",
            'is_available' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('admin.services.edit', 'apple-tv'));

        $service = Service::where('slug', 'apple-tv')->firstOrFail();
        $this->assertSame(['Originales de Apple', 'Calidad 4K'], $service->features);

        $this->post(route('admin.plans.store', $service), [
            'name' => 'Perfil', 'duration_months' => 1, 'price_usd' => '2.50', 'price_cop' => '', 'is_available' => '1',
        ])->assertRedirect(route('admin.services.edit', $service));

        $this->assertNull($service->plans()->first()->price_cop);
    }

    public function test_submitting_the_same_plan_twice_does_not_duplicate_it(): void
    {
        $service = Service::where('slug', 'prime-video')->firstOrFail();
        $plan = ['name' => 'Perfil individual', 'duration_months' => 6, 'price_usd' => '10', 'is_available' => '1'];

        $this->post(route('admin.plans.store', $service), $plan)->assertRedirect(route('admin.services.edit', $service));
        $this->post(route('admin.plans.store', $service), $plan)
            ->assertSessionHasErrors(['duration_months' => 'Este servicio ya tiene un plan con ese nombre y esa duración.']);

        $this->assertSame(1, $service->plans()->where('duration_months', 6)->count());

        $saved = $service->plans()->where('duration_months', 6)->sole();
        $this->put(route('admin.plans.update', $saved), [...$plan, 'price_usd' => '9'])->assertSessionHasNoErrors();
    }

    public function test_plan_type_is_optional_and_tells_apart_plans_with_the_same_name(): void
    {
        $service = Service::where('slug', 'prime-video')->firstOrFail();
        $plan = ['name' => 'Perfil', 'duration_months' => 6, 'price_usd' => '10', 'is_available' => '1'];

        foreach (['', 'standard', 'premium'] as $tier) {
            $this->post(route('admin.plans.store', $service), [...$plan, 'tier' => $tier])->assertSessionHasNoErrors();
        }
        $this->post(route('admin.plans.store', $service), [...$plan, 'tier' => 'premium'])->assertSessionHasErrors('duration_months');
        $this->post(route('admin.plans.store', $service), [...$plan, 'tier' => 'oro'])->assertSessionHasErrors('tier');

        $saved = $service->plans()->where('name', 'Perfil')->orderBy('id')->get();
        $this->assertSame([null, PlanTier::Standard, PlanTier::Premium], $saved->pluck('tier')->all());

        $this->put(route('admin.plans.update', $saved[2]), [...$plan, 'tier' => '', 'duration_months' => 3])->assertSessionHasNoErrors();
        $this->assertNull($saved[2]->fresh()->tier);
    }

    public function test_bundled_service_logo_uses_a_relative_path_so_it_works_on_any_domain(): void
    {
        config(['app.url' => 'https://dominio-viejo.example.com']);

        $service = Service::create(['name' => 'Netflix', 'logo' => 'images/services/netflix.svg']);

        $this->assertSame('/images/services/netflix.svg', $service->logoUrl());
    }

    public function test_link_to_a_bundled_logo_on_an_old_domain_uses_the_current_domain(): void
    {
        $service = Service::create(['name' => 'Netflix', 'logo' => 'https://dominio-viejo.example.com/images/services/netflix.svg']);

        $this->assertSame('/images/services/netflix.svg', $service->logoUrl());
    }

    public function test_service_logo_can_be_a_link_instead_of_an_upload(): void
    {
        $link = 'https://cdn.example.com/vix.png';

        $this->post(route('admin.services.store'), ['name' => 'Vix Premium', 'color' => '#ff5a00', 'logo_url' => $link])
            ->assertRedirect(route('admin.services.edit', 'vix-premium'));

        $service = Service::where('slug', 'vix-premium')->firstOrFail();
        $this->assertSame($link, $service->logoUrl());

        $this->get(route('admin.services.edit', $service))->assertSee('src="'.$link.'"', false);

        $this->put(route('admin.services.update', $service), ['name' => 'Vix Premium', 'color' => '#ff5a00', 'logo_url' => 'http://inseguro.com/a.png'])
            ->assertSessionHasErrors(['logo_url' => 'Pega un enlace que empiece por https://']);
        $this->assertSame($link, $service->fresh()->logo);
    }

    public function test_promotion_percent_must_be_between_1_and_100(): void
    {
        foreach ([0, 101] as $percent) {
            $this->post(route('admin.promotions.store'), ['name' => 'X', 'percent' => $percent, 'scope' => 'all'])
                ->assertSessionHasErrors('percent');
        }
    }

    public function test_promotion_keeps_only_the_chosen_scope(): void
    {
        $service = Service::first();

        $this->post(route('admin.promotions.store'), [
            'name' => 'Black Friday', 'percent' => 35, 'scope' => 'service',
            'service_id' => $service->id, 'category_id' => $service->category_id, 'is_active' => '1',
        ])->assertRedirect(route('admin.promotions.index'));

        $promo = Promotion::where('name', 'Black Friday')->first();
        $this->assertSame($service->id, $promo->service_id);
        $this->assertNull($promo->category_id);
    }

    public function test_scope_requires_its_target(): void
    {
        $this->post(route('admin.promotions.store'), ['name' => 'X', 'percent' => 10, 'scope' => 'plan'])
            ->assertSessionHasErrors('plan_id');
    }

    public function test_update_settings(): void
    {
        $this->put(route('admin.settings.update'), [
            'store_name' => 'Mi tienda', 'rate_mode' => 'manual', 'usd_to_cop' => '4100', 'default_currency' => 'USD', 'whatsapp' => '+57 300 123 4567',
            'business_open' => '09:00', 'business_close' => '18:00',
        ])->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('09:00', Setting::get('business_open'));
        $this->assertSame('18:00', Setting::get('business_close'));

        $this->assertSame('4100', Setting::get('usd_to_cop'));
        $this->assertSame('USD', Setting::get('default_currency'));
        $this->assertSame('573001234567', Setting::get('whatsapp'));
    }
}
