<?php

namespace App\Services\Repartidores;

use App\Models\CourierWallet;
use App\Models\CourierWalletMovement;
use App\Models\DeliveryRoute;
use App\Models\ExternalDeliveryOrder;
use App\Models\Pedido;
use App\Models\User;
use App\Services\Geolocalizacion\DeliveryCoverageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gestiona saldos, ganancias, efectivo y movimientos del repartidor.
 */
class CourierWalletService
{
    /**
     * Devuelve o crea billetera del repartidor.
     */
    public function ensure(User $user): CourierWallet
    {
        return CourierWallet::query()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'available_balance' => 0,
                'pending_balance' => 0,
                'cash_balance' => 0,
                'negative_balance' => 0,
            ]
        );
    }

    /**
     * Resumen financiero para panel.
     *
     * @return array<string, mixed>
     */
    public function summary(User $user): array
    {
        $wallet = $this->ensure($user);
        $weekStart = now()->startOfWeek();
        $previousWeekStart = now()->subWeek()->startOfWeek();
        $previousWeekEnd = now()->subWeek()->endOfWeek();

        $earningsQuery = CourierWalletMovement::query()
            ->where('user_id', $user->id)
            ->whereIn('type', ['earning', 'tip', 'bonus'])
            ->where('status', 'available');
        $orderEarningsQuery = CourierWalletMovement::query()
            ->where('user_id', $user->id)
            ->where('type', 'earning')
            ->where('status', 'available');
        $pendingEarningsQuery = CourierWalletMovement::query()
            ->where('user_id', $user->id)
            ->whereIn('type', ['earning', 'tip', 'bonus'])
            ->where('status', 'pending');

        return [
            'wallet' => $wallet,
            'today_earnings' => (clone $earningsQuery)->whereDate('created_at', today())->sum('amount'),
            'today_order_count' => (clone $orderEarningsQuery)->whereDate('created_at', today())->count(),
            'current_week_earnings' => (clone $earningsQuery)->where('created_at', '>=', $weekStart)->sum('amount'),
            'current_week_order_count' => (clone $orderEarningsQuery)->where('created_at', '>=', $weekStart)->count(),
            'bonus_earnings' => (clone $earningsQuery)->where('type', 'bonus')->where('created_at', '>=', $weekStart)->sum('amount'),
            'tip_earnings' => (clone $earningsQuery)->where('type', 'tip')->where('created_at', '>=', $weekStart)->sum('amount'),
            'transit_balance' => max((float) $wallet->pending_balance, (float) (clone $pendingEarningsQuery)->sum('amount')),
            'previous_week_earnings' => (clone $earningsQuery)
                ->whereBetween('created_at', [$previousWeekStart, $previousWeekEnd])
                ->sum('amount'),
            'current_month_earnings' => (clone $earningsQuery)->where('created_at', '>=', now()->startOfMonth())->sum('amount'),
            'daily_earnings' => $this->earningsSeries($earningsQuery, 7, 'day'),
            'weekly_earnings' => $this->earningsSeries($earningsQuery, 4, 'week'),
            'movements' => CourierWalletMovement::query()
                ->where('user_id', $user->id)
                ->latest()
                ->limit(15)
                ->get(),
            'cash_movements' => CourierWalletMovement::query()
                ->where('user_id', $user->id)
                ->whereIn('type', ['cash_collected', 'cash_paid_pickup', 'cash_settlement'])
                ->latest()
                ->limit(8)
                ->get(),
        ];
    }

    /**
     * Totales de ganancias por dia o semana, del periodo mas antiguo al actual.
     *
     * @param  Builder<CourierWalletMovement>  $earningsQuery
     * @return array<int, array{start: string, total: float}>
     */
    private function earningsSeries($earningsQuery, int $periods, string $unit): array
    {
        $start = $unit === 'week'
            ? now()->startOfWeek()->subWeeks($periods - 1)
            : today()->subDays($periods - 1);

        $movements = (clone $earningsQuery)
            ->where('created_at', '>=', $start)
            ->get(['amount', 'created_at']);

        return collect(range(0, $periods - 1))
            ->map(function (int $offset) use ($start, $unit, $movements): array {
                $from = $unit === 'week' ? $start->copy()->addWeeks($offset) : $start->copy()->addDays($offset);
                $to = $unit === 'week' ? $from->copy()->endOfWeek() : $from->copy()->endOfDay();

                return [
                    'start' => $from->toDateString(),
                    'total' => round((float) $movements
                        ->filter(fn (CourierWalletMovement $movement): bool => $movement->created_at->between($from, $to))
                        ->sum('amount'), 2),
                ];
            })
            ->all();
    }

    /**
     * Registra ganancias de una ruta interna entregada de forma idempotente.
     */
    public function recordInternalDelivery(User $user, Pedido $pedido, DeliveryRoute $route): void
    {
        DB::transaction(function () use ($user, $pedido, $route): void {
            $earning = (float) $route->estimated_earning > 0 ? (float) $route->estimated_earning : $this->defaultInternalEarning($pedido, $route);
            $tip = (float) $route->tip_amount;
            $bonus = (float) $route->bonus_amount;
            $cashCollected = (float) $route->cash_to_collect;
            $cashPaidPickup = (float) $route->cash_to_pay_pickup;

            $this->recordMovementOnce($user, [
                'pedido_id' => $pedido->id,
                'delivery_route_id' => $route->id,
                'type' => 'earning',
                'amount' => $earning,
                'description' => 'Ganancia por entrega interna '.$pedido->numero_pedido,
            ]);

            if ($tip > 0) {
                $this->recordMovementOnce($user, [
                    'pedido_id' => $pedido->id,
                    'delivery_route_id' => $route->id,
                    'type' => 'tip',
                    'amount' => $tip,
                    'description' => 'Propina de '.$pedido->numero_pedido,
                ]);
            }

            if ($bonus > 0) {
                $this->recordMovementOnce($user, [
                    'pedido_id' => $pedido->id,
                    'delivery_route_id' => $route->id,
                    'type' => 'bonus',
                    'amount' => $bonus,
                    'description' => 'Bono de entrega '.$pedido->numero_pedido,
                ]);
            }

            if ($cashCollected > 0) {
                $this->recordMovementOnce($user, [
                    'pedido_id' => $pedido->id,
                    'delivery_route_id' => $route->id,
                    'type' => 'cash_collected',
                    'amount' => $cashCollected,
                    'description' => 'Efectivo cobrado al cliente',
                ]);
            }

            if ($cashPaidPickup > 0) {
                $this->recordMovementOnce($user, [
                    'pedido_id' => $pedido->id,
                    'delivery_route_id' => $route->id,
                    'type' => 'cash_paid_pickup',
                    'amount' => -1 * $cashPaidPickup,
                    'description' => 'Efectivo pagado en comercio',
                ]);
            }

            $this->syncWalletBalances($user);
        });
    }

    /**
     * Registra ganancias de una solicitud externa entregada de forma idempotente.
     */
    public function recordExternalDelivery(User $user, ExternalDeliveryOrder $order): void
    {
        DB::transaction(function () use ($user, $order): void {
            $this->recordMovementOnce($user, [
                'type' => 'earning',
                'amount' => (float) $order->courier_earning,
                'description' => 'Ganancia por entrega externa '.$order->external_reference,
                'metadata' => ['external_delivery_order_id' => $order->id],
            ]);

            if ((float) $order->tip_amount > 0) {
                $this->recordMovementOnce($user, [
                    'type' => 'tip',
                    'amount' => (float) $order->tip_amount,
                    'description' => 'Propina de entrega externa',
                    'metadata' => ['external_delivery_order_id' => $order->id],
                ]);
            }

            if ((float) $order->amount_to_collect > 0) {
                $this->recordMovementOnce($user, [
                    'type' => 'cash_collected',
                    'amount' => (float) $order->amount_to_collect,
                    'description' => 'Efectivo cobrado en entrega externa',
                    'metadata' => ['external_delivery_order_id' => $order->id],
                ]);
            }

            if ((float) $order->amount_to_pay_store > 0) {
                $this->recordMovementOnce($user, [
                    'type' => 'cash_paid_pickup',
                    'amount' => -1 * (float) $order->amount_to_pay_store,
                    'description' => 'Efectivo pagado en tienda externa',
                    'metadata' => ['external_delivery_order_id' => $order->id],
                ]);
            }

            $this->syncWalletBalances($user);
        });
    }

    /**
     * Registra un movimiento manual.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordMovement(User $user, array $data): CourierWalletMovement
    {
        $movement = CourierWalletMovement::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'pedido_id' => $data['pedido_id'] ?? null,
            'delivery_route_id' => $data['delivery_route_id'] ?? null,
            'type' => $data['type'],
            'amount' => $data['amount'],
            'status' => $data['status'] ?? 'available',
            'description' => $data['description'] ?? null,
            'metadata' => $data['metadata'] ?? null,
        ]);

        $this->syncWalletBalances($user);

        return $movement;
    }

    /**
     * Recalcula saldos manualmente desde servicios externos.
     */
    public function refresh(User $user): CourierWallet
    {
        return $this->syncWalletBalances($user);
    }

    /**
     * Registra un movimiento si no existe para el mismo origen/tipo.
     *
     * @param  array<string, mixed>  $data
     */
    private function recordMovementOnce(User $user, array $data): ?CourierWalletMovement
    {
        $query = CourierWalletMovement::query()
            ->where('user_id', $user->id)
            ->where('type', $data['type']);

        if (($data['pedido_id'] ?? null) !== null) {
            $query->where('pedido_id', $data['pedido_id']);
        }

        if (($data['delivery_route_id'] ?? null) !== null) {
            $query->where('delivery_route_id', $data['delivery_route_id']);
        }

        if (($data['metadata']['external_delivery_order_id'] ?? null) !== null) {
            $query->where('metadata->external_delivery_order_id', $data['metadata']['external_delivery_order_id']);
        }

        if ($query->exists()) {
            return null;
        }

        return $this->recordMovement($user, $data);
    }

    /**
     * Recalcula saldos desde movimientos disponibles.
     */
    private function syncWalletBalances(User $user): CourierWallet
    {
        $wallet = $this->ensure($user);
        $available = (float) CourierWalletMovement::query()
            ->where('user_id', $user->id)
            ->whereIn('type', ['earning', 'tip', 'bonus', 'adjustment', 'topup', 'withdrawal'])
            ->where('status', 'available')
            ->sum('amount');
        $pending = (float) CourierWalletMovement::query()
            ->where('user_id', $user->id)
            ->whereIn('type', ['earning', 'tip', 'bonus'])
            ->where('status', 'pending')
            ->sum('amount');
        $cash = (float) CourierWalletMovement::query()
            ->where('user_id', $user->id)
            ->whereIn('type', ['cash_collected', 'cash_paid_pickup', 'cash_settlement'])
            ->where('status', 'available')
            ->sum('amount');

        $wallet->update([
            'available_balance' => $available,
            'pending_balance' => $pending,
            'cash_balance' => $cash,
            'negative_balance' => abs(min(0, $cash)),
        ]);

        return $wallet->refresh();
    }

    /**
     * Calcula ganancia base de un pedido interno.
     */
    private function defaultInternalEarning(Pedido $pedido, DeliveryRoute $route): float
    {
        $pagoZona = app(DeliveryCoverageService::class)->pagoRepartidorPara($pedido);

        if ($pagoZona !== null) {
            return $pagoZona;
        }

        $distanceBonus = ((float) $route->distancia_km) * 2.5;
        $deliveryFeeShare = ((float) $pedido->envio) * 0.75;

        return round(max(15, $deliveryFeeShare, 12 + $distanceBonus), 2);
    }
}
