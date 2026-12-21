<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\BudgetItem;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Supplier;
use App\Support\Finances;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Presupuesto de próximas compras. De Finances solo usa la conversión de moneda:
 * nada de lo que se anota aquí cambia lo invertido ni la ganancia.
 */
class BudgetItemController extends Controller
{
    public function index(Request $request, Finances $finances): View
    {
        $currency = Currency::tryFrom((string) $request->query('moneda')) ?? Currency::from(Setting::get('default_currency'));
        // Primero lo más próximo; lo que no tiene fecha, al final.
        $rows = BudgetItem::with(['service', 'supplier'])->orderBy('id')->get()
            ->sortBy(fn (BudgetItem $item) => $item->planned_on?->toDateString() ?? '9999-12-31')
            ->map(fn (BudgetItem $item) => [
                'item' => $item,
                'total' => $finances->convert($item->total(), $item->currency, $currency),
            ])
            ->values();

        return view('admin.budget.index', [
            'rows' => $rows,
            'currency' => $currency,
            'total' => (float) $rows->sum('total'),
            'accounts' => $rows->sum(fn (array $row) => $row['item']->quantity),
        ]);
    }

    public function create(): View
    {
        return view('admin.budget.form', $this->formData(new BudgetItem([
            'quantity' => 1,
            'currency' => Currency::from(Setting::get('default_currency')),
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $item = BudgetItem::create($this->validated($request));

        return redirect()->route('admin.budget.index')->with('status', "{$item->label()} agregado al presupuesto.");
    }

    public function edit(BudgetItem $budgetItem): View
    {
        return view('admin.budget.form', $this->formData($budgetItem));
    }

    public function update(Request $request, BudgetItem $budgetItem): RedirectResponse
    {
        $budgetItem->update($this->validated($request));

        return redirect()->route('admin.budget.index')->with('status', "{$budgetItem->label()} actualizado en el presupuesto.");
    }

    public function destroy(BudgetItem $budgetItem): RedirectResponse
    {
        $budgetItem->delete();

        return back()->with('status', "{$budgetItem->label()} quitado del presupuesto.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(BudgetItem $item): array
    {
        return [
            'item' => $item,
            'services' => Service::ordered()->get(),
            'suppliers' => Supplier::orderBy('name')->get(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'service_id' => ['nullable', 'required_without:description', 'exists:services,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'description' => ['nullable', 'string', 'max:120'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'unit_amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'planned_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'service_id.required_without' => 'Elige la plataforma o escribe qué piensas comprar.',
            'unit_amount.gt' => 'El monto debe ser mayor que cero.',
        ]);
    }
}
