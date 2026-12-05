<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Configuración inicial obligatoria: la tienda debe elegir cómo reparte antes de usar su panel.
 */
class ElegirFormaDeReparto
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $vendor = $request->user()?->vendor;

        if (
            $vendor !== null
            && $vendor->modo_entrega === null
            && $request->isMethod('GET')
            && ! $request->expectsJson()
            && ! $request->routeIs('vendedor.zonas-entrega.*', 'vendedor.reparto.*')
        ) {
            return redirect()->route('vendedor.zonas-entrega.index')
                ->with('warning', 'Antes de seguir, elige cómo vas a entregar tus pedidos.');
        }

        return $next($request);
    }
}
