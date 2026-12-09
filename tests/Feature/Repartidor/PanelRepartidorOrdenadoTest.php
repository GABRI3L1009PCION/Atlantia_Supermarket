<?php

namespace Tests\Feature\Repartidor;

use App\Models\CourierProfile;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * El panel del repartidor se ve igual en todas sus pantallas, no muestra datos inventados
 * y deja poner una foto de perfil.
 */
class PanelRepartidorOrdenadoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_todas_las_pantallas_tienen_el_mismo_menu_inferior(): void
    {
        $repartidor = $this->crearRepartidor();

        foreach (['repartidor.dashboard', 'repartidor.pedidos.index', 'repartidor.externas.index', 'repartidor.ganancias.index', 'repartidor.historial.index', 'repartidor.soporte.index', 'repartidor.perfil.edit', 'repartidor.rutas.index'] as $ruta) {
            $respuesta = $this->actingAs($repartidor)->get(route($ruta))->assertOk();

            $this->assertSame(1, substr_count($respuesta->getContent(), 'data-menu-repartidor'), "Menú inferior en {$ruta}");
            $respuesta->assertSee('href="'.route('repartidor.perfil.edit').'"', false);
        }
    }

    public function test_el_inicio_no_muestra_bonos_ni_zonas_inventadas(): void
    {
        $repartidor = $this->crearRepartidor();

        $this->actingAs($repartidor)->get(route('repartidor.dashboard'))
            ->assertOk()
            ->assertSee('Pedidos de tiendas online')
            ->assertDontSee('Bono hora pico')
            ->assertDontSee('Zonas con alta demanda')
            ->assertDontSee('Ver mapa completo');

        $this->actingAs($repartidor)->get(route('repartidor.soporte.index'))
            ->assertOk()
            ->assertDontSee('Seguro activo')
            ->assertDontSee('Cobertura de seguro');
    }

    public function test_las_entregas_muestran_acceso_a_tiendas_online(): void
    {
        $repartidor = $this->crearRepartidor();

        $this->actingAs($repartidor)->get(route('repartidor.pedidos.index'))
            ->assertOk()
            ->assertSee('data-pestanas-entregas', false)
            ->assertSee('href="'.route('repartidor.externas.index').'"', false);
    }

    public function test_el_repartidor_sube_cambia_y_quita_su_foto(): void
    {
        Storage::fake('public');
        $repartidor = $this->crearRepartidor();

        $this->actingAs($repartidor)
            ->post(route('repartidor.perfil.foto.update'), ['foto' => UploadedFile::fake()->image('yo.jpg', 600, 600)])
            ->assertSessionHasNoErrors();

        $primera = CourierProfile::query()->where('user_id', $repartidor->id)->value('photo_path');
        $this->assertNotNull($primera);
        Storage::disk('public')->assertExists($primera);

        $this->actingAs($repartidor)->get(route('repartidor.perfil.edit'))->assertSee('data-foto-perfil', false);

        $this->actingAs($repartidor)
            ->post(route('repartidor.perfil.foto.update'), ['foto' => UploadedFile::fake()->image('nueva.png', 400, 400)])
            ->assertSessionHasNoErrors();

        $segunda = CourierProfile::query()->where('user_id', $repartidor->id)->value('photo_path');
        $this->assertNotSame($primera, $segunda);
        Storage::disk('public')->assertMissing($primera);

        $this->actingAs($repartidor)->delete(route('repartidor.perfil.foto.destroy'));

        $this->assertNull(CourierProfile::query()->where('user_id', $repartidor->id)->value('photo_path'));
        Storage::disk('public')->assertMissing($segunda);
    }

    public function test_la_foto_debe_ser_una_imagen(): void
    {
        Storage::fake('public');
        $repartidor = $this->crearRepartidor();

        $this->actingAs($repartidor)
            ->post(route('repartidor.perfil.foto.update'), ['foto' => UploadedFile::fake()->create('virus.pdf', 100, 'application/pdf')])
            ->assertSessionHasErrors('foto');
    }

    private function crearRepartidor(): User
    {
        $user = User::factory()->repartidor()->create();
        $user->assignRole('repartidor');

        return $user;
    }
}
