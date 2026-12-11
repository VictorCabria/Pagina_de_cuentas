<?php

namespace App\Support;

use App\Enums\Currency;
use App\Models\Order;
use App\Models\Renewal;
use App\Models\Subscription;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Clientes armados a partir de sus cuentas, órdenes pagadas y renovaciones.
 * No hay ficha de cliente: se agrupan por número de WhatsApp (o por nombre si no tiene).
 */
class CustomerHistory
{
    public function __construct(private Finances $finances) {}

    /**
     * Clientes del que más ha pagado al que menos.
     *
     * @return Collection<string, array{key: string, name: string, phone: ?string, subscriptions: Collection<int, Subscription>, payments: Collection<int, array{type: string, date: CarbonInterface, label: string, amount: float, currency: Currency, order: ?Order}>, total: float, orders: int, renewals: int, last_paid_on: ?CarbonInterface}>
     */
    public function all(Currency $currency, string $search = ''): Collection
    {
        $customers = [];
        $add = function (string $name, ?string $phone, CarbonInterface $date) use (&$customers): string {
            $key = $this->key($name, $phone);
            $customers[$key] ??= ['key' => $key, 'name' => $name, 'phone' => $phone, 'seen' => $date, 'names' => [], 'subscriptions' => collect(), 'payments' => collect()];
            $customers[$key]['names'][$this->normalizeName($name)] = true;
            // Se queda con el nombre más reciente con que se registró.
            if ($date->gte($customers[$key]['seen'])) {
                $customers[$key]['name'] = $name;
                $customers[$key]['seen'] = $date;
            }

            return $key;
        };

        foreach (Subscription::with('service')->orderBy('expires_on')->get() as $subscription) {
            $key = $add($subscription->customer_name, $subscription->customer_phone, $subscription->created_at);
            $customers[$key]['subscriptions']->push($subscription);
        }

        foreach ($this->finances->paidOrders() as $order) {
            $key = $add($order->customer_name, $order->customer_phone, $order->paid_at);
            $customers[$key]['payments']->push([
                'type' => 'order',
                'date' => $order->paid_at,
                'label' => 'Orden '.$order->number().': '.$order->items->map->summary()->join(', '),
                'amount' => (float) $order->total,
                'currency' => $order->currency,
                'order' => $order,
            ]);
        }

        foreach ($this->finances->renewals()->loadMissing('subscription') as $renewal) {
            /** @var Renewal $renewal */
            $owner = $renewal->subscription ?? $renewal;
            $key = $add($owner->customer_name, $owner->customer_phone, $renewal->paid_on);
            $customers[$key]['payments']->push([
                'type' => 'renewal',
                'date' => $renewal->paid_on,
                'label' => "Renovación {$renewal->serviceName()} · {$renewal->durationLabel()}",
                'amount' => (float) $renewal->amount,
                'currency' => $renewal->currency,
                'order' => null,
            ]);
        }

        $customers = $this->mergeNameOnlyIntoPhone($customers);

        $search = mb_strtolower(trim($search));
        $digits = preg_replace('/\D/', '', $search);

        return collect($customers)
            ->filter(fn (array $customer) => $search === ''
                || str_contains(mb_strtolower($customer['name']), $search)
                || ($digits !== '' && str_contains((string) $customer['phone'], $digits)))
            ->map(function (array $customer) use ($currency) {
                $payments = $customer['payments']->sortByDesc(fn (array $payment) => $payment['date']->timestamp)->values();
                unset($customer['seen'], $customer['names']);

                return [
                    ...$customer,
                    'payments' => $payments,
                    'total' => $payments->sum(fn (array $payment) => $this->finances->convert($payment['amount'], $payment['currency'], $currency)),
                    'orders' => $payments->where('type', 'order')->count(),
                    'renewals' => $payments->where('type', 'renewal')->count(),
                    'last_paid_on' => $payments->first()['date'] ?? null,
                ];
            })
            ->sortBy([['total', 'desc'], ['name', 'asc']]);
    }

    private function key(string $name, ?string $phone): string
    {
        return filled($phone) ? $phone : 'nombre:'.$this->normalizeName($name);
    }

    private function normalizeName(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * Lo anotado sin número pasa al cliente con número que tiene ese mismo nombre,
     * siempre que sea uno solo (si hay dos con el mismo nombre no se adivina).
     *
     * @param  array<string, array<string, mixed>>  $customers
     * @return array<string, array<string, mixed>>
     */
    private function mergeNameOnlyIntoPhone(array $customers): array
    {
        foreach ($customers as $key => $customer) {
            if (! str_starts_with($key, 'nombre:')) {
                continue;
            }

            $name = substr($key, strlen('nombre:'));
            $matches = array_keys(array_filter($customers, fn (array $other, string $otherKey) => ! str_starts_with($otherKey, 'nombre:')
                && isset($other['names'][$name]), ARRAY_FILTER_USE_BOTH));

            if (count($matches) !== 1) {
                continue;
            }

            $target = $matches[0];
            $customers[$target]['subscriptions'] = $customers[$target]['subscriptions']->concat($customer['subscriptions']);
            $customers[$target]['payments'] = $customers[$target]['payments']->concat($customer['payments']);
            unset($customers[$key]);
        }

        return $customers;
    }
}
