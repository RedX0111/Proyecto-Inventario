<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckRol
{
    public function handle(Request $request, Closure $next, ...$rolesPermitidos)
    {
        $usuario = $request->user();
        if (!$usuario) {
            return redirect()->route('login');
        }

        $rolActual = DB::table('bd_roles')
            ->where('rol_id', $usuario->rol_id)
            ->value('rol_nombre');

        $rolActual = $rolActual ? strtoupper(trim($rolActual)) : 'DESCONOCIDO';
        $rolesNormalizados = array_map(fn ($r) => strtoupper(trim($r)), $rolesPermitidos);

        if (!in_array($rolActual, $rolesNormalizados, true)) {
            abort(403, 'ACCESO DENEGADO: El rol ' . $rolActual . ' no posee autorización para acceder a este módulo.');
        }

        return $next($request);
    }
}
