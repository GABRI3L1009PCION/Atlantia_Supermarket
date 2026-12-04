<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Cloudflare Turnstile protege login, registro, recuperacion y acceso por telefono contra bots.
 */
class TurnstileTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private function activarTurnstile(bool $respuestaCloudflare): void
    {
        config([
            'services.turnstile.site_key' => '0x4AAAAAAA-sitio-prueba',
            'services.turnstile.secret_key' => '0x4AAAAAAA-secreto-prueba',
        ]);

        Http::fake([self::VERIFY_URL => Http::response(['success' => $respuestaCloudflare])]);
    }

    private function crearCliente(): User
    {
        $this->seed(RolePermissionSeeder::class);

        $cliente = User::factory()->create([
            'email' => 'cliente@atlantia.test',
            'password' => 'Atlantia2026!',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $cliente->assignRole('cliente');

        return $cliente;
    }

    public function test_sin_llaves_no_se_muestra_el_widget_y_el_login_funciona_igual(): void
    {
        Http::fake();
        $this->crearCliente();

        $this->get(route('login'))->assertOk()->assertDontSee('cf-turnstile', false);

        $this->post(route('login.store'), [
            'email' => 'cliente@atlantia.test',
            'password' => 'Atlantia2026!',
        ]);

        $this->assertAuthenticated();
        Http::assertNothingSent();
    }

    public function test_con_llaves_los_formularios_muestran_el_widget_y_la_politica_lo_permite(): void
    {
        $this->activarTurnstile(true);

        foreach ([route('login'), route('register'), route('password.request')] as $url) {
            $response = $this->get($url)->assertOk();
            $response->assertSee('class="cf-turnstile"', false);
            $response->assertSee('data-sitekey="0x4AAAAAAA-sitio-prueba"', false);
            $response->assertDontSee('0x4AAAAAAA-secreto-prueba');
            $this->assertStringContainsString('https://challenges.cloudflare.com', (string) $response->headers->get('Content-Security-Policy'));
        }
    }

    public function test_login_sin_token_es_rechazado_sin_consultar_cloudflare(): void
    {
        $this->activarTurnstile(true);
        $this->crearCliente();

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => 'cliente@atlantia.test',
                'password' => 'Atlantia2026!',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('turnstile')
            ->assertSessionMissing('_old_input.password');

        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_login_con_token_rechazado_por_cloudflare_no_entra(): void
    {
        $this->activarTurnstile(false);
        $this->crearCliente();

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => 'cliente@atlantia.test',
                'password' => 'Atlantia2026!',
                'cf-turnstile-response' => 'token-de-bot',
            ])
            ->assertSessionHasErrors('turnstile');

        $this->assertGuest();
    }

    public function test_login_con_token_valido_entra_y_envia_secreto_e_ip_a_cloudflare(): void
    {
        $this->activarTurnstile(true);
        $this->crearCliente();

        $this->post(route('login.store'), [
            'email' => 'cliente@atlantia.test',
            'password' => 'Atlantia2026!',
            'cf-turnstile-response' => 'token-valido',
        ]);

        $this->assertAuthenticated();
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === self::VERIFY_URL
            && $request['secret'] === '0x4AAAAAAA-secreto-prueba'
            && $request['response'] === 'token-valido'
            && $request['remoteip'] === '127.0.0.1');
    }

    public function test_registro_y_recuperacion_tambien_exigen_turnstile(): void
    {
        $this->activarTurnstile(true);

        $this->from(route('register'))
            ->post(route('register.store'), [
                'name' => 'Bot Automatico',
                'email' => 'bot@atlantia.test',
                'password' => 'Atlantia2026!',
                'password_confirmation' => 'Atlantia2026!',
            ])
            ->assertSessionHasErrors('turnstile');
        $this->assertDatabaseMissing('users', ['email' => 'bot@atlantia.test']);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'bot@atlantia.test'])
            ->assertSessionHasErrors('turnstile');
    }

    public function test_si_cloudflare_no_responde_se_pide_reintentar(): void
    {
        config([
            'services.turnstile.site_key' => '0x4AAAAAAA-sitio-prueba',
            'services.turnstile.secret_key' => '0x4AAAAAAA-secreto-prueba',
        ]);
        Http::fake([self::VERIFY_URL => Http::response('error', 500)]);
        $this->crearCliente();

        $this->post(route('login.store'), [
            'email' => 'cliente@atlantia.test',
            'password' => 'Atlantia2026!',
            'cf-turnstile-response' => 'token-valido',
        ])->assertSessionHasErrors('turnstile');

        $this->assertGuest();
    }
}
