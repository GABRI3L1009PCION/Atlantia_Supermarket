{{-- Cambia entre los pedidos de Atlantia Store y los envíos de tiendas online. --}}
@php
    $pestanas = [
        ['texto' => 'Atlantia Store', 'ruta' => route('repartidor.pedidos.index'), 'activa' => request()->routeIs('repartidor.pedidos.*')],
        ['texto' => 'Tiendas online', 'ruta' => route('repartidor.externas.index'), 'activa' => request()->routeIs('repartidor.externas.*'), 'cuenta' => $cuentaExternas ?? null],
        ['texto' => 'Recorridos', 'ruta' => route('repartidor.rutas.index'), 'activa' => request()->routeIs('repartidor.rutas.*')],
    ];
@endphp
<nav class="flex gap-1 overflow-x-auto rounded-xl border border-atlantia-rose/15 bg-white p-1 shadow-sm" aria-label="Tipo de entregas" data-pestanas-entregas>
    @foreach ($pestanas as $pestana)
        <a href="{{ $pestana['ruta'] }}" @if ($pestana['activa']) aria-current="page" @endif class="{{ $pestana['activa'] ? 'bg-atlantia-wine text-white' : 'text-atlantia-ink/65 hover:bg-atlantia-blush' }} flex min-h-10 flex-1 items-center justify-center whitespace-nowrap rounded-lg px-2 text-[13px] font-black sm:px-3 sm:text-sm">
            {{ $pestana['texto'] }}
        </a>
    @endforeach
</nav>
