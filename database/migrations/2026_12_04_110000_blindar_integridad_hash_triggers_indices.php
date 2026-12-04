<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Limpiar tablas huérfanas no utilizadas del esquema inicial
        Schema::dropIfExists('patrimonio_tables');
        Schema::dropIfExists('und_undes');

        // 2. Incorporar huella criptográfica SHA-256 y estado de validación en bd_staging_censo (RNF-04, CP-03, CP-04)
        Schema::table('bd_staging_censo', function (Blueprint $table) {
            if (!Schema::hasColumn('bd_staging_censo', 'stg_hash')) {
                $table->string('stg_hash', 64)->nullable();
            }
            if (!Schema::hasColumn('bd_staging_censo', 'stg_estado_validacion')) {
                $table->string('stg_estado_validacion', 30)->default('VALIDO');
            }
        });

        // Poblar hash para posibles registros previos sin hash y eliminar duplicados exactos antes del índice único
        $existentes = DB::table('bd_staging_censo')->orderBy('stg_id', 'asc')->get();
        $vistos = [];
        foreach ($existentes as $fila) {
            $hash = $fila->stg_hash ?: hash('sha256', implode('|', [
                strtoupper(trim((string) $fila->codigo_patrimonial)),
                strtoupper(trim((string) $fila->denominacion)),
                strtoupper(trim((string) $fila->marca)),
                strtoupper(trim((string) $fila->modelo)),
                strtoupper(trim((string) $fila->serie)),
                (string) $fila->fecha_censo,
                (string) $fila->anio_auditoria,
                strtoupper(trim((string) $fila->estado)),
                strtoupper(trim((string) $fila->ubicacion)),
            ]));

            if (isset($vistos[$hash])) {
                DB::table('bd_staging_censo')->where('stg_id', $fila->stg_id)->delete();
                continue;
            }

            $vistos[$hash] = true;
            DB::table('bd_staging_censo')->where('stg_id', $fila->stg_id)->update(['stg_hash' => $hash]);
        }

        Schema::table('bd_staging_censo', function (Blueprint $table) {
            $table->unique('stg_hash', 'ux_bd_staging_censo_hash');
        });

        // 3. Índices de rendimiento para búsquedas filtradas < 2 s (RNF-05, CP-06)
        Schema::table('bd_activos_maestro', function (Blueprint $table) {
            $table->index('act_serie', 'idx_activos_serie');
            $table->index('act_denominacion', 'idx_activos_denominacion');
        });

        Schema::table('bd_censo_campo', function (Blueprint $table) {
            $table->index('act_id', 'idx_censo_campo_act');
            $table->index('ubi_id', 'idx_censo_campo_ubi');
            $table->index('est_id', 'idx_censo_campo_est');
        });

        Schema::table('aud_bitacora_trazabilidad', function (Blueprint $table) {
            $table->index(['act_id', 'created_at'], 'idx_bitacora_act_fecha');
        });

        // 4. Actualizar vista maestra incorporando fecha_censo, per_id y per_cerrado al final
        $viewSql = "
            SELECT 
                a.act_id AS id,
                a.act_orden AS n_orden,
                a.act_codigo AS codigo_patrimonial,
                a.act_denominacion AS denominacion,
                ma.mar_nombre AS marca,
                mo.mod_nombre AS modelo,
                c.col_nombre AS color,
                sl.cla_descripcion AS tipo,
                a.act_serie AS serie,
                a.act_dimensiones AS dimensiones,
                a.act_es_temporal AS es_temporal,
                p.per_anio AS anio_auditoria,
                cc.cdk_etiqueta_estado AS alerta_movimiento,
                cc.cdk_estado_limpieza AS constatado_actual,
                ef.est_nombre AS estado,
                u.ubi_nombre AS ubicacion,
                ce.cer_fecha AS fecha_censo,
                p.per_id AS per_id,
                p.per_cerrado AS per_cerrado
            FROM bd_activos_maestro a
            LEFT JOIN mod_modelos mo ON a.mod_id = mo.mod_id
            LEFT JOIN mar_marcas ma ON mo.mar_id = ma.mar_id
            LEFT JOIN col_colores c ON a.col_id = c.col_id
            LEFT JOIN sla_clasificadores sl ON a.cla_id = sl.cla_id
            LEFT JOIN bd_censo_campo cc ON cc.act_id = a.act_id
            LEFT JOIN bd_estados_fisicos ef ON cc.est_id = ef.est_id
            LEFT JOIN cen_censos ce ON cc.cer_id = ce.cer_id
            LEFT JOIN bd_periodos_fiscales p ON ce.per_id = p.per_id
            LEFT JOIN bd_ubicaciones u ON cc.ubi_id = u.ubi_id
        ";

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE OR REPLACE VIEW v_bd_tabla_master AS {$viewSql};");

            // 5A. Trigger PostgreSQL: Bitácora de auditoría inmutable (RNF-03, RF-13, CP-09)
            DB::statement("
                CREATE OR REPLACE FUNCTION fn_proteger_bitacora_inmutable()
                RETURNS TRIGGER AS \$\$
                BEGIN
                    RAISE EXCEPTION 'Operación rechazada por trigger de inmutabilidad: aud_bitacora_trazabilidad solo admite sentencias INSERT.';
                END;
                \$\$ LANGUAGE plpgsql;
            ");

            DB::statement("DROP TRIGGER IF EXISTS trg_bitacora_inmutable ON aud_bitacora_trazabilidad;");
            DB::statement("
                CREATE TRIGGER trg_bitacora_inmutable
                BEFORE UPDATE OR DELETE ON aud_bitacora_trazabilidad
                FOR EACH ROW
                EXECUTE FUNCTION fn_proteger_bitacora_inmutable();
            ");

            // 5B. Trigger PostgreSQL: Bloqueo de modificaciones en períodos fiscales cerrados (RF-17, CP-08)
            DB::statement("
                CREATE OR REPLACE FUNCTION fn_proteger_periodo_cerrado()
                RETURNS TRIGGER AS \$\$
                DECLARE
                    v_cerrado SMALLINT;
                    v_cer_id BIGINT;
                BEGIN
                    v_cer_id := COALESCE(NEW.cer_id, OLD.cer_id);
                    SELECT p.per_cerrado INTO v_cerrado
                    FROM cen_censos ce
                    INNER JOIN bd_periodos_fiscales p ON p.per_id = ce.per_id
                    WHERE ce.cer_id = v_cer_id;

                    IF v_cerrado = 1 THEN
                        RAISE EXCEPTION 'Operación denegada: el período fiscal asociado se encuentra cerrado (per_cerrado = 1).';
                    END IF;

                    IF TG_OP = 'DELETE' THEN
                        RETURN OLD;
                    END IF;
                    RETURN NEW;
                END;
                \$\$ LANGUAGE plpgsql;
            ");

            DB::statement("DROP TRIGGER IF EXISTS trg_periodo_cerrado_censo ON bd_censo_campo;");
            DB::statement("
                CREATE TRIGGER trg_periodo_cerrado_censo
                BEFORE INSERT OR UPDATE OR DELETE ON bd_censo_campo
                FOR EACH ROW
                EXECUTE FUNCTION fn_proteger_periodo_cerrado();
            ");

            // Vistas de compatibilidad opcionales con nomenclatura del diccionario de datos
            DB::statement("CREATE OR REPLACE VIEW cla_clasificadores AS SELECT cla_id, cla_descripcion FROM sla_clasificadores;");
        } else {
            DB::statement("DROP VIEW IF EXISTS v_bd_tabla_master;");
            DB::statement("CREATE VIEW v_bd_tabla_master AS {$viewSql};");

            // Triggers equivalentes en SQLite para verificación automatizada con PHPUnit
            DB::statement("
                CREATE TRIGGER IF NOT EXISTS trg_bitacora_no_update
                BEFORE UPDATE ON aud_bitacora_trazabilidad
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Operación rechazada por trigger de inmutabilidad: aud_bitacora_trazabilidad solo admite sentencias INSERT.');
                END;
            ");

            DB::statement("
                CREATE TRIGGER IF NOT EXISTS trg_bitacora_no_delete
                BEFORE DELETE ON aud_bitacora_trazabilidad
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Operación rechazada por trigger de inmutabilidad: aud_bitacora_trazabilidad solo admite sentencias INSERT.');
                END;
            ");

            DB::statement("
                CREATE TRIGGER IF NOT EXISTS trg_periodo_cerrado_insert
                BEFORE INSERT ON bd_censo_campo
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1 FROM cen_censos ce
                    INNER JOIN bd_periodos_fiscales p ON p.per_id = ce.per_id
                    WHERE ce.cer_id = NEW.cer_id AND p.per_cerrado = 1
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Operación denegada: el período fiscal asociado se encuentra cerrado (per_cerrado = 1).');
                END;
            ");

            DB::statement("
                CREATE TRIGGER IF NOT EXISTS trg_periodo_cerrado_update
                BEFORE UPDATE ON bd_censo_campo
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1 FROM cen_censos ce
                    INNER JOIN bd_periodos_fiscales p ON p.per_id = ce.per_id
                    WHERE ce.cer_id = OLD.cer_id AND p.per_cerrado = 1
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Operación denegada: el período fiscal asociado se encuentra cerrado (per_cerrado = 1).');
                END;
            ");

            DB::statement("
                CREATE TRIGGER IF NOT EXISTS trg_periodo_cerrado_delete
                BEFORE DELETE ON bd_censo_campo
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1 FROM cen_censos ce
                    INNER JOIN bd_periodos_fiscales p ON p.per_id = ce.per_id
                    WHERE ce.cer_id = OLD.cer_id AND p.per_cerrado = 1
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Operación denegada: el período fiscal asociado se encuentra cerrado (per_cerrado = 1).');
                END;
            ");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("DROP VIEW IF EXISTS cla_clasificadores;");
            DB::statement("DROP TRIGGER IF EXISTS trg_periodo_cerrado_censo ON bd_censo_campo;");
            DB::statement("DROP FUNCTION IF EXISTS fn_proteger_periodo_cerrado();");
            DB::statement("DROP TRIGGER IF EXISTS trg_bitacora_inmutable ON aud_bitacora_trazabilidad;");
            DB::statement("DROP FUNCTION IF EXISTS fn_proteger_bitacora_inmutable();");
        } else {
            DB::statement("DROP TRIGGER IF EXISTS trg_periodo_cerrado_delete;");
            DB::statement("DROP TRIGGER IF EXISTS trg_periodo_cerrado_update;");
            DB::statement("DROP TRIGGER IF EXISTS trg_periodo_cerrado_insert;");
            DB::statement("DROP TRIGGER IF EXISTS trg_bitacora_no_delete;");
            DB::statement("DROP TRIGGER IF EXISTS trg_bitacora_no_update;");
        }

        Schema::table('aud_bitacora_trazabilidad', function (Blueprint $table) {
            $table->dropIndex('idx_bitacora_act_fecha');
        });

        Schema::table('bd_censo_campo', function (Blueprint $table) {
            $table->dropIndex('idx_censo_campo_act');
            $table->dropIndex('idx_censo_campo_ubi');
            $table->dropIndex('idx_censo_campo_est');
        });

        Schema::table('bd_activos_maestro', function (Blueprint $table) {
            $table->dropIndex('idx_activos_serie');
            $table->dropIndex('idx_activos_denominacion');
        });

        Schema::table('bd_staging_censo', function (Blueprint $table) {
            $table->dropUnique('ux_bd_staging_censo_hash');
            $table->dropColumn(['stg_hash', 'stg_estado_validacion']);
        });
    }
};
