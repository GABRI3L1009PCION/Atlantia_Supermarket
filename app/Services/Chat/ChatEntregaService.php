<?php

namespace App\Services\Chat;

use App\Models\DeliveryRoute;
use App\Models\MensajeEntrega;
use App\Models\Pedido;
use App\Models\User;
use App\Notifications\MensajeEntregaNotification;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Chat interno de una entrega: el cliente y el repartidor se escriben sin ver el número del otro.
 * Se puede escribir mientras la entrega está activa; al entregarla o cancelarla queda solo para leer.
 */
class ChatEntregaService
{
    /** Estados de la ruta en los que se puede escribir. */
    public const ESTADOS_ABIERTOS = ['asignada', 'iniciada', 'pausada'];

    /** Mensajes de un toque para el repartidor (no tiene que escribir mientras maneja). */
    public const RESPUESTAS_REPARTIDOR = ['Voy en camino.', 'Ya llegué.', 'Estoy afuera.', '¿Me das una referencia para encontrarte?'];

    /** Mensajes de un toque para el cliente. */
    public const RESPUESTAS_CLIENTE = ['Ya salgo.', 'Aquí te espero.', '¿Cuánto te falta?', 'Gracias.'];

    /**
     * Entregas de un pedido (y sus subpedidos por tienda) que ya tienen repartidor, si el usuario es el cliente.
     *
     * @return Collection<int, DeliveryRoute>
     */
    public function rutasDelCliente(Pedido $pedido, User $cliente): Collection
    {
        if ((int) $pedido->cliente_id !== (int) $cliente->id) {
            return collect();
        }

        $ids = $pedido->pedidosHijos()->pluck('id')->push($pedido->id);

        return DeliveryRoute::query()
            ->with(['repartidor.courierProfile', 'pedido'])
            ->whereIn('pedido_id', $ids)
            ->whereNotNull('repartidor_id')
            ->orderBy('id')
            ->get();
    }

    public function rutaDelCliente(Pedido $pedido, DeliveryRoute $ruta, User $cliente): ?DeliveryRoute
    {
        return $this->rutasDelCliente($pedido, $cliente)->firstWhere('id', $ruta->id);
    }

    public function rutaDelRepartidor(Pedido $pedido, User $repartidor): ?DeliveryRoute
    {
        return DeliveryRoute::query()
            ->with('pedido.cliente')
            ->where('pedido_id', $pedido->id)
            ->where('repartidor_id', $repartidor->id)
            ->latest('id')
            ->first();
    }

    public function abierto(DeliveryRoute $ruta): bool
    {
        return $ruta->repartidor_id !== null && in_array($ruta->estado, self::ESTADOS_ABIERTOS, true);
    }

    /**
     * @return Collection<int, MensajeEntrega>
     */
    public function mensajes(DeliveryRoute $ruta, int $despuesDe = 0): Collection
    {
        return $ruta->mensajes()
            ->where('id', '>', $despuesDe)
            ->orderBy('id')
            ->limit(200)
            ->get();
    }

    public function enviar(DeliveryRoute $ruta, User $autor, string $rol, string $texto): MensajeEntrega
    {
        if (! $this->abierto($ruta)) {
            throw ValidationException::withMessages(['texto' => 'Este chat ya se cerró porque la entrega terminó.']);
        }

        $mensaje = $ruta->mensajes()->create([
            'autor_id' => $autor->id,
            'rol' => $rol,
            'texto' => trim($texto),
        ]);

        $this->avisar($ruta, $mensaje);

        return $mensaje;
    }

    /**
     * Marca como leídos los mensajes que escribió la otra persona y quita su aviso.
     */
    public function marcarLeidos(DeliveryRoute $ruta, User $lector, string $rolLector): void
    {
        $ruta->mensajes()
            ->where('rol', '!=', $rolLector)
            ->whereNull('leido_at')
            ->update(['leido_at' => now()]);

        $lector->unreadNotifications()
            ->where('type', MensajeEntregaNotification::class)
            ->where('data->ruta_id', $ruta->id)
            ->update(['read_at' => now()]);
    }

    /**
     * Datos listos para la vista o para responder en JSON.
     *
     * @return array<string, mixed>
     */
    public function datos(DeliveryRoute $ruta, string $rolLector, int $despuesDe = 0): array
    {
        return [
            'abierto' => $this->abierto($ruta),
            'mensajes' => $this->mensajes($ruta, $despuesDe)
                ->map(fn (MensajeEntrega $mensaje): array => $this->mensajeJson($mensaje, $rolLector))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function mensajeJson(MensajeEntrega $mensaje, string $rolLector): array
    {
        return [
            'id' => $mensaje->id,
            'mio' => $mensaje->rol === $rolLector,
            'texto' => $mensaje->texto,
            'hora' => $mensaje->created_at->format('h:i a'),
            'leido' => $mensaje->leido_at !== null,
        ];
    }

    /**
     * Un solo aviso por chat hasta que la otra persona lo abra, para no llenar la campanita.
     */
    private function avisar(DeliveryRoute $ruta, MensajeEntrega $mensaje): void
    {
        $pedido = $ruta->pedido;

        if ($mensaje->rol === MensajeEntrega::ROL_REPARTIDOR) {
            $destino = $pedido?->cliente;
            $principal = $pedido?->pedidoPadre ?? $pedido;
            $enlace = $principal ? route('cliente.pedidos.show', $principal).'#chat' : null;
        } else {
            $destino = $ruta->repartidor;
            $enlace = $pedido ? route('repartidor.pedidos.show', $pedido).'#chat' : null;
        }

        if (! $destino || ! $enlace) {
            return;
        }

        $yaAvisado = $destino->unreadNotifications()
            ->where('type', MensajeEntregaNotification::class)
            ->where('data->ruta_id', $ruta->id)
            ->exists();

        if (! $yaAvisado) {
            $destino->notify(new MensajeEntregaNotification($mensaje, $enlace, (string) $pedido->numero_pedido));
        }
    }
}
