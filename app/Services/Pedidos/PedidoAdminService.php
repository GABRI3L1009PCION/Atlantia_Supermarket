<?php

namespace App\Services\Pedidos;

use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Models\DeliveryRoute;
use App\Models\Pedido;
use App\Models\PedidoEstado;
use App\Models\PedidoHistorialEstado;
use App\Models\User;
use App\Services\Geolocalizacion\DeliveryCoverageService;
use App\Services\Notificaciones\NotificadorPedidoService;
use App\Services\Repartidores\DeliveryOfferService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Servicio administrativo de pedidos.
 */
class PedidoAdminService
{
    /**
     * Crea una instancia del servicio.
     */
    public function __construct(
        private readonly EstadoPedidoService $estadoPedidoService,
        private readonly DeliveryOfferService $deliveryOfferService
    ) {}

    /**
     * Pagina pedidos globales.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        return Pedido::query()
            ->with(['cliente', 'vendor', 'items.producto', 'deliveryRoute.repartidor', 'payments'])
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $query->where(function ($builder) use ($search): void {
                    $builder->where('numero_pedido', 'like', '%'.$search.'%')
                        ->orWhere('uuid', 'like', '%'.$search.'%')
                        ->orWhereHas('cliente', function ($clienteQuery) use ($search): void {
                            $clienteQuery->where('name', 'like', '%'.$search.'%')
                                ->orWhere('email', 'like', '%'.$search.'%');
                        })
                        ->orWhereHas('vendor', function ($vendorQuery) use ($search): void {
                            $vendorQuery->where('business_name', 'like', '%'.$search.'%');
                        });
                });
            })
            ->when($filters['estado'] ?? null, fn ($query, $estado) => $query->where('estado', $estado))
            ->when($filters['metodo_pago'] ?? null, fn ($query, $metodo) => $query->where('metodo_pago', $metodo))
            ->latest()
            ->paginate(25)
            ->withQueryString();
    }

    /**
     * Metricas reales para la bandeja administrativa de pedidos.
     *
     * @return array<string, int>
     */
    public function metrics(): array
    {
        return [
            'today' => Pedido::query()->whereDate('created_at', today())->count(),
            'pending' => Pedido::query()->whereIn('estado', ['pendiente', 'confirmado', 'preparando', 'en_ruta'])->count(),
            'delivered' => Pedido::query()->where('estado', 'entregado')->count(),
            'paid' => Pedido::query()->where('estado_pago', 'pagado')->count(),
        ];
    }

    /**
     * Detalle de pedido.
     */
    public function detail(Pedido $pedido): Pedido
    {
        return $pedido->load([
            'cliente',
            'vendor',
            'direccion',
            'items.producto.imagenPrincipal',
            'payments.splits.vendor',
            'estados.usuario',
            'historialEstados.usuario',
            'deliveryRoute.repartidor',
            'dteFacturas',
        ]);
    }

