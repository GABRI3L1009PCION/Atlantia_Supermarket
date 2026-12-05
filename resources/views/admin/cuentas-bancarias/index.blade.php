@extends(auth()->user()?->isSuperAdmin() && request()->routeIs('admin.*') ? 'layouts.super-admin' : 'layouts.app')

@section('content')
    @php
        $campo = 'mt-1 h-10 w-full rounded-lg border border-atlantia-rose/30 bg-white px-3 text-sm text-atlantia-ink outline-none focus:border-atlantia-wine focus:ring-2 focus:ring-atlantia-blush';
        $etiqueta = 'text-xs font-bold text-atlantia-ink/70';
    @endphp

    <section class="mx-auto max-w-[1000px] space-y-4 pb-10">
        <div class="max-w-2xl">
            <h1 class="text-2xl font-black text-atlantia-ink">Cuentas bancarias</h1>
            <p class="mt-0.5 text-sm text-atlantia-ink/60">Cuentas donde los clientes te pagan por transferencia o depósito. Las cuentas activas se muestran al pagar; si no hay ninguna, la opción de transferencia no aparece.</p>
        </div>

        <article class="rounded-xl border border-atlantia-rose/15 bg-white p-5">
            <h2 class="text-base font-black text-atlantia-ink">Agregar cuenta</h2>
            <form method="POST" action="{{ route('admin.cuentas-bancarias.store') }}" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-[1.2fr_150px_1fr_1.2fr_auto] lg:items-end">
                @csrf
                <label class="{{ $etiqueta }}">Banco<input name="banco" value="{{ old('banco') }}" required maxlength="120" placeholder="Banrural" class="{{ $campo }}"></label>
                <label class="{{ $etiqueta }}">Tipo
                    <select name="tipo" class="{{ $campo }}">
                        @foreach (\App\Models\CuentaBancaria::TIPOS as $valor => $texto)
                            <option value="{{ $valor }}" @selected(old('tipo') === $valor)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="{{ $etiqueta }}">Número de cuenta<input name="numero" value="{{ old('numero') }}" required maxlength="40" inputmode="numeric" class="{{ $campo }}"></label>
                <label class="{{ $etiqueta }}">A nombre de<input name="titular" value="{{ old('titular') }}" required maxlength="120" class="{{ $campo }}"></label>
                <button class="h-10 rounded-lg bg-atlantia-wine px-4 text-sm font-black text-white">Agregar</button>
            </form>
            @if ($errors->any())
                <ul class="mt-3 space-y-1 text-sm font-semibold text-red-700">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
        </article>

        <article class="overflow-hidden rounded-xl border border-atlantia-rose/15 bg-white">
            @forelse ($cuentas as $cuenta)
                <form method="POST" action="{{ route('admin.cuentas-bancarias.update', $cuenta) }}" class="grid gap-3 border-b border-atlantia-rose/10 p-4 last:border-b-0 sm:grid-cols-2 lg:grid-cols-[1.2fr_150px_1fr_1.2fr_auto_auto] lg:items-end" data-cuenta-bancaria>
                    @csrf
                    @method('PUT')
                    <label class="{{ $etiqueta }}">Banco<input name="banco" value="{{ $cuenta->banco }}" required maxlength="120" class="{{ $campo }}"></label>
                    <label class="{{ $etiqueta }}">Tipo
                        <select name="tipo" class="{{ $campo }}">
                            @foreach (\App\Models\CuentaBancaria::TIPOS as $valor => $texto)
                                <option value="{{ $valor }}" @selected($cuenta->tipo === $valor)>{{ $texto }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="{{ $etiqueta }}">Número<input name="numero" value="{{ $cuenta->numero }}" required maxlength="40" class="{{ $campo }}"></label>
                    <label class="{{ $etiqueta }}">A nombre de<input name="titular" value="{{ $cuenta->titular }}" required maxlength="120" class="{{ $campo }}"></label>
                    <label class="flex h-10 items-center gap-2 text-sm font-bold text-atlantia-ink">
                        <input type="checkbox" name="activa" value="1" @checked($cuenta->activa) class="h-4 w-4 rounded text-atlantia-wine">
                        Activa
                    </label>
                    <div class="flex gap-2">
                        <button class="h-10 rounded-lg bg-atlantia-wine px-4 text-sm font-black text-white">Guardar</button>
                        <button type="submit" form="eliminar-cuenta-{{ $cuenta->id }}" class="h-10 rounded-lg border border-red-200 px-3 text-sm font-bold text-red-700">Eliminar</button>
                    </div>
                </form>
                <form id="eliminar-cuenta-{{ $cuenta->id }}" method="POST" action="{{ route('admin.cuentas-bancarias.destroy', $cuenta) }}" data-confirm="¿Eliminar la cuenta de {{ $cuenta->banco }}? Los clientes dejarán de verla.">
                    @csrf
                    @method('DELETE')
                </form>
            @empty
                <p class="px-4 py-10 text-center text-sm text-atlantia-ink/55">Todavía no hay cuentas. Mientras no agregues una, los clientes no ven la opción de pagar por transferencia o depósito.</p>
            @endforelse
        </article>
    </section>
@endsection
