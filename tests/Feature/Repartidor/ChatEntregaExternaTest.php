<?php

namespace Tests\Feature\Repartidor;

use App\Models\ExternalDeliveryOrder;
use App\Models\MensajeEntrega;
use App\Models\User;
use App\Notifications\MensajeEntregaNotification;
use App\Services\Repartidores\DeliveryOfferService;
use App\Services\Repartidores\ExternalDeliveryOrderService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Chat de los envíos de tiendas online: el cliente no tiene cuenta y entra con su enlace secreto.
 */
class ChatEntregaExternaTest extends TestCase
{
    use RefreshDatabase;

    private User $repartidor;

    private ExternalDeliveryOrder $orden;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->repartidor = User::factory()->repartidor()->create(['name' => 'Luis Morales']);
        $this->repartidor->assignRole('repartidor');

        $this->orden = app(ExternalDeliveryOrderService::class)->create([
            'source_channel' => 'shopify',
            'external_reference' => 'SHOP-2001',
            'store_name' => 'Tienda Online Norte',
            'pickup_address' => 'Centro comercial, local 8',
            'customer_name' => 'Pedro Aguilar',
            'customer_phone' => '+502 5512-1122',
            'delivery_address' => 'Barrio El Centro',
            'payment_method' => 'cash',
            'amount_to_collect' => 150,
            'courier_earning' => 30,
        ]);
        $ofertas = app(DeliveryOfferService::class);
        $ofertas->accept($ofertas->createForExternal($this->orden, $this->repartidor, ['estimated_gain' => 30]), $this->repartidor);
        $this->orden->refresh();
    }

    public function test_el_envio_nace_con_un_enlace_secreto_para_el_cliente(): void
    {
        $this->assertSame(40, strlen((string) $this->orden->enlace_cliente));

        $this->get($this->orden->urlCliente())
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Tu pedido de Tienda Online Norte')
            ->assertSee((string) $this->orden->confirmation_code)
            ->assertSee('Pagas al recibir: Q 150.00')
            ->assertSee('Chat con Luis')
            ->assertSee('data-chat-entrega', false);

        $this->get('/envio/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_el_cliente_sin_cuenta_y_el_repartidor_se_escriben(): void
    {
        $enlace = $this->orden->enlace_cliente;

        $this->postJson(route('envios.chat.store', $enlace), ['texto' => '¿Cuánto te falta?'])
            ->assertCreated()
            ->assertJsonPath('mensaje.mio', true);

        $this->assertSame(1, $this->repartidor->unreadNotifications()->where('type', MensajeEntregaNotification::class)->count());

        $this->actingAs($this->repartidor)
            ->getJson(route('repartidor.externas.chat.index', $this->orden))
            ->assertOk()
            ->assertJsonPath('mensajes.0.texto', '¿Cuánto te falta?')
            ->assertJsonPath('mensajes.0.mio', false);

        $this->assertSame(0, $this->repartidor->fresh()->unreadNotifications()->where('type', MensajeEntregaNotification::class)->count());

        $this->actingAs($this->repartidor)
            ->postJson(route('repartidor.externas.chat.store', $this->orden), ['texto' => 'Voy en camino.'])
            ->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->getJson(route('envios.chat.index', $enlace))
            ->assertOk()
            ->assertJsonCount(2, 'mensajes')
            ->assertJsonPath('mensajes.1.texto', 'Voy en camino.')
            ->assertJsonPath('mensajes.1.mio', false);

        $this->assertNull(MensajeEntrega::query()->where('rol', 'cliente')->value('autor_id'));
    }

    public function test_el_repartidor_ve_el_chat_y_no_el_whatsapp_del_cliente(): void
    {
        $this->actingAs($this->repartidor)
            ->get(route('repartidor.externas.show', $this->orden))
            ->assertOk()
            ->assertSee('data-chat-entrega', false)
            ->assertSee('Escribir al cliente')
            ->assertDontSee('wa.me/502', false);
    }

    public function test_otro_repartidor_no_puede_usar_el_chat(): void
    {
        $otro = User::factory()->repartidor()->create();
        $otro->assignRole('repartidor');

        $this->actingAs($otro)->getJson(route('repartidor.externas.chat.index', $this->orden))->assertForbidden();
        $this->actingAs($otro)->postJson(route('repartidor.externas.chat.store', $this->orden), ['texto' => 'Hola'])->assertForbidden();
    }

    public function test_el_administrador_ve_el_enlace_para_enviarlo_al_cliente(): void
    {
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->get(route('admin.entregas-externas.show', $this->orden))
            ->assertOk()
            ->assertSee('Enlace para el cliente')
            ->assertSee($this->orden->urlCliente(), false)
            ->assertSee('wa.me/50255121122', false);
    }

    public function test_al_entregar_el_chat_se_cierra(): void
    {
        $this->orden->update(['status' => 'delivered']);

        $this->postJson(route('envios.chat.store', $this->orden->enlace_cliente), ['texto' => 'Hola'])
            ->assertUnprocessable();
    }
}
