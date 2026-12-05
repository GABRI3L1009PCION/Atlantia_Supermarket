<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CuentaBancaria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Cuentas de Atlantia para cobrar por transferencia o deposito. Solo el dueño las cambia.
 */
class CuentaBancariaController extends Controller
{
    public function index(Request $request): View
    {
        $this->soloDueno($request);

        return view('admin.cuentas-bancarias.index', [
            'cuentas' => CuentaBancaria::query()->orderByDesc('activa')->orderBy('banco')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->soloDueno($request);
        $cuenta = CuentaBancaria::query()->create($this->validar($request) + ['activa' => true]);
        $this->registrar($request, 'cuenta_bancaria.creada', $cuenta);

        return back()->with('success', 'Cuenta agregada. Ya aparece a los clientes que pagan por transferencia o depósito.');
    }

    public function update(Request $request, CuentaBancaria $cuenta): RedirectResponse
    {
        $this->soloDueno($request);
        $cuenta->update($this->validar($request) + ['activa' => $request->boolean('activa')]);
        $this->registrar($request, 'cuenta_bancaria.actualizada', $cuenta);

        return back()->with('success', 'Cuenta actualizada.');
    }

    public function destroy(Request $request, CuentaBancaria $cuenta): RedirectResponse
    {
        $this->soloDueno($request);
        $this->registrar($request, 'cuenta_bancaria.eliminada', $cuenta);
        $cuenta->delete();

        return back()->with('success', 'Cuenta eliminada.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request): array
    {
        return $request->validate([
            'banco' => ['required', 'string', 'max:120'],
            'tipo' => ['required', Rule::in(array_keys(CuentaBancaria::TIPOS))],
            'numero' => ['required', 'string', 'max:40', 'regex:/^[0-9\- ]+$/'],
            'titular' => ['required', 'string', 'max:120'],
        ], [
            'numero.regex' => 'El número de cuenta solo lleva dígitos y guiones.',
        ]);
    }

    private function soloDueno(Request $request): void
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
    }

    private function registrar(Request $request, string $evento, CuentaBancaria $cuenta): void
    {
        AuditLog::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $request->user()->id,
            'event' => $evento,
            'auditable_type' => CuentaBancaria::class,
            'auditable_id' => $cuenta->id,
            'metadata' => ['banco' => $cuenta->banco, 'terminacion' => substr((string) $cuenta->numero, -4)],
            'method' => 'SERVICE',
        ]);
    }
}
