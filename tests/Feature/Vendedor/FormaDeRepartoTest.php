<?php

namespace Tests\Feature\Vendedor;

use App\Enums\EstadoPedido;
use App\Livewire\Checkout\FormularioPago;
use App\Models\Cliente\Direccion;
use App\Models\CuentaBancaria;
use App\Models\DeliveryZone;
use App\Models\Payment;
use App\Models\PaymentSplit;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Geolocalizacion\DeliveryCoverageService;
use App\Services\Vendedores\LiquidacionesVendedorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Cada tienda elige cómo reparte: ella misma (gratis o cobrando) o con repartidor de Atlantia.
 */
class FormaDeRepartoTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_tienda_nueva_debe_elegir_su_forma_de_reparto_antes_de_usar_el_panel(): void
    {
        $vendor = $this->tienda(null);

        $this->actingAs($vendor->user)->get(route('vendedor.productos.index'))
            ->assertRedirect(route('vendedor.zonas-entrega.index'));
        $this->actingAs($vendor->user)->get(route('vendedor.zonas-entrega.index'))
            ->assertOk()
            ->assertSee('¿Cómo entregas tus pedidos?')
            ->assertSee('Repartidor de Atlantia Store');

        $this->actingAs($vendor->user)->put(route('vendedor.reparto.update'), ['modo_entrega' => Vendor::ENTREGA_PROPIA_GRATIS])
            ->assertSessionHasNoErrors();

        $this->assertSame(Vendor::ENTREGA_PROPIA_GRATIS, $vendor->fresh()->modo_entrega);
        $this->actingAs($vendor->user)->get(route('vendedor.productos.index'))->assertOk();
    }

    public function test_el_envio_depende_de_la_forma_de_reparto(): void
    {
        $zona = $this->zona();
        $direccion = $this->direccion();
        $costo = app(DeliveryCoverageService::class);

        $atlantia = $this->tienda(Vendor::ENTREGA_ATLANTIA);
        $gratis = $this->tienda(Vendor::ENTREGA_PROPIA_GRATIS);
        $cobra = $this->tienda(Vendor::ENTREGA_PROPIA_COBRO);

        $this->actingAs($cobra->user)->put(route('vendedor.zonas-entrega.sync'), [
            'zonas' => [['delivery_zone_id' => $zona->id, 'costo_override' => 18, 'tiempo_estimado_min' => 30, 'activa' => '1']],
        ])->assertSessionHasNoErrors();
        $this->actingAs($atlantia->user)->put(route('vendedor.zonas-entrega.sync'), [
            'zonas' => [['delivery_zone_id' => $zona->id, 'costo_override' => 5, 'tiempo_estimado_min' => 30, 'activa' => '1']],
        ]);

        $this->assertSame(35.0, $costo->deliveryCostForVendor($direccion, $atlantia->id), 'Con Atlantia rige la tarifa fija aunque intente cambiarla.');
        $this->assertSame(0.0, $costo->deliveryCostForVendor($direccion, $gratis->id));
        $this->assertSame(18.0, $costo->deliveryCostForVendor($direccion, $cobra->id));
    }

    public function test_la_tienda_que_reparte_entrega_y_el_efectivo_queda_como_comision_por_pagar(): void
    {
        $vendor = $this->tienda(Vendor::ENTREGA_PROPIA_COBRO);
        $padre = Pedido::factory()->create(['vendor_id' => null, 'total' => 120, 'envio' => 20, 'metodo_pago' => 'efectivo']);
        $pedido = Pedido::factory()->create([
            'vendor_id' => $vendor->id,
            'pedido_padre_id' => $padre->id,
            'cliente_id' => $padre->cliente_id,
            'total' => 120,
            'envio' => 20,
            'metodo_pago' => 'efectivo',
            'estado_pago' => 'pendiente',
            'estado' => EstadoPedido::ListoParaEntrega->value,
            'reparto_por' => 'vendedor',
            'tipo_entrega' => 'domicilio',
        ]);
        $payment = Payment::query()->create(['uuid' => (string) Str::uuid(), 'pedido_id' => $padre->id, 'metodo' => 'efectivo', 'monto' => 120, 'estado' => 'pendiente']);
        /* Productos Q100 con 7 % de comision (Q7) + su envio de Q20 sin comision. */
        $split = PaymentSplit::query()->create([
            'payment_id' => $payment->id, 'vendor_id' => $vendor->id, 'pedido_id' => $pedido->id,
            'monto_bruto' => 120, 'comision_atlantia' => 7, 'comision_pasarela' => 0,
            'monto_neto_vendedor' => 113, 'estado' => 'pendiente',
        ]);

        $this->actingAs($vendor->user)->patch(route('vendedor.pedidos.estado', $pedido), ['estado' => 'en_ruta'])->assertSessionHasNoErrors();
        $this->actingAs($vendor->user)->patch(route('vendedor.pedidos.estado', $pedido), ['estado' => 'entregado'])->assertSessionHasNoErrors();

        $this->assertSame(EstadoPedido::Entregado->value, $pedido->fresh()->estadoValor());
        $this->assertSame('pagado', $pedido->fresh()->estadoPagoValor());
        $this->assertTrue($split->fresh()->cobrado_por_vendedor);
        $this->assertEquals(-7.0, (float) $split->fresh()->monto_neto_vendedor);

        $resumen = app(LiquidacionesVendedorService::class)->resumen($vendor);
        $this->assertEquals(-7.0, $resumen['disponible']['neto']);
        $this->actingAs($vendor->user)->get(route('vendedor.pagos.index'))
            ->assertOk()
            ->assertSee('Debes Q 7.00 de comisiones');
    }

    public function test_las_cuentas_bancarias_se_configuran_en_el_panel_y_aparecen_al_pagar(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->admin()->create();
        $admin->assignRole('super_admin');

        Livewire::test(FormularioPago::class)->assertSet('metodos', ['efectivo', 'tarjeta']);

        $this->actingAs($admin)->post(route('admin.cuentas-bancarias.store'), [
            'banco' => 'Banrural',
            'tipo' => 'monetaria',
            'numero' => '3000-123456-7',
            'titular' => 'Atlantia Store',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cuentas_bancarias', ['banco' => 'Banrural', 'activa' => true]);
        $this->actingAs($admin)->get(route('admin.cuentas-bancarias.index'))->assertOk()->assertSee('3000-123456-7');

        Livewire::test(FormularioPago::class)
            ->assertSet('metodos', ['efectivo', 'transferencia', 'tarjeta'])
            ->set('metodoPago', 'transferencia')
            ->assertSee('3000-123456-7')
            ->assertSee('Transferencia o depósito');

        $cuenta = CuentaBancaria::query()->firstOrFail();
        $this->actingAs($admin)->put(route('admin.cuentas-bancarias.update', $cuenta), [
            'banco' => 'Banrural', 'tipo' => 'monetaria', 'numero' => '3000-123456-7', 'titular' => 'Atlantia Store',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($cuenta->fresh()->activa, 'Sin la casilla marcada la cuenta queda inactiva.');
    }

    public function test_un_admin_que_no_es_dueno_no_ve_las_cuentas(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->admin()->create();
        $admin->syncRoles(['admin']);

        $this->actingAs($admin)->get(route('admin.cuentas-bancarias.index'))->assertForbidden();
    }

    private function tienda(?string $modo): Vendor
    {
        Role::findOrCreate('vendedor', 'web');
        $vendor = Vendor::factory()->approved()->create(['modo_entrega' => $modo, 'commission_percentage' => 7]);
        $vendor->user->assignRole('vendedor');

        return $vendor;
    }

    private function zona(): DeliveryZone
    {
        return DeliveryZone::query()->create([
            'uuid' => (string) Str::uuid(),
            'nombre' => 'Puerto Barrios centro',
            'slug' => 'puerto-barrios-centro',
            'municipio' => 'Puerto Barrios',
            'costo_base' => 35,
            'pago_repartidor' => 30,
            'activa' => true,
        ]);
    }

    private function direccion(): Direccion
    {
        $cliente = User::factory()->cliente()->create();

        return Direccion::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $cliente->id,
            'alias' => 'Casa',
            'nombre_contacto' => $cliente->name,
            'telefono_contacto' => '+502 5512-3344',
            'municipio' => 'Puerto Barrios',
            'zona_o_barrio' => 'Centro',
            'direccion_linea_1' => '5a avenida 12-45',
            'es_principal' => true,
            'activa' => true,
        ]);
    }
}
