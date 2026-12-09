@extends('layouts.app')

@section('content')
    @php
        $wallet = $summary['wallet'];
        $movements = $summary['movements'];
        $cashMovements = $summary['cash_movements'];
        $money = static fn ($value): string => 'Q ' . number_format((float) $value, 2);
        $todayOrders = (int) ($summary['today_order_count'] ?? 0);
        $weekOrders = (int) ($summary['current_week_order_count'] ?? 0);
        $bonusEarnings = (float) ($summary['bonus_earnings'] ?? 0);
        $tipEarnings = (float) ($summary['tip_earnings'] ?? 0);
        $transitBalance = (float) ($summary['transit_balance'] ?? $wallet->pending_balance);
        $bankAccount = $summary['bank_account'] ?? [];
        $withdrawals = $summary['withdrawals'] ?? collect();
        $cashSettlements = $summary['cash_settlements'] ?? collect();
        $availableToWithdraw = (float) ($summary['available_to_withdraw'] ?? $wallet->available_balance);
        $pendingWithdrawalAmount = (float) ($summary['pending_withdrawal_amount'] ?? 0);
        $movementLabel = static function (string $type): string {
            return match ($type) {
                'earning' => 'Pago por pedido',
                'tip' => 'Propina',
                'bonus' => 'Bono',
                'withdrawal' => 'Retiro',
                'cash_collected' => 'Efectivo cobrado',
                'cash_paid_pickup' => 'Pago en comercio',
                'cash_settlement' => 'Ajuste de efectivo',
                default => ucfirst(str_replace('_', ' ', $type)),
            };
        };
        $estadoTramite = static fn ($estado): string => match ((string) $estado) {
            'pending', 'requested' => 'En revisión',
            'approved' => 'Aprobado',
            'transferred', 'paid' => 'Transferido',
            'rejected' => 'Rechazado',
            'cancelled' => 'Cancelado',
            default => ucfirst(str_replace('_', ' ', (string) $estado)),
        };
        $movementDate = static function ($date): string {
            if (! $date) {
                return 'Fecha pendiente';
            }

            if ($date->isToday()) {
                return 'Hoy, ' . $date->format('g:i a') . '.';
            }

            if ($date->isYesterday()) {
                return 'Ayer, ' . $date->format('g:i a') . '.';
            }

            return $date->format('d/m/Y, g:i a') . '.';
        };
    @endphp

    <section class="mx-auto max-w-6xl space-y-4">
        <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-black text-atlantia-ink">Ganancias</h1>
                <p class="mt-0.5 text-sm text-atlantia-ink/60">Lo que has ganado, el efectivo que llevas y tus retiros.</p>
            </div>
        </header>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <div class="rounded-lg bg-atlantia-wine p-4 text-white">
                <p class="text-xs text-white/70">Disponible</p>
                <p class="mt-1 text-2xl font-black sm:text-3xl">{{ $money($wallet->available_balance) }}</p>
            </div>
            <div class="rounded-lg border border-atlantia-rose/15 bg-white p-4">
                <p class="text-xs text-atlantia-ink/55">Pendiente</p>
                <p class="mt-1 text-2xl font-black sm:text-3xl text-atlantia-ink">{{ $money($wallet->pending_balance) }}</p>
            </div>
            <div class="rounded-lg border border-atlantia-rose/15 bg-white p-4">
                <p class="text-xs text-atlantia-ink/55">Efectivo en mano</p>
                <p class="mt-1 text-2xl font-black sm:text-3xl text-atlantia-ink">{{ $money($wallet->cash_balance) }}</p>
            </div>
            <div class="rounded-lg border border-red-100 bg-red-50 p-4">
                <p class="text-xs text-red-700/70">Saldo negativo</p>
                <p class="mt-1 text-2xl font-black sm:text-3xl text-red-700">{{ $money($wallet->negative_balance) }}</p>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-2 sm:gap-3">
            <div class="rounded-lg border border-atlantia-rose/15 bg-white p-4">
                <p class="text-xs text-atlantia-ink/55">Hoy</p>
                <p class="mt-1 text-base font-black text-emerald-700 sm:text-2xl">{{ $money($summary['today_earnings']) }}</p>
                <p class="mt-1 text-xs font-bold text-atlantia-ink/50">{{ number_format($todayOrders) }} pedidos</p>
            </div>
            <div class="rounded-lg border border-atlantia-rose/15 bg-white p-4">
                <p class="text-xs text-atlantia-ink/55">Esta semana</p>
                <p class="mt-1 text-base font-black text-emerald-700 sm:text-2xl">{{ $money($summary['current_week_earnings']) }}</p>
                <p class="mt-1 text-xs font-bold text-atlantia-ink/50">{{ number_format($weekOrders) }} pedidos</p>
            </div>
            <div class="rounded-lg border border-atlantia-rose/15 bg-white p-4">
                <p class="text-xs text-atlantia-ink/55">Semana anterior</p>
                <p class="mt-1 text-base font-black text-emerald-700 sm:text-2xl">{{ $money($summary['previous_week_earnings']) }}</p>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-[1.2fr_0.8fr]">
            <article id="historial-billetera" class="rounded-lg border border-atlantia-rose/15 bg-white p-4 shadow-sm">
                <h2 class="text-lg font-black text-atlantia-ink">Historial de movimientos</h2>
                <div class="mt-3 divide-y divide-atlantia-rose/10">
                    @forelse ($movements as $movement)
                        <div class="flex items-center justify-between gap-4 py-3">
                            <div>
                                <p class="font-black text-atlantia-ink">{{ $movementLabel($movement->type) }}</p>
                                <p class="text-sm text-atlantia-ink/55">{{ $movement->description ?? 'Movimiento de billetera' }}</p>
                            </div>
                            <p class="{{ (float) $movement->amount >= 0 ? 'text-emerald-700' : 'text-red-700' }} shrink-0 font-black">
                                {{ $money($movement->amount) }}
                            </p>
                        </div>
                    @empty
                        <p class="py-8 text-center text-sm font-bold text-atlantia-ink/55">Sin movimientos registrados.</p>
                    @endforelse
                </div>
            </article>

            <article class="rounded-lg border border-atlantia-rose/15 bg-white p-4 shadow-sm">
                <h2 class="text-lg font-black text-atlantia-ink">Efectivo y recargas</h2>
                <div class="mt-3 space-y-2">
                    @forelse ($cashMovements as $movement)
                        <div class="rounded-md bg-slate-50 p-3">
                            <div class="flex items-center justify-between gap-3">
                                <p class="font-black text-atlantia-ink">{{ $movementLabel($movement->type) }}</p>
                                <p class="{{ (float) $movement->amount >= 0 ? 'text-atlantia-ink' : 'text-red-700' }} font-black">
                                    {{ $money($movement->amount) }}
                                </p>
                            </div>
                            <p class="mt-1 text-xs text-atlantia-ink/55">{{ $movement->created_at->format('d/m/Y H:i') }}</p>
                        </div>
                    @empty
                        <p class="rounded-lg border border-dashed border-atlantia-rose/25 p-6 text-center text-sm font-bold text-atlantia-ink/55">Sin movimientos de efectivo.</p>
                    @endforelse
                </div>
                <div class="mt-4 rounded-lg bg-atlantia-blush/60 p-3">
                    <p class="text-sm font-black text-atlantia-ink">Cuenta bancaria</p>
                    <p class="mt-1 text-sm text-atlantia-ink/60">{{ ($bankAccount['verified_at'] ?? null) ? 'Cuenta validada para retiros.' : 'Pendiente de validacion por finanzas.' }}</p>
                </div>
            </article>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <article class="rounded-lg border border-atlantia-rose/15 bg-white p-4 shadow-sm">
                <h2 class="text-lg font-black text-atlantia-ink">Cuenta bancaria</h2>
                <p class="mt-1 text-sm text-atlantia-ink/60">Disponible para retirar: {{ $money($availableToWithdraw) }}. Pendiente: {{ $money($pendingWithdrawalAmount) }}.</p>
                <form method="POST" action="{{ route('repartidor.ganancias.bank-account.update') }}" class="mt-4 grid gap-3">
                    @csrf
                    @method('PATCH')
                    <div class="grid gap-3 md:grid-cols-2">
                        <input name="bank_name" value="{{ old('bank_name', $bankAccount['bank_name'] ?? '') }}" placeholder="Banco" class="rounded-lg border border-atlantia-rose/20 px-3 py-2 text-sm">
                        <select name="bank_account_type" class="rounded-lg border border-atlantia-rose/20 px-3 py-2 text-sm">
                            @foreach (['monetaria' => 'Monetaria', 'ahorro' => 'Ahorro'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('bank_account_type', $bankAccount['bank_account_type'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid gap-3 md:grid-cols-2">
                        <input name="bank_account_number" placeholder="Numero de cuenta" class="rounded-lg border border-atlantia-rose/20 px-3 py-2 text-sm">
                        <input name="bank_account_holder" value="{{ old('bank_account_holder', $bankAccount['bank_account_holder'] ?? '') }}" placeholder="Titular de la cuenta" class="rounded-lg border border-atlantia-rose/20 px-3 py-2 text-sm">
                    </div>
                    <input type="hidden" name="payout_method" value="transfer">
                    <div class="rounded-lg bg-slate-50 px-3 py-2 text-sm font-bold text-atlantia-ink/70">
                        {{ ($bankAccount['verified_at'] ?? null) ? 'Cuenta verificada' : 'Pendiente de verificacion' }}
                        @if (! empty($bankAccount['bank_account_number_last4']))
                            · Terminacion {{ $bankAccount['bank_account_number_last4'] }}
                        @endif
                    </div>
                    <button class="rounded-lg border border-atlantia-wine px-4 py-2 text-sm font-black text-atlantia-wine">Guardar cuenta</button>
                </form>
            </article>

            <article class="rounded-lg border border-atlantia-rose/15 bg-white p-4 shadow-sm">
                <h2 class="text-lg font-black text-atlantia-ink">Retiros y liquidaciones</h2>
                <form method="POST" action="{{ route('repartidor.ganancias.withdrawals.store') }}" class="mt-4 grid gap-3">
                    @csrf
                    <div class="grid gap-3 md:grid-cols-[1fr_1.6fr_auto]">
                        <input type="number" name="amount" min="0.01" step="0.01" placeholder="Monto de retiro" class="rounded-lg border border-atlantia-rose/20 px-3 py-2 text-sm">
                        <input name="notes" placeholder="Notas para finanzas" class="rounded-lg border border-atlantia-rose/20 px-3 py-2 text-sm">
                        <button class="rounded-lg bg-atlantia-wine px-4 py-2 text-sm font-black text-white">Solicitar retiro</button>
                    </div>
                </form>
                <form method="POST" action="{{ route('repartidor.ganancias.cash-settlements.store') }}" class="mt-4 grid gap-3">
                    @csrf
                    <div class="grid gap-3 md:grid-cols-[1fr_1.6fr_auto]">
                        <input type="number" name="reported_amount" min="0.01" step="0.01" placeholder="Monto a liquidar" class="rounded-lg border border-atlantia-rose/20 px-3 py-2 text-sm">
                        <input name="notes" placeholder="Referencia o comentario" class="rounded-lg border border-atlantia-rose/20 px-3 py-2 text-sm">
                        <button class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-black text-white">Liquidar efectivo</button>
                    </div>
                </form>
                <div class="mt-4 grid gap-3 md:grid-cols-2">
                    <div class="rounded-lg bg-slate-50 p-3">
                        <p class="text-sm font-black text-atlantia-ink">Retiros recientes</p>
                        <div class="mt-2 space-y-2 text-sm">
                            @forelse ($withdrawals as $withdrawal)
                                <div class="flex items-center justify-between gap-2">
                                    <span>{{ $money($withdrawal->requested_amount) }}</span>
                                    <span class="font-black text-atlantia-ink/60">{{ $estadoTramite($withdrawal->status) }}</span>
                                </div>
                            @empty
                                <p class="text-atlantia-ink/55">Sin retiros.</p>
                            @endforelse
                        </div>
                    </div>
                    <div class="rounded-lg bg-slate-50 p-3">
                        <p class="text-sm font-black text-atlantia-ink">Liquidaciones recientes</p>
                        <div class="mt-2 space-y-2 text-sm">
                            @forelse ($cashSettlements as $settlement)
                                <div class="flex items-center justify-between gap-2">
                                    <span>{{ $money($settlement->reported_amount) }}</span>
                                    <span class="font-black text-atlantia-ink/60">{{ $estadoTramite($settlement->status) }}</span>
                                </div>
                            @empty
                                <p class="text-atlantia-ink/55">Sin liquidaciones.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </article>
        </div>
    </section>
@endsection
