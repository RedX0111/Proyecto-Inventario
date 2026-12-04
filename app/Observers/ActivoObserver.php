<?php

namespace App\Observers;

use App\Models\ActivoMaestro;
use App\Services\AuditoriaService;

class ActivoObserver
{
    public function __construct(
        protected AuditoriaService $auditoriaService
    ) {}

    public function created(ActivoMaestro $activo): void
    {
        $this->auditoriaService->registrar(
            (int) $activo->act_id,
            'ALTA ACTIVO',
            "Alta del activo {$activo->act_codigo} ({$activo->act_denominacion})."
        );
    }

    public function updated(ActivoMaestro $activo): void
    {
        $cambios = array_keys($activo->getChanges());
        $campos = implode(', ', array_diff($cambios, ['updated_at']));

        if ($campos !== '') {
            $this->auditoriaService->registrar(
                (int) $activo->act_id,
                'ACTUALIZACION ACTIVO',
                "Campos actualizados en {$activo->act_codigo}: {$campos}."
            );
        }
    }
}
