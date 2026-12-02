<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class AuditoriaController extends Controller
{
    /**
     * Muestra la bandeja de registros PENDIENTES en bd_censo_campo.
     */
    public function bandejaLimpieza()
    {
        $pendientes = DB::table('bd_censo_campo as cc')
            ->join('cen_censos as ce', 'cc.cer_id', '=', 'ce.cer_id')
            ->join('bd_activos_maestro as a', 'cc.act_id', '=', 'a.act_id')
            ->leftJoin('bd_ubicaciones as u', 'cc.ubi_id', '=', 'u.ubi_id')
            ->leftJoin('bd_estados_fisicos as e', 'cc.est_id', '=', 'e.est_id')
            ->select(
                'cc.cdc_id as cen_id',
                'ce.cer_fecha as cen_fecha',
                'a.act_codigo',
                'a.act_denominacion',
                DB::raw("COALESCE(e.est_nombre, 'SIN ESTADO') as estado_hallado"),
                DB::raw("COALESCE(u.ubi_nombre, 'SIN UBICACIÓN') as ubicacion_hallada"),
                DB::raw("'CAMPO / SHEETS' as operador"),
                'ce.cer_observaciones as cen_observaciones'
            )
            ->where('cc.cdk_estado_limpieza', 'ILIKE', 'PENDIENTE')
            ->orderBy('ce.cer_fecha', 'desc')
            ->orderBy('cc.cdc_id', 'desc')
            ->paginate(15);

        return view('auditoria.limpieza', compact('pendientes'));
    }

    /**
     * Procesa la decisión del Auditor (Aprobar o Rechazar).
     */
    public function conciliarCenso(Request $request)
    {
        $request->validate([
            'cen_id' => 'required|integer',
            'accion' => 'required|in:APROBADO_SIN_CAMBIOS,RECHAZADO',
            'observacion' => 'nullable|string|max:500',
        ]);

        $nuevoEstado = $request->accion === 'APROBADO_SIN_CAMBIOS' ? 'CENSADO' : 'RECHAZADO';
        $idAuditor = Auth::id();

        $censoOriginal = DB::table('bd_censo_campo')->where('cdc_id', $request->cen_id)->first();
        if (!$censoOriginal) {
            return back()->with('error', 'El registro de censo seleccionado no existe.');
        }

        // Regla RF-1: Evitar que el mismo usuario que creó manualmente el activo lo concilie
        $registroCreador = DB::table('aud_bitacora_trazabilidad')
            ->where('act_id', $censoOriginal->act_id)
            ->where('aud_accion', 'CREACION MANUAL')
            ->orderBy('created_at', 'desc')
            ->first();

        if ($registroCreador && (int) $registroCreador->usu_id === (int) $idAuditor) {
            return back()->with('error', 'Violación de control interno: No puedes auditar ni aprobar un registro que tú mismo has ingresado.');
        }

        DB::beginTransaction();
        try {
            DB::table('bd_censo_campo')
                ->where('cdc_id', $request->cen_id)
                ->update(['cdk_estado_limpieza' => $nuevoEstado]);

            $detalle = "Conciliación ({$request->accion}) -> Estado: {$nuevoEstado}";
            if ($request->filled('observacion')) {
                $detalle .= ' | Obs: ' . trim($request->input('observacion'));
            }

            DB::table('aud_bitacora_trazabilidad')->insert([
                'act_id' => $censoOriginal->act_id,
                'usu_id' => $idAuditor,
                'aud_accion' => 'CONCILIACION AUDITORIA',
                'aud_detalle' => $detalle,
                'created_at' => now(),
            ]);

            DB::commit();
            return back()->with('success', 'Registro conciliado exitosamente.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Error al conciliar: ' . $e->getMessage());
        }
    }

    /**
     * Muestra el Padrón Institucional consumiendo la Vista v_bd_tabla_master.
     */
    public function padronMaestro(Request $request)
    {
        $query = DB::table('v_bd_tabla_master');

        if ($request->filled('buscar')) {
            $busqueda = trim($request->input('buscar'));
            $query->where(function ($q) use ($busqueda) {
                $q->where('codigo_patrimonial', 'ILIKE', "%{$busqueda}%")
                  ->orWhere('denominacion', 'ILIKE', "%{$busqueda}%")
                  ->orWhere('ubicacion', 'ILIKE', "%{$busqueda}%");
            });
        }

        $activos = $query->orderBy('codigo_patrimonial', 'asc')
            ->paginate(20)
            ->appends($request->query());

        return view('auditoria.padron', compact('activos'));
    }
}