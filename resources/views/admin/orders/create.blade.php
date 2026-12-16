<x-layouts.admin title="Nueva orden">
    <x-slot:actions>
        <a href="{{ route('admin.orders.index') }}" class="btn-ghost">← Todas las órdenes</a>
    </x-slot:actions>

    @php
        $rows = old('items', [['product' => '', 'quantity' => 1]]);
        $productOptions = function (?string $selected) use ($products) {
            $html = '<option value="">Elige un producto</option>';
            foreach ($products as $group => $options) {
                $html .= '<optgroup label="'.e($group).'">';
                foreach ($options as $option) {
                    $html .= '<option value="'.e($option['key']).'" data-prices=\''.e(json_encode($option['prices'])).'\''
                        .($selected === $option['key'] ? ' selected' : '').'>'.e($option['label']).'</option>';
                }
                $html .= '</optgroup>';
            }

            return $html;
        };
    @endphp

    <form method="POST" action="{{ route('admin.orders.store') }}" class="card max-w-3xl space-y-5" data-admin-order-form>
        @csrf

        <p class="rounded-md bg-accent-soft px-4 py-2.5 text-sm text-accent">
            Para ventas que hiciste por fuera de la tienda. Se cobra el precio que tiene cada producto en Servicios o Combos;
            si la dejas <strong>Pagada</strong>, cuenta como venta en Finanzas y sus cuentas aparecen en «Cuentas».
        </p>

        <div class="grid gap-5 sm:grid-cols-2">
            <x-field name="customer_name" label="Cliente" required maxlength="80" placeholder="Nombre del cliente" />
            <x-field name="customer_phone" label="Número (WhatsApp)" required placeholder="300 123 4567" inputmode="tel" />
        </div>

        <div class="border-t border-ink-700 pt-5">
            <p class="form-label">Productos</p>
            <div class="space-y-2" data-order-rows>
                @foreach ($rows as $index => $row)
                    <div class="grid grid-cols-[1fr_5rem_auto] items-center gap-2" data-order-row>
                        <select name="items[{{ $index }}][product]" required aria-label="Producto" class="form-input" data-order-product>
                            {!! $productOptions($row['product'] ?? null) !!}
                        </select>
                        <input name="items[{{ $index }}][quantity]" type="number" min="1" max="20" step="1" required aria-label="Cantidad"
                               value="{{ $row['quantity'] ?? 1 }}" class="form-input" data-order-quantity>
                        <button type="button" class="btn-ghost px-2.5 py-1 text-xs" data-order-remove aria-label="Quitar producto">✕</button>
                    </div>
                @endforeach
            </div>
            <template data-order-template>
                <div class="grid grid-cols-[1fr_5rem_auto] items-center gap-2" data-order-row>
                    <select name="items[__INDEX__][product]" required aria-label="Producto" class="form-input" data-order-product>
                        {!! $productOptions(null) !!}
                    </select>
                    <input name="items[__INDEX__][quantity]" type="number" min="1" max="20" step="1" required aria-label="Cantidad"
                           value="1" class="form-input" data-order-quantity>
                    <button type="button" class="btn-ghost px-2.5 py-1 text-xs" data-order-remove aria-label="Quitar producto">✕</button>
                </div>
            </template>
            <button type="button" class="mt-2 rounded-full bg-ink-700 px-3 py-1 text-xs text-mist-300 hover:text-mist-100" data-order-add>+ Otro producto</button>
            @if ($errors->has('items') || $errors->has('items.*'))
                <p class="mt-1 text-xs text-rose-400">{{ $errors->first('items') ?: $errors->first('items.*') }}</p>
            @endif
        </div>

        <div class="grid gap-5 border-t border-ink-700 pt-5 sm:grid-cols-2">
            <x-select name="currency" label="Moneda" :value="$defaultCurrency->value" required data-order-currency
                      :options="collect($currencies)->mapWithKeys(fn ($currency) => [$currency->value => $currency->label()])" />
            <x-select name="status" label="Estado" value="paid" required
                      :options="collect($statuses)->mapWithKeys(fn ($status) => [$status->value => $status->label()])"
                      hint="Pagada o Entregada cuenta como venta en Finanzas." />
        </div>

        <div class="flex items-baseline justify-between rounded-md bg-ink-800 px-4 py-3">
            <span>Total</span>
            <span class="text-2xl font-bold text-mist-100" data-order-total>—</span>
        </div>

        <x-field name="notes" label="Notas" type="textarea" rows="2" placeholder="Ej. pagó por Nequi" />

        <div class="flex gap-2 border-t border-ink-700 pt-5">
            <button class="btn-primary">Crear orden</button>
            <a href="{{ route('admin.orders.index') }}" class="btn-ghost">Volver</a>
        </div>
    </form>
</x-layouts.admin>
