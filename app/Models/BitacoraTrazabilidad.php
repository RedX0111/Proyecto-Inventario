<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class BitacoraTrazabilidad extends Model
{
    protected $table = 'aud_bitacora_trazabilidad';
    protected $primaryKey = 'aud_id';
    public $timestamps = false;
    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new RuntimeException('Operación rechazada: aud_bitacora_trazabilidad es inmutable (solo INSERT).');
        });

        static::deleting(function () {
            throw new RuntimeException('Operación rechazada: aud_bitacora_trazabilidad es inmutable (solo INSERT).');
        });
    }

    public function activo()
    {
        return $this->belongsTo(ActivoMaestro::class, 'act_id', 'act_id');
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'usu_id', 'usu_id');
    }
}
