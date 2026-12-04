<?php

namespace App\Http\Middleware;

use App\Services\Antifraude\TurnstileService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige el desafio de Cloudflare Turnstile en formularios publicos (login, registro, etc.).
 */
class VerificarTurnstile
{
    public function __construct(private readonly TurnstileService $turnstile) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->turnstile->verificar($request->input('cf-turnstile-response'), $request->ip())) {
            return back()
                ->withErrors(['turnstile' => 'No pudimos confirmar que eres una persona. Espera a que aparezca la verificación y vuelve a intentar.'])
                ->withInput($request->except(['password', 'password_confirmation', 'cf-turnstile-response']));
        }

        return $next($request);
    }
}
