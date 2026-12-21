<x-layouts.admin title="Presupuesto">
    <x-slot:actions>
        <x-currency-switch :current="$currency" />
        <a href="{{ route('admin.budget.create') }}" class="btn-primary">+ Agregar</a>
    </x-slot:actions>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div class="card">
            <p class="text-xs uppercase tracking-wider">Estimado por gastar</p>
            <p class="mt-2 text-3xl font-bold text-mist-100">{{ $currency->format($total) }}</p>
            <p class="form-hint">{{ $accounts }} {{ $accounts === 1 ? 'compra planeada' : 'compras planeadas' }}</p>
        </div>
        <div class="card flex flex-col justify-center text-sm">
            <p>Es solo un estimado: no cambia lo invertido ni la ganancia de Finanzas.</p>
            <p class="mt-1">Cuando compres de verdad, anótalo en
                <a href="{{ route('admin.purchases.create') }}" class="font-semibold text-accent hover:underline">Inversión</a> y quítalo de aquí.</p>
        </div>
    </div>

    <div class="mt-8">
        @if ($rows->isEmpty())
            <div class="card text-center">
                <p class="text-mist-100">Tu presupuesto está vacío.</p>
                <p class="mt-1 text-sm">Agrega las cuentas que piensas comprar y cuánto crees que van a costar.</p>
            </div>
        @else
            <div class="overflow-x-auto rounded-xl border border-ink-700">
                <table class="w-full text-left text-sm">
                    <thead class="bg-ink-900 text-xs uppercase tracking-wider">
                        <tr>
                            <th class="px-4 py-3">Para cuándo</th>
                            <th class="px-4 py-3">Qué</th>
                            <th class="px-4 py-3">Proveedor</th>
                            <th class="px-4 py-3 text-right">Cantidad</th>
                            <th class="px-4 py-3 text-right">Estimado</th>
                            <th class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-700 bg-ink-800/30">
                        @foreach ($rows as $row)
                            @php($item = $row['item'])
                            <tr>
                                <td class="px-4 py-3 whitespace-nowrap">{{ $item->planned_on?->format('d/m/Y') ?? 'Sin fecha' }}</td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-mist-100">{{ \App\Support\Mask::emails($item->label()) }}</p>
                                    @if ($item->service && $item->description)
                                        <p class="mt-0.5 max-w-xs truncate text-xs">{{ \App\Support\Mask::emails($item->description) }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $item->supplier?->name ?? '—' }}</td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">{{ $item->quantity }} × {{ $item->currency->format((float) $item->unit_amount) }}</td>
                                <td class="px-4 py-3 text-right font-semibold whitespace-nowrap text-mist-100">{{ $currency->format($row['total']) }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex justify-end gap-1">
                                        <a href="{{ route('admin.budget.edit', $item) }}" class="btn-ghost px-2.5 py-1 text-xs">Editar</a>
                                        <form method="POST" action="{{ route('admin.budget.destroy', $item) }}"
                                              onsubmit="return confirm('¿Quitar esto del presupuesto?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn-ghost px-2.5 py-1 text-xs text-rose-300">Quitar</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-ink-900 font-semibold">
                        <tr>
                            <td class="px-4 py-3 text-mist-100" colspan="4">Total estimado</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap text-mist-100">{{ $currency->format($total) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </div>
</x-layouts.admin>
