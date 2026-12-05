<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\Vendor;
use App\Support\TiendaAtlantia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Las paginas del panel del dueno deben mostrarse con el menu del panel, no con el menu de cliente.
 */
class LayoutPanelAdminTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function paginasDelPanel(): array
    {
        return [
            'precios de planes' => ['admin.precios-planes.index'],
            'planes y publicidad' => ['admin.servicios.index'],
            'datos de mercado' => ['admin.datos-mercado.index'],
            'mensajes' => ['admin.mensajes.index'],
            'denuncias' => ['admin.denuncias.index'],
            'atlantia store' => ['admin.tienda-atlantia.index'],
        ];
    }

    #[DataProvider('paginasDelPanel')]
    public function test_la_pagina_usa_el_menu_del_panel_del_dueno(string $ruta): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->admin()->create();
        $admin->assignRole('super_admin');
        if ($ruta === 'admin.tienda-atlantia.index') {
            Vendor::factory()->create(['slug' => TiendaAtlantia::slug()]);
        }

        $this->actingAs($admin)->get(route($ruta))
            ->assertOk()
            ->assertSee('data-menu-seccion', false)
            ->assertDontSee('Wishlist');
    }
}
