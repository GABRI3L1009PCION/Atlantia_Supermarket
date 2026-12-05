<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Cuenta de Atlantia para recibir transferencias y depositos de clientes.
 */
class CuentaBancaria extends Model
{
    public const TIPOS = ['monetaria' => 'Monetaria', 'ahorro' => 'Ahorro'];

    protected $table = 'cuentas_bancarias';

    protected $fillable = ['banco', 'tipo', 'numero', 'titular', 'activa'];

    protected function casts(): array
    {
        return ['activa' => 'boolean'];
    }

    /**
     * @param  Builder<CuentaBancaria>  $query
     * @return Builder<CuentaBancaria>
     */
    public function scopeActivas(Builder $query): Builder
    {
        return $query->where('activa', true)->orderBy('banco');
    }

    public function tipoTexto(): string
    {
        return self::TIPOS[$this->tipo] ?? ucfirst((string) $this->tipo);
    }
}
