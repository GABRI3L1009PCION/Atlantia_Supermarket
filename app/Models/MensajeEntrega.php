<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Mensaje del chat interno de una entrega (cliente <-> repartidor).
 *
 * @property int $id
 * @property int|null $delivery_route_id
 * @property int|null $external_delivery_order_id
 * @property int|null $autor_id
 * @property string $rol
 * @property string $texto
 * @property Carbon|null $leido_at
 * @property Carbon $created_at
 */
class MensajeEntrega extends Model
{
    public const ROL_CLIENTE = 'cliente';

    public const ROL_REPARTIDOR = 'repartidor';

    protected $table = 'mensajes_entrega';

    protected $fillable = ['delivery_route_id', 'external_delivery_order_id', 'autor_id', 'rol', 'texto', 'leido_at'];

    protected function casts(): array
    {
        return ['leido_at' => 'datetime'];
    }

    public function ruta(): BelongsTo
    {
        return $this->belongsTo(DeliveryRoute::class, 'delivery_route_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }
}
