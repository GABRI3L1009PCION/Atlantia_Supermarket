<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class MensajesEnEspanolTest extends TestCase
{
    use RefreshDatabase;

    public function test_todos_los_mensajes_de_laravel_tienen_traduccion(): void
    {
        $base = base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en');

        foreach (['auth', 'pagination', 'passwords', 'validation'] as $archivo) {
            $ingles = Arr::except(Arr::dot(require "{$base}/{$archivo}.php"), ['attributes', 'custom.attribute-name.rule-name']);
            $espanol = Arr::dot(require lang_path("es/{$archivo}.php"));

            $this->assertSame([], array_keys(array_diff_key($ingles, $espanol)), "Faltan mensajes en lang/es/{$archivo}.php");
        }
    }

    public function test_los_errores_de_formulario_usan_nombres_legibles(): void
    {
        $errores = Validator::make(['password' => 'a', 'password_confirmation' => 'b'], [
            'phone' => 'required',
            'password' => 'confirmed',
        ])->errors();

        $this->assertSame('El campo teléfono es obligatorio.', $errores->first('phone'));
        $this->assertSame('La confirmación del campo contraseña no coincide.', $errores->first('password'));
    }

    public function test_el_correo_para_cambiar_la_contrasena_sale_en_espanol(): void
    {
        $correo = (new ResetPassword('abc'))->toMail(User::factory()->create());
        $html = html_entity_decode((string) $correo->render(), ENT_QUOTES);

        $this->assertSame('Cambia tu contraseña de Atlantia Store', $correo->subject);
        $this->assertStringContainsString('Cambiar contraseña', $html);
        $this->assertStringContainsString('no funciona, copia y pega', $html);

        foreach (['Hello', 'Regards', 'You are receiving', 'trouble clicking', 'rights reserved'] as $ingles) {
            $this->assertStringNotContainsString($ingles, $html);
        }
    }

    public function test_un_enlace_vencido_no_dice_que_la_contrasena_cambio(): void
    {
        $user = User::factory()->create(['password' => 'Rio#Verde84']);

        $this->from('/login')->post(route('password.update'), $this->datos($user, 'invalido'))
            ->assertSessionHas('error', 'El enlace para cambiar la contraseña no es válido o ya venció.')
            ->assertSessionMissing('success');

        $this->assertTrue(Hash::check('Rio#Verde84', $user->fresh()->password));
    }

    public function test_un_enlace_valido_cambia_la_contrasena(): void
    {
        $user = User::factory()->create();

        $this->post(route('password.update'), $this->datos($user, Password::createToken($user)))
            ->assertRedirect(route('login'))
            ->assertSessionHas('success', 'Tu contraseña fue cambiada.');

        $this->assertTrue(Hash::check('Lago#Azul97', $user->fresh()->password));
    }

    /**
     * @return array<string, string>
     */
    private function datos(User $user, string $token): array
    {
        return [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Lago#Azul97',
            'password_confirmation' => 'Lago#Azul97',
        ];
    }
}
