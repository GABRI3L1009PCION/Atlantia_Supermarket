@extends('layouts.app')

@section('content')
    @php
        $user = auth()->user();
        $overview = $metrics['overview'];
        $profile = $metrics['profile'];
        $wallet = $metrics['wallet']['wallet'];
        $offers = $metrics['offers'];
        $rutaActual = $metrics['ruta_actual'];
        $pedidoActual = $rutaActual?->pedido;
        $externalActive = $metrics['external_active'];
        $statusLabels = [
            'offline' => 'Desconectado',
            'available' => 'Conectado',
            'busy' => 'Con una entrega',
            'paused' => 'En pausa',
            'emergency' => 'Emergencia',
        ];
        $scopeLabels = [
            'both' => 'Todos los pedidos',
            'entrepreneurs' => 'Solo pedidos de las tiendas de Atlantia Store',
            'external' => 'Solo envíos de tiendas online',
            'internal' => 'Solo pedidos internos de Atlantia',
        ];
        $entregasHoy = (int) ($overview['entregas_hoy'] ?? 0) + (int) ($overview['externas_hoy'] ?? 0);
        $firstName = \Illuminate\Support\Str::of((string) $user->name)->trim()->explode(' ')->first() ?: 'Repartidor';
        $foto = $profile->photoUrl();
        $isOnline = $profile->availability_status === 'available';
        $dotClass = match ($profile->availability_status) {
            'available' => 'bg-emerald-500',
            'busy' => 'bg-amber-500',
            'emergency' => 'bg-red-600',
            default => 'bg-slate-300',
        };
        $money = static fn ($value): string => 'Q '.number_format((float) $value, 2);
        $paymentLabel = static fn (?string $metodo): string => match (strtolower((string) $metodo)) {
            'cash', 'efectivo' => 'Efectivo',
            'card', 'tarjeta' => 'Tarjeta',
            'transfer', 'transferencia' => 'Transferencia',
            default => 'Pagado en línea',
        };
        $incomingOffer = $offers->first();
    @endphp

    <section class="mx-auto max-w-5xl space-y-4">
        {{-- Saludo y estado --}}
        <article class="rounded-2xl border border-atlantia-rose/15 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex min-w-0 items-center gap-3">
                    @if ($foto)
                        <img src="{{ $foto }}" alt="" class="h-14 w-14 shrink-0 rounded-full object-cover ring-2 ring-atlantia-blush">
                    @else
                        <span class="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-atlantia-wine text-lg font-black text-white">{{ \App\Support\MenuCuenta::iniciales($user->name) }}</span>
                    @endif
                    <div class="min-w-0">
                        <h1 class="truncate text-xl font-black text-atlantia-ink">Hola, {{ $firstName }}</h1>
                        <p class="mt-0.5 flex items-center gap-2 text-sm font-bold text-atlantia-ink/65">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $dotClass }}"></span>
                            {{ $statusLabels[$profile->availability_status] ?? 'Desconectado' }}
                            @if ($profile->vehicle_type)
                                <span class="text-atlantia-ink/35">·</span> {{ $profile->vehicle_type }}
                            @endif
                        </p>
                    </div>
                </div>

                @if (in_array($profile->availability_status, ['offline', 'available', 'paused'], true))
                    <form method="POST" action="{{ route('repartidor.estado.disponibilidad') }}" class="w-full sm:w-auto">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="availability_status" value="{{ $isOnline ? 'offline' : 'available' }}">
                        <input type="hidden" name="service_scope" value="{{ $profile->service_scope }}">
                        <input type="hidden" name="vehicle_type" value="{{ $profile->vehicle_type }}">
                        <button type="submit" class="{{ $isOnline ? 'border border-atlantia-rose/30 bg-white text-atlantia-wine' : 'bg-atlantia-wine text-white' }} min-h-12 w-full rounded-xl px-6 text-sm font-black shadow-sm transition active:scale-[.98] sm:w-auto">
                            {{ $isOnline ? 'Desconectarme' : 'Conectarme para recibir pedidos' }}
                        </button>
                    </form>
                @endif
            </div>
            @unless ($isOnline)
                <p class="mt-3 rounded-lg bg-atlantia-blush/60 px-3 py-2 text-xs font-bold text-atlantia-ink/70">Mientras estés desconectado no te llegan pedidos nuevos.</p>
            @endunless
        </article>

        {{-- Resumen del día --}}
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <a href="{{ route('repartidor.ganancias.index') }}" class="rounded-2xl bg-atlantia-wine p-4 text-white shadow-sm">
                <p class="text-xs font-bold text-white/75">Ganancias de hoy</p>
                <p class="mt-1 text-2xl font-black">{{ $money($metrics['wallet']['today_earnings'] ?? 0) }}</p>
            </a>
            <div class="rounded-2xl border border-atlantia-rose/15 bg-white p-4 shadow-sm">
                <p class="text-xs font-bold text-atlantia-ink/55">Entregas de hoy</p>
                <p class="mt-1 text-2xl font-black text-atlantia-ink">{{ number_format($entregasHoy) }}</p>
            </div>
            <div class="rounded-2xl border border-atlantia-rose/15 bg-white p-4 shadow-sm">
                <p class="text-xs font-bold text-atlantia-ink/55">Saldo disponible</p>
                <p class="mt-1 text-2xl font-black text-atlantia-ink">{{ $money($wallet->available_balance) }}</p>
            </div>
            <div class="rounded-2xl border border-atlantia-rose/15 bg-white p-4 shadow-sm">
                <p class="text-xs font-bold text-atlantia-ink/55">Efectivo en mano</p>
                <p class="mt-1 text-2xl font-black text-atlantia-ink">{{ $money($wallet->cash_balance) }}</p>
            </div>
        </div>

        {{-- Pedidos ofrecidos --}}
        @if ($offers->isNotEmpty())
            <article class="rounded-2xl border border-atlantia-wine/30 bg-white p-4 shadow-sm sm:p-5" data-ofertas-repartidor>
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-black text-atlantia-ink">Pedidos para ti</h2>
                    <span class="rounded-full bg-atlantia-wine px-3 py-1 text-xs font-black text-white">{{ $offers->count() }}</span>
                </div>
                <div class="mt-3 space-y-3">
                    @foreach ($offers as $offer)
                        @php
                            $internal = $offer->pedido;
                            $external = $offer->externalOrder;
                            $title = $internal?->vendor?->business_name ?? $external?->store_name ?? 'Atlantia Store';
                            $deliveryZone = $internal?->direccion?->municipio ?? $external?->delivery_address ?? 'Zona pendiente';
                        @endphp
                        <div class="rounded-xl border border-atlantia-rose/15 bg-[#fffdfd] p-3">
                            <p class="text-xs font-black uppercase text-atlantia-rose">{{ $offer->source_type === 'external' ? 'Tienda online' : 'Atlantia Store' }}</p>
                            <h3 class="mt-1 text-base font-black text-atlantia-ink">{{ $title }}</h3>
                            <p class="text-sm text-atlantia-ink/60">Entregar en {{ $deliveryZone }}</p>
                            <div class="mt-3 grid grid-cols-3 gap-2 text-center text-xs">
                                <div class="rounded-lg bg-atlantia-blush/60 p-2">
                                    <p class="text-atlantia-ink/55">Distancia</p>
                                    <p class="font-black text-atlantia-ink">{{ $offer->total_distance_km !== null ? number_format((float) $offer->total_distance_km, 1).' km' : '—' }}</p>
                                </div>
                                <div class="rounded-lg bg-atlantia-blush/60 p-2">
                                    <p class="text-atlantia-ink/55">Pago</p>
                                    <p class="font-black text-atlantia-ink">{{ $paymentLabel($offer->payment_method) }}</p>
                                </div>
                                <div class="rounded-lg bg-emerald-50 p-2">
                                    <p class="text-emerald-700/70">Ganas</p>
                                    <p class="font-black text-emerald-700">{{ $money($offer->estimated_gain) }}</p>
                                </div>
                            </div>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <form method="POST" action="{{ route('repartidor.ofertas.reject', $offer) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="reason" value="No disponible">
                                    <button class="min-h-11 w-full rounded-xl border border-atlantia-rose/30 px-4 text-sm font-black text-atlantia-wine">Rechazar</button>
                                </form>
                                <form method="POST" action="{{ route('repartidor.ofertas.accept', $offer) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="min-h-11 w-full rounded-xl bg-atlantia-wine px-4 text-sm font-black text-white">Aceptar</button>
                                </form>
                            </div>
                            @if ($offer->expires_at)
                                <p class="mt-2 text-xs text-atlantia-ink/45">Vence {{ $offer->expires_at->diffForHumans() }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </article>
        @endif

        <div class="grid gap-4 lg:grid-cols-2">
            {{-- Entrega en curso --}}
            <article class="rounded-2xl border border-atlantia-rose/15 bg-white p-4 shadow-sm sm:p-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-black text-atlantia-ink">Entrega en curso</h2>
                    <a href="{{ route('repartidor.pedidos.index') }}" class="text-sm font-black text-atlantia-wine">Ver entregas</a>
                </div>

                @if ($pedidoActual)
                    @php
                        $direccion = $pedidoActual->direccion;
                        $enRuta = $pedidoActual->estadoValor() === 'en_ruta';
                        $destLat = $enRuta ? $direccion?->latitude : $rutaActual->pickup_latitude;
                        $destLng = $enRuta ? $direccion?->longitude : $rutaActual->pickup_longitude;
                        $mapsUrl = $destLat && $destLng ? 'https://www.google.com/maps/dir/?api=1&destination='.$destLat.','.$destLng : null;
                    @endphp
                    <div class="mt-3 rounded-xl bg-atlantia-blush/45 p-3 text-sm">
                        <p class="text-xs font-black uppercase text-atlantia-ink/45">Recoger en</p>
                        <p class="font-black text-atlantia-ink">{{ $rutaActual->pickup_name ?? 'Punto de recogida' }}</p>
                        <p class="text-atlantia-ink/60">{{ $rutaActual->pickup_address ?? 'Dirección pendiente' }}</p>
                        <p class="mt-3 text-xs font-black uppercase text-atlantia-ink/45">Entregar a</p>
                        <p class="font-black text-atlantia-ink">{{ $direccion?->nombre_contacto ?: $pedidoActual->cliente?->name }}</p>
                        <p class="text-atlantia-ink/60">{{ collect([$direccion?->direccion_linea_1, $direccion?->municipio])->filter()->join(' · ') }}</p>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-2 text-sm">
                        <div class="rounded-xl bg-slate-50 p-3">
                            <p class="text-xs text-atlantia-ink/55">Ganas</p>
                            <p class="font-black text-emerald-700">{{ $money($rutaActual->estimated_earning) }}</p>
                        </div>
                        <div class="rounded-xl bg-slate-50 p-3">
                            <p class="text-xs text-atlantia-ink/55">Cobrar al cliente</p>
                            <p class="font-black text-atlantia-ink">{{ $money($rutaActual->cash_to_collect) }}</p>
                        </div>
                    </div>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                        <a href="{{ route('repartidor.pedidos.show', $pedidoActual) }}" class="flex min-h-11 items-center justify-center rounded-xl bg-atlantia-wine px-4 text-sm font-black text-white">Continuar la entrega</a>
                        @if ($mapsUrl)
                            <a href="{{ $mapsUrl }}" target="_blank" rel="noopener" class="flex min-h-11 items-center justify-center rounded-xl border border-atlantia-rose/30 px-4 text-sm font-black text-atlantia-wine">Abrir en Google Maps</a>
                        @endif
                    </div>
                @else
                    <div class="mt-3 rounded-xl border border-dashed border-atlantia-rose/25 p-6 text-center">
                        <p class="font-black text-atlantia-ink">No tienes una entrega en curso</p>
                        <p class="mt-1 text-sm text-atlantia-ink/55">Cuando aceptes un pedido aparecerá aquí.</p>
                    </div>
                @endif
            </article>

            {{-- Pedidos de tiendas online --}}
            <article class="rounded-2xl border border-atlantia-rose/15 bg-white p-4 shadow-sm sm:p-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-black text-atlantia-ink">Pedidos de tiendas online</h2>
                    <a href="{{ route('repartidor.externas.index') }}" class="text-sm font-black text-atlantia-wine">Ver todos</a>
                </div>
                <div class="mt-3 space-y-2">
                    @forelse ($externalActive as $order)
                        @php [$estadoTexto, $estadoClase] = $order->estadoVisible(); @endphp
                        <a href="{{ route('repartidor.externas.show', $order) }}" class="block rounded-xl border border-atlantia-rose/15 p-3 transition hover:border-atlantia-wine">
                            <div class="flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate font-black text-atlantia-ink">{{ $order->store_name }}</p>
                                    <p class="truncate text-sm text-atlantia-ink/60">{{ $order->delivery_address }}</p>
                                    <span class="mt-1 inline-block rounded px-2 py-0.5 text-[11px] font-black {{ $estadoClase }}">{{ $estadoTexto }}</span>
                                </div>
                                <span class="shrink-0 rounded-lg bg-emerald-50 px-3 py-2 text-sm font-black text-emerald-700">{{ $money($order->courier_earning) }}</span>
                            </div>
                        </a>
                    @empty
                        <div class="rounded-xl border border-dashed border-atlantia-rose/25 p-6 text-center">
                            <p class="font-black text-atlantia-ink">Sin pedidos de tiendas online</p>
                            <p class="mt-1 text-sm text-atlantia-ink/55">Son los envíos que piden negocios de fuera de Atlantia Store.</p>
                        </div>
                    @endforelse
                </div>
            </article>
        </div>

        {{-- Rendimiento real --}}
        <article class="rounded-2xl border border-atlantia-rose/15 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-lg font-black text-atlantia-ink">Tu rendimiento</h2>
                <a href="{{ route('repartidor.historial.index') }}" class="text-sm font-black text-atlantia-wine">Ver historial</a>
            </div>
            <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                <div class="rounded-xl bg-slate-50 p-3">
                    <p class="text-xs text-atlantia-ink/55">Aceptas</p>
                    <p class="mt-1 text-xl font-black text-atlantia-ink">{{ number_format((float) $profile->acceptance_rate, 0) }}%</p>
                </div>
                <div class="rounded-xl bg-slate-50 p-3">
                    <p class="text-xs text-atlantia-ink/55">Completas</p>
                    <p class="mt-1 text-xl font-black text-atlantia-ink">{{ number_format((float) $profile->completion_rate, 0) }}%</p>
                </div>
                <div class="rounded-xl bg-slate-50 p-3">
                    <p class="text-xs text-atlantia-ink/55">Calificación</p>
                    <p class="mt-1 text-xl font-black text-atlantia-ink">{{ number_format((float) $profile->rating, 1) }} <span class="text-amber-400">★</span></p>
                </div>
            </div>
        </article>

        {{-- Ajustes --}}
        <details class="group rounded-2xl border border-atlantia-rose/15 bg-white shadow-sm">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-4 text-base font-black text-atlantia-ink sm:p-5 [&::-webkit-details-marker]:hidden">
                Ajustes de reparto
                <svg class="h-5 w-5 text-atlantia-ink/40 transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
            </summary>
            <div class="grid gap-4 border-t border-atlantia-rose/10 p-4 sm:p-5 lg:grid-cols-2">
                <form method="POST" action="{{ route('repartidor.estado.disponibilidad') }}" class="grid gap-3">
                    @csrf
                    @method('PATCH')
                    <label class="text-xs font-black text-atlantia-ink/60">
                        Estado
                        <select name="availability_status" class="mt-1 h-11 w-full rounded-lg border border-atlantia-rose/25 px-3 text-sm text-atlantia-ink">
                            @foreach (['available' => 'Conectado', 'paused' => 'En pausa', 'offline' => 'Desconectado'] as $value => $label)
                                <option value="{{ $value }}" @selected($profile->availability_status === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-xs font-black text-atlantia-ink/60">
                        ¿Qué pedidos quieres recibir?
                        <select name="service_scope" class="mt-1 h-11 w-full rounded-lg border border-atlantia-rose/25 px-3 text-sm text-atlantia-ink">
                            @foreach ($scopeLabels as $value => $label)
                                <option value="{{ $value }}" @selected($profile->service_scope === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <input type="hidden" name="vehicle_type" value="{{ $profile->vehicle_type }}">
                    <button class="min-h-11 rounded-xl bg-atlantia-wine px-4 text-sm font-black text-white">Guardar</button>
                </form>

                <form method="POST" action="{{ route('repartidor.estado.auto-aceptacion') }}" class="grid content-start gap-3 rounded-xl bg-atlantia-blush/50 p-4">
                    @csrf
                    @method('PATCH')
                    <label class="flex items-center gap-2 text-sm font-black text-atlantia-ink">
                        <input type="checkbox" name="auto_accept_enabled" value="1" @checked($profile->auto_accept_enabled) class="h-5 w-5 rounded border-atlantia-rose/35">
                        Aceptar pedidos automáticamente
                    </label>
                    <label class="text-xs font-black text-atlantia-ink/60">
                        Solo si quedan a menos de (km)
                        <input name="auto_accept_max_distance_km" type="number" min="0.5" max="50" step="0.1" value="{{ $profile->auto_accept_max_distance_km }}" class="mt-1 h-11 w-full rounded-lg border border-atlantia-rose/25 bg-white px-3 text-sm">
                    </label>
                    <button class="min-h-11 rounded-xl border border-atlantia-rose/30 bg-white px-4 text-sm font-black text-atlantia-wine">Guardar</button>
                </form>
            </div>
        </details>
    </section>

    {{-- Aviso grande del pedido nuevo en el celular, con cuenta regresiva --}}
    @if ($incomingOffer && $incomingOffer->expires_at)
        @php
            $incomingInternal = $incomingOffer->pedido;
            $incomingExternal = $incomingOffer->externalOrder;
            $incomingMeta = (array) ($incomingOffer->metadata ?? []);
            $incomingTitle = $incomingInternal?->vendor?->business_name ?? $incomingExternal?->store_name ?? $incomingMeta['business_name'] ?? 'Atlantia Store';
            $incomingPickup = $incomingMeta['pickup_address'] ?? $incomingExternal?->pickup_address ?? $incomingInternal?->vendor?->direccion_comercial ?? $incomingInternal?->vendor?->municipio ?? 'Punto de recogida';
            $incomingDelivery = $incomingMeta['delivery_zone'] ?? $incomingExternal?->delivery_address ?? $incomingInternal?->direccion?->municipio ?? 'Zona de entrega';
            $incomingSeconds = max(0, (int) now()->diffInSeconds($incomingOffer->expires_at, false));
            $incomingTimerBase = max(1, $incomingSeconds);
        @endphp
        <div data-offer-modal class="fixed inset-0 z-[60] flex items-center justify-center bg-[#201119]/80 px-4 py-6 md:hidden">
            <article class="max-h-[calc(100vh-2rem)] w-full max-w-sm overflow-y-auto rounded-3xl bg-white p-5 shadow-2xl">
                <div class="flex items-start justify-between gap-4">
                    <h2 class="pt-2 text-xl font-black leading-tight text-atlantia-ink">Tienes un pedido nuevo</h2>
                    <div data-offer-ring class="grid h-16 w-16 shrink-0 place-items-center rounded-full p-1" style="background: conic-gradient(#8b0832 100%, rgba(139, 8, 50, .16) 0);">
                        <div class="grid h-full w-full place-items-center rounded-full bg-white text-center text-atlantia-wine">
                            <div class="leading-none">
                                <span data-offer-countdown data-offer-expires-at="{{ $incomingOffer->expires_at->toIso8601String() }}" data-offer-total-seconds="{{ $incomingTimerBase }}" class="block text-xl font-black">{{ $incomingSeconds }}</span>
                                <span class="text-[11px] font-black">seg</span>
                            </div>
                        </div>
                    </div>
                </div>

                <p class="mt-4 text-lg font-black text-atlantia-ink">{{ $incomingTitle }}</p>
                <dl class="mt-3 space-y-3 text-sm">
                    <div>
                        <dt class="font-bold text-atlantia-ink/55">Recoger en</dt>
                        <dd class="font-black text-atlantia-ink">{{ $incomingPickup }}</dd>
                    </div>
                    <div>
                        <dt class="font-bold text-atlantia-ink/55">Entregar en</dt>
                        <dd class="font-black text-atlantia-ink">{{ $incomingDelivery }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-2 border-t border-atlantia-rose/10 pt-3 text-center">
                        <div>
                            <dt class="text-xs font-bold text-atlantia-ink/55">Distancia</dt>
                            <dd class="font-black text-atlantia-ink">{{ $incomingOffer->total_distance_km !== null ? number_format((float) $incomingOffer->total_distance_km, 1).' km' : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-bold text-atlantia-ink/55">Pago</dt>
                            <dd class="font-black text-atlantia-ink">{{ $paymentLabel($incomingOffer->payment_method) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-bold text-atlantia-ink/55">Ganas</dt>
                            <dd class="font-black text-emerald-700">{{ $money($incomingOffer->estimated_gain) }}</dd>
                        </div>
                    </div>
                </dl>

                <div class="mt-5 grid gap-2">
                    <form method="POST" action="{{ route('repartidor.ofertas.accept', $incomingOffer) }}">
                        @csrf
                        @method('PATCH')
                        <button class="min-h-14 w-full rounded-2xl bg-atlantia-wine px-5 text-lg font-black text-white">Aceptar</button>
                    </form>
                    <form method="POST" action="{{ route('repartidor.ofertas.reject', $incomingOffer) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="reason" value="No disponible">
                        <button class="min-h-12 w-full rounded-2xl border-2 border-atlantia-wine bg-white px-5 text-base font-black text-atlantia-wine">Rechazar</button>
                    </form>
                </div>
            </article>
        </div>
    @endif
@endsection
