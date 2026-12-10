<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PeriodoService
{
    public function __construct(
        protected AuditoriaService $auditoriaService
    ) {}

    public function obtenerPeriodo(?int $perId): ?object
    {
        if (!$perId) {
            return null;
        }

        return DB::table('bd_periodos_fiscales')->where('per_id', $perId)->first();
    }

    public function obtenerPeriodoPorAnio(int $anio): ?object
    {
        return DB::table('bd_periodos_fiscales')->where('per_anio', $anio)->first();
    }

    public function obtenerPeriodoActivo(): ?object
    {
        return DB::table('bd_periodos_fiscales')
            ->where('per_cerrado', 0)
            ->orderBy('per_anio', 'desc')
            ->first();
    }

    /**
     * Verifica que el período indicado esté abierto; si está cerrado (per_cerrado = 1),
     * registra el intento en bitácora (cuando hay actId) y lanza HTTP 403 (RF-17, CP-08).
     */
    public function asegurarPeriodoAbierto(?int $perId, ?int $actId = null, string $operacion = 'MODIFICACION'): void
    {
        if (!$perId) {
            return;
        }

        $periodo = $this->obtenerPeriodo($perId);
        if ($periodo && (int) $periodo->per_cerrado === 1) {
            if ($actId) {
                $this->auditoriaService->registrar(
                    $actId,
                    'BLOQUEO PERIODO CERRADO',
                    "Intento de {$operacion} rechazado: el período fiscal {$periodo->per_anio} está cerrado (per_cerrado = 1)."
                );
            }

            throw new HttpException(
                403,
                "Política de cierre fiscal: El período {$periodo->per_anio} se encuentra cerrado y congelado (solo lectura)."
            );
        }
    }

    /**
     * Verifica que un año fiscal no se encuentre cerrado antes de ingestar/consolidar.
     */
    public function asegurarAnioAbierto(int $anio, ?int $actId = null, string $operacion = 'CONSOLIDACION'): void
    {
        $periodo = $this->obtenerPeriodoPorAnio($anio);
        if ($periodo && (int) $periodo->per_cerrado === 1) {
            if ($actId) {
                $this->auditoriaService->registrar(
                    $actId,
                    'BLOQUEO PERIODO CERRADO',
                    "Intento de {$operacion} rechazado: el período fiscal {$anio} está cerrado."
                );
            }

            throw new HttpException(
                403,
                "Política de cierre fiscal: El período {$anio} se encuentra cerrado y congelado (solo lectura)."
            );
        }
    }

    /**
     * Cuenta registros válidos pendientes de consolidación en bd_staging_censo para el año dado.
     */
    public function contarPendientesStaging(?int $anio = null): int
    {
        $query = DB::table('bd_staging_censo')
            ->where('stg_estado_validacion', 'VALIDO');

        if ($anio !== null) {
            $query->where('anio_auditoria', $anio);
        }

        return $query->count();
    }

    /**
     * Ejecuta el cierre formal de un período fiscal (RF-17, Diagrama de Actividades Fig. 12).
     *
     * @return array{ok: bool, mensaje: string, codigo?: int}
     */
    public function cerrarPeriodo(int $perId, bool $forzarConPendientes = false): array
    {
        $periodo = $this->obtenerPeriodo($perId);
        if (!$periodo) {
            return ['ok' => false, 'mensaje' => 'El período fiscal solicitado no existe.'];
        }

        if ((int) $periodo->per_cerrado === 1) {
            return [
                'ok' => false,
                'mensaje' => 'Acción denegada: Este período ya fue cerrado el ' . ($periodo->per_fecha_cierre ?? 'anteriormente') . ' y no puede modificarse.',
            ];
        }

        $pendientes = $this->contarPendientesStaging((int) $periodo->per_anio);
        if ($pendientes > 0 && !$forzarConPendientes) {
            return [
                'ok' => false,
                'mensaje' => "No se puede cerrar el período {$periodo->per_anio}: existen {$pendientes} registro(s) pendientes de aprobación en el área de tránsito (staging). Apruébelos o descártelos antes de cerrar.",
            ];
        }

        return DB::transaction(function () use ($periodo) {
            $hoy = now()->toDateString();
            $camposUpdate = [
                'per_cerrado' => 1,
                'per_fecha_cierre' => $hoy,
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('bd_periodos_fiscales', 'per_fecha_inicio')) {
                $camposUpdate['per_fecha_inicio'] = $periodo->per_fecha_inicio ?? ($periodo->per_anio . '-01-01');
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('bd_periodos_fiscales', 'updated_at')) {
                $camposUpdate['updated_at'] = now();
            }

            DB::table('bd_periodos_fiscales')
                ->where('per_id', $periodo->per_id)
                ->update($camposUpdate);

            // Registrar evento de cierre en la bitácora sobre un activo representativo del período (si existe)
            $actRepresentativo = DB::table('bd_censo_campo as cc')
                ->join('cen_censos as ce', 'cc.cer_id', '=', 'ce.cer_id')
                ->where('ce.per_id', $periodo->per_id)
                ->orderBy('cc.act_id', 'asc')
                ->value('cc.act_id')
                ?? DB::table('bd_activos_maestro')->orderBy('act_id', 'asc')->value('act_id');

            if ($actRepresentativo) {
                $this->auditoriaService->registrar(
                    (int) $actRepresentativo,
                    'CIERRE DE PERIODO',
                    "Cierre definitivo y congelamiento del período fiscal {$periodo->per_anio} en fecha {$hoy}."
                );
            }

            return [
                'ok' => true,
                'mensaje' => "¡El período fiscal {$periodo->per_anio} ha sido cerrado y congelado definitivamente!",
            ];
        });
    }
}
