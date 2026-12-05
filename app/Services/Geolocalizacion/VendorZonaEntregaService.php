<?php

namespace App\Services\Geolocalizacion;

use App\Models\DeliveryZone;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Collection;

/**
 * Servicio de zonas de entrega por vendedor.
 */
class VendorZonaEntregaService
{
    /**
     * Devuelve zonas disponibles y seleccionadas del vendedor.
     *
     * @return array<string, mixed>
     */
    public function forVendor(User $user): array
    {
        $vendor = $user->vendor;
        $disponibles = DeliveryZone::query()->active()->orderBy('nombre')->get();
        $seleccionadas = $vendor?->deliveryZones()->get() ?? new Collection;
        $configuradas = $seleccionadas->keyBy('id');
        $modo = $vendor?->modoEntrega() ?? Vendor::ENTREGA_ATLANTIA;
        $zonas = $disponibles->map(function (DeliveryZone $zone) use ($configuradas, $modo): array {
            $selected = $configuradas->get($zone->id);
            /* Con repartidor de Atlantia rige la tarifa de la zona; si la tienda reparte, ella decide. */
            $cost = match ($modo) {
                Vendor::ENTREGA_PROPIA_GRATIS => 0.0,
                Vendor::ENTREGA_PROPIA_COBRO => $selected?->pivot?->costo_override ?? $zone->costo_base,
                default => $zone->costo_base,
            };
            $time = $selected?->pivot?->tiempo_estimado_min ?? 30;
            $active = (bool) ($selected?->pivot?->activa ?? false);

            return [
                'id' => $zone->id,
                'nombre' => $zone->nombre,
                'municipio' => $zone->municipio,
                'descripcion' => $zone->descripcion,
                'costo_base' => (float) $zone->costo_base,
                'costo_envio' => (float) $cost,
                'tiempo_estimado_min' => (int) $time,
                'activa' => $active,
                'configurada' => $selected !== null,
                'radio_km' => $this->radiusKm($zone),
            ];
        });

        $activeCount = $zonas->where('activa', true)->count();
        $total = max(1, $zonas->count());

        return [
            'disponibles' => $disponibles,
            'seleccionadas' => $seleccionadas,
            'zonas' => $zonas,
            'modo_entrega' => $vendor?->modo_entrega,
            'resumen' => [
                'disponibles' => $zonas->count(),
                'activas' => $activeCount,
                'cobertura' => (int) round(($activeCount / $total) * 100),
            ],
        ];
    }

    /**
     * Sincroniza zonas del vendedor.
     *
     * @param  array<string, mixed>  $data
     */
    public function sync(User $user, array $data): void
    {
        /* Solo la tienda que reparte y cobra su envio pone precio propio. */
        $cobraPropio = $user->vendor?->modoEntrega() === Vendor::ENTREGA_PROPIA_COBRO;
        $sync = collect($data['zonas'] ?? [])->mapWithKeys(function (array $zona) use ($cobraPropio): array {
            return [
                (int) $zona['delivery_zone_id'] => [
                    'costo_override' => $cobraPropio && isset($zona['costo_override']) && $zona['costo_override'] !== '' ? $zona['costo_override'] : null,
                    'tiempo_estimado_min' => $zona['tiempo_estimado_min'] ?? 45,
                    'activa' => $zona['activa'] ?? true,
                ],
            ];
        })->all();

        $user->vendor?->deliveryZones()->sync($sync);
    }

    private function radiusKm(DeliveryZone $zone): float
    {
        $radius = $zone->poligono_geojson['metadata']['radio_km'] ?? null;

        return is_numeric($radius) && (float) $radius > 0 ? (float) $radius : 3.5;
    }
}
