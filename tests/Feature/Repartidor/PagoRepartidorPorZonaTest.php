<?php

namespace Tests\Feature\Repartidor;

use App\Enums\EstadoPedido;
use App\Models\Cliente\Direccion;
use App\Models\DeliveryRoute;
use App\Models\DeliveryZone;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorDeliveryZone;
use App\Services\Geolocalizacion\DeliveryCoverageService;
use App\Services\Pedidos\PedidoRepartidorService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * El envio lo fija Atlantia por zona y el repartidor gana un monto fijo segun donde entrega.
 */
class PagoRepartidorPorZonaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_el_admin_configura_el_pago_del_repartidor_en_la_zona(): void
    {
        $admin = User::factory()->admin()->create();
        $admin->assignRole('super_admin');

        $this->actingAs($admin)->post(route('admin.zonas-entrega.store'), [
            'nombre' => 'Santo Tomas centro',
            'municipio' => 'Santo Tomas',
            'costo_base' => 25,
            'pago_repartidor' => 20,
            'activa' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('delivery_zones', ['nombre' => 'Santo Tomas centro', 'costo_base' => 25, 'pago_repartidor' => 20]);
    }

    public function test_el_emprendedor_ya_no_cambia_el_precio_del_envio(): void
    {
        $zona = $this->crearZona('Puerto Barrios', 35, 30);
        $vendedor = User::factory()->vendedor()->create();
        $vendedor->assignRole('vendedor');
        $vendor = Vendor::factory()->approved()->create(['user_id' => $vendedor->id]);

        $this->actingAs($vendedor)->put(route('vendedor.zonas-entrega.sync'), [
            'zonas' => [[
                'delivery_zone_id' => $zona->id,
                'costo_override' => 99,
                'tiempo_estimado_min' => 40,
                'activa' => '1',
            ]],
        ]);

        $this->assertNull(VendorDeliveryZone::query()->where('vendor_id', $vendor->id)->value('costo_override'));
        $this->assertSame(35.0, app(DeliveryCoverageService::class)->deliveryCostForVendor($this->direccion('Puerto Barrios'), $vendor->id));

        $this->actingAs($vendedor)->get(route('vendedor.zonas-entrega.index'))
            ->assertOk()
            ->assertDontSee('[costo_override]', false);
    }

    public function test_el_repartidor_gana_el_pago_fijo_de_la_zona_donde_entrega(): void
    {
        $this->crearZona('Santo Tomas', 25, 20);
        $this->crearZona('Puerto Barrios', 35, 30);

        $this->assertSame(20.0, $this->gananciaAlAceptar('Santo Tomas'));
        $this->assertSame(30.0, $this->gananciaAlAceptar('Puerto Barrios'));
    }

    private function gananciaAlAceptar(string $municipio): float
    {
        $repartidor = User::factory()->repartidor()->create();
        $repartidor->assignRole('repartidor');
        $pedido = Pedido::factory()->create([
            'direccion_id' => $this->direccion($municipio)->id,
            'estado' => EstadoPedido::Confirmado->value,
            'envio' => 99,
        ]);
        $ruta = DeliveryRoute::query()->create([
            'uuid' => (string) Str::uuid(),
            'pedido_id' => $pedido->id,
            'repartidor_id' => $repartidor->id,
            'source_type' => 'entrepreneurs',
            'distancia_km' => 9,
            'tiempo_estimado_min' => 20,
            'estado' => 'asignada',
            'asignada_at' => now(),
            'estimated_earning' => 0,
        ]);

        app(PedidoRepartidorService::class)->accept($pedido->fresh(), $repartidor);

        return (float) $ruta->fresh()->estimated_earning;
    }

    private function crearZona(string $municipio, float $costo, float $pago): DeliveryZone
    {
        return DeliveryZone::query()->create([
            'uuid' => (string) Str::uuid(),
            'nombre' => $municipio.' centro',
            'slug' => Str::slug($municipio.' centro'),
            'municipio' => $municipio,
            'costo_base' => $costo,
            'pago_repartidor' => $pago,
            'activa' => true,
        ]);
    }

    private function direccion(string $municipio): Direccion
    {
        $cliente = User::factory()->cliente()->create();

        return Direccion::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $cliente->id,
            'alias' => 'Casa',
            'nombre_contacto' => $cliente->name,
            'telefono_contacto' => '+502 5512-3344',
            'municipio' => $municipio,
            'zona_o_barrio' => 'Centro',
            'direccion_linea_1' => '5a avenida 12-45',
            'es_principal' => true,
            'activa' => true,
        ]);
    }
}
