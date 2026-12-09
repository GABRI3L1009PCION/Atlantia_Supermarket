<?php

namespace Tests\Feature\Repartidor;

use App\Enums\EstadoPedido;
use App\Models\Cliente\Direccion;
use App\Models\DeliveryRoute;
use App\Models\MensajeEntrega;
use App\Models\Pedido;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\MensajeEntregaNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Chat interno entre el cliente y el repartidor de una entrega.
 */
class ChatEntregaTest extends TestCase
{
    use RefreshDatabase;

    private User $cliente;

    private User $repartidor;

    private Pedido $pedido;

    private DeliveryRoute $ruta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->crearEntrega();
    }

    public function test_el_cliente_y_el_repartidor_se_escriben(): void
    {
        $this->actingAs($this->repartidor)
            ->postJson(route('repartidor.pedidos.chat.store', $this->pedido), ['texto' => 'Ya llegué.'])
            ->assertCreated()
            ->assertJsonPath('mensaje.mio', true)
            ->assertJsonPath('mensaje.texto', 'Ya llegué.');

        $this->actingAs($this->cliente)
            ->getJson(route('cliente.pedidos.chat.index', [$this->pedido, $this->ruta]))
            ->assertOk()
            ->assertJsonPath('abierto', true)
            ->assertJsonPath('mensajes.0.texto', 'Ya llegué.')
            ->assertJsonPath('mensajes.0.mio', false);

        $this->assertNotNull(MensajeEntrega::query()->first()->leido_at);

        $this->actingAs($this->cliente)
            ->postJson(route('cliente.pedidos.chat.store', [$this->pedido, $this->ruta]), ['texto' => 'Ya salgo.'])
            ->assertCreated();

        $primero = MensajeEntrega::query()->orderBy('id')->value('id');
        $this->actingAs($this->repartidor)
            ->getJson(route('repartidor.pedidos.chat.index', $this->pedido).'?despues_de='.$primero)
            ->assertOk()
            ->assertJsonCount(1, 'mensajes')
            ->assertJsonPath('mensajes.0.texto', 'Ya salgo.');
    }

    public function test_el_chat_aparece_en_las_dos_pantallas_sin_mostrar_whatsapp(): void
    {
        $this->actingAs($this->cliente)->get(route('cliente.pedidos.show', $this->pedido))
            ->assertOk()
            ->assertSee('data-chat-entrega', false)
            ->assertSee('¿Cuánto te falta?');

        $this->actingAs($this->repartidor)->get(route('repartidor.pedidos.show', $this->pedido))
            ->assertOk()
            ->assertSee('data-chat-entrega', false)
            ->assertSee('Estoy afuera.')
            ->assertDontSee('wa.me/502', false);
    }

    public function test_avisa_una_sola_vez_hasta_que_abren_el_chat(): void
    {
        foreach (['Voy en camino.', 'Ya llegué.', 'Estoy afuera.'] as $texto) {
            $this->actingAs($this->repartidor)->postJson(route('repartidor.pedidos.chat.store', $this->pedido), ['texto' => $texto])->assertCreated();
        }

        $this->assertSame(1, $this->cliente->unreadNotifications()->where('type', MensajeEntregaNotification::class)->count());

        $this->actingAs($this->cliente)->getJson(route('cliente.pedidos.chat.index', [$this->pedido, $this->ruta]))->assertOk();

        $this->assertSame(0, $this->cliente->fresh()->unreadNotifications()->where('type', MensajeEntregaNotification::class)->count());
    }

    public function test_al_terminar_la_entrega_el_chat_queda_solo_para_leer(): void
    {
        $this->ruta->update(['estado' => 'completada']);

        $this->actingAs($this->repartidor)
            ->postJson(route('repartidor.pedidos.chat.store', $this->pedido), ['texto' => 'Hola'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('texto');

        $this->actingAs($this->cliente)
            ->getJson(route('cliente.pedidos.chat.index', [$this->pedido, $this->ruta]))
            ->assertOk()
            ->assertJsonPath('abierto', false);
    }

    public function test_nadie_mas_puede_leer_ni_escribir(): void
    {
        $otroCliente = User::factory()->cliente()->create();
        $otroCliente->assignRole('cliente');
        $otroRepartidor = User::factory()->repartidor()->create();
        $otroRepartidor->assignRole('repartidor');

        $this->actingAs($otroCliente)
            ->getJson(route('cliente.pedidos.chat.index', [$this->pedido, $this->ruta]))
            ->assertForbidden();

        $this->actingAs($otroRepartidor)
            ->postJson(route('repartidor.pedidos.chat.store', $this->pedido), ['texto' => 'Hola'])
            ->assertForbidden();

        $this->assertSame(0, MensajeEntrega::query()->count());
    }

    public function test_el_mensaje_no_puede_ir_vacio_ni_ser_muy_largo(): void
    {
        $url = route('repartidor.pedidos.chat.store', $this->pedido);

        $this->actingAs($this->repartidor)->postJson($url, ['texto' => ''])->assertJsonValidationErrors('texto');
        $this->actingAs($this->repartidor)->postJson($url, ['texto' => str_repeat('a', 501)])->assertJsonValidationErrors('texto');
    }

    private function crearEntrega(): void
    {
        $this->cliente = User::factory()->cliente()->create(['name' => 'Ana Castillo']);
        $this->cliente->assignRole('cliente');
        $this->repartidor = User::factory()->repartidor()->create(['name' => 'Luis Morales']);
        $this->repartidor->assignRole('repartidor');
        $vendedor = User::factory()->vendedor()->create();
        $vendedor->assignRole('vendedor');
        $vendor = Vendor::factory()->approved()->create(['user_id' => $vendedor->id, 'business_name' => 'Tienda Centro']);

        $direccion = Direccion::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $this->cliente->id,
            'alias' => 'Casa',
            'nombre_contacto' => $this->cliente->name,
            'telefono_contacto' => '+502 5512-3344',
            'municipio' => 'Puerto Barrios',
            'zona_o_barrio' => 'Centro',
            'direccion_linea_1' => '5a avenida 12-45',
            'es_principal' => true,
            'activa' => true,
        ]);

        $this->pedido = Pedido::factory()->create([
            'cliente_id' => $this->cliente->id,
            'vendor_id' => $vendor->id,
            'direccion_id' => $direccion->id,
            'estado' => EstadoPedido::EnRuta->value,
            'metodo_pago' => 'efectivo',
            'estado_pago' => 'pendiente',
        ]);

        $this->ruta = DeliveryRoute::query()->create([
            'uuid' => (string) Str::uuid(),
            'pedido_id' => $this->pedido->id,
            'repartidor_id' => $this->repartidor->id,
            'source_type' => 'entrepreneurs',
            'pickup_name' => $vendor->business_name,
            'estado' => 'iniciada',
            'asignada_at' => now(),
            'aceptada_at' => now(),
            'picked_up_at' => now(),
            'estimated_earning' => 20,
            'payment_method' => 'efectivo',
        ]);
    }
}
