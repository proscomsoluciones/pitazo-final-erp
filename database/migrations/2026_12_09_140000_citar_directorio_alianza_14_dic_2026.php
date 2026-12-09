<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carga de datos (no cambia tablas): citación del Comité de Ética al Directorio del Club
 * Alianza para el lunes 14-12-2026 a las 20:30 horas, en dependencias de la Asociación.
 *
 * No hace nada si la base no tiene estos datos (pruebas) o si la citación ya existe.
 */
return new class extends Migration
{
    private const ASUNTO = 'Citación al Directorio del Club';
    private const FECHA = '2026-12-14 20:30:00';

    public function up(): void
    {
        $camp = DB::table('campeonatos')->where('nombre', 'Campeonato oficial 2026')->first();
        if (! $camp) {
            return; // base sin datos (pruebas o instalación nueva)
        }

        $norm = fn (string $s) => preg_replace('/\s+/', ' ', trim(Str::lower(Str::ascii($s))));
        $alianza = DB::table('clubes')->get()->first(fn ($c) => $norm($c->name) === $norm('CD Alianza'))
            ?? throw new RuntimeException('Citación Alianza: no existe el club "CD Alianza".');

        if (DB::table('casos_etica')->where('club_id', $alianza->id)->where('tipo_oficio', 'CITACION')->where('fecha_citacion', self::FECHA)->exists()) {
            return; // ya cargada
        }

        $ahora = now();
        $year = $ahora->year;
        $maxNum = DB::table('casos_etica')->where('folio', 'like', "ETICA-$year-%")->pluck('folio')
            ->map(fn ($f) => (int) Str::afterLast($f, '-'))->max() ?? 0;
        $count = DB::table('casos_etica')->whereYear('created_at', $year)->count();

        DB::table('casos_etica')->insert([
            'folio' => sprintf('ETICA-%s-%05d', $year, max($maxNum, $count) + 1),
            'tipo_oficio' => 'CITACION',
            'estado' => 'CITADO',
            'club_id' => $alianza->id,
            'tipo_involucrado' => 'CLUB',
            'campeonato_id' => $camp->id,
            'asunto' => self::ASUNTO,
            'descripcion' => 'Se cita al Directorio del Club Alianza el lunes 14 de diciembre de 2026 a las 20:30 horas en dependencias de la Asociación.',
            'fecha_citacion' => self::FECHA,
            'lugar_citacion' => 'Dependencias de la Asociación',
            'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
    }

    public function down(): void
    {
        // Carga de datos: no se revierte automáticamente (se corrige desde el sistema si hace falta).
    }
};
