<x-layouts.admin title="Nuestras cuentas">
    <x-slot:actions>
        <a href="{{ route('admin.own-accounts.create') }}" class="btn-primary">+ Agregar cuenta</a>
    </x-slot:actions>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="card">
            <p class="text-xs uppercase tracking-wider">Perfiles en total</p>
            <p class="mt-2 text-3xl font-bold text-mist-100">{{ $totals['profiles'] }}</p>
            <p class="form-hint">En {{ $totals['accounts'] }} {{ $totals['accounts'] === 1 ? 'cuenta vigente' : 'cuentas vigentes' }}</p>
        </div>
        <div class="card">
            <p class="text-xs uppercase tracking-wider">Ocupados</p>
            <p class="mt-2 text-3xl font-bold text-mist-100">{{ $totals['used'] }}</p>
        </div>
        <div class="card">
            <p class="text-xs uppercase tracking-wider">Libres</p>
            <p class="mt-2 text-3xl font-bold text-accent">{{ $totals['free'] }}</p>
        </div>
    </div>

    <div class="mt-8">
        @if ($rows->isEmpty())
            <div class="card text-center">
                <p class="text-mist-100">Todavía no has agregado cuentas.</p>
                <p class="mt-1 text-sm">Agrega cada cuenta que tienes y cuántos perfiles trae, para saber cuáles te quedan libres.</p>
            </div>
        @else
            <div class="overflow-x-auto rounded-xl border border-ink-700">
                <table class="w-full text-left text-sm">
                    <thead class="bg-ink-900 text-xs uppercase tracking-wider">
                        <tr>
                            <th class="px-4 py-3">Cuenta</th>
                            <th class="px-4 py-3">Perfiles</th>
                            <th class="px-4 py-3">Vence</th>
                            <th class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-700 bg-ink-800/30">
                        @foreach ($rows as $row)
                            @php($account = $row['account'])
                            <tr class="align-top">
                                <td class="px-4 py-3">
                                    <p class="mb-2 font-medium text-mist-100">{{ $account->service->name }}</p>
                                    <x-account-credentials :subscription="$account" :url="route('admin.own-accounts.secrets', $account)" />
                                    @if ($account->supplier)
                                        <p class="mt-2 text-xs">Proveedor:
                                            <a href="{{ $account->supplier->whatsappUrl() ?? $account->supplier->link }}" target="_blank" rel="noopener noreferrer" class="text-accent hover:underline">{{ $account->supplier->name }}</a>
                                        </p>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <p class="mb-2 whitespace-nowrap text-mist-100">{{ $row['used'] }} de {{ $account->profiles_total }} ocupados</p>
                                    @if ($row['overbooked'])
                                        <x-badge color="red">{{ $row['overbooked'] }} de más</x-badge>
                                    @elseif ($row['free'])
                                        <x-badge color="green">{{ $row['free'] }} {{ $row['free'] === 1 ? 'libre' : 'libres' }}</x-badge>
                                    @else
                                        <x-badge color="amber">Llena</x-badge>
                                    @endif
                                    @if ($row['used'])
                                        <details class="mt-2 text-xs">
                                            <summary class="cursor-pointer text-accent">Ver quiénes</summary>
                                            <ul class="mt-1 space-y-1">
                                                @foreach ($row['customers'] as $subscription)
                                                    <li>
                                                        <a href="{{ route('admin.subscriptions.edit', $subscription) }}" class="text-mist-100 hover:underline">{{ $subscription->customer_name }}</a>
                                                        @if ($subscription->profile_name) · {{ $subscription->profile_name }} @endif
                                                    </li>
                                                @endforeach
                                                @if ($account->profiles_reserved)
                                                    <li>{{ $account->profiles_reserved }} por fuera</li>
                                                @endif
                                            </ul>
                                        </details>
                                    @endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    @if ($account->expires_on)
                                        <p>{{ $account->expires_on->locale('es')->isoFormat('D MMM YYYY') }}</p>
                                        @if ($account->isExpired())
                                            <x-badge color="red" class="mt-1">Vencida</x-badge>
                                        @endif
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex justify-end gap-1">
                                        <a href="{{ route('admin.own-accounts.edit', $account) }}" class="btn-ghost px-2.5 py-1 text-xs">Editar</a>
                                        <form method="POST" action="{{ route('admin.own-accounts.destroy', $account) }}"
                                              onsubmit="return confirm('¿Eliminar esta cuenta nuestra? Las cuentas de tus clientes no se borran.')">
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
    </div>
</x-layouts.admin>
