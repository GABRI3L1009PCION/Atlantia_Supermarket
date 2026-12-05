{{-- Confirmacion de cobro al entregar: efectivo, POS o transferencia pendientes de pago. --}}
@php
    $metodoCobro = $pedido->metodoPagoValor();
    $requiereCobro = ! in_array($pedido->estadoPagoValor(), ['pagado', 'aprobado'], true)
        && in_array($metodoCobro, ['efectivo', 'tarjeta', 'transferencia'], true);
@endphp

@if ($requiereCobro)
    <div class="space-y-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
        <p class="text-sm font-black text-amber-900">
            @switch($metodoCobro)
                @case('tarjeta') Cobra Q {{ number_format((float) $pedido->total, 2) }} con el POS. @break
                @case('transferencia') Verifica la transferencia de Q {{ number_format((float) $pedido->total, 2) }}. @break
                @default Cobra Q {{ number_format((float) $pedido->total, 2) }} en efectivo.
            @endswitch
        </p>
        @if ($metodoCobro !== 'efectivo')
            <input name="collection_reference" maxlength="80" required class="w-full rounded-md border border-amber-200 bg-white px-3 py-2 text-sm" placeholder="{{ $metodoCobro === 'tarjeta' ? 'No. de autorizacion del voucher' : 'Referencia de la transferencia' }}">
        @endif
        <label class="flex items-center gap-3 text-sm font-bold text-amber-900">
            <input type="checkbox" name="collection_confirmed" value="1" required class="h-5 w-5 rounded border-amber-300 text-emerald-600">
            Recibi el pago de Q {{ number_format((float) $pedido->total, 2) }}
        </label>
    </div>
@endif
