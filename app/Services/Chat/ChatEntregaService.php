<?php

namespace App\Services\Chat;

use App\Models\DeliveryRoute;
use App\Models\ExternalDeliveryOrder;
use App\Models\MensajeEntrega;
use App\Models\Pedido;
use App\Models\User;
use App\Notifications\MensajeEntregaNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Chat interno de una entrega: el cliente y el repartidor se escriben sin ver el número del otro.
 * Funciona con pedidos de Atlantia Store (DeliveryRoute) y de tiendas online (ExternalDeliveryOrder).
 * Se puede escribir mientras la entrega está activa; al entregarla o cancelarla queda solo para leer.
 */
class ChatEntregaService
{
    /** Estados de la ruta (Atlantia Store) en los que se puede escribir. */
    public const ESTADOS_ABIERTOS = ['asignada', 'iniciada', 'pausada'];

    /** Estados del envío de tienda online en los que se puede escribir. */
    public const ESTADOS_ABIERTOS_EXTERNOS = ['assigned', 'accepted', 'arrived_pickup', 'pickup_not_ready', 'picked_up', 'arrived_customer'];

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

    public function abierto(DeliveryRoute|ExternalDeliveryOrder $entrega): bool
    {
        if ($entrega->repartidor_id === null) {
            return false;
        }

        return $entrega instanceof ExternalDeliveryOrder
            ? in_array($entrega->status, self::ESTADOS_ABIERTOS_EXTERNOS, true)
            : in_array($entrega->estado, self::ESTADOS_ABIERTOS, true);
    }

    /**
     * Se muestra si se puede escribir o si ya hubo conversación (para leerla después).
     */
    public function visible(DeliveryRoute|ExternalDeliveryOrder $entrega): bool
    {
        return $this->abierto($entrega) || $this->consulta($entrega)->exists();
    }

    /**
     * @return Collection<int, MensajeEntrega>
     */
    public function mensajes(DeliveryRoute|ExternalDeliveryOrder $entrega, int $despuesDe = 0): Collection
    {
        return $this->consulta($entrega)
            ->where('id', '>', $despuesDe)
            ->orderBy('id')
            ->limit(200)
            ->get();
    }

    public function enviar(DeliveryRoute|ExternalDeliveryOrder $entrega, ?User $autor, string $rol, string $texto): MensajeEntrega
    {
        if (! $this->abierto($entrega)) {
            throw ValidationException::withMessages(['texto' => 'Este chat ya se cerró porque la entrega terminó.']);
        }

        $mensaje = MensajeEntrega::query()->create([
            $this->columna($entrega) => $entrega->id,
            'autor_id' => $autor?->id,
            'rol' => $rol,
            'texto' => trim($texto),
        ]);

        $this->avisar($entrega, $mensaje);

        return $mensaje;
    }

    /**
     * Marca como leídos los mensajes que escribió la otra persona y quita su aviso.
     */
    public function marcarLeidos(DeliveryRoute|ExternalDeliveryOrder $entrega, ?User $lector, string $rolLector): void
    {
        $this->consulta($entrega)
            ->where('rol', '!=', $rolLector)
            ->whereNull('leido_at')
            ->update(['leido_at' => now()]);

        $lector?->unreadNotifications()
            ->where('type', MensajeEntregaNotification::class)
            ->where('data->chat', $this->clave($entrega))
            ->update(['read_at' => now()]);
    }

    /**
     * Datos listos para la vista o para responder en JSON.
     *
     * @return array<string, mixed>
     */
    public function datos(DeliveryRoute|ExternalDeliveryOrder $entrega, string $rolLector, int $despuesDe = 0): array
    {
        return [
            'abierto' => $this->abierto($entrega),
            'mensajes' => $this->mensajes($entrega, $despuesDe)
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
     * @return Builder<MensajeEntrega>
     */
    private function consulta(DeliveryRoute|ExternalDeliveryOrder $entrega): Builder
    {
        return MensajeEntrega::query()->where($this->columna($entrega), $entrega->id);
    }

    private function columna(DeliveryRoute|ExternalDeliveryOrder $entrega): string
    {
        return $entrega instanceof ExternalDeliveryOrder ? 'external_delivery_order_id' : 'delivery_route_id';
    }

    /**
     * Identifica la conversación en los avisos de la campanita.
     */
    private function clave(DeliveryRoute|ExternalDeliveryOrder $entrega): string
    {
        return ($entrega instanceof ExternalDeliveryOrder ? 'externa:' : 'ruta:').$entrega->id;
    }

    /**
     * Un solo aviso por chat hasta que la otra persona lo abra, para no llenar la campanita.
     * El cliente de una tienda online no tiene cuenta: ve los mensajes en su enlace.
     */
    private function avisar(DeliveryRoute|ExternalDeliveryOrder $entrega, MensajeEntrega $mensaje): void
    {
        [$destino, $enlace, $numero] = $this->destinoDelAviso($entrega, $mensaje->rol);

        if (! $destino || ! $enlace) {
            return;
        }

        $yaAvisado = $destino->unreadNotifications()
            ->where('type', MensajeEntregaNotification::class)
            ->where('data->chat', $this->clave($entrega))
            ->exists();

        if (! $yaAvisado) {
            $destino->notify(new MensajeEntregaNotification($mensaje, $enlace, $numero, $this->clave($entrega)));
        }
    }

    /**
     * @return array{0: ?User, 1: ?string, 2: string}
     */
    private function destinoDelAviso(DeliveryRoute|ExternalDeliveryOrder $entrega, string $rolAutor): array
    {
        if ($entrega instanceof ExternalDeliveryOrder) {
            $numero = $entrega->external_reference ?: $entrega->store_name;

            return $rolAutor === MensajeEntrega::ROL_CLIENTE
                ? [$entrega->repartidor, route('repartidor.externas.show', $entrega).'#chat', (string) $numero]
                : [null, null, (string) $numero];
        }

        $pedido = $entrega->pedido;
        $numero = (string) $pedido?->numero_pedido;

        if ($rolAutor === MensajeEntrega::ROL_REPARTIDOR) {
            $principal = $pedido?->pedidoPadre ?? $pedido;

            return [$pedido?->cliente, $principal ? route('cliente.pedidos.show', $principal).'#chat' : null, $numero];
        }

        return [$entrega->repartidor, $pedido ? route('repartidor.pedidos.show', $pedido).'#chat' : null, $numero];
    }
}
