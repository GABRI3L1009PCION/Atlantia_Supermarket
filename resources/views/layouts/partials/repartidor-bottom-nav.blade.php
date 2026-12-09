{{-- Menú inferior del repartidor en el celular: el mismo en todas sus pantallas. --}}
@php
    $opcionesReparto = [
        ['texto' => 'Inicio', 'ruta' => route('repartidor.dashboard'), 'activo' => request()->routeIs('repartidor.dashboard'),
            'icono' => '<path d="M4 10.5 12 4l8 6.5V20a1 1 0 0 1-1 1h-5v-6h-4v6H5a1 1 0 0 1-1-1v-9.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>'],
        ['texto' => 'Entregas', 'ruta' => route('repartidor.pedidos.index'), 'activo' => request()->routeIs('repartidor.pedidos.*', 'repartidor.externas.*', 'repartidor.rutas.*'),
            'icono' => '<path d="M7 4h10v3h2v13H5V7h2V4Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M9 11h6M9 15h6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>'],
        ['texto' => 'Ganancias', 'ruta' => route('repartidor.ganancias.index'), 'activo' => request()->routeIs('repartidor.ganancias.*'),
            'icono' => '<path d="M4 7.5h15a1 1 0 0 1 1 1v10a1.5 1.5 0 0 1-1.5 1.5H5.5A1.5 1.5 0 0 1 4 18.5v-11Z" stroke="currentColor" stroke-width="1.8"/><path d="M16 13h4v4h-4a2 2 0 0 1 0-4Z" stroke="currentColor" stroke-width="1.8"/>'],
        ['texto' => 'Soporte', 'ruta' => route('repartidor.soporte.index'), 'activo' => request()->routeIs('repartidor.soporte.*'),
            'icono' => '<path d="M5 5h14v10H8l-3 3V5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M9 10h6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>'],
        ['texto' => 'Perfil', 'ruta' => route('repartidor.perfil.edit'), 'activo' => request()->routeIs('repartidor.perfil.*', 'repartidor.historial.*'),
            'icono' => '<path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM4 21a8 8 0 0 1 16 0" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>'],
    ];
@endphp

<nav class="fixed inset-x-0 bottom-0 z-50 border-t border-atlantia-rose/15 bg-white pb-[env(safe-area-inset-bottom)] shadow-[0_-8px_24px_rgba(42,16,24,0.08)] xl:hidden" aria-label="Menú del repartidor" data-menu-repartidor>
    <div class="mx-auto grid max-w-lg grid-cols-5">
        @foreach ($opcionesReparto as $opcion)
            <a href="{{ $opcion['ruta'] }}" @if ($opcion['activo']) aria-current="page" @endif class="{{ $opcion['activo'] ? 'text-atlantia-wine' : 'text-atlantia-ink/50' }} flex min-w-0 flex-col items-center gap-1 px-1 py-2.5 text-[11px] font-black">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="{{ $opcion['activo'] ? 'rgba(139,8,50,.12)' : 'none' }}" aria-hidden="true">{!! $opcion['icono'] !!}</svg>
                <span>{{ $opcion['texto'] }}</span>
            </a>
        @endforeach
    </div>
</nav>
