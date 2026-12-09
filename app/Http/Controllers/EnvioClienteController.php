<?php

namespace App\Http\Controllers;

use App\Models\ExternalDeliveryOrder;
use App\Models\MensajeEntrega;
use App\Services\Chat\ChatEntregaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Página del cliente de una tienda online (sin cuenta en Atlantia Store):
 * entra con su enlace secreto, ve cómo va su envío y chatea con el repartidor.
 */
class EnvioClienteController extends Controller
{
    public function __construct(private readonly ChatEntregaService $chat) {}

    public function show(string $enlace): Response
    {
        $orden = $this->orden($enlace);

        return response()
            ->view('servicios.envios.show', [
                'envio' => $orden,
                'paso' => EnvioController::PASOS[$orden->status] ?? 0,
                'cancelado' => $orden->status === 'cancelled',
                'urlLive' => route('envios.cliente-live', $enlace),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function live(string $enlace): JsonResponse
    {
        return response()->json(EnvioController::estadoEnVivo($this->orden($enlace)));
    }

    public function chatIndex(Request $request, string $enlace): JsonResponse
    {
        $orden = $this->orden($enlace);
        $this->chat->marcarLeidos($orden, null, MensajeEntrega::ROL_CLIENTE);

        return response()->json($this->chat->datos($orden, MensajeEntrega::ROL_CLIENTE, (int) $request->integer('despues_de')));
    }

    public function chatStore(Request $request, string $enlace): JsonResponse|RedirectResponse
    {
        $orden = $this->orden($enlace);
        $datos = $request->validate(['texto' => ['required', 'string', 'max:500']], [
            'texto.required' => 'Escribe un mensaje.',
            'texto.max' => 'El mensaje es muy largo (máximo 500 letras).',
        ]);

        $mensaje = $this->chat->enviar($orden, null, MensajeEntrega::ROL_CLIENTE, $datos['texto']);

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => $this->chat->mensajeJson($mensaje, MensajeEntrega::ROL_CLIENTE)], 201);
        }

        return redirect()->to(route('envios.seguimiento', $enlace).'#chat');
    }

    private function orden(string $enlace): ExternalDeliveryOrder
    {
        return ExternalDeliveryOrder::query()->where('enlace_cliente', $enlace)->firstOrFail();
    }
}
