<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (DB::getDriverName() === 'pgsql') {
            // 1. Crear tablas catálogo base (Nivel 1)
            DB::statement("
                CREATE TABLE bd_periodos_fiscales (
                    per_id SERIAL PRIMARY KEY,
                    per_anio INT NOT NULL UNIQUE,
                    per_fecha_inicio DATE NULL,
                    per_fecha_cierre DATE NULL,
                    per_cerrado SMALLINT DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );
            ");

            DB::statement("
                CREATE TABLE col_colores (
                    col_id SERIAL PRIMARY KEY,
                    col_nombre VARCHAR(100) NOT NULL UNIQUE
                );
            ");

            DB::statement("
                CREATE TABLE sla_clasificadores (
                    cla_id SERIAL PRIMARY KEY,
                    cla_descripcion VARCHAR(255) NOT NULL UNIQUE
                );
            ");

            DB::statement("
                CREATE TABLE mar_marcas (
                    mar_id SERIAL PRIMARY KEY,
                    mar_nombre VARCHAR(100) NOT NULL UNIQUE
                );
            ");

            DB::statement("
                CREATE TABLE bd_estados_fisicos (
                    est_id SERIAL PRIMARY KEY,
                    est_nombre VARCHAR(100) NOT NULL UNIQUE
                );
            ");

            DB::statement("
                CREATE TABLE und_undes (
                    und_id SERIAL PRIMARY KEY,
                    und_nombre VARCHAR(255) NOT NULL
                );
            ");

            DB::statement("
                CREATE TABLE bd_roles (
                    rol_id SERIAL PRIMARY KEY,
                    rol_nombre VARCHAR(50) NOT NULL UNIQUE
                );
            ");

            // 2. Tablas catálogo con dependencias (Nivel 2)
            DB::statement("
                CREATE TABLE mod_modelos (
                    mod_id SERIAL PRIMARY KEY,
                    mod_nombre VARCHAR(100) NOT NULL,
                    mar_id INT REFERENCES mar_marcas(mar_id) ON DELETE CASCADE
                );
            ");

            DB::statement("
                CREATE TABLE bd_ubicaciones (
                    ubi_id SERIAL PRIMARY KEY,
                    ubi_codigo VARCHAR(50) NULL UNIQUE,
                    ubi_nombre VARCHAR(255) NOT NULL UNIQUE
                );
            ");

            // 3. Usuarios
            DB::statement("
                CREATE TABLE bd_usuarios (
                    usu_id SERIAL PRIMARY KEY,
                    usu_dni VARCHAR(20) NOT NULL UNIQUE,
                    usu_nombres VARCHAR(100) NOT NULL,
                    usu_apellidos VARCHAR(100) NOT NULL,
                    usu_correo VARCHAR(150) NOT NULL UNIQUE,
                    password VARCHAR(255) NOT NULL,
                    rol_id INT NOT NULL REFERENCES bd_roles(rol_id),
                    usu_activo SMALLINT DEFAULT 1,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );
            ");

            // 4. Padrón Maestro
            DB::statement("
                CREATE TABLE bd_activos_maestro (
                    act_id BIGSERIAL PRIMARY KEY,
                    act_orden INT NULL,
                    act_codigo VARCHAR(50) NOT NULL UNIQUE,
                    act_denominacion VARCHAR(255) NOT NULL,
                    mod_id INT REFERENCES mod_modelos(mod_id),
                    col_id INT REFERENCES col_colores(col_id),
                    cla_id INT REFERENCES sla_clasificadores(cla_id),
                    act_serie VARCHAR(100) NULL,
                    act_dimensiones VARCHAR(100) NULL,
                    act_es_temporal SMALLINT DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );
            ");

            // 5. Transaccionales y trazabilidad
            DB::statement("
                CREATE TABLE cen_censos (
                    cer_id BIGSERIAL PRIMARY KEY,
                    per_id INT NOT NULL REFERENCES bd_periodos_fiscales(per_id),
                    cer_fecha DATE NOT NULL,
                    cer_observaciones TEXT NULL
                );
            ");

            DB::statement("
                CREATE TABLE bd_censo_campo (
                    cdc_id BIGSERIAL PRIMARY KEY,
                    cer_id BIGINT NOT NULL REFERENCES cen_censos(cer_id),
                    act_id BIGINT NOT NULL REFERENCES bd_activos_maestro(act_id),
                    est_id INT REFERENCES bd_estados_fisicos(est_id),
                    ubi_id INT REFERENCES bd_ubicaciones(ubi_id),
                    cdk_estado_limpieza VARCHAR(50) NULL,
                    cdk_etiqueta_estado VARCHAR(50) NULL,
                    UNIQUE (cer_id, act_id)
                );
            ");

            DB::statement("
                CREATE TABLE aud_bitacora_trazabilidad (
                    aud_id BIGSERIAL PRIMARY KEY,
                    act_id BIGINT NOT NULL REFERENCES bd_activos_maestro(act_id),
                    usu_id INT NOT NULL REFERENCES bd_usuarios(usu_id),
                    aud_accion VARCHAR(100) NOT NULL,
                    aud_detalle TEXT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );
            ");

            // 6. Staging
            DB::statement("
                CREATE TABLE bd_staging_censo (
                    stg_id BIGSERIAL PRIMARY KEY,
                    stg_orden INT NULL,
                    codigo_patrimonial VARCHAR(50) NULL,
                    denominacion VARCHAR(255) NULL,
                    marca VARCHAR(100) NULL,
                    modelo VARCHAR(100) NULL,
                    tipo VARCHAR(100) NULL,
                    color VARCHAR(50) NULL,
                    serie VARCHAR(100) NULL,
                    dimensiones VARCHAR(100) NULL,
                    fecha_censo DATE NULL,
                    anio_auditoria INT NULL,
                    estado VARCHAR(50) NULL,
                    constatado_actual VARCHAR(50) NULL,
                    alerta_movimiento VARCHAR(50) NULL,
                    ubicacion VARCHAR(255) NULL,
                    observaciones TEXT NULL,
                    dni_auditor VARCHAR(20) NULL,
                    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                );
            ");

            // 7. Vista del Dashboard
            DB::statement("
                CREATE OR REPLACE VIEW v_bd_tabla_master AS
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
                    u.ubi_nombre AS ubicacion
                FROM bd_activos_maestro a
                LEFT JOIN mod_modelos mo ON a.mod_id = mo.mod_id
                LEFT JOIN mar_marcas ma ON mo.mar_id = ma.mar_id
                LEFT JOIN col_colores c ON a.col_id = c.col_id
                LEFT JOIN sla_clasificadores sl ON a.cla_id = sl.cla_id
                LEFT JOIN bd_censo_campo cc ON cc.act_id = a.act_id
                LEFT JOIN bd_estados_fisicos ef ON cc.est_id = ef.est_id
                LEFT JOIN cen_censos ce ON cc.cer_id = ce.cer_id
                LEFT JOIN bd_periodos_fiscales p ON ce.per_id = p.per_id
                LEFT JOIN bd_ubicaciones u ON cc.ubi_id = u.ubi_id;
            ");

            return;
        }

        // Esquema equivalente multi-driver (SQLite para entorno de pruebas PHPUnit)
        Schema::create('bd_periodos_fiscales', function (Blueprint $table) {
            $table->increments('per_id');
            $table->integer('per_anio')->unique();
            $table->date('per_fecha_inicio')->nullable();
            $table->date('per_fecha_cierre')->nullable();
            $table->smallInteger('per_cerrado')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent();
        });

        Schema::create('col_colores', function (Blueprint $table) {
            $table->increments('col_id');
            $table->string('col_nombre', 100)->unique();
        });

        Schema::create('sla_clasificadores', function (Blueprint $table) {
            $table->increments('cla_id');
            $table->string('cla_descripcion', 255)->unique();
        });

        Schema::create('mar_marcas', function (Blueprint $table) {
            $table->increments('mar_id');
            $table->string('mar_nombre', 100)->unique();
        });

        Schema::create('bd_estados_fisicos', function (Blueprint $table) {
            $table->increments('est_id');
            $table->string('est_nombre', 100)->unique();
        });

        Schema::create('und_undes', function (Blueprint $table) {
            $table->increments('und_id');
            $table->string('und_nombre', 255);
        });

        Schema::create('bd_roles', function (Blueprint $table) {
            $table->increments('rol_id');
            $table->string('rol_nombre', 50)->unique();
        });

        Schema::create('mod_modelos', function (Blueprint $table) {
            $table->increments('mod_id');
            $table->string('mod_nombre', 100);
            $table->unsignedInteger('mar_id')->nullable();
            $table->foreign('mar_id')->references('mar_id')->on('mar_marcas')->cascadeOnDelete();
        });

        Schema::create('bd_ubicaciones', function (Blueprint $table) {
            $table->increments('ubi_id');
            $table->string('ubi_codigo', 50)->nullable()->unique();
            $table->string('ubi_nombre', 255)->unique();
        });

        Schema::create('bd_usuarios', function (Blueprint $table) {
            $table->increments('usu_id');
            $table->string('usu_dni', 20)->unique();
            $table->string('usu_nombres', 100);
            $table->string('usu_apellidos', 100);
            $table->string('usu_correo', 150)->unique();
            $table->string('password', 255);
            $table->unsignedInteger('rol_id');
            $table->smallInteger('usu_activo')->default(1);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent();
            $table->foreign('rol_id')->references('rol_id')->on('bd_roles');
        });

        Schema::create('bd_activos_maestro', function (Blueprint $table) {
            $table->bigIncrements('act_id');
            $table->integer('act_orden')->nullable();
            $table->string('act_codigo', 50)->unique();
            $table->string('act_denominacion', 255);
            $table->unsignedInteger('mod_id')->nullable();
            $table->unsignedInteger('col_id')->nullable();
            $table->unsignedInteger('cla_id')->nullable();
            $table->string('act_serie', 100)->nullable();
            $table->string('act_dimensiones', 100)->nullable();
            $table->smallInteger('act_es_temporal')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent();
            $table->foreign('mod_id')->references('mod_id')->on('mod_modelos');
            $table->foreign('col_id')->references('col_id')->on('col_colores');
            $table->foreign('cla_id')->references('cla_id')->on('sla_clasificadores');
        });

        Schema::create('cen_censos', function (Blueprint $table) {
            $table->bigIncrements('cer_id');
            $table->unsignedInteger('per_id');
            $table->date('cer_fecha');
            $table->text('cer_observaciones')->nullable();
            $table->foreign('per_id')->references('per_id')->on('bd_periodos_fiscales');
        });

        Schema::create('bd_censo_campo', function (Blueprint $table) {
            $table->bigIncrements('cdc_id');
            $table->unsignedBigInteger('cer_id');
            $table->unsignedBigInteger('act_id');
            $table->unsignedInteger('est_id')->nullable();
            $table->unsignedInteger('ubi_id')->nullable();
            $table->string('cdk_estado_limpieza', 50)->nullable();
            $table->string('cdk_etiqueta_estado', 50)->nullable();
            $table->unique(['cer_id', 'act_id']);
            $table->foreign('cer_id')->references('cer_id')->on('cen_censos');
            $table->foreign('act_id')->references('act_id')->on('bd_activos_maestro');
            $table->foreign('est_id')->references('est_id')->on('bd_estados_fisicos');
            $table->foreign('ubi_id')->references('ubi_id')->on('bd_ubicaciones');
        });

        Schema::create('aud_bitacora_trazabilidad', function (Blueprint $table) {
            $table->bigIncrements('aud_id');
            $table->unsignedBigInteger('act_id');
            $table->unsignedInteger('usu_id');
            $table->string('aud_accion', 100);
            $table->text('aud_detalle')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->foreign('act_id')->references('act_id')->on('bd_activos_maestro');
            $table->foreign('usu_id')->references('usu_id')->on('bd_usuarios');
        });

        Schema::create('bd_staging_censo', function (Blueprint $table) {
            $table->bigIncrements('stg_id');
            $table->integer('stg_orden')->nullable();
            $table->string('codigo_patrimonial', 50)->nullable();
            $table->string('denominacion', 255)->nullable();
            $table->string('marca', 100)->nullable();
            $table->string('modelo', 100)->nullable();
            $table->string('tipo', 100)->nullable();
            $table->string('color', 50)->nullable();
            $table->string('serie', 100)->nullable();
            $table->string('dimensiones', 100)->nullable();
            $table->date('fecha_censo')->nullable();
            $table->integer('anio_auditoria')->nullable();
            $table->string('estado', 50)->nullable();
            $table->string('constatado_actual', 50)->nullable();
            $table->string('alerta_movimiento', 50)->nullable();
            $table->string('ubicacion', 255)->nullable();
            $table->text('observaciones')->nullable();
            $table->string('dni_auditor', 20)->nullable();
            $table->timestamp('creado_en')->useCurrent();
        });

        DB::statement("
            CREATE VIEW v_bd_tabla_master AS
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
                u.ubi_nombre AS ubicacion
            FROM bd_activos_maestro a
            LEFT JOIN mod_modelos mo ON a.mod_id = mo.mod_id
            LEFT JOIN mar_marcas ma ON mo.mar_id = ma.mar_id
            LEFT JOIN col_colores c ON a.col_id = c.col_id
            LEFT JOIN sla_clasificadores sl ON a.cla_id = sl.cla_id
            LEFT JOIN bd_censo_campo cc ON cc.act_id = a.act_id
            LEFT JOIN bd_estados_fisicos ef ON cc.est_id = ef.est_id
            LEFT JOIN cen_censos ce ON cc.cer_id = ce.cer_id
            LEFT JOIN bd_periodos_fiscales p ON ce.per_id = p.per_id
            LEFT JOIN bd_ubicaciones u ON cc.ubi_id = u.ubi_id;
        ");
    }

    public function down()
    {
        DB::statement('DROP VIEW IF EXISTS v_bd_tabla_master;');
        Schema::dropIfExists('bd_staging_censo');
        Schema::dropIfExists('aud_bitacora_trazabilidad');
        Schema::dropIfExists('bd_censo_campo');
        Schema::dropIfExists('cen_censos');
        Schema::dropIfExists('bd_activos_maestro');
        Schema::dropIfExists('bd_usuarios');
        Schema::dropIfExists('bd_ubicaciones');
        Schema::dropIfExists('mod_modelos');
        Schema::dropIfExists('bd_roles');
        Schema::dropIfExists('und_undes');
        Schema::dropIfExists('bd_estados_fisicos');
        Schema::dropIfExists('mar_marcas');
        Schema::dropIfExists('sla_clasificadores');
        Schema::dropIfExists('col_colores');
        Schema::dropIfExists('bd_periodos_fiscales');
    }
};
