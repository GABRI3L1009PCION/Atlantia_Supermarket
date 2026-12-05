<?php

namespace Tests\Feature\Admin;

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CategoriasAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_page_lists_each_category_with_product_count(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->admin()->create();
        $admin->assignRole('super_admin');
        $producto = Producto::factory()->create();
        $categoria = $producto->categoria;
        $categoria->update(['nombre' => 'Abarrotes Prueba', 'parent_id' => null]);

        $this->actingAs($admin)->get(route('admin.categorias.index'))
            ->assertOk()
            ->assertSee('Categorías')
            ->assertSee('Abarrotes Prueba')
            ->assertSee('Nueva categoría')
            ->assertSee('data-category-card', false)
            ->assertDontSee('Atlantia Supermarket');
    }

    public function test_las_subcategorias_aparecen_en_el_panel_y_se_pueden_editar(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->admin()->create();
        $admin->assignRole('super_admin');
        $padre = Categoria::query()->create(['nombre' => 'Abarrotes', 'slug' => 'abarrotes', 'orden' => 1, 'is_active' => true]);
        $hija = Categoria::query()->create(['nombre' => 'Granos basicos', 'slug' => 'granos-basicos', 'parent_id' => $padre->id, 'orden' => 1, 'is_active' => true]);

        $this->actingAs($admin)->get(route('admin.categorias.index'))
            ->assertOk()
            ->assertSee('Granos basicos')
            ->assertSee('data-subcategory-row', false)
            ->assertSee(route('admin.categorias.update', $hija), false)
            ->assertSee(route('admin.categorias.destroy', $hija), false);
    }

    public function test_el_carrusel_de_inicio_solo_muestra_categorias_principales(): void
    {
        $padre = Categoria::query()->create(['nombre' => 'Abarrotes', 'slug' => 'abarrotes', 'orden' => 1, 'is_active' => true]);
        Categoria::query()->create(['nombre' => 'Granos basicos', 'slug' => 'granos-basicos', 'parent_id' => $padre->id, 'orden' => 1, 'is_active' => true]);

        $this->get(route('catalogo.index'))
            ->assertOk()
            ->assertSee('Abarrotes')
            ->assertDontSee('Granos basicos');
    }
}
