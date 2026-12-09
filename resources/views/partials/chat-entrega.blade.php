{{--
    Chat interno de una entrega.
    Recibe: $entrega (DeliveryRoute o ExternalDeliveryOrder), $rol ('cliente'|'repartidor'), $urlLeer, $urlEnviar,
            $nombreOtro, $fotoOtro (url o null), $detalleOtro (texto corto o null).
--}}
@php
    $chatServicio = app(\App\Services\Chat\ChatEntregaService::class);
    $chatDatos = $chatServicio->datos($entrega, $rol);
    $chatAbierto = $chatDatos['abierto'];
    $chatRespuestas = $rol === 'repartidor' ? $chatServicio::RESPUESTAS_REPARTIDOR : $chatServicio::RESPUESTAS_CLIENTE;
    $chatInicial = strtoupper(mb_substr(trim((string) $nombreOtro), 0, 1)) ?: '?';
    $chatUltimo = collect($chatDatos['mensajes'])->last()['id'] ?? 0;
@endphp

<section
    id="chat"
    class="scroll-mt-24 overflow-hidden rounded-2xl border border-atlantia-rose/15 bg-white shadow-sm"
    data-chat-entrega
    data-url-leer="{{ $urlLeer }}"
    data-url-enviar="{{ $urlEnviar }}"
    data-ultimo="{{ $chatUltimo }}"
    data-abierto="{{ $chatAbierto ? '1' : '0' }}"
>
    <header class="flex items-center gap-3 border-b border-atlantia-rose/10 px-4 py-3">
        @if ($fotoOtro)
            <img src="{{ $fotoOtro }}" alt="" class="h-10 w-10 shrink-0 rounded-full object-cover">
        @else
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-atlantia-wine text-sm font-black text-white">{{ $chatInicial }}</span>
        @endif
        <div class="min-w-0 flex-1">
            <h2 class="truncate text-base font-black text-atlantia-ink">Chat con {{ $nombreOtro }}</h2>
            <p class="truncate text-xs text-atlantia-ink/60">
                @if ($chatAbierto)
                    {{ $detalleOtro ?: 'Escríbele aquí, sin compartir tu número.' }}
                @else
                    La entrega terminó. El chat queda solo para leer.
                @endif
            </p>
        </div>
    </header>

    <div class="max-h-80 min-h-32 space-y-2 overflow-y-auto bg-atlantia-blush/30 px-4 py-3" data-chat-lista aria-live="polite">
        <p @class(['py-6 text-center text-sm text-atlantia-ink/55', 'hidden' => $chatDatos['mensajes'] !== []]) data-chat-vacio>
            Todavía no hay mensajes.
        </p>
        @foreach ($chatDatos['mensajes'] as $mensaje)
            <div @class(['flex', 'justify-end' => $mensaje['mio']]) data-chat-mensaje="{{ $mensaje['id'] }}">
                <div @class([
                    'max-w-[80%] rounded-2xl px-3 py-2 text-sm shadow-sm',
                    'rounded-br-sm bg-atlantia-wine text-white' => $mensaje['mio'],
                    'rounded-bl-sm bg-white text-atlantia-ink' => ! $mensaje['mio'],
                ])>
                    <p class="whitespace-pre-line break-words">{{ $mensaje['texto'] }}</p>
                    <p @class(['mt-0.5 text-right text-[11px]', 'text-white/70' => $mensaje['mio'], 'text-atlantia-ink/45' => ! $mensaje['mio']])>{{ $mensaje['hora'] }}</p>
                </div>
            </div>
        @endforeach
    </div>

    @if ($chatAbierto)
        <div class="border-t border-atlantia-rose/10 px-3 py-3">
            <div class="mb-2 flex w-0 min-w-full gap-2 overflow-x-auto pb-1" data-chat-rapidos>
                @foreach ($chatRespuestas as $respuesta)
                    <form method="POST" action="{{ $urlEnviar }}" class="shrink-0" data-chat-form data-disable-submit-guard>
                        @csrf
                        <input type="hidden" name="texto" value="{{ $respuesta }}">
                        <button type="submit" class="whitespace-nowrap rounded-full border border-atlantia-rose/25 bg-white px-3 py-1.5 text-xs font-bold text-atlantia-wine hover:bg-atlantia-blush">{{ $respuesta }}</button>
                    </form>
                @endforeach
            </div>
            <form method="POST" action="{{ $urlEnviar }}" class="flex items-end gap-2" data-chat-form data-disable-submit-guard>
                @csrf
                <label for="chat-texto-{{ $entrega->id }}" class="sr-only">Escribe un mensaje</label>
                <textarea
                    id="chat-texto-{{ $entrega->id }}"
                    name="texto"
                    rows="1"
                    maxlength="500"
                    required
                    placeholder="Escribe un mensaje..."
                    class="min-h-11 flex-1 resize-none rounded-xl border border-atlantia-rose/25 px-3 py-2.5 text-sm focus:border-atlantia-wine focus:ring-atlantia-wine"
                    data-chat-texto
                ></textarea>
                <button type="submit" class="min-h-11 rounded-xl bg-atlantia-wine px-4 text-sm font-black text-white hover:bg-atlantia-wine-700">Enviar</button>
            </form>
            <p class="mt-1 hidden text-xs font-bold text-red-700" data-chat-error></p>
            @error('texto')
                <p class="mt-1 text-xs font-bold text-red-700">{{ $message }}</p>
            @enderror
        </div>
    @endif
</section>
