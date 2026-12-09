<?php

namespace App\Http\Controllers\Repartidor;

use App\Http\Controllers\Controller;
use App\Models\DeliveryRoute;
use App\Models\ExternalDeliveryOrder;
use App\Models\MensajeEntrega;
use App\Models\Pedido;
use App\Services\Chat\ChatEntregaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Chat del repartidor con el cliente de la entrega.
 */
class ChatEntregaController extends Controller
{
    public function __construct(private readonly ChatEntregaService $chat) {}

    public function index(Request $request, Pedido $pedido): JsonResponse
    {
        $ruta = $this->ruta($request, $pedido);
        $this->chat->marcarLeidos($ruta, $request->user(), MensajeEntrega::ROL_REPARTIDOR);

        return response()->json($this->chat->datos($ruta, MensajeEntrega::ROL_REPARTIDOR, (int) $request->integer('despues_de')));
    }

    public function store(Request $request, Pedido $pedido): JsonResponse|RedirectResponse
    {
        $ruta = $this->ruta($request, $pedido);
        $datos = $request->validate(['texto' => ['required', 'string', 'max:500']], [
            'texto.required' => 'Escribe un mensaje.',
            'texto.max' => 'El mensaje es muy largo (máximo 500 letras).',
        ]);

        $mensaje = $this->chat->enviar($ruta, $request->user(), MensajeEntrega::ROL_REPARTIDOR, $datos['texto']);

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => $this->chat->mensajeJson($mensaje, MensajeEntrega::ROL_REPARTIDOR)], 201);
        }

        return redirect()->to(route('repartidor.pedidos.show', $pedido).'#chat');
    }

    /**
     * Chat de un envío de tienda online asignado a este repartidor.
     */
    public function indexExterna(Request $request, ExternalDeliveryOrder $externalDeliveryOrder): JsonResponse
    {
        $this->externa($request, $externalDeliveryOrder);
        $this->chat->marcarLeidos($externalDeliveryOrder, $request->user(), MensajeEntrega::ROL_REPARTIDOR);

        return response()->json($this->chat->datos($externalDeliveryOrder, MensajeEntrega::ROL_REPARTIDOR, (int) $request->integer('despues_de')));
    }

    public function storeExterna(Request $request, ExternalDeliveryOrder $externalDeliveryOrder): JsonResponse|RedirectResponse
    {
        $this->externa($request, $externalDeliveryOrder);
        $datos = $request->validate(['texto' => ['required', 'string', 'max:500']], [
            'texto.required' => 'Escribe un mensaje.',
            'texto.max' => 'El mensaje es muy largo (máximo 500 letras).',
        ]);

        $mensaje = $this->chat->enviar($externalDeliveryOrder, $request->user(), MensajeEntrega::ROL_REPARTIDOR, $datos['texto']);

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => $this->chat->mensajeJson($mensaje, MensajeEntrega::ROL_REPARTIDOR)], 201);
        }

        return redirect()->to(route('repartidor.externas.show', $externalDeliveryOrder).'#chat');
    }

    private function externa(Request $request, ExternalDeliveryOrder $orden): void
    {
        abort_unless((int) $orden->repartidor_id === (int) $request->user()->id, 403);
    }

    private function ruta(Request $request, Pedido $pedido): DeliveryRoute
    {
        $this->authorize('viewAssigned', $pedido);

        return $this->chat->rutaDelRepartidor($pedido, $request->user()) ?? abort(404);
    }
}
