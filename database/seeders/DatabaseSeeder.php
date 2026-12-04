<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('bd_roles')->insertOrIgnore([
            ['rol_id' => 1, 'rol_nombre' => 'ADMINISTRADOR'],
            ['rol_id' => 2, 'rol_nombre' => 'OPERADOR'],
        ]);

        DB::table('bd_estados_fisicos')->insertOrIgnore([
            ['est_id' => 1, 'est_nombre' => 'BUENO'],
            ['est_id' => 2, 'est_nombre' => 'REGULAR'],
            ['est_id' => 3, 'est_nombre' => 'MALO'],
            ['est_id' => 4, 'est_nombre' => 'INOPERATIVO'],
            ['est_id' => 5, 'est_nombre' => 'BAJA'],
        ]);

        DB::table('bd_usuarios')->insertOrIgnore([
            [
                'usu_id' => 1,
                'usu_dni' => '12345678',
                'usu_nombres' => 'Administrador',
                'usu_apellidos' => 'ITEL UNJBG',
                'usu_correo' => 'admin@admin.com',
                'password' => Hash::make('admin123'),
                'rol_id' => 1,
                'usu_activo' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'usu_id' => 2,
                'usu_dni' => '87654321',
                'usu_nombres' => 'Operador',
                'usu_apellidos' => 'Campo ITEL',
                'usu_correo' => 'operador@itel.unjbg.edu.pe',
                'password' => Hash::make('operador123'),
                'rol_id' => 2,
                'usu_activo' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('bd_periodos_fiscales')->insertOrIgnore([
            [
                'per_id' => 1,
                'per_anio' => 2026,
                'per_fecha_inicio' => '2026-01-01',
                'per_cerrado' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Sincronizar secuencias SERIAL en PostgreSQL tras inserciones con ID explícito
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SELECT setval(pg_get_serial_sequence('bd_roles', 'rol_id'), COALESCE((SELECT MAX(rol_id) FROM bd_roles), 1), true)");
            DB::statement("SELECT setval(pg_get_serial_sequence('bd_estados_fisicos', 'est_id'), COALESCE((SELECT MAX(est_id) FROM bd_estados_fisicos), 1), true)");
            DB::statement("SELECT setval(pg_get_serial_sequence('bd_usuarios', 'usu_id'), COALESCE((SELECT MAX(usu_id) FROM bd_usuarios), 1), true)");
            DB::statement("SELECT setval(pg_get_serial_sequence('bd_periodos_fiscales', 'per_id'), COALESCE((SELECT MAX(per_id) FROM bd_periodos_fiscales), 1), true)");
        }
    }
}
