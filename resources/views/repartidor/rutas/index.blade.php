@extends('layouts.app')

@section('content')
    <section class="mx-auto w-full max-w-4xl space-y-4">
        <div>
            <h1 class="text-2xl font-black text-atlantia-ink">Recorridos</h1>
            <p class="mt-0.5 text-sm text-atlantia-ink/60">Tus recorridos asignados, con distancia y tiempo estimado.</p>
        </div>
        @include('repartidor._pestanas-entregas')

        <div>
                @forelse ($rutas as $ruta)
                    @php
                        $estadoRuta = match ($ruta->estado) {
                            'asignada' => ['label' => 'Asignada', 'class' => 'bg-sky-50 text-sky-700'],
                            'iniciada' => ['label' => 'En curso', 'class' => 'bg-atlantia-wine text-white'],
                            'completada' => ['label' => 'Completada', 'class' => 'bg-emerald-50 text-emerald-700'],
                            'cancelada' => ['label' => 'Cancelada', 'class' => 'bg-red-50 text-red-700'],
                            default => ['label' => ucfirst(str_replace('_', ' ', (string) $ruta->estado)), 'class' => 'bg-slate-100 text-slate-600'],
                        };
                        $destino = $ruta->pedido?->direccion;
                    @endphp

                    <a href="{{ route('repartidor.rutas.show', $ruta) }}" class="mb-3 block rounded-xl border border-atlantia-rose/20 bg-white p-4 shadow-sm transition hover:border-atlantia-wine hover:shadow-md">
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-2">
                                <span class="rounded px-2 py-0.5 text-[11px] font-black {{ $estadoRuta['class'] }}">{{ $estadoRuta['label'] }}</span>
                                <span class="text-xs text-atlantia-ink/50">{{ $ruta->pedido?->numero_pedido ?? 'Ruta #'.$ruta->id }}</span>
                            </div>
                            <span class="text-xs font-bold text-atlantia-ink/50">{{ ($ruta->asignada_at ?? $ruta->created_at)?->format('d/m/Y H:i') }}</span>
                        </div>
                        <div class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                            <p class="min-w-0"><span class="block text-[11px] font-black uppercase text-atlantia-ink/45">Recoger en</span><span class="block truncate font-bold text-atlantia-ink">{{ $ruta->pickup_name ?? 'Comercio' }}</span></p>
                            <p class="min-w-0"><span class="block text-[11px] font-black uppercase text-atlantia-ink/45">Entregar en</span><span class="block truncate font-bold text-atlantia-ink">{{ collect([$destino?->direccion_linea_1, $destino?->municipio])->filter()->join(', ') ?: 'Sin direccion' }}</span></p>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-4 text-xs font-bold text-atlantia-ink/60">
                            <span>{{ number_format((float) $ruta->distancia_km, 1) }} km</span>
                            <span>{{ (int) ($ruta->tiempo_real_min ?? $ruta->tiempo_estimado_min) }} min</span>
                            <span>Ganancia Q {{ number_format((float) $ruta->estimated_earning + (float) $ruta->tip_amount + (float) $ruta->bonus_amount, 2) }}</span>
                        </div>
                    </a>
                @empty
                    <p class="rounded-xl border border-dashed border-atlantia-rose/25 bg-white p-8 text-center text-sm font-bold text-atlantia-ink/55">Todavía no tienes recorridos asignados.</p>
                @endforelse

                <div class="mt-4">{{ $rutas->links() }}</div>
            </div>
    </section>
@endsection
