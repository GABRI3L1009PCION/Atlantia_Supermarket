<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\Auth\PasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use Throwable;

/**
 * Controlador para restablecer passwords.
 */
class ResetPasswordController extends Controller
{
    /**
     * Crea una instancia del controlador.
     */
    public function __construct(private readonly PasswordResetService $passwordResetService) {}

    /**
     * Muestra el formulario de nuevo password.
     */
    public function create(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    /**
     * Actualiza el password del usuario.
     */
    public function store(ResetPasswordRequest $request): RedirectResponse
    {
        try {
            $estado = $this->passwordResetService->resetPassword($request->validated());

            if ($estado !== Password::PASSWORD_RESET) {
                return back()->withInput($request->only('email'))->with('error', __($estado));
            }

            return redirect()->route('login')->with('success', __($estado));
        } catch (Throwable) {
            return back()->withInput($request->only('email'))->with('error', 'No fue posible cambiar la contraseña. Vuelve a intentarlo.');
        }
    }
}
