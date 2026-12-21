<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OwnAccount;
use App\Models\Service;
use App\Models\Supplier;
use App\Support\ProfileOccupancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OwnAccountController extends Controller
{
    public function index(ProfileOccupancy $occupancy): View
    {
        $rows = $occupancy->for(OwnAccount::with(['service', 'supplier'])->get())
            ->sortBy(fn (array $row) => [$row['account']->service->sort_order, $row['account']->service->name, $row['account']->account_email])
            ->values();
        // De una cuenta vencida no se puede vender nada: no suma en el resumen.
        $current = $rows->reject(fn (array $row) => $row['account']->isExpired());

        return view('admin.own-accounts.index', [
            'rows' => $rows,
            'totals' => [
                'accounts' => $current->count(),
                'profiles' => $current->sum(fn (array $row) => $row['account']->profiles_total),
                'used' => $current->sum('used'),
                'free' => $current->sum('free'),
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.own-accounts.form', $this->formData(new OwnAccount(['profiles_reserved' => 0])));
    }

    public function store(Request $request): RedirectResponse
    {
        $account = OwnAccount::create($this->validated($request));

        return redirect()->route('admin.own-accounts.index')->with('status', "Cuenta de {$account->service->name} agregada.");
    }

    public function edit(OwnAccount $ownAccount): View
    {
        return view('admin.own-accounts.form', $this->formData($ownAccount));
    }

    public function update(Request $request, OwnAccount $ownAccount): RedirectResponse
    {
        $data = $this->validated($request, $ownAccount);

        // La clave no viene en el formulario: vacía significa "dejar la guardada".
        if (blank($data['account_password'] ?? null)) {
            unset($data['account_password']);
        }

        $ownAccount->update($data);

        return redirect()->route('admin.own-accounts.index')->with('status', "Cuenta de {$ownAccount->service->name} actualizada.");
    }

    public function destroy(OwnAccount $ownAccount): RedirectResponse
    {
        $ownAccount->delete();

        return back()->with('status', "Cuenta de {$ownAccount->service->name} eliminada.");
    }

    /** Datos de acceso reales, solo cuando se pulsa "Ver" o "Copiar". */
    public function secrets(OwnAccount $ownAccount): JsonResponse
    {
        return response()->json([
            'email' => $ownAccount->account_email,
            'password' => $ownAccount->account_password,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(OwnAccount $account): array
    {
        return [
            'account' => $account,
            'services' => Service::ordered()->get(),
            'suppliers' => Supplier::orderBy('name')->get(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?OwnAccount $account = null): array
    {
        $request->merge(['account_email' => mb_strtolower(trim((string) $request->input('account_email')))]);

        $data = $request->validate([
            'service_id' => ['required', 'exists:services,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'account_email' => [
                'required', 'string', 'max:255',
                Rule::unique('own_accounts')->where('service_id', $request->input('service_id'))->ignore($account),
            ],
            'account_password' => ['nullable', 'string', 'max:255'],
            'profiles_total' => ['required', 'integer', 'min:1', 'max:100'],
            'profiles_reserved' => ['nullable', 'integer', 'min:0', 'lte:profiles_total'],
            'expires_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'account_email.unique' => 'Ya tienes este correo registrado en esa plataforma.',
            'profiles_total.min' => 'La cuenta debe tener al menos 1 perfil.',
            'profiles_reserved.lte' => 'No pueden ser más que los perfiles de la cuenta.',
        ]);

        $data['profiles_reserved'] = (int) ($data['profiles_reserved'] ?? 0);

        return $data;
    }
}
