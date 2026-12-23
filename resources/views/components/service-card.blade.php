{{-- Tarjeta de un servicio en el catálogo: logo, descripción y tabla con todos sus precios --}}
@props(['service', 'currency'])

@php
    $maxRows = 3;
    // Línea divisoria sobria: se desvanece antes de llegar a los lados.
    $divider = 'relative before:pointer-events-none before:absolute before:inset-x-0 before:top-0 before:h-px before:bg-[linear-gradient(to_right,transparent,rgb(255_255_255/0.2)_15%,rgb(255_255_255/0.2)_85%,transparent)]';
    $discount = $service->bestDiscount($currency);
    $inStock = $service->inStock();
    $plans = $service->priceRows();
    $rows = $plans->take($maxRows);
    $severalNames = $rows->whereNull('tier')->pluck('name')->unique()->count() > 1;
    // Con pocos precios, el espacio lo llenan sus características: todas las tarjetas miden igual.
    $highlights = collect($service->features)->filter()->take($maxRows - $rows->count());
@endphp

<article
   data-service data-category="{{ $service->category?->slug }}"
   data-name="{{ Str::lower(Str::ascii($service->name.' '.$service->tagline)) }}"
   {{ $attributes->class(['group relative isolate flex flex-col rounded-3xl bg-shop-card p-5 pt-8 pb-3 transition duration-300 hover:-translate-y-1 hover:shadow-xl hover:shadow-black/40 motion-reduce:transition-none motion-reduce:hover:translate-y-0']) }}>
    {{-- El color de la plataforma se difumina desde la esquina --}}
    <span class="pointer-events-none absolute inset-0 -z-10 rounded-3xl opacity-50 transition duration-300 group-hover:opacity-75 motion-reduce:transition-none" aria-hidden="true"
          style="background: radial-gradient(130% 90% at 0 0, {{ $inStock ? $service->color : '#475569' }}, transparent 70%)"></span>

    {{-- Etiqueta dentro de la tarjeta, en la esquina: no le quita espacio al nombre --}}
    @if (! $inStock)
        <span class="absolute top-0 right-0 rounded-tr-3xl rounded-bl-2xl bg-rose-500 px-4 py-1 text-xs font-extrabold tracking-wider text-white uppercase">Agotado</span>
    @elseif ($discount > 0)
        <span class="absolute top-0 right-0 rounded-tr-3xl rounded-bl-2xl bg-pink-400 px-4 py-1 text-xs font-bold text-pink-950">-{{ $discount }}%</span>
    @elseif ($service->is_featured)
        <span class="absolute top-0 right-0 rounded-tr-3xl rounded-bl-2xl bg-cyan-400/20 px-4 py-1 text-xs font-semibold text-cyan-200">Popular</span>
    @endif

    <div class="mb-4 flex items-center gap-3">
        <x-service-logo :service="$service" class="size-14 shrink-0 text-2xl {{ $inStock ? '' : 'opacity-40 grayscale' }}" />
        <div class="min-w-0">
            {{-- El enlace cubre toda la tarjeta; cada precio queda por encima con el suyo --}}
            <h3 class="font-display text-lg leading-snug font-bold text-white">
                <a href="{{ route('store.service', $service) }}" class="after:absolute after:inset-0 after:rounded-3xl focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-cyan-400">{{ $service->name }}</a>
            </h3>
            <p class="line-clamp-2 text-sm leading-snug text-slate-300">{{ $service->tagline }}</p>
        </div>
    </div>

    {{-- Un solo listado: características y precios comparten renglón y línea divisoria --}}
    <ul class="mt-auto">
        @foreach ($highlights as $feature)
            <li @class([$divider, 'pointer-events-none flex h-11 items-center gap-2 text-sm text-slate-300', 'opacity-50' => ! $inStock])>
                <svg class="size-4 shrink-0 text-cyan-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                <span class="truncate">{{ $feature }}</span>
            </li>
        @endforeach
        @if ($rows->isEmpty())
            <li class="{{ $divider }} flex h-11 items-center text-sm text-slate-400">Sin cupos por ahora</li>
        @endif
        @foreach ($rows as $plan)
            @php
                $price = $plan->price($currency);
                $savings = $service->savingsPercent($plan, $currency);
                $isPremium = $plan->tier === \App\Enums\PlanTier::Premium;
                $purchasable = $plan->purchasable();
            @endphp
            <li @class([$divider, 'pointer-events-none' => ! $purchasable])>
                <{{ $purchasable ? 'a' : 'div' }} @if ($purchasable) href="{{ route('store.service', ['service' => $service, 'plan' => $plan->id]) }}" @endif
                    class="group/row relative z-10 flex h-11 items-center gap-2 focus-visible:outline-2 focus-visible:outline-cyan-400">
                    <span @class(['truncate text-sm font-medium transition', 'text-slate-500' => ! $purchasable, 'group-hover/row:translate-x-1' => $purchasable, 'text-amber-300' => $purchasable && $isPremium, 'text-slate-200' => $purchasable && ! $isPremium])>
                        {{ $plan->tier?->label() ?? $plan->durationLabel() }}@if ($severalNames) · {{ $plan->name }}@endif
                    </span>
                    @if ($inStock && ! $purchasable)
                        <span class="ml-auto shrink-0 text-xs font-bold text-rose-400">Agotado</span>
                    @else
                        @if ($purchasable && $price->hasDiscount())
                            <s class="ml-auto shrink-0 text-xs text-slate-500">{{ $price->formattedOriginal() }}</s>
                        @elseif ($purchasable && $savings > 0)
                            <span class="shrink-0 rounded-full bg-emerald-400/15 px-2 py-0.5 text-[11px] font-semibold text-emerald-300">Ahorra {{ $savings }}%</span>
                        @endif
                        <span @class(['shrink-0 font-display font-bold', 'ml-auto' => ! ($purchasable && $price->hasDiscount()), 'text-slate-500 line-through' => ! $purchasable, 'text-amber-300' => $purchasable && $isPremium, 'text-cyan-400' => $purchasable && ! $isPremium])>
                            {{ $price->formatted() }}@if ($plan->tier && ! $price->isFree())<span class="text-xs font-medium text-slate-400">/{{ $price->periodLabel() }}</span>@endif
                        </span>
                    @endif
                </{{ $purchasable ? 'a' : 'div' }}>
            </li>
        @endforeach
    </ul>

    @if ($plans->count() > $maxRows)
        <p class="{{ $divider }} pointer-events-none pt-2.5 text-center text-xs text-slate-400">+{{ $plans->count() - $maxRows }} {{ $plans->count() - $maxRows === 1 ? 'plan' : 'planes' }} más</p>
    @endif
</article>
