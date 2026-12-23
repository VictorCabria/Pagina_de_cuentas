<x-layouts.store :currency="$currency" :title="$service->name" :description="$service->tagline">
    <div class="mx-auto max-w-shop px-4 pt-8 sm:px-6 lg:px-8">
        <nav class="text-sm text-slate-500" aria-label="Ruta">
            <a href="{{ route('home') }}" class="hover:text-cyan-300">Inicio</a>
            <span class="mx-1.5">/</span>
            <a href="{{ route('home') }}#catalogo" class="hover:text-cyan-300">{{ $service->category?->name ?? 'Catálogo' }}</a>
            <span class="mx-1.5">/</span>
            <span class="text-slate-300">{{ $service->name }}</span>
        </nav>

        <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_1.1fr]">
            {{-- Información del servicio --}}
            <div class="rounded-3xl bg-shop-card p-7 ring-1 ring-white/10 sm:p-9">
                <div class="flex items-center gap-5">
                    <x-service-logo :service="$service" class="size-20 text-3xl" />
                    <div>
                        <h1 class="font-display text-3xl font-bold tracking-tight text-white sm:text-4xl">{{ $service->name }}</h1>
                        <p class="mt-1 text-slate-400">{{ $service->tagline }}</p>
                    </div>
                </div>

                @if ($service->description)
                    <p class="mt-6 leading-relaxed">{!! nl2br(e($service->description)) !!}</p>
                @endif

                @if ($service->features)
                    <ul class="mt-6 space-y-3">
                        @foreach ($service->features as $feature)
                            <li class="flex items-center gap-3 text-slate-200">
                                <span class="grid size-6 shrink-0 place-items-center rounded-full bg-cyan-500/15 text-cyan-400">
                                    <svg class="size-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                                </span>
                                {{ $feature }}
                            </li>
                        @endforeach
                    </ul>
                @endif

                <div class="mt-8 grid grid-cols-3 gap-3 border-t border-white/10 pt-6 text-center text-xs">
                    <div class="rounded-xl bg-white/5 p-3"><p class="font-semibold text-white">Entrega</p><p>manual, máx. 1 hora</p></div>
                    <div class="rounded-xl bg-white/5 p-3"><p class="font-semibold text-white">Garantía</p><p>todo el periodo</p></div>
                    <div class="rounded-xl bg-white/5 p-3"><p class="font-semibold text-white">Soporte</p><p>por WhatsApp</p></div>
                </div>
            </div>

            {{-- Selector de plan --}}
            <div class="rounded-3xl bg-shop-card p-7 ring-1 ring-white/10 sm:p-9" data-plan-picker>
                <h2 class="font-display text-xl font-bold text-white">Elige tu plan</h2>
                <p class="mt-1 text-sm text-slate-400">Precios en {{ $currency->label() }}.</p>

                @unless ($service->inStock())
                    <div class="mt-5 flex items-center gap-3 rounded-2xl bg-rose-500/10 px-4 py-3 ring-1 ring-rose-500/40" role="status">
                        <span class="rounded-full bg-rose-500 px-2.5 py-1 text-[11px] font-extrabold tracking-widest text-white uppercase">Agotado</span>
                        <p class="text-sm text-rose-200">Este servicio no tiene cupos en este momento. Escríbenos y te avisamos cuando vuelva.</p>
                    </div>
                @endunless

                <form method="POST" action="{{ route('cart.store') }}">
                @csrf
                <div class="mt-6 space-y-3">
                    @if ($plansByTier->isNotEmpty())
                        {{-- Primero el tipo de plan; debajo, solo las duraciones de ese tipo --}}
                        @php($groups = $untieredPlans->isEmpty() ? $plansByTier : $plansByTier->put('other', $untieredPlans))
                        @php($selectedGroup = $selectedPlan ? ($selectedPlan->tier?->value ?? 'other') : $groups->keys()->first())
                        <div class="grid auto-cols-fr grid-flow-col gap-1.5 rounded-2xl bg-shop-deep p-1.5" role="group" aria-label="Tipo de plan">
                            @foreach ($groups as $key => $groupPlans)
                                @php($tier = $groupPlans->first()->tier)
                                @php($soldOut = ! $groupPlans->contains(fn ($plan) => $plan->purchasable()))
                                <button type="button" data-tier-tab="{{ $key }}" aria-pressed="{{ $key === $selectedGroup ? 'true' : 'false' }}" @disabled($soldOut)
                                        @class([
                                            'flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl px-2 py-3 text-sm font-semibold text-slate-400 transition enabled:hover:text-white disabled:cursor-not-allowed disabled:opacity-50 sm:flex-row',
                                            'aria-pressed:bg-amber-400/15 aria-pressed:text-amber-200 aria-pressed:ring-1 aria-pressed:ring-amber-400/60' => $tier === \App\Enums\PlanTier::Premium,
                                            'aria-pressed:bg-cyan-500/15 aria-pressed:text-white aria-pressed:ring-1 aria-pressed:ring-cyan-500/60' => $tier !== \App\Enums\PlanTier::Premium,
                                        ])>
                                    @if ($tier)
                                        <x-tier-icon :tier="$tier" />
                                    @endif
                                    {{ $tier?->label() ?? 'Otros' }}
                                    @if ($soldOut)
                                        <span class="text-xs font-bold text-rose-400">Agotado</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                        @foreach ($groups as $key => $groupPlans)
                            <div class="space-y-3" data-tier-panel="{{ $key }}" @if ($key !== $selectedGroup) hidden @endif>
                                @foreach ($groupPlans as $plan)
                                    <x-plan-option :plan="$plan" :currency="$currency" :selected="$selectedPlan?->is($plan) ?? false" />
                                @endforeach
                            </div>
                        @endforeach
                    @else
                        @foreach ($untieredPlans as $plan)
                            <x-plan-option :plan="$plan" :currency="$currency" :selected="$selectedPlan?->is($plan) ?? false" />
                        @endforeach
                    @endif

                    @if ($service->plans->isEmpty())
                        <p class="rounded-2xl bg-white/5 p-6 text-center text-sm">Este servicio todavía no tiene planes.</p>
                    @endif
                </div>

                <div class="mt-6 rounded-2xl bg-white/5 p-5">
                    @if ($selectedPlan)
                        <div class="flex items-baseline justify-between">
                            <span class="text-sm">Total a pagar</span>
                            <span class="font-display text-2xl font-bold text-white" data-total>{{ $selectedPlan->price($currency)->formatted() }}</span>
                        </div>
                        <div class="mt-4 grid gap-2 sm:grid-cols-2">
                            <button class="flex items-center justify-center gap-2 rounded-full bg-cyan-400 px-6 py-3.5 font-semibold text-cyan-950 shadow-lg shadow-cyan-500/25 transition hover:bg-cyan-300">
                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                                Agregar al carrito
                            </button>
                            <button name="checkout" value="1"
                                    class="rounded-full px-6 py-3.5 font-semibold text-white ring-1 ring-white/20 transition hover:bg-white/5 hover:ring-cyan-400/60">
                                Pedir ahora
                            </button>
                        </div>
                        <p class="mt-3 text-center text-xs text-slate-500">Sin pagos en línea: envías tu pedido por WhatsApp y te pasamos los datos de pago. Entrega manual en máximo 1 hora.</p>
                    @else
                        <p class="text-center text-sm font-medium text-slate-400">Sin cupos disponibles por ahora. Vuelve pronto.</p>
                    @endif
                </div>
                </form>
            </div>
        </div>

        @if ($related->isNotEmpty())
            <section class="pt-16">
                <h2 class="font-display text-2xl font-bold tracking-tight text-white">También te puede gustar</h2>
                <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($related as $relatedService)
                        <x-service-card :service="$relatedService" :currency="$currency" />
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-layouts.store>
