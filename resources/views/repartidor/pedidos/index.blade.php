@extends('layouts.app')

@section('content')
    <section class="mx-auto w-full max-w-4xl space-y-4">
        <div>
            <h1 class="text-2xl font-black text-atlantia-ink">Mis entregas</h1>
            <p class="mt-0.5 text-sm text-atlantia-ink/60">Pedidos de las tiendas de Atlantia Store que te asignaron.</p>
        </div>
        @include('repartidor._pestanas-entregas')

        <div>
                @forelse ($pedidos as $pedido)
                    @php
                        $estado = $pedido->estadoValor();
                        $estadoLabel = match ($estado) {
                            'confirmado'       => ['label' => 'Confirmado',   'class' => 'bg-sky-50 text-sky-700'],
                            'preparando'       => ['label' => 'Preparando',   'class' => 'bg-amber-50 text-amber-700'],
                            'en_ruta'          => ['label' => 'En ruta',      'class' => 'bg-atlantia-wine text-white'],
                            'entregado'        => ['label' => 'Entregado',    'class' => 'bg-emerald-50 text-emerald-700'],
                            'cancelado'        => ['label' => 'Cancelado',    'class' => 'bg-red-50 text-red-700'],
                            default            => ['label' => ucfirst(str_replace('_', ' ', $estado)), 'class' => 'bg-slate-100 text-slate-600'],
                        };
                        $direccion = $pedido->direccion;
                        $ruta      = $pedido->deliveryRoute;
                    @endphp

                    <a
                        href="{{ route('repartidor.pedidos.show', $pedido->uuid) }}"
                        class="mb-3 flex items-center justify-between gap-4 rounded-xl border border-atlantia-rose/20 bg-white p-4 shadow-sm transition hover:border-atlantia-wine hover:shadow-md"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <span class="rounded px-2 py-0.5 text-[11px] font-black {{ $estadoLabel['class'] }}">
                                    {{ $estadoLabel['label'] }}
                                </span>
                                <span class="text-xs text-atlantia-ink/50">{{ $pedido->numero_pedido }}</span>
                            </div>
                            <p class="mt-2 font-black text-atlantia-ink">
                                {{ $direccion?->nombre_contacto ?: $pedido->cliente?->name }}
                            </p>
                            <p class="mt-0.5 truncate text-sm text-atlantia-ink/60">
                                {{ $direccion?->direccion_linea_1 }}
                                @if ($direccion?->municipio)
                                    · {{ $direccion->municipio }}
                                @endif
                            </p>
                            @if ($ruta)
                                <p class="mt-1 text-xs text-atlantia-ink/45">
                                    {{ number_format((float) $ruta->distancia_km, 1) }} km
                                    · {{ $ruta->tiempo_estimado_min ?? '—' }} min est.
                                    @if ($ruta->asignada_at)
                                        · Asignado {{ $ruta->asignada_at->diffForHumans() }}
                                    @endif
                                </p>
                            @endif
                        </div>
                        <div class="flex-shrink-0 text-right">
                            <p class="text-lg font-black text-atlantia-wine">Q {{ number_format((float) $pedido->total, 2) }}</p>
                            <p class="mt-1 rounded bg-atlantia-blush px-2 py-1 text-[10px] font-black uppercase text-atlantia-ink/60">
                                {{ ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'pos' => 'POS'][$pedido->metodoPagoValor()] ?? ucfirst($pedido->metodoPagoValor()) }}
                            </p>
                        </div>
                    </a>
                @empty
                    <div class="rounded-xl border border-dashed border-atlantia-rose/30 p-10 text-center">
                        <p class="text-lg font-black text-atlantia-ink">Sin pedidos asignados</p>
                        <p class="mt-2 text-sm text-atlantia-ink/55">
                            Cuando aceptes un pedido o te asignen una entrega, aparecerá aquí.
                        </p>
                    </div>
                @endforelse
            </div>

    </section>
@endsection
