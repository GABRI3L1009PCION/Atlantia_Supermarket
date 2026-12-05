{{--
    Ubicacion del repartidor desde el panel web. El despacho automatico solo ofrece
    pedidos a quien reporto GPS en los ultimos minutos, asi que mientras el repartidor
    este conectado (no "offline") se envia su posicion cada minuto.
--}}
@php
    $usuarioGps = auth()->user();
    $estadoDisponibilidad = $usuarioGps?->hasRole('repartidor')
        ? ($usuarioGps->courierProfile?->availability_status ?? 'offline')
        : null;
@endphp

@if ($estadoDisponibilidad !== null && $estadoDisponibilidad !== 'offline')
    <script @nonce>
        (() => {
            if (!('geolocation' in navigator) || !window.fetch) return;

            const url = @json(route('repartidor.gps.store'));
            const estado = @json($estadoDisponibilidad === 'available' ? 'disponible' : 'en_ruta');
            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            const intervaloMs = 60000;
            let ultimoEnvio = 0;
            let enviando = false;

            const enviar = (posicion) => {
                const ahora = Date.now();
                if (enviando || ahora - ultimoEnvio < intervaloMs) return;
                enviando = true;
                ultimoEnvio = ahora;

                fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({
                        latitude: posicion.coords.latitude,
                        longitude: posicion.coords.longitude,
                        accuracy_meters: Math.min(5000, Math.round(posicion.coords.accuracy * 100) / 100),
                        estado,
                    }),
                }).catch(() => { ultimoEnvio = 0; }).finally(() => { enviando = false; });
            };

            navigator.geolocation.watchPosition(enviar, () => {}, { enableHighAccuracy: true, maximumAge: 30000, timeout: 20000 });
            /* watchPosition no avisa si el repartidor esta quieto: se pide la posicion cada minuto. */
            setInterval(() => navigator.geolocation.getCurrentPosition(enviar, () => {}, { enableHighAccuracy: true, maximumAge: 30000, timeout: 20000 }), intervaloMs);
        })();
    </script>
@endif
