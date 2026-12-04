<?php

namespace App\Services\Antifraude;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verificacion de Cloudflare Turnstile (anti-bots) contra la API siteverify.
 *
 * Solo se exige cuando hay llave secreta y llave de sitio configuradas: sin ellas los
 * formularios funcionan igual que antes (local, pruebas o mientras se configura).
 */
class TurnstileService
{
    /**
     * Indica si la proteccion esta activa (ambas llaves configuradas).
     */
    public function habilitado(): bool
    {
        return trim((string) config('services.turnstile.secret_key')) !== ''
            && trim((string) config('services.turnstile.site_key')) !== '';
    }

    /**
     * Valida el token que el widget agrega al formulario (cf-turnstile-response).
     */
    public function verificar(?string $token, ?string $ip = null): bool
    {
        if (! $this->habilitado()) {
            return true;
        }

        if ($token === null || trim($token) === '') {
            return false;
        }

        try {
            $response = Http::asForm()
                ->timeout(8)
                ->post((string) config('services.turnstile.verify_url'), array_filter([
                    'secret' => (string) config('services.turnstile.secret_key'),
                    'response' => $token,
                    'remoteip' => $ip,
                ]));

            return $response->successful() && (bool) $response->json('success', false);
        } catch (Throwable $exception) {
            /* Si Cloudflare no responde no se deja pasar: es preferible pedir reintentar. */
            Log::warning('No fue posible verificar Turnstile.', ['error' => $exception->getMessage()]);

            return false;
        }
    }
}
