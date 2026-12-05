<?php

namespace App\Http\Controllers\Vendedor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vendedor\ZonaEntrega\SyncVendorZonaRequest;
use App\Models\Vendor;
use App\Services\Geolocalizacion\VendorZonaEntregaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Controlador de zonas de entrega del vendedor.
 */
class ZonaEntregaController extends Controller
{
    /**
     * Crea una instancia del controlador.
     */
    public function __construct(private readonly VendorZonaEntregaService $vendorZonaEntregaService) {}

    /**
     * Muestra zonas configuradas.
     */
    public function index(Request $request): View
    {
        $this->authorize('manageVendorZones', $request->user());

        return view('vendedor.zonas-entrega.index', ['zonas' => $this->vendorZonaEntregaService->forVendor($request->user())]);
    }

    /**
     * Sincroniza zonas de entrega.
     */
    public function sync(SyncVendorZonaRequest $request): RedirectResponse
    {
        $this->authorize('manageVendorZones', $request->user());
        $this->vendorZonaEntregaService->sync($request->user(), $request->validated());

        return back()->with('success', 'Zonas de entrega actualizadas correctamente.');
    }

    /**
     * Guarda la forma de reparto de la tienda (configuración inicial obligatoria).
     */
    public function reparto(Request $request): RedirectResponse
    {
        $this->authorize('manageVendorZones', $request->user());
        $data = $request->validate([
            'modo_entrega' => ['required', Rule::in(Vendor::MODOS_ENTREGA)],
        ], [
            'modo_entrega.required' => 'Elige cómo vas a entregar tus pedidos.',
        ]);

        $vendor = $request->user()->vendor;
        abort_if($vendor === null, 404);
        $primeraVez = $vendor->modo_entrega === null;
        $vendor->update(['modo_entrega' => $data['modo_entrega']]);

        return redirect()->route('vendedor.zonas-entrega.index')->with('success', $primeraVez
            ? 'Listo. Ahora activa las zonas donde entregas.'
            : 'Forma de reparto actualizada. Aplica a los pedidos nuevos.');
    }
}
