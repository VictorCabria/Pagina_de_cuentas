<x-layouts.admin :title="($plan->exists ? 'Editar plan' : 'Nuevo plan').' · '.$service->name">
    <form method="POST"
          action="{{ $plan->exists ? route('admin.plans.update', $plan) : route('admin.plans.store', $service) }}"
          class="card max-w-2xl space-y-5" data-plan-form data-rate="{{ $rate }}">
        @csrf
        @if ($plan->exists)
            @method('PUT')
        @endif

        <div class="grid gap-5 sm:grid-cols-[1fr_10rem]">
            <x-field name="name" label="Nombre del plan" :value="$plan->name" required maxlength="100" placeholder="Perfil individual" />
            <x-field name="duration_months" label="Duración (meses)" type="number" min="1" max="60" required :value="$plan->duration_months" />
        </div>

        <fieldset>
            <legend class="form-label">Tipo de plan</legend>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach (['' => 'Ninguno'] + collect(\App\Enums\PlanTier::cases())->mapWithKeys(fn ($tier) => [$tier->value => $tier->label()])->all() as $value => $text)
                    <label class="flex cursor-pointer items-center justify-center rounded-md border border-ink-600 px-3 py-2 text-sm has-checked:border-accent has-checked:bg-accent-soft has-checked:text-accent has-focus-visible:ring-2 has-focus-visible:ring-accent/40">
                        <input type="radio" name="tier" value="{{ $value }}" @checked((string) old('tier', $plan->tier?->value) === (string) $value) class="sr-only">
                        {{ $text }}
                    </label>
                @endforeach
            </div>
            <p class="form-hint">Ninguno = como siempre: la tarjeta de la tienda muestra «Desde» y el precio por meses. Con Básico, Estándar o Premium, la tarjeta lista cada tipo con su precio.</p>
            @error('tier')
                <p class="mt-1 text-xs text-rose-400">{{ $message }}</p>
            @enderror
        </fieldset>

        <div class="grid gap-5 sm:grid-cols-2">
            <x-field name="price_usd" label="Precio en dólares (USD)" type="number" step="0.01" min="0" required
                     :value="$plan->price_usd" placeholder="4.99" />
            <x-field name="price_cop" label="Precio en pesos (COP)" type="number" step="1" min="0"
                     :value="$plan->price_cop" placeholder="Automático"
                     hint="Vacío = USD × {{ number_format($rate, 0, ',', '.') }} (tasa actual), redondeado a la centena." />
        </div>
        <p class="form-hint -mt-2" data-cop-preview></p>

        <div class="grid gap-5 sm:grid-cols-2">
            <x-field name="sort_order" label="Orden" type="number" min="0" :value="$plan->sort_order" />
            <div class="pt-7">
                <x-toggle name="is_available" label="Disponible" hint="Apágalo cuando no haya cupos de este plan." :checked="$plan->is_available" />
            </div>
        </div>

        <div class="flex gap-2 border-t border-ink-700 pt-5">
            <button class="btn-primary">Guardar</button>
            <a href="{{ route('admin.services.edit', $service) }}" class="btn-ghost">Cancelar</a>
        </div>
    </form>
</x-layouts.admin>
