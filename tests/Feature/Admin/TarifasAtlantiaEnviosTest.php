<?php

namespace Tests\Feature\Admin;

use App\Models\ExternalDeliveryOrder;
use App\Models\User;
use App\Services\Monetizacion\EnviosParticularesService;
use App\Support\AjustesMonetizacion;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * El dueno configura desde el panel las tarifas de Atlantia Envios y lo que gana el repartidor.
 */
class TarifasAtlantiaEnviosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(AjustesMonetizacion::CACHE);
        AjustesMonetizacion::aplicar();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    public function test_el_repartidor_gana_un_monto_fijo_por_recorrido(): void
    {
        $this->assertSame(20.0, EnviosParticularesService::pagoRepartidor('Santo Tomas', 'Santo Tomas'));
        $this->assertSame(25.0, EnviosParticularesService::pagoRepartidor('Puerto Barrios', 'Puerto Barrios'));
        $this->assertSame(30.0, EnviosParticularesService::pagoRepartidor('Santo Tomas', 'Puerto Barrios'));

        $this->solicitarEnvio('Santo Tomas', 'Santo Tomas', 'mediano');
        $envio = ExternalDeliveryOrder::query()->where('source_channel', 'atlantia_envios')->firstOrFail();

        $this->assertEqualsWithDelta(35.0, (float) $envio->delivery_fee, 0.001, 'Q25 de la tarifa + Q10 por paquete mediano.');
        $this->assertEqualsWithDelta(20.0, (float) $envio->courier_earning, 0.001, 'El recargo por tamano queda para Atlantia.');
    }

    public function test_el_admin_cambia_las_tarifas_y_se_usan_en_los_envios_nuevos(): void
    {
        $this->actingAs($this->admin)->get(route('admin.precios-planes.index'))
            ->assertOk()
            ->assertSee('Atlantia Envíos')
            ->assertSee('Gana el repartidor');

        $this->actingAs($this->admin)->put(route('admin.precios-planes.envios'), $this->datos([
            'mismo_municipio' => ['Santo Tomas' => 28, 'Puerto Barrios' => 35],
            'entre_municipios' => 45,
            'pago_repartidor' => ['Santo Tomas' => 22, 'Puerto Barrios' => 28, 'entre_municipios' => 35],
            'recargos' => ['sobre' => 0, 'pequeno' => 5, 'mediano' => 15],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(33.0, EnviosParticularesService::cotizar('Santo Tomas', 'Santo Tomas', 'pequeno'), 0.001);
        $this->assertEqualsWithDelta(60.0, EnviosParticularesService::cotizar('Santo Tomas', 'Puerto Barrios', 'mediano'), 0.001);
        $this->assertSame(35.0, EnviosParticularesService::pagoRepartidor('Puerto Barrios', 'Santo Tomas'));

        $this->get(route('envios.create'))->assertOk()->assertSee('+ Q 15');
    }

    public function test_el_repartidor_no_puede_ganar_mas_de_lo_que_paga_el_cliente(): void
    {
        $this->actingAs($this->admin)->put(route('admin.precios-planes.envios'), $this->datos([
            'pago_repartidor' => ['Santo Tomas' => 40, 'Puerto Barrios' => 25, 'entre_municipios' => 30],
        ]))->assertSessionHasErrorsIn('envios');

        $this->assertSame(20.0, EnviosParticularesService::pagoRepartidor('Santo Tomas', 'Santo Tomas'));
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datos(array $cambios = []): array
    {
        return array_replace([
            'mismo_municipio' => ['Santo Tomas' => 25, 'Puerto Barrios' => 30],
            'entre_municipios' => 35,
            'pago_repartidor' => ['Santo Tomas' => 20, 'Puerto Barrios' => 25, 'entre_municipios' => 30],
            'recargos' => ['sobre' => 0, 'pequeno' => 0, 'mediano' => 10],
        ], $cambios);
    }

    private function solicitarEnvio(string $origen, string $destino, string $tamano): void
    {
        $this->post(route('envios.store'), [
            'remitente_nombre' => 'Luis Pérez', 'remitente_telefono' => '5555 1234',
            'origen_municipio' => $origen, 'origen_direccion' => 'Colonia La Repegua, casa 4',
            'destinatario_nombre' => 'María López', 'destinatario_telefono' => '55559876',
            'destino_municipio' => $destino, 'destino_direccion' => '10a avenida y 14 calle',
            'descripcion' => 'Caja con ropa', 'tamano' => $tamano, 'quien_paga' => 'remitente', 'acepta' => '1',
        ])->assertSessionHasNoErrors();
    }
}
