<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(): View
    {
        return view('admin.suppliers.index', [
            'suppliers' => Supplier::withCount('ownAccounts')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.suppliers.form', ['supplier' => new Supplier]);
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = Supplier::create($this->validated($request));

        return redirect()->route('admin.suppliers.index')->with('status', "Proveedor {$supplier->name} agregado.");
    }

    public function edit(Supplier $supplier): View
    {
        return view('admin.suppliers.form', ['supplier' => $supplier]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validated($request));

        return redirect()->route('admin.suppliers.index')->with('status', "Proveedor {$supplier->name} actualizado.");
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        $supplier->delete();

        return back()->with('status', "Proveedor {$supplier->name} eliminado.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        // "t.me/proveedor" también sirve: se completa con https://.
        $link = trim((string) $request->input('link'));
        if ($link !== '' && ! preg_match('/^[a-z][a-z0-9+.-]*:/i', $link)) {
            $request->merge(['link' => 'https://'.$link]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'required_without:link', 'regex:/^\+?[0-9 ()-]{7,20}$/'],
            'link' => ['nullable', 'url:http,https', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'phone.required_without' => 'Escribe el número o el link del proveedor.',
            'phone.regex' => 'Escribe un número válido, p. ej. 300 123 4567.',
            'link.url' => 'Escribe un link válido, p. ej. https://t.me/proveedor.',
        ]);

        $data['phone'] = Phone::normalize($data['phone'] ?? null);

        return $data;
    }
}