    /**
     * Actualiza el flujo operativo del pedido.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Pedido $pedido, array $data, User $usuario): Pedido
    {
        return DB::transaction(function () use ($pedido, $data, $usuario): Pedido {
            $estadoAnterior = $pedido->estadoValor();
            $estadoPagoAnterior = $pedido->estadoPagoValor();
            $cambioEstado = $estadoAnterior !== $data['estado'];

            $pedido->fill([
                'estado_pago' => $data['estado_pago'],
                'notas' => $data['notas'] ?? $pedido->notas,
            ]);

            $pedido->save();

            if ($cambioEstado) {
                $pedido = $this->estadoPedidoService->registrar(
                    $pedido,
                    $data['estado'],
                    $data['notas_historial'] ?? $data['notas'] ?? 'Actualizacion administrativa.',
                    $usuario
                );

                if ($pedido->estado === EstadoPedido::ListoParaEntrega) {
                    app(NotificadorPedidoService::class)->pedidoListoParaRecoger($pedido);
                }

                if ($pedido->estado === EstadoPedido::Cancelado) {
                    app(CancelacionService::class)->alCancelarse($pedido, $usuario, 'atlantia');
                    $pedido->refresh();
                }
            } elseif (! empty($data['notas_historial'])) {
                PedidoEstado::query()->create([
                    'pedido_id' => $pedido->id,
                    'estado' => $pedido->estadoValor(),
                    'notas' => $data['notas_historial'] ?? $data['notas'] ?? 'Actualizacion administrativa.',
                    'usuario_id' => $usuario->id,
                ]);

                PedidoHistorialEstado::query()->create([
                    'pedido_id' => $pedido->id,
                    'estado_anterior' => $pedido->estadoValor(),
                    'estado_nuevo' => $pedido->estadoValor(),
                    'usuario_id' => $usuario->id,
                    'nota' => $data['notas_historial'],
                ]);
            }

            $payment = $pedido->payments()->latest()->first();

            if ($payment !== null && $estadoPagoAnterior !== $pedido->estadoPagoValor()) {
                $payment->update([
                    'estado' => match ($pedido->estado_pago) {
                        EstadoPago::Pagado => EstadoPago::Aprobado->value,
                        default => $pedido->estadoPagoValor(),
                    },
                ]);
            }

            if (array_key_exists('repartidor_id', $data)) {
                if ($data['repartidor_id'] === null && $pedido->deliveryRoute !== null) {
                    $pedido->deliveryRoute->update([
                        'estado' => 'cancelada',
                        'aceptada_at' => null,
                    ]);
                }

                if (! empty($data['repartidor_id'])) {
                    $repartidorAnterior = $pedido->deliveryRoute?->repartidor_id;
                    $routePayload = $this->deliveryRoutePayload($pedido, (int) $data['repartidor_id'], $repartidorAnterior);

                    $route = DeliveryRoute::query()->updateOrCreate(
                        ['pedido_id' => $pedido->id],
                        $routePayload
                    );

                    if ($repartidorAnterior !== (int) $data['repartidor_id']) {
                        $repartidor = User::query()->findOrFail($data['repartidor_id']);
                        $this->deliveryOfferService->createForPedido($pedido->fresh(), $repartidor, [
                            'estimated_gain' => $route->estimated_earning,
                            'ttl_seconds' => 120,
                        ]);
                    }
                }
            }

            return $this->detail($pedido->fresh());
        });
    }

    /**
     * Actualiza pedidos por lote.
     *
     * @param  array<int, string>  $uuids
     */
    public function updateBatch(array $uuids, array $data, User $usuario): int
    {
        $pedidos = Pedido::query()
            ->whereIn('uuid', $uuids)
            ->get();

        foreach ($pedidos as $pedido) {
            $this->update($pedido, $data, $usuario);
        }

        return $pedidos->count();
    }

    /**
     * Construye payload operativo para ruta interna/emprendedor.
     *
     * @return array<string, mixed>
     */
    private function deliveryRoutePayload(Pedido $pedido, int $repartidorId, ?int $repartidorAnterior): array
    {
        $pedido->loadMissing(['vendor', 'direccion']);
        $route = $pedido->deliveryRoute;
        $vendor = $pedido->vendor;
        $distance = (float) ($route?->distancia_km ?? 0);
        $earning = app(DeliveryCoverageService::class)->pagoRepartidorPara($pedido)
            ?? round(max(15, ((float) $pedido->envio) * 0.75, 12 + ($distance * 2.5)), 2);

        return [
            'uuid' => $route?->uuid ?? (string) Str::uuid(),
            'repartidor_id' => $repartidorId,
            'source_type' => $vendor === null ? 'internal' : 'entrepreneurs',
            'pickup_name' => $vendor?->business_name ?? 'Atlantia Supermarket',
            'pickup_address' => $vendor?->direccion_comercial ?? $vendor?->municipio ?? 'Centro operativo Atlantia',
            'pickup_latitude' => $vendor?->latitude,
            'pickup_longitude' => $vendor?->longitude,
            'pickup_notes' => $vendor === null ? 'Recoger en despacho interno.' : 'Recoger pedido de emprendedor.',
            'estado' => in_array($pedido->estado, [EstadoPedido::EnRuta, EstadoPedido::Entregado], true)
                ? 'iniciada'
                : 'asignada',
            'asignada_at' => $route?->asignada_at ?? now(),
            'aceptada_at' => $repartidorAnterior === $repartidorId ? $route?->aceptada_at : null,
            'estimated_earning' => (float) $route?->estimated_earning > 0 ? $route->estimated_earning : $earning,
            'cash_to_collect' => $pedido->metodoPagoValor() === 'efectivo' ? $pedido->montoACobrar() : 0,
            'tip_amount' => (float) $pedido->propina,
            'cash_to_pay_pickup' => 0,
            'change_required' => $pedido->changeRequiredAmount(),
            'payment_method' => $pedido->metodoPagoValor(),
            'proof_type' => 'photo',
        ];
    }
}
