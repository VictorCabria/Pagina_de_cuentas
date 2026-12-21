<x-layouts.admin :title="$account->exists ? 'Editar cuenta nuestra' : 'Agregar cuenta nuestra'">
    @php($passwordSaved = $account->exists && filled($account->account_password))
    <form method="POST"
          action="{{ $account->exists ? route('admin.own-accounts.update', $account) : route('admin.own-accounts.store') }}"
          class="card max-w-2xl space-y-5">
        @csrf
        @if ($account->exists)
            @method('PUT')
        @endif

        <div class="grid gap-5 sm:grid-cols-2">
            <x-select name="service_id" label="Plataforma" :value="$account->service_id" placeholder="Elige una plataforma" required
                      :options="$services->pluck('name', 'id')" />
            <x-select name="supplier_id" label="Proveedor" :value="$account->supplier_id" placeholder="Sin proveedor"
                      :options="$suppliers->pluck('name', 'id')" />
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <x-field name="account_email" label="Cuenta (correo)" :value="$account->account_email" required maxlength="255" autocomplete="off"
                     placeholder="correo@ejemplo.com" hint="El mismo que pones en Cuentas: así se cuentan solos los perfiles vendidos." />
            <x-field name="account_password" label="Contraseña" maxlength="255" autocomplete="off" spellcheck="false"
                     :placeholder="$passwordSaved ? '•••••• guardada' : ''" :hint="$passwordSaved ? 'Déjala vacía para no cambiarla.' : null" />
        </div>

        <div class="grid gap-5 border-t border-ink-700 pt-5 sm:grid-cols-3">
            <x-field name="profiles_total" label="¿Cuántos perfiles tiene?" type="number" min="1" max="100" step="1" inputmode="numeric" required
                     :value="$account->profiles_total" placeholder="Ej. 5" />
            <x-field name="profiles_reserved" label="Ocupados por fuera" type="number" min="0" max="100" step="1" inputmode="numeric"
                     :value="$account->profiles_reserved" hint="Uso propio, familia… Los clientes que están en Cuentas ya se suman solos." />
            <x-field name="expires_on" label="Vence" type="date" :value="$account->expires_on?->toDateString()" hint="Opcional." />
        </div>

        <x-field name="notes" label="Notas" type="textarea" rows="2" :value="$account->notes" />

        <div class="flex gap-2 border-t border-ink-700 pt-5">
            <button class="btn-primary">Guardar</button>
            <a href="{{ route('admin.own-accounts.index') }}" class="btn-ghost">Volver</a>
        </div>
    </form>
</x-layouts.admin>
