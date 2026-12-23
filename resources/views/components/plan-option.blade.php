{{-- Fila para elegir un plan en la página del servicio: duración, nombre y precio --}}
@props(['plan', 'currency', 'selected' => false])

@php
    $price = $plan->price($currency);
    $purchasable = $plan->purchasable();
@endphp

<label @class([
    'relative flex cursor-pointer items-center gap-4 rounded-2xl p-4 ring-1 transition has-checked:bg-cyan-500/10 has-checked:ring-2 has-checked:ring-cyan-500',
    'ring-white/10 hover:ring-cyan-500/50' => $purchasable,
    'cursor-not-allowed opacity-50 ring-white/10' => ! $purchasable,
])>
    <input type="radio" name="plan_id" value="{{ $plan->id }}" class="size-4 accent-cyan-600"
           data-total="{{ $price->formatted() }}" data-months="{{ $plan->duration_months }}"
           @checked($selected) @disabled(! $purchasable)>
    <span class="min-w-0 flex-1">
        <span class="block font-semibold text-white">{{ $plan->durationLabel() }}</span>
        <span class="block text-sm text-slate-400">{{ $plan->name }}
            @if ($plan->duration_months > 1 && ! $price->isFree())
                · {{ $price->formattedPerMonth() }}/mes
            @endif
        </span>
    </span>
    <span class="text-right">
        @if (! $purchasable)
            <span class="rounded-full bg-rose-500/15 px-2.5 py-1 text-xs font-bold text-rose-400 uppercase">Agotado</span>
        @else
            @if ($price->hasDiscount())
                <span class="mb-0.5 inline-block rounded-full bg-pink-400 px-2 py-0.5 text-[11px] font-bold text-pink-950">-{{ $price->discount }}%</span>
                <span class="block text-xs text-slate-500 line-through">{{ $price->formattedOriginal() }}</span>
            @endif
            <span class="block font-display text-lg font-bold text-cyan-400">{{ $price->formatted() }}</span>
        @endif
    </span>
</label>
