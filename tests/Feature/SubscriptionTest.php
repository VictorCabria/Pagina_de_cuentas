<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Models\Combo;
use App\Models\Order;
use App\Models\Renewal;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Support\CartLine;
use App\Support\SubscriptionsSpreadsheet;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);
        $this->actingAs(User::factory()->create());
    }

    private function service(string $slug): Service
    {
        return Service::where('slug', $slug)->firstOrFail();
    }

    /** Orden con 2 × Netflix 3 meses y un combo Disney+ + Spotify de 1 mes. */
    private function paidOrderCandidate(): Order
    {
        $order = Order::factory()->create(['customer_name' => 'Laura Gómez', 'customer_phone' => '573001234567']);
        $netflixQuarter = $this->service('netflix')->plans()->where('duration_months', 3)->firstOrFail();
        $combo = Combo::factory()->create(['name' => 'Combo Prueba']);
        $combo->plans()->attach([
            $this->service('disney')->plans()->where('duration_months', 1)->value('id'),
            $this->service('spotify')->plans()->where('duration_months', 1)->value('id'),
        ]);

        $order->items()->createMany([
            ['plan_id' => $netflixQuarter->id, 'service_name' => 'Netflix', 'plan_name' => 'Perfil', 'duration_months' => 3, 'quantity' => 2, 'unit_price' => 43900, 'original_price' => 43900],
            ['combo_id' => $combo->id, 'service_name' => 'Combo Prueba', 'plan_name' => 'Incluye', 'duration_months' => 1, 'quantity' => 1, 'unit_price' => 20000, 'original_price' => 20000],
        ]);

        return $order;
    }

    public function test_marking_an_order_paid_adds_its_accounts_with_customer_and_dates(): void
    {
        $this->travelTo('2026-11-17');
        $order = $this->paidOrderCandidate();

        $this->patch(route('admin.orders.update', $order), ['status' => 'paid'])
            ->assertSessionHas('status', "Orden {$order->number()}: Pagada. Se agregaron 4 cuentas en «Cuentas»: falta ponerles el correo.");

        $subscriptions = Subscription::with('service')->where('order_id', $order->id)->get();
        $this->assertSame(['disney', 'netflix', 'netflix', 'spotify'], $subscriptions->pluck('service.slug')->sort()->values()->all());
        $this->assertTrue($subscriptions->every(fn ($row) => $row->customer_name === 'Laura Gómez' && $row->customer_phone === '573001234567' && $row->account_email === null));
        $this->assertSame('2027-02-17', $subscriptions->firstWhere('service.slug', 'netflix')->expires_on->toDateString());
        $this->assertSame('2026-12-17', $subscriptions->firstWhere('service.slug', 'spotify')->expires_on->toDateString());

        // Marcarla Entregada después no duplica las cuentas
        $this->patch(route('admin.orders.update', $order), ['status' => 'delivered']);
        $this->assertSame(4, Subscription::where('order_id', $order->id)->count());
    }

    public function test_pending_or_cancelled_orders_do_not_add_accounts(): void
    {
        $order = $this->paidOrderCandidate();

        $this->patch(route('admin.orders.update', $order), ['status' => 'cancelled']);

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_admin_completes_an_account_and_the_password_is_stored_encrypted(): void
    {
        $subscription = Subscription::factory()->withoutAccount()->create(['service_id' => $this->service('netflix')->id]);

        $this->get(route('admin.subscriptions.index'))->assertSee('+ Poner correo');

        $this->put(route('admin.subscriptions.update', $subscription), [
            'service_id' => $subscription->service_id,
            'customer_name' => 'Laura',
            'customer_phone' => '300 123 4567',
            'account_email' => 'cuenta@ejemplo.com',
            'account_password' => 'Secreta123',
            'profile_name' => 'PIXEL',
            'pin' => '1818',
            'starts_on' => '2026-11-17',
            'expires_on' => '2026-12-17',
        ])->assertRedirect(route('admin.subscriptions.index', ['servicio' => $subscription->service_id]));

        $subscription->refresh();
        $this->assertSame('cuenta@ejemplo.com', $subscription->account_email);
        $this->assertSame('Secreta123', $subscription->account_password);
        $this->assertSame('573001234567', $subscription->customer_phone);
        $this->assertNotSame('Secreta123', DB::table('subscriptions')->value('account_password'));

        $this->assertStringContainsString('Contraseña: Secreta123', $subscription->credentialsMessage());
        $this->assertStringContainsString('Tu perfil: PIXEL', $subscription->credentialsMessage());
        $this->assertStringContainsString('PIN de tu perfil: 1818', $subscription->credentialsMessage());

        $this->get(route('admin.subscriptions.index'))->assertSeeInOrder(['cu****@ejemplo.com', 'PIXEL', 'PIN']);
    }

    public function test_listing_masks_credentials_and_reveals_them_only_on_demand(): void
    {
        $subscription = Subscription::factory()->create([
            'service_id' => $this->service('netflix')->id,
            'customer_phone' => '573001234567',
            'account_email' => 'fiera152022@gmail.com',
            'account_password' => 'Secreta123',
            'pin' => '1818',
        ]);

        $this->get(route('admin.subscriptions.index'))->assertOk()
            ->assertSee('fi*********@gmail.com')
            ->assertDontSee('fiera152022')
            ->assertDontSee('Secreta123')
            ->assertDontSee('1818')
            ->assertSee(route('admin.subscriptions.send-credentials', $subscription), false);

        $this->getJson(route('admin.subscriptions.secrets', $subscription))->assertOk()
            ->assertExactJson(['email' => 'fiera152022@gmail.com', 'password' => 'Secreta123', 'pin' => '1818']);

        $redirect = $this->get(route('admin.subscriptions.send-credentials', $subscription))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/573001234567?text=', $redirect);
        $this->assertStringContainsString(rawurlencode('Secreta123'), $redirect);
    }

    public function test_guests_cannot_reveal_credentials(): void
    {
        $subscription = Subscription::factory()->create(['account_email' => 'cuenta@ejemplo.com', 'account_password' => 'Secreta123']);
        auth()->logout();

        $this->getJson(route('admin.subscriptions.secrets', $subscription))->assertUnauthorized();
        $this->get(route('admin.subscriptions.send-credentials', $subscription))->assertRedirect(route('login'));
    }

    public function test_edit_form_does_not_carry_the_password_or_pin_and_keeps_them_when_left_empty(): void
    {
        $subscription = Subscription::factory()->create([
            'service_id' => $this->service('netflix')->id, 'account_email' => 'cuenta@ejemplo.com',
            'account_password' => 'Secreta123', 'pin' => '1818',
        ]);

        $this->get(route('admin.subscriptions.edit', $subscription))->assertOk()
            ->assertDontSee('Secreta123')
            ->assertDontSee('1818')
            ->assertSee('Déjala vacía para no cambiarla.');

        $this->put(route('admin.subscriptions.update', $subscription), [
            'service_id' => $subscription->service_id, 'customer_name' => 'Laura Editada',
            'account_email' => 'cuenta@ejemplo.com', 'account_password' => '', 'pin' => '',
            'starts_on' => $subscription->starts_on->toDateString(), 'expires_on' => $subscription->expires_on->toDateString(),
        ])->assertSessionHasNoErrors();

        $subscription->refresh();
        $this->assertSame('Laura Editada', $subscription->customer_name);
        $this->assertSame('Secreta123', $subscription->account_password);
        $this->assertSame('1818', $subscription->pin);
    }

    public function test_admin_adds_an_account_manually(): void
    {
        $this->post(route('admin.subscriptions.store'), [
            'service_id' => $this->service('crunchyroll')->id,
            'customer_name' => 'Miguel',
            'account_email' => 'anime@ejemplo.com',
            'starts_on' => '2026-11-17',
            'expires_on' => '2026-11-01',
        ])->assertSessionHasErrors(['expires_on' => 'El vencimiento no puede ser antes del inicio.']);

        $this->post(route('admin.subscriptions.store'), [
            'service_id' => $this->service('crunchyroll')->id,
            'customer_name' => 'Miguel',
            'account_email' => 'anime@ejemplo.com',
            'starts_on' => '2026-11-17',
            'expires_on' => '2027-11-17',
        ])->assertRedirect(route('admin.subscriptions.index'));

        $this->assertDatabaseHas('subscriptions', ['customer_name' => 'Miguel', 'account_email' => 'anime@ejemplo.com', 'order_id' => null]);
    }

    public function test_status_filters_and_search(): void
    {
        $this->travelTo('2026-11-17');
        Setting::put(['alert_days' => '0']); // sin avisos en la campana: aquí solo se prueba la tabla
        $netflix = $this->service('netflix')->id;
        Subscription::factory()->withoutAccount()->create(['service_id' => $netflix, 'customer_name' => 'Sin Correo']);
        Subscription::factory()->create(['service_id' => $netflix, 'customer_name' => 'Por Vencer', 'expires_on' => '2026-11-20']);
        Subscription::factory()->create(['service_id' => $netflix, 'customer_name' => 'Ya Vencida', 'expires_on' => '2026-11-10']);
        Subscription::factory()->create(['service_id' => $netflix, 'customer_name' => 'Al Dia', 'expires_on' => '2027-01-01']);

        $this->get(route('admin.subscriptions.index', ['estado' => 'falta-correo']))
            ->assertSee('Sin Correo')->assertDontSee('Por Vencer')->assertDontSee('Ya Vencida');
        $this->get(route('admin.subscriptions.index', ['estado' => 'vence-pronto']))
            ->assertSee('Por Vencer')->assertSee('quedan 3 días')->assertDontSee('Al Dia');
        $this->get(route('admin.subscriptions.index', ['estado' => 'vencidas']))
            ->assertSee('Ya Vencida')->assertSee('venció hace 7 días')->assertDontSee('Al Dia');
        $this->get(route('admin.subscriptions.index', ['q' => 'al dia']))
            ->assertSee('Al Dia')->assertDontSee('Sin Correo');
    }

    public function test_renew_extends_from_the_expiry_or_from_today_if_expired_and_records_the_payment(): void
    {
        $this->travelTo('2026-11-17');
        $active = Subscription::factory()->create(['expires_on' => '2026-11-20']);
        $expired = Subscription::factory()->create(['expires_on' => '2026-11-01']);

        $this->patch(route('admin.subscriptions.renew', $active), ['months' => 3, 'amount' => 45000, 'currency' => 'COP', 'paid_on' => '2026-11-17'])
            ->assertRedirect()
            ->assertSessionHas('status', "Cuenta de {$active->customer_name} renovada hasta el 20 de febrero (\$45.000 anotados como renovación).");
        $this->patch(route('admin.subscriptions.renew', $expired), ['months' => 1, 'amount' => 5, 'currency' => 'USD', 'paid_on' => '2026-11-16']);

        $this->assertSame('2027-02-20', $active->fresh()->expires_on->toDateString());
        $this->assertSame('2026-12-17', $expired->fresh()->expires_on->toDateString());
        $this->assertDatabaseHas('renewals', [
            'subscription_id' => $active->id, 'service_id' => $active->service_id, 'customer_name' => $active->customer_name,
            'customer_phone' => $active->customer_phone, 'months' => 3, 'amount' => 45000, 'currency' => 'COP',
            'paid_on' => '2026-11-17 00:00:00', 'expires_on' => '2027-02-20 00:00:00',
        ]);
        $this->assertDatabaseHas('renewals', ['subscription_id' => $expired->id, 'amount' => 5, 'currency' => 'USD']);
    }

    public function test_renew_without_months_or_date_neither_extends_nor_records(): void
    {
        $subscription = Subscription::factory()->create(['expires_on' => '2026-11-20']);

        $this->patch(route('admin.subscriptions.renew', $subscription), [])
            ->assertSessionHasErrors(['months', 'paid_on']);

        $this->assertSame('2026-11-20', $subscription->fresh()->expires_on->toDateString());
        $this->assertDatabaseCount('renewals', 0);
    }

    public function test_renew_without_amount_charges_the_platform_plan_price(): void
    {
        $this->travelTo('2026-11-17');
        $subscription = Subscription::factory()->create(['service_id' => $this->service('netflix')->id, 'expires_on' => '2026-11-20']);

        // Hay plan de 3 meses (43.900): se cobra ese.
        $this->patch(route('admin.subscriptions.renew', $subscription), ['months' => 3, 'paid_on' => '2026-11-17'])
            ->assertSessionHasNoErrors();
        // No hay plan de 2 meses: 2 × el de 1 mes (15.900).
        $this->patch(route('admin.subscriptions.renew', $subscription), ['months' => 2, 'paid_on' => '2026-11-17']);

        $this->assertDatabaseHas('renewals', ['subscription_id' => $subscription->id, 'months' => 3, 'amount' => 43900, 'currency' => 'COP']);
        $this->assertDatabaseHas('renewals', ['subscription_id' => $subscription->id, 'months' => 2, 'amount' => 31800, 'currency' => 'COP']);
    }

    public function test_renew_charges_the_price_of_the_plan_type_that_was_ordered(): void
    {
        $disney = $this->service('disney');
        $disney->plans()->delete();
        $disney->plans()->create(['name' => 'Perfil', 'tier' => 'standard', 'duration_months' => 1, 'price_usd' => 3, 'price_cop' => 9900]);
        $premium = $disney->plans()->create(['name' => 'Perfil', 'tier' => 'premium', 'duration_months' => 1, 'price_usd' => 4, 'price_cop' => 14900]);

        $order = Order::factory()->create(['currency' => 'COP']);
        $order->addLines(collect([new CartLine($premium, $premium->price(Currency::COP), 1)]));
        $this->assertSame('Premium · Perfil', $order->items()->sole()->plan_name);

        $subscription = Subscription::factory()->create(['service_id' => $disney->id, 'order_id' => $order->id]);
        $this->patch(route('admin.subscriptions.renew', $subscription), ['months' => 1, 'paid_on' => today()->toDateString()])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('renewals', ['subscription_id' => $subscription->id, 'amount' => 14900]);
    }

    public function test_renew_without_amount_is_rejected_when_the_platform_has_no_price(): void
    {
        $subscription = Subscription::factory()->create(['expires_on' => '2026-11-20']);

        $this->patch(route('admin.subscriptions.renew', $subscription), ['months' => 1, 'paid_on' => today()->toDateString()])
            ->assertSessionHasErrors(['amount' => 'Esta plataforma no tiene precio en Servicios: escribe cuánto pagó.']);

        $this->assertDatabaseCount('renewals', 0);
    }

    public function test_renew_rejects_a_future_payment_date(): void
    {
        $this->travelTo('2026-11-17');
        $subscription = Subscription::factory()->create();

        $this->patch(route('admin.subscriptions.renew', $subscription), ['months' => 1, 'amount' => 15000, 'currency' => 'COP', 'paid_on' => '2026-11-18'])
            ->assertSessionHasErrors(['paid_on' => 'La fecha de pago no puede ser futura.']);

        $this->assertDatabaseCount('renewals', 0);
    }

    public function test_renew_form_shows_the_platform_price_over_what_was_paid_before(): void
    {
        $subscription = Subscription::factory()->create(['service_id' => $this->service('netflix')->id]);
        Renewal::factory()->forSubscription($subscription)->create(['months' => 3, 'amount' => 45000, 'currency' => 'COP']);

        $this->get(route('admin.subscriptions.index'))->assertOk()
            ->assertSeeInOrder(['Se cobra', '$15.900']);
    }

    public function test_renew_form_uses_the_last_price_paid_when_the_platform_has_no_plans(): void
    {
        $subscription = Subscription::factory()->create();
        Renewal::factory()->forSubscription($subscription)->create(['months' => 3, 'amount' => 45000, 'currency' => 'COP']);

        $this->get(route('admin.subscriptions.index'))->assertOk()
            ->assertSeeInOrder(['Se cobra', '$15.000']);
    }

    public function test_account_shows_its_purchase_and_renewals_with_the_total_paid(): void
    {
        $this->travelTo('2026-11-17');
        $order = $this->paidOrderCandidate();
        $this->patch(route('admin.orders.update', $order), ['status' => 'paid']);
        $netflix = Subscription::where('order_id', $order->id)->where('service_id', $this->service('netflix')->id)->first();
        Renewal::factory()->forSubscription($netflix)->create(['amount' => 15000, 'paid_on' => '2026-12-01']);
        Renewal::factory()->forSubscription($netflix)->create(['amount' => 16000, 'paid_on' => '2027-01-01']);

        // 43.900 de la orden + 15.000 + 16.000.
        $this->get(route('admin.subscriptions.index', ['q' => 'Laura']))->assertOk()
            ->assertSeeInOrder(['2 renovaciones · $74.900', 'Compra', '17/11/2026', '$43.900', 'Renovación', '01/12/2026', '$15.000', 'Renovación', '01/01/2027', '$16.000'])
            ->assertSee('en combo');
    }

    public function test_renewal_payment_is_kept_when_the_account_is_deleted(): void
    {
        $subscription = Subscription::factory()->create();
        $renewal = Renewal::factory()->forSubscription($subscription)->create();

        $this->delete(route('admin.subscriptions.destroy', $subscription));

        $this->assertModelExists($renewal);
        $this->assertNull($renewal->fresh()->subscription_id);
    }

    public function test_guests_cannot_see_accounts(): void
    {
        auth()->logout();

        $this->get(route('admin.subscriptions.index'))->assertRedirect(route('login'));
    }

    public function test_form_asks_for_known_emails_and_passwords_one_at_a_time(): void
    {
        $netflix = $this->service('netflix');
        Subscription::factory()->create([
            'service_id' => $netflix->id, 'account_email' => 'cuenta@ejemplo.com', 'account_password' => 'Secreta123',
        ]);

        $this->get(route('admin.subscriptions.create'))->assertOk()
            ->assertDontSee('cuenta@ejemplo.com')
            ->assertDontSee('Secreta123');

        $this->getJson(route('admin.subscriptions.known-emails', ['service_id' => $netflix->id]))
            ->assertOk()
            ->assertExactJson(['cuenta@ejemplo.com']);
        $this->getJson(route('admin.subscriptions.known-emails', ['service_id' => $this->service('spotify')->id]))
            ->assertExactJson([]);

        $this->getJson(route('admin.subscriptions.known-password', ['service_id' => $netflix->id, 'email' => 'cuenta@ejemplo.com']))
            ->assertOk()
            ->assertExactJson(['password' => 'Secreta123']);

        $this->getJson(route('admin.subscriptions.known-password', ['service_id' => $netflix->id, 'email' => 'otra@ejemplo.com']))
            ->assertNotFound();
        $this->getJson(route('admin.subscriptions.known-password', ['service_id' => $this->service('spotify')->id, 'email' => 'cuenta@ejemplo.com']))
            ->assertNotFound();
    }

    public function test_guests_cannot_ask_for_a_saved_password(): void
    {
        $netflix = $this->service('netflix');
        Subscription::factory()->create([
            'service_id' => $netflix->id, 'account_email' => 'cuenta@ejemplo.com', 'account_password' => 'Secreta123',
        ]);
        auth()->logout();

        $this->getJson(route('admin.subscriptions.known-password', ['service_id' => $netflix->id, 'email' => 'cuenta@ejemplo.com']))
            ->assertUnauthorized();
    }

    public function test_export_downloads_an_excel_with_one_block_per_platform(): void
    {
        $this->travelTo('2026-11-18');
        Subscription::factory()->create([
            'service_id' => $this->service('netflix')->id,
            'customer_name' => 'Celianeth',
            'customer_phone' => '50764725095',
            'account_email' => 'cuenta@example.com',
            'account_password' => 'clave15%',
            'profile_name' => 'PIXEL',
            'pin' => '0505',
            'starts_on' => '2026-03-01',
            'expires_on' => '2027-03-01',
            'notes' => 'Pago 2$',
        ]);
        Subscription::factory()->create(['service_id' => $this->service('spotify')->id, 'customer_name' => 'Patri', 'profile_name' => null]);

        $response = $this->get(route('admin.subscriptions.export'))
            ->assertOk()
            ->assertDownload('cuentas-2026-11-18.xlsx');

        $rows = $this->readSpreadsheet($response->streamedContent());

        $this->assertSame('CUENTA DE NETFLIX', $rows[3]['C']);
        $this->assertSame(SubscriptionsSpreadsheet::HEADINGS, array_values(array_slice($rows[4], 2)));
        $this->assertSame(
            ['+507 6472-5095', 'Celianeth (PIXEL)', 'cuenta@example.com', 'clave15%', '0505', '1 de marzo de 2026', '1 de marzo de 2027', 'Pago 2$'],
            array_values(array_slice($rows[5], 2)),
        );
        $this->assertNull($rows[6]['C']);
        $this->assertSame('CUENTA DE SPOTIFY', $rows[7]['C']);
        $this->assertSame('Patri', $rows[9]['D']);
    }

    public function test_guests_cannot_export_accounts(): void
    {
        auth()->logout();

        $this->get(route('admin.subscriptions.export'))->assertRedirect(route('login'));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function readSpreadsheet(string $contents): array
    {
        $path = tempnam(sys_get_temp_dir(), 'cuentas');
        file_put_contents($path, $contents);

        try {
            return IOFactory::load($path)->getActiveSheet()->toArray(null, false, false, true);
        } finally {
            unlink($path);
        }
    }
}
