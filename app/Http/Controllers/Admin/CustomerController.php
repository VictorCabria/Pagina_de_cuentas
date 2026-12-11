<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\CustomerHistory;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    /** Cada cliente con sus cuentas, sus compras y renovaciones, y el total que ha pagado. */
    public function index(Request $request, CustomerHistory $history): View
    {
        $currency = Currency::tryFrom((string) $request->query('moneda')) ?? Currency::from(Setting::get('default_currency'));
        $search = trim((string) $request->query('q'));
        $customers = $history->all($currency, $search);

        return view('admin.customers.index', [
            'customers' => $customers,
            'currency' => $currency,
            'search' => $search,
            'grandTotal' => $customers->sum('total'),
        ]);
    }
}
