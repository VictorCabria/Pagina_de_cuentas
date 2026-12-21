@props(['title' => 'Panel'])

@php
    // Con 'children' es una sección desplegable; sin ellos, un enlace directo.
    $nav = [
        ['route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'label' => 'Inicio'],
        ['label' => 'Ventas', 'children' => [
            ['route' => 'admin.orders.index', 'match' => 'admin.orders.*', 'label' => 'Órdenes', 'badge' => \App\Models\Order::where('status', 'pending')->count()],
            ['route' => 'admin.subscriptions.index', 'match' => 'admin.subscriptions.*', 'label' => 'Cuentas', 'badge' => \App\Models\Subscription::missingAccount()->count()],
            ['route' => 'admin.customers.index', 'match' => 'admin.customers.*', 'label' => 'Clientes'],
        ]],
        ['label' => 'Inventario', 'children' => [
            ['route' => 'admin.own-accounts.index', 'match' => 'admin.own-accounts.*', 'label' => 'Nuestras cuentas'],
            ['route' => 'admin.suppliers.index', 'match' => 'admin.suppliers.*', 'label' => 'Proveedores'],
        ]],
        ['label' => 'Finanzas', 'children' => [
            ['route' => 'admin.finances', 'match' => 'admin.finances', 'label' => 'Resumen'],
            ['route' => 'admin.purchases.index', 'match' => 'admin.purchases.*', 'label' => 'Inversión'],
            ['route' => 'admin.budget.index', 'match' => 'admin.budget.*', 'label' => 'Presupuesto'],
        ]],
        ['label' => 'Tienda', 'children' => [
            ['route' => 'admin.services.index', 'match' => ['admin.services.*', 'admin.plans.*'], 'label' => 'Servicios'],
            ['route' => 'admin.combos.index', 'match' => 'admin.combos.*', 'label' => 'Combos'],
            ['route' => 'admin.categories.index', 'match' => 'admin.categories.*', 'label' => 'Categorías'],
            ['route' => 'admin.promotions.index', 'match' => 'admin.promotions.*', 'label' => 'Promociones'],
        ]],
        ['route' => 'admin.notifications.index', 'match' => 'admin.notifications.*', 'label' => 'Notificaciones', 'badge' => auth()->user()->unreadNotifications()->count()],
        ['route' => 'admin.settings.edit', 'match' => 'admin.settings.*', 'label' => 'Monedas y ajustes'],
    ];
@endphp

<!DOCTYPE html>
<html lang="es" class="bg-ink-950">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · Panel de {{ \App\Models\Setting::get('store_name') }}</title>
    <link rel="icon" href="/images/brand/favicon-32.png" type="image/png" sizes="32x32">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <x-fonts />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-ink-950 font-sans text-mist-400 antialiased">
    <div class="lg:flex">
        <aside class="border-b border-ink-700 bg-ink-900 lg:sticky lg:top-0 lg:flex lg:h-screen lg:w-64 lg:shrink-0 lg:flex-col lg:border-r lg:border-b-0">
            <div class="flex items-center justify-between px-6 py-5 lg:block">
                <a href="{{ route('admin.dashboard') }}" class="flex items-center">
                    <x-brand-logo class="h-10" />
                </a>
                <a href="{{ route('home') }}" target="_blank" class="text-xs text-mist-400 hover:text-accent lg:mt-2 lg:block">Ver tienda ↗</a>
            </div>
            <nav class="flex gap-1 overflow-x-auto px-3 pb-3 lg:min-h-0 lg:flex-1 lg:flex-col lg:overflow-x-hidden lg:overflow-y-auto lg:pb-3">
                @foreach ($nav as $item)
                    @if (isset($item['children']))
                        @php($open = collect($item['children'])->contains(fn (array $child) => request()->routeIs(...(array) $child['match'])))
                        @php($pending = collect($item['children'])->sum(fn (array $child) => $child['badge'] ?? 0))
                        <div class="flex shrink-0 lg:block">
                            <button type="button" data-submenu-toggle aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="submenu-{{ $loop->index }}"
                                    class="group flex w-full items-center gap-1.5 whitespace-nowrap rounded-md px-3 py-2 text-left text-sm font-medium text-mist-300 transition hover:bg-ink-800 hover:text-mist-100 aria-expanded:text-mist-100">
                                {{ $item['label'] }}
                                @if ($pending)
                                    <span class="rounded-full bg-pink-500 px-1.5 py-0.5 text-[10px] font-bold text-white group-aria-expanded:hidden">{{ $pending }}</span>
                                @endif
                                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
                                     class="ml-auto size-4 shrink-0 text-mist-400 transition-transform group-aria-expanded:rotate-180"><path d="m5 7.5 5 5 5-5" /></svg>
                            </button>
                            <div id="submenu-{{ $loop->index }}" class="flex gap-1 lg:mt-1 lg:ml-3 lg:flex-col lg:border-l lg:border-ink-700 lg:pl-2" @if (! $open) hidden @endif>
                                @foreach ($item['children'] as $child)
                                    <x-admin-nav-link :item="$child" />
                                @endforeach
                            </div>
                        </div>
                    @else
                        <x-admin-nav-link :item="$item" />
                    @endif
                @endforeach
            </nav>
            <form method="POST" action="{{ route('logout') }}" class="hidden border-t border-ink-700 px-3 py-4 lg:block">
                @csrf
                <button class="w-full rounded-md px-3 py-2 text-left text-sm text-mist-400 hover:bg-ink-800 hover:text-mist-100">
                    Cerrar sesión
                </button>
            </form>
        </aside>

        <main class="flex-1 px-6 py-8 lg:px-12 lg:py-12">
            <div class="mx-auto max-w-5xl">
                <div class="mb-8 flex flex-wrap items-center justify-between gap-4">
                    <h1 class="text-2xl font-bold tracking-tight text-mist-100">{{ $title }}</h1>
                    <div class="ml-auto flex items-center gap-3">
                        {{ $actions ?? '' }}
                        <x-admin-bell />
                    </div>
                </div>

                @if (session('status'))
                    <div class="mb-6 rounded-md border border-accent/30 bg-accent-soft px-4 py-3 text-sm text-accent" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-6 rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300" role="alert">
                        Revisa los campos marcados: hay {{ $errors->count() }} {{ Str::plural('error', $errors->count()) }}.
                    </div>
                @endif

                {{ $slot }}

                <form method="POST" action="{{ route('logout') }}" class="mt-12 lg:hidden">
                    @csrf
                    <button class="btn-ghost">Cerrar sesión</button>
                </form>
            </div>
        </main>
    </div>
</body>
</html>
