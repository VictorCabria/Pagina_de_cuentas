{{-- Desplegable con la compra original y las renovaciones de una cuenta, y el total que ha pagado. --}}
@props(['payments'])

@if ($payments->isNotEmpty())
    @php
        $currency = \App\Enums\Currency::from(\App\Models\Setting::get('default_currency'));
        $finances = app(\App\Support\Finances::class);
        $total = $payments->sum(fn (array $payment) => $finances->convert($payment['amount'] ?? 0, $payment['currency'], $currency));
        $renewals = $payments->where('type', 'renewal')->count();
    @endphp

    <details {{ $attributes->merge(['class' => 'group text-xs']) }}>
        <summary class="cursor-pointer list-none text-mist-400 hover:text-accent">
            <span class="inline-block transition group-open:rotate-90">▸</span>
            {{ $renewals }} {{ $renewals === 1 ? 'renovación' : 'renovaciones' }} · {{ $currency->format($total) }}
        </summary>
        <ul class="mt-1.5 space-y-1 border-l border-ink-700 pl-3">
            @foreach ($payments as $payment)
                <li class="flex items-baseline justify-between gap-3" title="{{ $payment['label'] }}">
                    <span>
                        <span @class(['font-medium', 'text-accent' => $payment['type'] === 'order', 'text-mist-100' => $payment['type'] === 'renewal'])>
                            {{ $payment['type'] === 'order' ? 'Compra' : 'Renovación' }}
                        </span>
                        {{ $payment['date']->format('d/m/Y') }}
                    </span>
                    <span class="whitespace-nowrap text-mist-100">{{ $payment['amount'] !== null ? $payment['currency']->format($payment['amount']) : 'en combo' }}</span>
                </li>
            @endforeach
        </ul>
    </details>
@endif
