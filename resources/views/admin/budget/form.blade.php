<x-layouts.admin :title="$item->exists ? 'Editar presupuesto' : 'Agregar al presupuesto'">
    <form method="POST"
          action="{{ $item->exists ? route('admin.budget.update', $item) : route('admin.budget.store') }}"
          class="card max-w-2xl space-y-5">
        @csrf
        @if ($item->exists)
            @method('PUT')
        @endif

        <div class="grid gap-5 sm:grid-cols-2">
            <x-select name="service_id" label="Plataforma" :value="$item->service_id" placeholder="Otro gasto (escríbelo al lado)"
                      :options="$services->pluck('name', 'id')" />
            <x-field name="description" label="Detalle" :value="$item->description" maxlength="120"
                     placeholder="Ej. Cuenta 4 pantallas" hint="Obligatorio si no eliges plataforma." />
        </div>

        <div class="grid gap-5 sm:grid-cols-3">
            <x-field name="quantity" label="¿Cuántas?" type="number" min="1" max="1000" step="1" inputmode="numeric" required :value="$item->quantity" />
            <x-field name="unit_amount" label="Precio estimado de cada una" type="number" step="0.01" min="0.01" inputmode="decimal" required
                     :value="$item->unit_amount" placeholder="Ej. 25000" />
            <x-select name="currency" label="Moneda" :value="$item->currency?->value"
                      :options="collect(\App\Enums\Currency::cases())->mapWithKeys(fn ($currency) => [$currency->value => $currency->label()])" />
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <x-select name="supplier_id" label="Proveedor" :value="$item->supplier_id" placeholder="Sin proveedor"
                      :options="$suppliers->pluck('name', 'id')" />
            <x-field name="planned_on" label="¿Para cuándo?" type="date" :value="$item->planned_on?->toDateString()" hint="Opcional." />
        </div>

        <x-field name="notes" label="Notas" type="textarea" rows="2" :value="$item->notes" />

        <div class="flex gap-2 border-t border-ink-700 pt-5">
            <button class="btn-primary">Guardar</button>
            <a href="{{ route('admin.budget.index') }}" class="btn-ghost">Volver</a>
        </div>
    </form>
</x-layouts.admin>
