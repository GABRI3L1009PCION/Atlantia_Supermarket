<?php

namespace App\Support;

use App\Models\CuentaBancaria;
use Illuminate\Support\Collection;

/**
 * Cuentas que se muestran al cliente para pagar por transferencia o deposito.
 * Si en el panel no hay ninguna activa, se usa la del archivo del servidor (si existe).
 */
class CuentasTransferencia
{
    /**
     * @return Collection<int, array{banco: string, tipo: string, numero: string, titular: string}>
     */
    public static function activas(): Collection
    {
        $cuentas = CuentaBancaria::query()->activas()->get()->map(fn (CuentaBancaria $cuenta): array => [
            'banco' => $cuenta->banco,
            'tipo' => $cuenta->tipoTexto(),
            'numero' => $cuenta->numero,
            'titular' => $cuenta->titular,
        ]);

        if ($cuentas->isNotEmpty()) {
            return $cuentas->values();
        }

        $config = (array) config('atlantia.payments.transfer', []);

        if (! ($config['enabled'] ?? false) || blank($config['bank_name'] ?? null) || blank($config['account_number'] ?? null)) {
            return collect();
        }

        return collect([[
            'banco' => (string) $config['bank_name'],
            'tipo' => '',
            'numero' => (string) $config['account_number'],
            'titular' => (string) ($config['account_name'] ?? ''),
        ]]);
    }

    public static function disponible(): bool
    {
        return self::activas()->isNotEmpty();
    }
}
