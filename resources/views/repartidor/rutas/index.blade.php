@extends('layouts.app')

@section('content')
    <section class="mx-auto w-full max-w-full pb-24 sm:max-w-lg md:max-w-2xl xl:max-w-4xl">
        <div class="overflow-hidden rounded-none bg-[#fbf7f7] shadow-sm sm:rounded-2xl sm:border sm:border-atlantia-rose/20">
            <header class="bg-atlantia-wine px-4 pb-5 pt-5 text-white sm:px-6 md:px-8">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="text-xs font-black uppercase tracking-[0.18em] text-white/70">Mis rutas</p>
                        <h1 class="text-lg font-black leading-tight">Recorridos asignados</h1>
                    </div>
                    <a href="{{ route('repartidor.dashboard') }}" class="rounded-full border border-white/25 bg-white/10 px-4 py-2 text-xs font-black">Dashboard</a>
                </div>
            </header>

            <div class="px-4 py-5 sm:px-6 md:px-8">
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
                    <p class="rounded-xl border border-dashed border-atlantia-rose/25 bg-white p-8 text-center text-sm font-bold text-atlantia-ink/55">Todavia no tienes rutas asignadas.</p>
                @endforelse

                <div class="mt-4">{{ $rutas->links() }}</div>
            </div>
        </div>
    </section>
@endsection
