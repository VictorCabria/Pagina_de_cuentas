{{-- Desplegable de una cuenta comprada: la compra original y sus renovaciones, cada una con su pago. --}}
@props(['payments', 'currency', 'finances'])

@php($renewals = $payments->count() - 1)

<details class="group text-xs">
    <summary class="cursor-pointer list-none text-accent hover:underline">
        <span class="inline-block transition group-open:rotate-90">▸</span>
        {{ $renewals }} {{ $renewals === 1 ? 'renovación' : 'renovaciones' }}
    </summary>
    <ul class="mt-1.5 space-y-1 border-l border-ink-700 pl-3">
        @foreach ($payments as $payment)
            <li class="flex flex-wrap items-center justify-between gap-3">
                <span>
                    <span class="font-medium text-mist-100">{{ $payment->isRenewal() ? 'Renovación' : 'Compra' }}</span>
                    {{ $payment->purchased_on->format('d/m/Y') }}
                    @if ($payment->expires_on)
                        · {{ $payment->durationLabel() }}, hasta el {{ $payment->expires_on->format('d/m/Y') }}
                    @endif
                </span>
                <span class="flex items-center gap-1">
                    <span class="mr-2 whitespace-nowrap text-mist-100">
                        {{ $currency->format($finances->cost($payment, $currency)) }}
                        @if ($payment->currency !== $currency)
                            <span class="text-mist-400">({{ $payment->formattedAmount() }} {{ $payment->currency->value }})</span>
                        @endif
                    </span>
                    <x-purchase-actions :purchase="$payment" />
                </span>
            </li>
        @endforeach
    </ul>
</details>
