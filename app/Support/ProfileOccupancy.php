<?php

namespace App\Support;

use App\Models\OwnAccount;
use App\Models\Subscription;
use Illuminate\Support\Collection;

/**
 * Perfiles ocupados de las cuentas propias: cada cuenta de cliente vigente con el mismo
 * correo y plataforma ocupa uno, más los que se marcaron a mano como ocupados por fuera.
 */
class ProfileOccupancy
{
    /**
     * @param  Collection<int, OwnAccount>  $accounts
     * @return Collection<int, array{account: OwnAccount, customers: Collection<int, Subscription>, used: int, free: int, overbooked: int}>
     */
    public function for(Collection $accounts): Collection
    {
        $subscriptions = Subscription::whereIn('service_id', $accounts->pluck('service_id')->unique())
            ->whereNotNull('account_email')
            ->whereDate('expires_on', '>=', today())
            ->orderBy('expires_on')
            ->get()
            ->groupBy(fn (Subscription $subscription) => $this->key($subscription->service_id, $subscription->account_email));

        return $accounts->map(function (OwnAccount $account) use ($subscriptions): array {
            $customers = $subscriptions->get($this->key($account->service_id, $account->account_email), collect());
            $used = $customers->count() + $account->profiles_reserved;

            return [
                'account' => $account,
                'customers' => $customers,
                'used' => $used,
                'free' => max(0, $account->profiles_total - $used),
                'overbooked' => max(0, $used - $account->profiles_total),
            ];
        });
    }

    private function key(int $serviceId, string $email): string
    {
        return $serviceId.'|'.mb_strtolower(trim($email));
    }
}
