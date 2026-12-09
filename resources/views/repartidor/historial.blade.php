@extends('layouts.app')

@section('content')
    @php
        $money = static fn ($value): string => 'Q ' . number_format((float) $value, 2);
        $deliveryDate = static function ($date): string {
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
                <h1 class="text-2xl font-black text-atlantia-ink">Historial de entregas</h1>
                <p class="mt-0.5 text-sm text-atlantia-ink/60">Todas las entregas que has hecho.</p>
            </div>
        </header>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <div class="rounded-lg border border-atlantia-rose/15 bg-white p-4">
                <p class="text-xs text-atlantia-ink/55">Completados</p>
                <p class="mt-1 text-2xl font-black text-atlantia-ink">{{ number_format($completedCount) }}</p>
            </div>
            <div class="rounded-lg border border-atlantia-rose/15 bg-white p-4">
                <p class="text-xs text-atlantia-ink/55">Cancelados</p>
                <p class="mt-1 text-2xl font-black text-atlantia-ink">{{ number_format($cancelledCount) }}</p>
            </div>
            <div class="rounded-lg border border-atlantia-rose/15 bg-white p-4">
                <p class="text-xs text-atlantia-ink/55">Kilómetros</p>
                <p class="mt-1 text-2xl font-black text-atlantia-ink">{{ number_format((float) $kmTotal, 1) }}</p>
            </div>
            <div class="rounded-lg border border-atlantia-rose/15 bg-white p-4">
                <p class="text-xs text-atlantia-ink/55">Calificación</p>
                <p class="mt-1 text-2xl font-black text-atlantia-ink">{{ number_format((float) $profile->rating, 1) }}</p>
            </div>
        </div>

        <article class="rounded-lg border border-atlantia-rose/15 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-black text-atlantia-ink">Pedidos de Atlantia Store</h2>
            <div class="mt-3 divide-y divide-atlantia-rose/10">
                @forelse ($routes as $route)
                    <a href="{{ $route->pedido ? route('repartidor.pedidos.show', $route->pedido) : '#' }}" class="flex items-center justify-between gap-4 py-3">
                        <div class="min-w-0">
                            <p class="truncate font-black text-atlantia-ink">{{ $route->pedido?->numero_pedido ?? 'Ruta' }}</p>
                            <p class="truncate text-sm text-atlantia-ink/55">{{ $route->pedido?->cliente?->name ?? 'Cliente' }} - {{ $route->pedido?->direccion?->municipio ?? 'Zona' }}</p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="font-black text-atlantia-wine">{{ ['completada' => 'Entregado', 'cancelada' => 'Cancelado', 'iniciada' => 'En camino', 'asignada' => 'Asignado', 'pendiente' => 'Pendiente', 'pausada' => 'En pausa'][$route->estado] ?? ucfirst((string) $route->estado) }}</p>
                            <p class="text-xs text-atlantia-ink/45">{{ number_format((float) $route->distancia_km, 1) }} km</p>
                        </div>
                    </a>
                @empty
                    <p class="py-8 text-center text-sm font-bold text-atlantia-ink/55">Sin historial interno.</p>
                @endforelse
            </div>
            <div class="mt-3">{{ $routes->links() }}</div>
        </article>

        <article class="rounded-lg border border-atlantia-rose/15 bg-white p-4 shadow-sm">
            <h2 class="text-lg font-black text-atlantia-ink">Pedidos de tiendas online</h2>
            <div class="mt-3 grid gap-2 md:grid-cols-2">
                @forelse ($externalOrders as $order)
                    <a href="{{ route('repartidor.externas.show', $order) }}" class="rounded-lg border border-atlantia-rose/15 p-3 hover:border-atlantia-wine">
                        <div class="flex items-center justify-between gap-4">
                            <div class="min-w-0">
                                <p class="truncate font-black text-atlantia-ink">{{ $order->store_name }}</p>
                                <p class="truncate text-sm text-atlantia-ink/55">{{ $order->customer_name }}</p>
                            </div>
                            @php [$estadoTexto, $estadoClase] = $order->estadoVisible(); @endphp
                            <span class="shrink-0 rounded-md px-3 py-1 text-xs font-black {{ $estadoClase }}">{{ $estadoTexto }}</span>
                        </div>
                    </a>
                @empty
                    <p class="rounded-lg border border-dashed border-atlantia-rose/25 p-6 text-center text-sm font-bold text-atlantia-ink/55">Sin entregas externas.</p>
                @endforelse
            </div>
        </article>
    </section>
@endsection
