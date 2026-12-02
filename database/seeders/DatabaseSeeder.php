<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run()
    {
        DB::table('bd_roles')->insertOrIgnore([
            ['rol_id' => 1, 'rol_nombre' => 'Administrador'],
            ['rol_id' => 2, 'rol_nombre' => 'Operador'],
        ]);

        DB::table('bd_usuarios')->insertOrIgnore([
            [
                'usu_id' => 1,
                'usu_dni' => '12345678',
                'usu_nombres' => 'Admin',
                'usu_apellidos' => 'Sistema',
                'usu_correo' => 'admin@admin.com',
                'password' => Hash::make('admin123'),
                'rol_id' => 1,
                'usu_activo' => 1,
                'created_at' => now(),
                'updated_at' => now()
            ]
        ]);

        DB::table('bd_periodos_fiscales')->insertOrIgnore([
            ['per_id' => 1, 'per_anio' => 2026, 'per_cerrado' => 0]
        ]);

        // Sincronizar secuencias SERIAL en PostgreSQL tras inserciones con ID explícito
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SELECT setval(pg_get_serial_sequence('bd_roles', 'rol_id'), COALESCE((SELECT MAX(rol_id) FROM bd_roles), 1), true)");
            DB::statement("SELECT setval(pg_get_serial_sequence('bd_usuarios', 'usu_id'), COALESCE((SELECT MAX(usu_id) FROM bd_usuarios), 1), true)");
            DB::statement("SELECT setval(pg_get_serial_sequence('bd_periodos_fiscales', 'per_id'), COALESCE((SELECT MAX(per_id) FROM bd_periodos_fiscales), 1), true)");
        }
    }
}