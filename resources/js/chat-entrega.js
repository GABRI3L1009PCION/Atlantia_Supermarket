/*
 * Chat interno de una entrega (cliente <-> repartidor).
 * Envía sin recargar la página y revisa mensajes nuevos cada pocos segundos mientras la pestaña está a la vista.
 */
const CADA_MS = 6000;

function crearBurbuja(mensaje) {
    const fila = document.createElement('div');
    fila.className = mensaje.mio ? 'flex justify-end' : 'flex';
    fila.dataset.chatMensaje = String(mensaje.id);

    const burbuja = document.createElement('div');
    burbuja.className = mensaje.mio
        ? 'max-w-[80%] rounded-2xl rounded-br-sm bg-atlantia-wine px-3 py-2 text-sm text-white shadow-sm'
        : 'max-w-[80%] rounded-2xl rounded-bl-sm bg-white px-3 py-2 text-sm text-atlantia-ink shadow-sm';

    const texto = document.createElement('p');
    texto.className = 'whitespace-pre-line break-words';
    texto.textContent = mensaje.texto;

    const hora = document.createElement('p');
    hora.className = mensaje.mio ? 'mt-0.5 text-right text-[11px] text-white/70' : 'mt-0.5 text-right text-[11px] text-atlantia-ink/45';
    hora.textContent = mensaje.hora;

    burbuja.append(texto, hora);
    fila.append(burbuja);

    return fila;
}

function iniciarChat(chat) {
    if (chat.dataset.chatListo) return;
    chat.dataset.chatListo = '1';

    const lista = chat.querySelector('[data-chat-lista]');
    const vacio = chat.querySelector('[data-chat-vacio]');
    const error = chat.querySelector('[data-chat-error]');
    const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    let ultimo = Number(chat.dataset.ultimo || 0);
    let ocupado = false;

    const bajar = () => {
        lista.scrollTop = lista.scrollHeight;
    };

    const agregar = (mensajes) => {
        mensajes.forEach((mensaje) => {
            if (lista.querySelector(`[data-chat-mensaje="${mensaje.id}"]`)) return;
            lista.append(crearBurbuja(mensaje));
            ultimo = Math.max(ultimo, mensaje.id);
        });
        if (mensajes.length) {
            vacio?.classList.add('hidden');
            bajar();
        }
    };

    const mostrarError = (texto) => {
        if (!error) return;
        error.textContent = texto;
        error.classList.toggle('hidden', !texto);
    };

    const revisar = async () => {
        if (ocupado || document.hidden) return;
        ocupado = true;
        try {
            const url = new URL(chat.dataset.urlLeer, window.location.origin);
            url.searchParams.set('despues_de', String(ultimo));
            const respuesta = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!respuesta.ok) return;
            const datos = await respuesta.json();
            agregar(datos.mensajes ?? []);
            if (datos.abierto === false && chat.dataset.abierto === '1') {
                window.location.reload();
            }
        } catch {
            // Sin conexión: se vuelve a intentar en la siguiente vuelta.
        } finally {
            ocupado = false;
        }
    };

    chat.querySelectorAll('[data-chat-form]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const campo = form.querySelector('[name="texto"]');
            const texto = (campo?.value ?? '').trim();
            if (!texto) return;

            const boton = form.querySelector('button[type="submit"]');
            boton?.setAttribute('disabled', 'disabled');
            mostrarError('');

            try {
                const respuesta = await fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ texto }),
                });
                const datos = await respuesta.json().catch(() => ({}));
                if (!respuesta.ok) {
                    mostrarError(datos.errors?.texto?.[0] ?? datos.message ?? 'No pudimos enviar el mensaje. Intenta de nuevo.');
                    return;
                }
                agregar([datos.mensaje]);
                if (campo?.tagName === 'TEXTAREA') campo.value = '';
            } catch {
                mostrarError('No pudimos enviar el mensaje. Revisa tu conexión.');
            } finally {
                boton?.removeAttribute('disabled');
            }
        });
    });

    chat.querySelector('[data-chat-texto]')?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            event.target.form?.requestSubmit();
        }
    });

    bajar();
    setInterval(revisar, CADA_MS);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) revisar();
    });
}

function iniciarChats() {
    document.querySelectorAll('[data-chat-entrega]').forEach(iniciarChat);
}

document.addEventListener('DOMContentLoaded', iniciarChats);
document.addEventListener('livewire:navigated', iniciarChats);
