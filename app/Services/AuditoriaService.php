<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AuditoriaService
{
    /**
     * Registra un evento inmutable en aud_bitacora_trazabilidad.
     */
    public function registrar(int $actId, string $accion, string $detalle, ?int $usuId = null): void
    {
        $usuarioId = $usuId ?? Auth::id() ?? DB::table('bd_usuarios')->orderBy('usu_id')->value('usu_id');

        if (!$usuarioId || !$actId) {
            return;
        }

        DB::table('aud_bitacora_trazabilidad')->insert([
            'act_id' => $actId,
            'usu_id' => (int) $usuarioId,
            'aud_accion' => mb_strtoupper(trim($accion), 'UTF-8'),
            'aud_detalle' => trim($detalle),
            'created_at' => now(),
        ]);
    }

    /**
     * Obtiene el historial cronológico de auditoría de un activo específico.
     */
    public function historialPorActivo(int $actId, int $limite = 50): Collection
    {
        return DB::table('aud_bitacora_trazabilidad as b')
            ->leftJoin('bd_usuarios as u', 'b.usu_id', '=', 'u.usu_id')
            ->where('b.act_id', $actId)
            ->orderBy('b.created_at', 'desc')
            ->orderBy('b.aud_id', 'desc')
            ->limit($limite)
            ->select(
                'b.aud_id',
                'b.aud_accion',
                'b.aud_detalle',
                'b.created_at',
                'u.usu_dni',
                'u.usu_nombres',
                'u.usu_apellidos'
            )
            ->get();
    }
}
