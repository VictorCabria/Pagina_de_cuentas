<x-layouts.admin title="Clientes">
    <x-slot:actions>
        <x-currency-switch :current="$currency" />
    </x-slot:actions>

    <form method="GET" class="mb-6 flex flex-wrap gap-2">
        <input type="hidden" name="moneda" value="{{ $currency->value }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="Buscar por nombre o número…" class="form-input min-w-0 flex-1 sm:max-w-xs">
        <button class="btn-ghost">Buscar</button>
    </form>

    @if ($customers->isEmpty())
        <div class="card text-center">
            <p class="text-mist-100">{{ $search === '' ? 'Todavía no hay clientes.' : 'No hay clientes con esa búsqueda.' }}</p>
            <p class="mt-1 text-sm">Aparecen solos cuando tienen una orden pagada, una cuenta o una renovación.</p>
        </div>
    @else
        <p class="mb-3 text-sm">
            {{ $customers->count() }} {{ $customers->count() === 1 ? 'cliente' : 'clientes' }}
            · han pagado <strong class="text-mist-100">{{ $currency->format($grandTotal) }}</strong> en total
        </p>

        <div class="overflow-hidden rounded-xl border border-ink-700">
            <div class="hidden grid-cols-[1fr_7rem_7rem_9rem] gap-4 bg-ink-900 px-4 py-3 text-xs uppercase tracking-wider sm:grid">
                <span>Cliente</span>
                <span class="text-right">Compras</span>
                <span class="text-right">Renovaciones</span>
                <span class="text-right">Total pagado</span>
            </div>

            <div class="divide-y divide-ink-700 bg-ink-800/30">
                @foreach ($customers as $customer)
                    <details class="group">
                        <summary class="grid cursor-pointer list-none grid-cols-2 gap-x-4 gap-y-1 px-4 py-3 text-sm hover:bg-ink-800/60 sm:grid-cols-[1fr_7rem_7rem_9rem] sm:items-center">
                            <span class="col-span-2 sm:col-span-1">
                                <span class="inline-block text-mist-400 transition group-open:rotate-90">▸</span>
                                <span class="font-medium text-mist-100">{{ $customer['name'] }}</span>
                                @if ($customer['phone'])
                                    <span class="ml-1 text-xs">{{ \App\Support\Phone::format($customer['phone']) }}</span>
                                @endif
                                <span class="block pl-4 text-xs">
                                    {{ $customer['subscriptions']->count() }} {{ $customer['subscriptions']->count() === 1 ? 'cuenta' : 'cuentas' }}
                                    @if ($customer['last_paid_on'])
                                        · último pago {{ $customer['last_paid_on']->format('d/m/Y') }}
                                    @endif
                                </span>
                            </span>
                            <span class="text-xs sm:text-right sm:text-sm"><span class="sm:hidden">Compras: </span>{{ $customer['orders'] }}</span>
                            <span class="text-right text-xs sm:text-sm"><span class="sm:hidden">Renovaciones: </span>{{ $customer['renewals'] }}</span>
                            <span class="col-span-2 text-right font-semibold whitespace-nowrap text-mist-100 sm:col-span-1">{{ $currency->format($customer['total']) }}</span>
                        </summary>

                        <div class="grid gap-6 border-t border-ink-700 bg-ink-900/40 px-4 py-4 text-sm lg:grid-cols-2">
                            <div>
                                <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-mist-300">Pagos</h3>
                                @if ($customer['payments']->isEmpty())
                                    <p class="text-xs">Sin pagos anotados.</p>
                                @else
                                    <ul class="space-y-2">
                                        @foreach ($customer['payments'] as $payment)
                                            <li class="flex items-start justify-between gap-3">
                                                <div>
                                                    <x-badge :color="$payment['type'] === 'order' ? 'blue' : 'green'">{{ $payment['type'] === 'order' ? 'Compra' : 'Renovación' }}</x-badge>
                                                    <span class="ml-1 text-xs">{{ $payment['date']->format('d/m/Y') }}</span>
                                                    <p class="mt-0.5 text-xs">
                                                        @if ($payment['order'])
                                                            <a href="{{ route('admin.orders.show', $payment['order']) }}" class="hover:text-accent">{{ $payment['label'] }}</a>
                                                        @else
                                                            {{ $payment['label'] }}
                                                        @endif
                                                    </p>
                                                </div>
                                                <span class="whitespace-nowrap font-medium text-mist-100">{{ $payment['currency']->format($payment['amount']) }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                            <div>
                                <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-mist-300">Cuentas</h3>
                                @if ($customer['subscriptions']->isEmpty())
                                    <p class="text-xs">Sin cuentas registradas.</p>
                                @else
                                    <ul class="space-y-2">
                                        @foreach ($customer['subscriptions'] as $subscription)
                                            @php($status = $subscription->status())
                                            <li class="flex items-center justify-between gap-3">
                                                <a href="{{ route('admin.subscriptions.edit', $subscription) }}" class="flex items-center gap-2 hover:text-accent">
                                                    <x-service-logo :service="$subscription->service" class="size-6 rounded-md text-[10px]" />
                                                    <span class="text-mist-100">{{ $subscription->service->name }}</span>
                                                    @if ($subscription->profile_name)
                                                        <span class="text-xs">· {{ $subscription->profile_name }}</span>
                                                    @endif
                                                </a>
                                                <span class="flex items-center gap-2 text-xs whitespace-nowrap">
                                                    vence {{ $subscription->expires_on->format('d/m/Y') }}
                                                    <x-badge :color="$status['color']">{{ $status['label'] }}</x-badge>
                                                </span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        </div>
                    </details>
                @endforeach
            </div>
        </div>

        <p class="form-hint mt-4">
            Se agrupan por número de WhatsApp. Total = órdenes Pagadas o Entregadas más las renovaciones anotadas; los montos en otra moneda se convierten con la tasa actual.
        </p>
    @endif
</x-layouts.admin>
