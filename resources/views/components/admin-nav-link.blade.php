{{-- Enlace del menú del panel, con su contador si tiene pendientes --}}
@props(['item'])

@php($active = request()->routeIs(...(array) $item['match']))

<a href="{{ route($item['route']) }}" @if ($active) aria-current="page" @endif
   @class([
       'block shrink-0 whitespace-nowrap rounded-md px-3 py-2 text-sm font-medium transition',
       'bg-accent-soft text-accent' => $active,
       'text-mist-300 hover:bg-ink-800 hover:text-mist-100' => ! $active,
   ])>
    {{ $item['label'] }}
    @if (! empty($item['badge']))
        <span class="ml-1.5 rounded-full bg-pink-500 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ $item['badge'] }}</span>
    @endif
</a>
