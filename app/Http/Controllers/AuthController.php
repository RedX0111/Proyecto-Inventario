<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Redirige al usuario autenticado según su rol institucional.
     */
    protected function redirectByRole(Usuario $user)
    {
        $rolNombre = strtoupper(trim((string) DB::table('bd_roles')
            ->where('rol_id', $user->rol_id)
            ->value('rol_nombre')));

        if ($user->rol_id == 1 || $rolNombre === 'ADMINISTRADOR') {
            return redirect()->route('admin.dashboard');
        }

        if ($user->rol_id == 2 || in_array($rolNombre, ['OPERADOR', 'AUDITOR_LIMPIEZA'], true)) {
            return redirect()->route('auditoria.padron');
        }

        return redirect()->route('auditoria.padron');
    }

    /**
     * Muestra la vista del formulario de login.
     */
    public function showLoginForm()
    {
        if (Auth::check()) {
            return $this->redirectByRole(Auth::user());
        }

        return view('auth.login');
    }

    /**
     * Procesa credenciales por DNI o correo electrónico y contraseña cifrada Bcrypt (RF-01, RNF-02, CP-01).
     */
    public function login(LoginRequest $request)
    {
        $credencial = trim((string) $request->input('usu_dni'));

        // Buscar usuario de forma parametrizada por DNI exacto o correo electrónico insensible a mayúsculas
        $user = Usuario::where('usu_dni', $credencial)
            ->orWhereRaw('LOWER(usu_correo) = ?', [mb_strtolower($credencial, 'UTF-8')])
            ->first();

        if (!$user || !Hash::check($request->input('password'), $user->password)) {
            return back()
                ->withErrors(['usu_dni' => 'Credenciales inválidas. Verifica tu DNI/correo y contraseña.'])
                ->onlyInput('usu_dni');
        }

        if ((int) $user->usu_activo !== 1) {
            return back()
                ->withErrors(['usu_dni' => 'La cuenta de usuario se encuentra inactiva. Contacta al administrador.'])
                ->onlyInput('usu_dni');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return $this->redirectByRole($user);
    }

    /**
     * Cierra la sesión activa del usuario.
     */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
