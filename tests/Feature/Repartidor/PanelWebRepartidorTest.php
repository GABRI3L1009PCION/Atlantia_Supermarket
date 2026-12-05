<?php

namespace Tests\Feature\Repartidor;

use App\Enums\EstadoPedido;
use App\Models\Cliente\Direccion;
use App\Models\CourierSupportTicket;
use App\Models\DeliveryRoute;
use App\Models\ExternalDeliveryOrder;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Repartidores\DeliveryOfferService;
use App\Services\Repartidores\ExternalDeliveryOrderService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Recorre el panel web del repartidor como lo usaria una persona: abrir cada pantalla
 * y completar entregas con los mismos formularios que muestran las vistas.
 */
class PanelWebRepartidorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_todas_las_pantallas_del_panel_abren_con_datos(): void
    {
        $repartidor = $this->crearRepartidor();
        [$pedido, $ruta] = $this->crearPedidoAsignado($repartidor);
        $externa = $this->crearEntregaExterna($repartidor);

        $paginas = [
            route('repartidor.dashboard'),
            route('repartidor.pedidos.index'),
            route('repartidor.pedidos.show', $pedido),
            route('repartidor.rutas.index'),
            route('repartidor.historial.index'),
            route('repartidor.ganancias.index'),
            route('repartidor.soporte.index'),
            route('repartidor.perfil.edit'),
            route('repartidor.externas.index'),
            route('repartidor.externas.show', $externa),
        ];

        foreach ($paginas as $pagina) {
            $this->actingAs($repartidor)->get($pagina)->assertOk();
        }

        $this->actingAs($repartidor)->get(route('repartidor.rutas.index'))->assertSee($pedido->numero_pedido);
        $this->actingAs($repartidor)->get(route('repartidor.rutas.show', $ruta))
            ->assertRedirect(route('repartidor.pedidos.show', $pedido));
    }

    public function test_el_panel_envia_la_ubicacion_cuando_el_repartidor_esta_conectado(): void
    {
        $repartidor = $this->crearRepartidor();

        $this->actingAs($repartidor)->patch(route('repartidor.estado.disponibilidad'), [
            'availability_status' => 'available',
            'service_scope' => 'internal',
            'vehicle_type' => 'moto',
        ]);

        $this->actingAs($repartidor)->get(route('repartidor.dashboard'))
            ->assertSee(json_encode(route('repartidor.gps.store')), false);

        $this->actingAs($repartidor)->postJson(route('repartidor.gps.store'), [
            'latitude' => 15.7309,
            'longitude' => -88.5944,
            'accuracy_meters' => 12.5,
            'estado' => 'disponible',
        ])->assertCreated();

        $this->assertDatabaseHas('market_courier_statuses', ['repartidor_id' => $repartidor->id, 'estado' => 'disponible']);
    }

    public function test_el_formulario_de_entrega_pide_referencia_para_pos(): void
    {
        $repartidor = $this->crearRepartidor();
        [$pedido, $ruta] = $this->crearPedidoAsignado($repartidor);
        $pedido->update(['metodo_pago' => 'tarjeta', 'estado' => EstadoPedido::EnRuta->value]);
        $ruta->update(['estado' => 'iniciada', 'aceptada_at' => now(), 'picked_up_at' => now(), 'arrived_customer_at' => now(), 'confirmation_code' => '4321']);

        $this->actingAs($repartidor)->get(route('repartidor.pedidos.show', $pedido))
            ->assertSee('name="collection_reference"', false)
            ->assertSee('name="collection_confirmed"', false);

        $this->actingAs($repartidor)->from(route('repartidor.pedidos.show', $pedido))->patch(route('repartidor.pedidos.deliver', $pedido), [
            'confirmation_code' => '4321',
            'collection_confirmed' => '1',
            'collection_reference' => 'AUT-778899',
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(EstadoPedido::Entregado->value, $pedido->fresh()->estadoValor());
    }

    public function test_entrega_en_efectivo_completa_desde_el_panel_web(): void
    {
        $repartidor = $this->crearRepartidor();
        [$pedido, $ruta] = $this->crearPedidoAsignado($repartidor);
        $detalle = route('repartidor.pedidos.show', $pedido);

        $this->actingAs($repartidor)->from($detalle)->patch(route('repartidor.pedidos.accept', $pedido))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->actingAs($repartidor)->from($detalle)->patch(route('repartidor.pedidos.arrived-pickup', $pedido))->assertSessionHasNoErrors()->assertSessionMissing('error');

        $pedido->update(['estado' => EstadoPedido::ListoParaEntrega->value]);

        $this->actingAs($repartidor)->from($detalle)->patch(route('repartidor.pedidos.pickup', $pedido))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->actingAs($repartidor)->from($detalle)->patch(route('repartidor.pedidos.arrived-customer', $pedido))->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->actingAs($repartidor)->get($detalle)
            ->assertOk()
            ->assertSee('name="collection_confirmed"', false);

        $this->actingAs($repartidor)->from($detalle)->patch(route('repartidor.pedidos.deliver', $pedido), [
            'confirmation_code' => $ruta->fresh()->confirmation_code,
            'collection_confirmed' => '1',
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(EstadoPedido::Entregado->value, $pedido->fresh()->estadoValor());
        $this->assertSame('pagado', $pedido->fresh()->estadoPagoValor());
    }

    public function test_entrega_externa_completa_desde_el_panel_web(): void
    {
        $repartidor = $this->crearRepartidor();
        $orden = $this->crearEntregaExterna($repartidor);
        $detalle = route('repartidor.externas.show', $orden);

        foreach (['arrived-pickup', 'picked-up', 'arrived-customer'] as $accion) {
            $this->actingAs($repartidor)->from($detalle)
                ->patch(route('repartidor.externas.'.$accion, $orden))
                ->assertSessionHasNoErrors()->assertSessionMissing('error');
        }

        $this->actingAs($repartidor)->from($detalle)->patch(route('repartidor.externas.deliver', $orden), [
            'confirmation_code' => $orden->fresh()->confirmation_code,
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame('delivered', $orden->fresh()->status);
    }

    public function test_soporte_emergencia_cuenta_bancaria_e_incidencia(): void
    {
        $repartidor = $this->crearRepartidor();
        [$pedido] = $this->crearPedidoAsignado($repartidor);

        $this->actingAs($repartidor)->from(route('repartidor.soporte.index'))->post(route('repartidor.soporte.tickets.store'), [
            'type' => 'app_issue',
            'message' => 'No carga el mapa.',
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $ticket = CourierSupportTicket::query()->where('user_id', $repartidor->id)->firstOrFail();

        $this->actingAs($repartidor)->from(route('repartidor.soporte.index'))
            ->post(route('repartidor.soporte.tickets.reply', $ticket), ['message' => 'Sigue igual.'])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->actingAs($repartidor)->from(route('repartidor.soporte.index'))
            ->patch(route('repartidor.soporte.tickets.status', $ticket), ['status' => 'closed'])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->actingAs($repartidor)->from(route('repartidor.dashboard'))
            ->post(route('repartidor.emergencia.store'), ['message' => 'Llanta pinchada'])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->actingAs($repartidor)->from(route('repartidor.ganancias.index'))->patch(route('repartidor.ganancias.bank-account.update'), [
            'bank_name' => 'Banrural',
            'bank_account_type' => 'monetaria',
            'bank_account_number' => '3000000000',
            'bank_account_holder' => 'Repartidor Prueba',
            'payout_method' => 'transfer',
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->actingAs($repartidor)->from(route('repartidor.pedidos.show', $pedido))->post(route('repartidor.incidencias.store', $pedido), [
            'tipo' => 'cliente_ausente',
            'descripcion' => 'No responde el telefono.',
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame('closed', $ticket->fresh()->status);
    }

    private function crearRepartidor(): User
    {
        $user = User::factory()->repartidor()->create();
        $user->assignRole('repartidor');

        return $user;
    }

    /**
     * @return array{0: Pedido, 1: DeliveryRoute}
     */
    private function crearPedidoAsignado(User $repartidor): array
    {
        $cliente = User::factory()->cliente()->create();
        $cliente->assignRole('cliente');
        $vendedor = User::factory()->vendedor()->create();
        $vendedor->assignRole('vendedor');
        $vendor = Vendor::factory()->approved()->create([
            'user_id' => $vendedor->id,
            'business_name' => 'Tienda Centro',
            'direccion_comercial' => 'Mercado municipal',
            'latitude' => 15.7309,
            'longitude' => -88.5944,
        ]);
        $direccion = Direccion::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $cliente->id,
            'alias' => 'Casa',
            'nombre_contacto' => $cliente->name,
            'telefono_contacto' => '+502 5512-3344',
            'municipio' => 'Puerto Barrios',
            'zona_o_barrio' => 'Centro',
            'direccion_linea_1' => '5a avenida 12-45',
            'latitude' => 15.7409,
            'longitude' => -88.5844,
            'es_principal' => true,
            'activa' => true,
        ]);
        $pedido = Pedido::factory()->create([
            'cliente_id' => $cliente->id,
            'vendor_id' => $vendor->id,
            'direccion_id' => $direccion->id,
            'estado' => EstadoPedido::Confirmado->value,
            'metodo_pago' => 'efectivo',
            'estado_pago' => 'pendiente',
            'envio' => 25,
        ]);
        $ruta = DeliveryRoute::query()->create([
            'uuid' => (string) Str::uuid(),
            'pedido_id' => $pedido->id,
            'repartidor_id' => $repartidor->id,
            'source_type' => 'entrepreneurs',
            'pickup_name' => $vendor->business_name,
            'pickup_address' => $vendor->direccion_comercial,
            'pickup_latitude' => $vendor->latitude,
            'pickup_longitude' => $vendor->longitude,
            'ruta_planificada' => ['stops' => 1],
            'distancia_km' => 3.5,
            'tiempo_estimado_min' => 18,
            'estado' => 'asignada',
            'asignada_at' => now(),
            'estimated_earning' => 20,
            'cash_to_collect' => (float) $pedido->total,
            'payment_method' => 'efectivo',
        ]);

        return [$pedido, $ruta];
    }

    private function crearEntregaExterna(User $repartidor): ExternalDeliveryOrder
    {
        $orden = app(ExternalDeliveryOrderService::class)->create([
            'source_channel' => 'shopify',
            'external_reference' => 'SHOP-2001',
            'store_name' => 'Tienda Online Norte',
            'pickup_address' => 'Centro comercial, local 8',
            'pickup_latitude' => 15.7309,
            'pickup_longitude' => -88.5944,
            'customer_name' => 'Cliente Externo',
            'customer_phone' => '+502 5512-1122',
            'delivery_address' => 'Barrio El Centro',
            'delivery_latitude' => 15.7409,
            'delivery_longitude' => -88.5844,
            'payment_method' => 'card',
            'amount_to_collect' => 0,
            'amount_to_pay_store' => 0,
            'courier_earning' => 30,
        ]);
        $ofertas = app(DeliveryOfferService::class);
        $ofertas->accept($ofertas->createForExternal($orden, $repartidor, ['estimated_gain' => 30]), $repartidor);

        return $orden->fresh();
    }
}
