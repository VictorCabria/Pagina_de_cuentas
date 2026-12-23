{{-- Icono del tipo de plan: barras que suben de nivel; corona para el Premium --}}
@props(['tier'])

@php($isPremium = $tier === \App\Enums\PlanTier::Premium)

<span {{ $attributes->class([
    'grid size-7 shrink-0 place-items-center rounded-lg',
    'bg-amber-400 text-amber-950' => $isPremium,
    'bg-cyan-500/15 text-cyan-400' => ! $isPremium,
]) }} aria-hidden="true">
    <svg class="size-4" viewBox="0 0 20 20" fill="currentColor">
        @if ($isPremium)
            <path d="M2 6.5 6 9l4-6 4 6 4-2.5-1.5 8.5h-13L2 6.5ZM3.5 16.5h13V18h-13z"/>
        @else
            <rect x="3" y="11" width="4" height="6" rx="1"/>
            <rect x="8" y="7" width="4" height="10" rx="1" @if ($tier === \App\Enums\PlanTier::Basic) opacity=".3" @endif />
            <rect x="13" y="3" width="4" height="14" rx="1" opacity=".3"/>
        @endif
    </svg>
</span>
