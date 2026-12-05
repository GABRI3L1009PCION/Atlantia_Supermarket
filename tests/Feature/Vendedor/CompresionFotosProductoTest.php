<?php

namespace Tests\Feature\Vendedor;

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Catalogo\CompresorImagenProducto;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Las fotos de productos se guardan comprimidas en webp para ahorrar disco y cargar rapido.
 */
class CompresionFotosProductoTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_foto_del_producto_se_guarda_en_webp_y_reducida(): void
    {
        Storage::fake('public');
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('vendedor');
        Vendor::factory()->approved()->create(['user_id' => $user->id]);
        $categoria = Categoria::query()->create(['nombre' => 'Abarrotes', 'slug' => 'abarrotes', 'orden' => 1, 'is_active' => true]);
        $foto = $this->fotoDeCelular(3000, 2000);

        $this->actingAs($user)->post(route('vendedor.productos.store'), [
            'categoria_id' => $categoria->id,
            'nombre' => 'Arroz blanco 5 lb',
            'unidad_medida' => 'unidad',
            'precio_sin_iva' => '0',
            'precio_base' => '45',
            'stock_actual' => 10,
            'stock_minimo' => 1,
            'stock_maximo' => 50,
            'is_active' => '1',
            'visible_catalogo' => '1',
            'requiere_refrigeracion' => '0',
            'imagenes' => [$foto],
        ])->assertSessionHasNoErrors();

        $ruta = Producto::query()->where('nombre', 'Arroz blanco 5 lb')->firstOrFail()->imagenes()->value('path');

        $this->assertStringEndsWith('.webp', $ruta);
        Storage::disk('public')->assertExists($ruta);
        [$ancho, $alto] = getimagesizefromstring(Storage::disk('public')->get($ruta));
        $this->assertSame([1600, 1067], [$ancho, $alto]);
        $this->assertLessThan($foto->getSize(), Storage::disk('public')->size($ruta));
    }

    public function test_si_el_archivo_no_es_una_imagen_legible_no_devuelve_nada(): void
    {
        $this->assertNull(app(CompresorImagenProducto::class)->comprimir('no es una imagen'));
    }

    /**
     * Foto grande con ruido, parecida a una de celular.
     */
    private function fotoDeCelular(int $ancho, int $alto): UploadedFile
    {
        $imagen = imagecreatetruecolor($ancho, $alto);
        for ($i = 0; $i < 150; $i++) {
            $color = imagecolorallocate($imagen, random_int(0, 255), random_int(0, 255), random_int(0, 255));
            imagefilledrectangle($imagen, random_int(0, $ancho), random_int(0, $alto), random_int(0, $ancho), random_int(0, $alto), $color);
        }

        $ruta = tempnam(sys_get_temp_dir(), 'foto').'.jpg';
        imagejpeg($imagen, $ruta, 95);
        imagedestroy($imagen);

        return new UploadedFile($ruta, 'foto.jpg', 'image/jpeg', null, true);
    }
}
