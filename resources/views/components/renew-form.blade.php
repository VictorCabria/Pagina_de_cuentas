{{-- Botón "Renovar" que abre una ventanita: meses, cuánto pagó y en qué moneda. El pago queda como ingreso. --}}
@props(['subscription', 'suggested' => null, 'currencies'])

@php
    $failed = (int) old('renewing') === $subscription->id;
    $perMonth = $suggested['amount'] ?? null;
    $currency = $suggested['currency'] ?? \App\Enums\Currency::from(\App\Models\Setting::get('default_currency'));
    $id = 'renew-'.$subscription->id;
@endphp

<button type="button" popovertarget="{{ $id }}" class="btn-ghost px-2.5 py-1 text-xs" title="Extender la cuenta y anotar el pago">Renovar</button>

<form id="{{ $id }}" popover method="POST" action="{{ route('admin.subscriptions.renew', $subscription) }}"
      data-renew-form data-per-month="{{ $perMonth }}" @if ($failed) data-open @endif
      class="m-auto w-72 space-y-3 rounded-xl border border-ink-700 bg-ink-900 p-5 text-left text-mist-400 shadow-2xl backdrop:bg-black/60">
    <div class="flex items-start justify-between gap-3">
        <p class="font-semibold text-mist-100">Renovar {{ $subscription->service->name }} de {{ $subscription->customer_name }}</p>
        <button type="button" popovertarget="{{ $id }}" popovertargetaction="hide" class="-mt-1 -mr-1 grid size-7 shrink-0 place-items-center rounded-full hover:bg-ink-700 hover:text-mist-100" aria-label="Cerrar">✕</button>
    </div>
    @csrf
    @method('PATCH')
    <input type="hidden" name="renewing" value="{{ $subscription->id }}">

    <div>
        <label for="{{ $id }}-months" class="form-label">Meses</label>
        <input id="{{ $id }}-months" name="months" type="number" min="1" max="36" step="1" inputmode="numeric" required
               value="{{ $failed ? old('months') : 1 }}" class="form-input">
    </div>
    <div class="grid grid-cols-[1fr_auto] gap-2">
        <div>
            <label for="{{ $id }}-amount" class="form-label">¿Cuánto pagó?</label>
            <input id="{{ $id }}-amount" name="amount" type="number" min="0" step="0.01" inputmode="decimal" required
                   value="{{ $failed ? old('amount') : $perMonth }}" placeholder="Ej. 15000" class="form-input">
        </div>
        <div>
            <label for="{{ $id }}-currency" class="form-label">Moneda</label>
            <select id="{{ $id }}-currency" name="currency" class="form-input">
                @foreach ($currencies as $option)
                    <option value="{{ $option->value }}" @selected(($failed ? old('currency') : $currency->value) === $option->value)>{{ $option->value }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div>
        <label for="{{ $id }}-paid-on" class="form-label">Fecha del pago</label>
        <input id="{{ $id }}-paid-on" name="paid_on" type="date" required max="{{ today()->toDateString() }}"
               value="{{ $failed ? old('paid_on') : today()->toDateString() }}" class="form-input">
    </div>

    @if ($failed && $errors->any())
        <p class="text-xs text-rose-400">{{ $errors->first() }}</p>
    @endif
    @if ($perMonth)
        <p class="form-hint">Sugerido: {{ $currency->format($perMonth) }} por mes.</p>
    @endif

    <button class="btn-primary w-full py-2 text-sm">Renovar y anotar pago</button>
</form>
