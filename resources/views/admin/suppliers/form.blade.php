<x-layouts.admin :title="$supplier->exists ? 'Editar proveedor' : 'Agregar proveedor'">
    <form method="POST"
          action="{{ $supplier->exists ? route('admin.suppliers.update', $supplier) : route('admin.suppliers.store') }}"
          class="card max-w-2xl space-y-5">
        @csrf
        @if ($supplier->exists)
            @method('PUT')
        @endif

        <x-field name="name" label="Nombre" :value="$supplier->name" required maxlength="80" placeholder="Ej. Streaming Mayorista" />

        <div class="grid gap-5 sm:grid-cols-2">
            <x-field name="phone" label="Número (WhatsApp)" :value="$supplier->formattedPhone()" placeholder="300 123 4567" inputmode="tel" />
            <x-field name="link" label="Link" :value="$supplier->link" maxlength="255" inputmode="url" placeholder="https://…"
                     hint="Su página, grupo o canal. Basta con el número o el link." />
        </div>

        <x-field name="notes" label="Notas" type="textarea" rows="2" :value="$supplier->notes" placeholder="Ej. qué vende, método de pago, garantía…" />

        <div class="flex gap-2 border-t border-ink-700 pt-5">
            <button class="btn-primary">Guardar</button>
            <a href="{{ route('admin.suppliers.index') }}" class="btn-ghost">Volver</a>
        </div>
    </form>
</x-layouts.admin>
