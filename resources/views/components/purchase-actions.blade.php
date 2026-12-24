{{-- Editar y eliminar un pago (compra o renovación) de Inversión. --}}
@props(['purchase'])

<a href="{{ route('admin.purchases.edit', $purchase) }}" class="btn-ghost px-2.5 py-1 text-xs">Editar</a>
<form method="POST" action="{{ route('admin.purchases.destroy', $purchase) }}"
      onsubmit="return confirm('¿Eliminar la {{ $purchase->isRenewal() ? 'renovación' : 'compra' }} de {{ e(\App\Support\Mask::emails($purchase->label())) }} del {{ $purchase->purchased_on->format('d/m/Y') }}?')">
    @csrf
    @method('DELETE')
    <button class="btn-ghost px-2.5 py-1 text-xs text-rose-300">Eliminar</button>
</form>
