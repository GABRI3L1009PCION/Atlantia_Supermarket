@extends('layouts.app')

@section('content')
    <section class="mx-auto w-full max-w-4xl space-y-4">
        <div>
            <h1 class="text-2xl font-black text-atlantia-ink">Pedidos de tiendas online</h1>
            <p class="mt-0.5 text-sm text-atlantia-ink/60">Envíos que piden negocios de fuera de Atlantia Store: recoges en su local y entregas a su cliente.</p>
        </div>
        @include('repartidor._pestanas-entregas')

        <div class="grid gap-3">
            @forelse ($orders as $order)
                <a href="{{ route('repartidor.externas.show', $order) }}" class="rounded-lg border border-atlantia-rose/15 bg-white p-4 shadow-sm transition hover:border-atlantia-wine">
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                @php [$estadoTexto, $estadoClase] = $order->estadoVisible(); @endphp
                                <span class="rounded px-2 py-1 text-xs font-black {{ $estadoClase }}">{{ $estadoTexto }}</span>
                                <span class="text-xs text-atlantia-ink/45">{{ $order->external_reference }}</span>
                            </div>
                            <h2 class="mt-2 text-lg font-black text-atlantia-ink">{{ $order->store_name }}</h2>
                            <p class="truncate text-sm text-atlantia-ink/60">{{ $order->pickup_address }}</p>
                            <p class="truncate text-sm text-atlantia-ink/60">{{ $order->delivery_address }}</p>
                        </div>
                        <div class="grid grid-cols-3 gap-2 text-center md:min-w-80">
                            <div class="rounded-md bg-slate-50 p-2">
                                <p class="text-xs text-atlantia-ink/50">Distancia</p>
                                <p class="font-black text-atlantia-ink">{{ number_format((float) $order->estimated_distance_km, 1) }}</p>
                            </div>
                            <div class="rounded-md bg-slate-50 p-2">
                                <p class="text-xs text-atlantia-ink/50">Cobrar</p>
                                <p class="font-black text-atlantia-ink">Q {{ number_format((float) $order->amount_to_collect, 2) }}</p>
                            </div>
                            <div class="rounded-md bg-emerald-50 p-2">
                                <p class="text-xs text-emerald-700/70">Ganas</p>
                                <p class="font-black text-emerald-700">Q {{ number_format((float) $order->courier_earning, 2) }}</p>
                            </div>
                        </div>
                    </div>
                </a>
            @empty
                <div class="rounded-lg border border-dashed border-atlantia-rose/25 bg-white p-10 text-center">
                    <p class="text-lg font-black text-atlantia-ink">Sin pedidos de tiendas online</p>
                    <p class="mt-1 text-sm text-atlantia-ink/55">Cuando aceptes un envío de una tienda online, aparecerá aquí.</p>
                </div>
            @endforelse
        </div>
    </section>
@endsection
