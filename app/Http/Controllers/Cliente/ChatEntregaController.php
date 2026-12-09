<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Models\DeliveryRoute;
use App\Models\MensajeEntrega;
use App\Models\Pedido;
use App\Services\Chat\ChatEntregaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Chat del cliente con el repartidor de su pedido.
 */
class ChatEntregaController extends Controller
{
    public function __construct(private readonly ChatEntregaService $chat) {}

    public function index(Request $request, Pedido $pedido, DeliveryRoute $ruta): JsonResponse
    {
        $ruta = $this->ruta($request, $pedido, $ruta);
        $this->chat->marcarLeidos($ruta, $request->user(), MensajeEntrega::ROL_CLIENTE);

        return response()->json($this->chat->datos($ruta, MensajeEntrega::ROL_CLIENTE, (int) $request->integer('despues_de')));
    }

    public function store(Request $request, Pedido $pedido, DeliveryRoute $ruta): JsonResponse|RedirectResponse
    {
        $ruta = $this->ruta($request, $pedido, $ruta);
        $datos = $request->validate(['texto' => ['required', 'string', 'max:500']], [
            'texto.required' => 'Escribe un mensaje.',
            'texto.max' => 'El mensaje es muy largo (máximo 500 letras).',
        ]);

        $mensaje = $this->chat->enviar($ruta, $request->user(), MensajeEntrega::ROL_CLIENTE, $datos['texto']);

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => $this->chat->mensajeJson($mensaje, MensajeEntrega::ROL_CLIENTE)], 201);
        }

        return redirect()->to(route('cliente.pedidos.show', $pedido).'#chat');
    }

    private function ruta(Request $request, Pedido $pedido, DeliveryRoute $ruta): DeliveryRoute
    {
        $this->authorize('view', $pedido);

        return $this->chat->rutaDelCliente($pedido, $ruta, $request->user()) ?? abort(404);
    }
}
