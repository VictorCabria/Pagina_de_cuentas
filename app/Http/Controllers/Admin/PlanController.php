<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PlanTier;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Service;
use App\Support\Pricing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlanController extends Controller
{
    public function create(Service $service, Pricing $pricing)
    {
        return view('admin.plans.form', [
            'service' => $service,
            'plan' => new Plan(['duration_months' => 1, 'is_available' => true]),
            'rate' => $pricing->rate(),
        ]);
    }

    public function store(Request $request, Service $service)
    {
        $plan = $service->plans()->create($this->validated($request, $service));

        return redirect()->route('admin.services.edit', $service)->with('status', "Plan \"{$plan->name}\" agregado.");
    }

    public function edit(Plan $plan, Pricing $pricing)
    {
        return view('admin.plans.form', [
            'service' => $plan->service,
            'plan' => $plan,
            'rate' => $pricing->rate(),
        ]);
    }

    public function update(Request $request, Plan $plan)
    {
        $plan->update($this->validated($request, $plan->service, $plan));

        return redirect()->route('admin.services.edit', $plan->service)->with('status', "Plan \"{$plan->name}\" actualizado.");
    }

    public function toggle(Plan $plan)
    {
        $plan->update(['is_available' => ! $plan->is_available]);

        return back()->with('status', "Plan \"{$plan->name}\" ".($plan->is_available ? 'disponible.' : 'agotado.'));
    }

    public function destroy(Plan $plan)
    {
        $service = $plan->service;
        $plan->delete();

        return redirect()->route('admin.services.edit', $service)->with('status', 'Plan eliminado.');
    }

    /**
     * Un servicio no puede tener dos planes con el mismo nombre, tipo y duración
     * (evita duplicados por doble clic en "Guardar").
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, Service $service, ?Plan $plan = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'tier' => ['nullable', Rule::enum(PlanTier::class)],
            'duration_months' => [
                'required', 'integer', 'min:1', 'max:60',
                Rule::unique('plans')
                    ->where('service_id', $service->id)
                    ->where('name', (string) $request->input('name'))
                    ->where('tier', $request->input('tier'))
                    ->ignore($plan),
            ],
            'price_usd' => ['required', 'numeric', 'min:0', 'max:99999'],
            'price_cop' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
        ], [
            'duration_months.unique' => 'Este servicio ya tiene un plan con ese nombre y esa duración.',
        ]);

        $data['is_available'] = $request->boolean('is_available');
        $data['sort_order'] ??= 0;
        $data['tier'] ??= null;

        return $data;
    }
}
