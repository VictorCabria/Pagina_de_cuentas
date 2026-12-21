<?php

namespace Tests\Feature;

use App\Models\OwnAccount;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_see_own_accounts_suppliers_or_secrets(): void
    {
        $account = OwnAccount::factory()->create();

        $this->get(route('admin.own-accounts.index'))->assertRedirect(route('login'));
        $this->get(route('admin.own-accounts.secrets', $account))->assertRedirect(route('login'));
        $this->get(route('admin.suppliers.index'))->assertRedirect(route('login'));
    }

    public function test_occupied_profiles_are_current_customers_of_that_account_plus_the_reserved_ones(): void
    {
        $this->actingAs(User::factory()->create());
        $account = OwnAccount::factory()->create(['account_email' => 'madre@correo.com', 'profiles_total' => 5, 'profiles_reserved' => 1]);
        $sold = ['service_id' => $account->service_id, 'account_email' => 'Madre@correo.com'];
        Subscription::factory()->create([...$sold, 'customer_name' => 'Laura']);
        Subscription::factory()->create([...$sold, 'expires_on' => today()]);
        // No ocupan: vencida, otro correo y otra plataforma.
        Subscription::factory()->create([...$sold, 'expires_on' => today()->subDay()]);
        Subscription::factory()->create([...$sold, 'account_email' => 'otra@correo.com']);
        Subscription::factory()->create(['account_email' => 'madre@correo.com']);

        $this->get(route('admin.own-accounts.index'))->assertOk()
            ->assertViewHas('totals', ['accounts' => 1, 'profiles' => 5, 'used' => 3, 'free' => 2])
            ->assertSee('3 de 5 ocupados')
            ->assertSee('Laura')
            ->assertDontSee('madre@correo.com')
            ->assertDontSee($account->account_password);
    }

    public function test_overbooked_accounts_are_flagged_and_expired_ones_do_not_add_free_profiles(): void
    {
        $this->actingAs(User::factory()->create());
        $full = OwnAccount::factory()->create(['profiles_total' => 1]);
        Subscription::factory()->count(2)->create(['service_id' => $full->service_id, 'account_email' => $full->account_email]);
        OwnAccount::factory()->create(['expires_on' => today()->subDay()]);

        $this->get(route('admin.own-accounts.index'))
            ->assertViewHas('totals', ['accounts' => 1, 'profiles' => 1, 'used' => 2, 'free' => 0])
            ->assertSee('1 de más')
            ->assertSee('Vencida');
    }

    public function test_admin_manages_an_own_account_and_a_blank_password_keeps_the_saved_one(): void
    {
        $this->actingAs(User::factory()->create());
        $supplier = Supplier::factory()->create();
        $data = [
            'service_id' => Service::create(['name' => 'Netflix'])->id,
            'supplier_id' => $supplier->id,
            'account_email' => ' Madre@Correo.com ',
            'account_password' => 'secreta-1',
            'profiles_total' => 5,
        ];

        $this->get(route('admin.own-accounts.create'))->assertOk();
        $this->post(route('admin.own-accounts.store'), $data)->assertRedirect(route('admin.own-accounts.index'));
        $account = OwnAccount::sole();
        $this->assertSame('madre@correo.com', $account->account_email);
        $this->assertSame(0, $account->profiles_reserved);

        $this->get(route('admin.own-accounts.edit', $account))->assertOk()->assertDontSee('secreta-1');
        $this->put(route('admin.own-accounts.update', $account), [...$data, 'account_password' => '', 'profiles_reserved' => 2])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $account->refresh()->profiles_reserved);
        $this->getJson(route('admin.own-accounts.secrets', $account))
            ->assertExactJson(['email' => 'madre@correo.com', 'password' => 'secreta-1']);

        $this->delete(route('admin.suppliers.destroy', $supplier));
        $this->assertNull($account->refresh()->supplier_id);

        $this->delete(route('admin.own-accounts.destroy', $account));
        $this->assertModelMissing($account);
    }

    public function test_own_account_rejects_repeated_email_and_more_reserved_than_total(): void
    {
        $this->actingAs(User::factory()->create());
        $account = OwnAccount::factory()->create(['account_email' => 'madre@correo.com']);

        $this->post(route('admin.own-accounts.store'), [
            'service_id' => $account->service_id,
            'account_email' => 'MADRE@correo.com',
            'profiles_total' => 4,
            'profiles_reserved' => 5,
        ])->assertSessionHasErrors(['account_email', 'profiles_reserved']);
    }

    public function test_supplier_is_saved_with_phone_or_link(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.suppliers.create'))->assertOk();
        $this->post(route('admin.suppliers.store'), ['name' => 'Con número', 'phone' => '300 123 4567'])->assertSessionHasNoErrors();
        $this->post(route('admin.suppliers.store'), ['name' => 'Con link', 'link' => 't.me/proveedor'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('suppliers', ['name' => 'Con número', 'phone' => '573001234567']);
        $this->assertDatabaseHas('suppliers', ['name' => 'Con link', 'link' => 'https://t.me/proveedor']);
        $this->get(route('admin.suppliers.index'))->assertOk()
            ->assertSee('https://wa.me/573001234567')
            ->assertSee('https://t.me/proveedor');

        $supplier = Supplier::firstWhere('name', 'Con link');
        $this->get(route('admin.suppliers.edit', $supplier))->assertOk();
        $this->put(route('admin.suppliers.update', $supplier), ['name' => 'Renombrado', 'link' => $supplier->link])->assertSessionHasNoErrors();
        $this->assertSame('Renombrado', $supplier->refresh()->name);
    }

    public function test_supplier_needs_a_contact_and_a_safe_link(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.suppliers.store'), ['name' => 'Sin datos'])->assertSessionHasErrors('phone');
        $this->post(route('admin.suppliers.store'), ['name' => 'Malo', 'link' => 'javascript:alert(1)'])->assertSessionHasErrors('link');
        $this->assertDatabaseCount('suppliers', 0);
    }
}
