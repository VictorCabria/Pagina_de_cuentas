<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Combo;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Setting;
use App\Support\Cart;
use App\Support\CartLine;
use App\Support\Phone;
use App\Support\Sellable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $status = OrderStatus::tryFrom((string) $request->query('estado'));

        return view('admin.orders.index', [
            'orders' => Order::withCount('items')
                ->with('items')
                ->when($status, fn ($query) => $query->where('status', $status))
                ->latest()
                ->paginate(25)
                ->withQueryString(),
            'status' => $status,
            'counts' => Order::toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    /** Venta hecha por fuera de la tienda (WhatsApp, en persona): se anota desde el panel. */
    public function create(): View
    {
        return view('admin.orders.create', [
            'products' => $this->products(),
            'currencies' => Currency::cases(),
            'defaultCurrency' => Currency::from(Setting::get('default_currency')),
            'statuses' => [OrderStatus::Paid, OrderStatus::Delivered, OrderStatus::Pending],
        ]);
    }

    /**
     * Crea la orden con los precios de Servicios y Combos. Si queda pagada,
     * cuenta como venta en Finanzas y se agregan sus cuentas en «Cuentas».
     */
    public function store(Request $request, Cart $cart): RedirectResponse
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'min:2', 'max:80'],
            'customer_phone' => ['required', 'regex:/^\+?[0-9 ()-]{7,20}$/'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'status' => ['required', Rule::in(['paid', 'delivered', 'pending'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.product' => ['required', 'string', 'regex:/^(plan|combo)-\d+$/'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
        ], [
            'customer_phone.regex' => 'Escribe un número válido, p. ej. 300 123 4567.',
            'items.required' => 'Agrega al menos un producto.',
            'items.*.product.required' => 'Elige el producto.',
        ]);

        $currency = Currency::from($data['currency']);
        $lines = collect($data['items'])->map(function (array $row) use ($cart, $currency) {
            $item = $cart->find($row['product']);

            return $item ? new CartLine($item, $item->price($currency), (int) $row['quantity']) : null;
        });

        if ($lines->contains(null)) {
            return back()->withInput()->withErrors(['items' => 'Uno de los productos ya no existe. Revisa la lista.']);
        }

        $order = DB::transaction(function () use ($data, $currency, $lines) {
            $order = Order::create([
                'customer_name' => trim($data['customer_name']),
                'customer_phone' => Phone::normalize($data['customer_phone']),
                'currency' => $currency,
                'total' => $lines->sum(fn (CartLine $line) => $line->subtotal()),
                'status' => $data['status'],
                'notes' => $data['notes'] ?? null,
            ]);
            $order->addLines($lines);

            return $order;
        });

        $message = "Orden {$order->number()} creada ({$order->formattedTotal()} {$order->currency->value}).";

        if ($order->isPaid()) {
            $created = $order->createSubscriptions();
            $message .= ' Cuenta como venta en Finanzas';
            $message .= $created > 0
                ? " y se agregaron {$created} ".($created === 1 ? 'cuenta' : 'cuentas').' en «Cuentas»: falta ponerles el correo.'
                : '.';
        }

        return redirect()->route('admin.orders.show', $order)->with('status', $message);
    }

    public function show(Order $order): View
    {
        return view('admin.orders.show', ['order' => $order->load(['items', 'subscriptions.service'])]);
    }

    public function update(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $order->update($data);

        $message = "Orden {$order->number()}: {$order->status->label()}.";

        if ($order->isPaid()) {
            $created = $order->createSubscriptions();
            if ($created > 0) {
                $message .= " Se agregaron {$created} ".($created === 1 ? 'cuenta' : 'cuentas').' en «Cuentas»: falta ponerles el correo.';
            }
        }

        return back()->with('status', $message);
    }

    /**
     * Borra la orden y las cuentas que se crearon con ella, para que deje de contar
     * en Cuentas, Clientes y Finanzas. Las renovaciones ya cobradas se conservan.
     */
    public function destroy(Order $order): RedirectResponse
    {
        $number = $order->number();

        $deletedAccounts = DB::transaction(function () use ($order) {
            $deletedAccounts = $order->subscriptions()->delete();
            $order->delete();

            return $deletedAccounts;
        });

        $message = "Orden {$number} eliminada";
        $message .= $deletedAccounts > 0
            ? " junto con {$deletedAccounts} ".($deletedAccounts === 1 ? 'cuenta' : 'cuentas').'.'
            : '.';

        return redirect()->route('admin.orders.index')->with('status', $message);
    }

    /**
     * Planes de las plataformas activas y combos activos, agrupados para la lista,
     * con su precio actual en cada moneda (con promociones, igual que en la tienda).
     *
     * @return Collection<string, list<array{key: string, label: string, prices: array<string, float>}>>
     */
    private function products(): Collection
    {
        $option = fn (Sellable $item, string $label) => [
            'key' => $item->cartKey(),
            'label' => $label,
            'prices' => collect(Currency::cases())->mapWithKeys(fn (Currency $currency) => [$currency->value => $item->price($currency)->final])->all(),
        ];

        $plans = Plan::with('service')
            ->whereHas('service', fn ($query) => $query->active())
            ->get()
            ->sortBy(fn (Plan $plan) => [$plan->service->sort_order, $plan->service->name, $plan->sort_order, $plan->duration_months])
            ->groupBy(fn (Plan $plan) => $plan->service->name)
            ->map(fn (Collection $plans) => $plans->map(fn (Plan $plan) => $option($plan, "{$plan->service->name} – {$plan->fullName()} ({$plan->durationLabel()})"))->values()->all());

        $combos = Combo::with('plans.service')->active()->ordered()->get()
            ->map(fn (Combo $combo) => $option($combo, "{$combo->name} ({$combo->includedLabel()}, {$combo->durationLabel()})"))
            ->all();

        return $combos === [] ? $plans : $plans->put('Combos', $combos);
    }
}
