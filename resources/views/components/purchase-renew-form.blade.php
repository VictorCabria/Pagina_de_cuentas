{{-- Botón "Renovar" de una compra: meses × precio por mes. La renovación queda como una compra nueva (inversión). --}}
@props(['purchase'])

@php
    $failed = (int) old('renewing') === $purchase->id;
    $months = $failed ? old('months') : ($purchase->duration_months ?? 1);
    $price = $failed ? old('renewal_price') : $purchase->renewal_price;
    $id = 'renew-purchase-'.$purchase->id;
@endphp

<button type="button" popovertarget="{{ $id }}" class="btn-ghost px-2.5 py-1 text-xs" title="Extender la cuenta y anotar lo que pagaste">Renovar</button>

<form id="{{ $id }}" popover method="POST" action="{{ route('admin.purchases.renew', $purchase) }}"
      data-purchase-renew-form data-currency="{{ $purchase->currency->value }}" @if ($failed) data-open @endif
      class="m-auto w-80 space-y-3 rounded-xl border border-ink-700 bg-ink-900 p-5 text-left text-sm text-mist-400 shadow-2xl backdrop:bg-black/60">
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="font-semibold text-mist-100">Renovar {{ \App\Support\Mask::emails($purchase->label()) }}</p>
            <p class="text-xs">Vence el {{ $purchase->expires_on->format('d/m/Y') }}</p>
        </div>
        <button type="button" popovertarget="{{ $id }}" popovertargetaction="hide" class="-mt-1 -mr-1 grid size-7 shrink-0 place-items-center rounded-full hover:bg-ink-700 hover:text-mist-100" aria-label="Cerrar">✕</button>
    </div>
    @csrf
    <input type="hidden" name="renewing" value="{{ $purchase->id }}">

    <div class="grid grid-cols-2 gap-2">
        <div>
            <label for="{{ $id }}-price" class="form-label">Precio por mes</label>
            <input id="{{ $id }}-price" name="renewal_price" type="number" min="0.01" step="0.01" inputmode="decimal" required
                   value="{{ $price }}" placeholder="Ej. 15000" class="form-input">
        </div>
        <div>
            <label for="{{ $id }}-months" class="form-label">Meses</label>
            <input id="{{ $id }}-months" name="months" type="number" min="1" max="36" step="1" inputmode="numeric" required
                   value="{{ $months }}" class="form-input">
        </div>
    </div>
    <div>
        <label for="{{ $id }}-paid-on" class="form-label">Fecha del pago</label>
        <input id="{{ $id }}-paid-on" name="paid_on" type="date" required max="{{ today()->toDateString() }}"
               value="{{ $failed ? old('paid_on') : today()->toDateString() }}" class="form-input">
    </div>

    <div class="flex items-baseline justify-between rounded-md bg-ink-800 px-3 py-2">
        <span>Total a pagar</span>
        <span class="font-semibold text-mist-100"><span data-renew-total aria-live="polite">—</span> <span class="text-xs font-normal text-mist-400">{{ $purchase->currency->value }}</span></span>
    </div>

    @if ($failed && $errors->any())
        <p class="text-xs text-rose-400">{{ $errors->first() }}</p>
    @endif

    <button class="btn-primary w-full py-2 text-sm">Renovar y sumar a la inversión</button>
</form>
