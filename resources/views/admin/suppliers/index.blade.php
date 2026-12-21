<x-layouts.admin title="Proveedores">
    <x-slot:actions>
        <a href="{{ route('admin.suppliers.create') }}" class="btn-primary">+ Agregar proveedor</a>
    </x-slot:actions>

    @if ($suppliers->isEmpty())
        <div class="card text-center">
            <p class="text-mist-100">Todavía no has agregado proveedores.</p>
            <p class="mt-1 text-sm">Guarda aquí el link o el número de quienes te venden las cuentas.</p>
        </div>
    @else
        <div class="overflow-x-auto rounded-xl border border-ink-700">
            <table class="w-full text-left text-sm">
                <thead class="bg-ink-900 text-xs uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3">Proveedor</th>
                        <th class="px-4 py-3">Número</th>
                        <th class="px-4 py-3">Link</th>
                        <th class="px-4 py-3 text-right">Cuentas</th>
                        <th class="px-4 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-700 bg-ink-800/30">
                    @foreach ($suppliers as $supplier)
                        <tr>
                            <td class="px-4 py-3">
                                <p class="font-medium text-mist-100">{{ $supplier->name }}</p>
                                @if ($supplier->notes)
                                    <p class="mt-0.5 max-w-xs truncate text-xs">{{ \App\Support\Mask::emails($supplier->notes) }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if ($supplier->phone)
                                    <a href="{{ $supplier->whatsappUrl() }}" target="_blank" rel="noopener noreferrer" class="text-accent hover:underline">{{ $supplier->formattedPhone() }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($supplier->link)
                                    <a href="{{ $supplier->link }}" target="_blank" rel="noopener noreferrer" class="block max-w-xs truncate text-accent hover:underline">{{ $supplier->link }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">{{ $supplier->own_accounts_count }}</td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    <a href="{{ route('admin.suppliers.edit', $supplier) }}" class="btn-ghost px-2.5 py-1 text-xs">Editar</a>
                                    <form method="POST" action="{{ route('admin.suppliers.destroy', $supplier) }}"
                                          onsubmit="return confirm('¿Eliminar este proveedor? Sus cuentas no se borran.')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn-ghost px-2.5 py-1 text-xs text-rose-300">Eliminar</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.admin>
