<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carga de datos (no cambia tablas): expedientes del Comité de Ética transcritos desde el acta
 * manuscrita.
 *
 * 1) Inhabilitación del Sr. Pedro Mesías, Presidente del Club Carmelo de Praga, por el ingreso de
 *    una denuncia por oficio, hasta el cierre del proceso de investigación (sin fecha de término).
 * 2) Citación al Directorio del Club Santa Margarita: lunes 07-12-2026, 20:00 hrs.
 * 3) Citación al Directorio del Club Carmelo de Praga: lunes 07-12-2026, 20:45 hrs.
 * 4) Citación al Sr. Pedro Mesías, Presidente del Club Carmelo de Praga (el acta no indica hora).
 *
 * No hace nada si la base no tiene estos datos (pruebas) o si los expedientes ya existen.
 */
return new class extends Migration
{
    private const ASUNTO_INHABILITACION = 'Inhabilitación por ingreso de denuncia por oficio';
    private const ASUNTO_CITACION_DIRECTORIO = 'Citación al Directorio del Club';
    private const ASUNTO_CITACION_PRESIDENTE = 'Citación al Presidente del Club';
    private const LUGAR = 'Dependencias de la Asociación';

    public function up(): void
    {
        $camp = DB::table('campeonatos')->where('nombre', 'Campeonato oficial 2026')->first();
        if (! $camp) {
            return; // base sin datos (pruebas o instalación nueva)
        }
        if (DB::table('casos_etica')->where('asunto', self::ASUNTO_INHABILITACION)->where('nombre_involucrado', 'Pedro Mesías')->exists()) {
            return; // ya cargado
        }

        $norm = fn (string $s) => preg_replace('/\s+/', ' ', trim(Str::lower(Str::ascii($s))));
        $clubes = DB::table('clubes')->get()->keyBy(fn ($c) => $norm($c->name));
        $club = fn (string $nombre) => $clubes[$norm($nombre)]
            ?? throw new RuntimeException("Citaciones Ética dic-2026: no existe el club \"$nombre\".");

        $margarita = $club('CD Santa Margarita');
        $carmelo = $club('CD Carmelo de Praga');
        $ahora = now();

        $folio = function () use ($ahora) {
            $year = $ahora->year;
            $maxNum = DB::table('casos_etica')->where('folio', 'like', "ETICA-$year-%")->pluck('folio')
                ->map(fn ($f) => (int) Str::afterLast($f, '-'))->max() ?? 0;
            $count = DB::table('casos_etica')->whereYear('created_at', $year)->count();

            return sprintf('ETICA-%s-%05d', $year, max($maxNum, $count) + 1);
        };

        $base = fn (array $datos) => $datos + [
            'campeonato_id' => $camp->id,
            'lugar_citacion' => self::LUGAR,
            'created_at' => $ahora, 'updated_at' => $ahora,
        ];

        DB::transaction(function () use ($folio, $base, $margarita, $carmelo) {
            DB::table('casos_etica')->insert($base([
                'folio' => $folio(),
                'tipo_oficio' => 'INHABILITACION',
                'estado' => 'INHABILITADO',
                'club_id' => $carmelo->id,
                'nombre_involucrado' => 'Pedro Mesías',
                'tipo_involucrado' => 'DIRIGENTE',
                'asunto' => self::ASUNTO_INHABILITACION,
                'descripcion' => 'Se inhabilita al Sr. Pedro Mesías, Presidente del Club Carmelo de Praga, por el ingreso de una denuncia por oficio. La inhabilitación rige hasta el cierre del proceso de investigación.',
                'fecha_inicio_inhabilitacion' => '2026-12-03',
            ]));

            DB::table('casos_etica')->insert($base([
                'folio' => $folio(),
                'tipo_oficio' => 'CITACION',
                'estado' => 'CITADO',
                'club_id' => $margarita->id,
                'tipo_involucrado' => 'CLUB',
                'asunto' => self::ASUNTO_CITACION_DIRECTORIO,
                'descripcion' => 'Se cita al Directorio del Club Santa Margarita el lunes 07 de diciembre de 2026 a las 20:00 horas en dependencias de la Asociación.',
                'fecha_citacion' => '2026-12-07 20:00:00',
            ]));

            DB::table('casos_etica')->insert($base([
                'folio' => $folio(),
                'tipo_oficio' => 'CITACION',
                'estado' => 'CITADO',
                'club_id' => $carmelo->id,
                'tipo_involucrado' => 'CLUB',
                'asunto' => self::ASUNTO_CITACION_DIRECTORIO,
                'descripcion' => 'Se cita al Directorio del Club Carmelo de Praga el lunes 07 de diciembre de 2026 a las 20:45 horas en dependencias de la Asociación.',
                'fecha_citacion' => '2026-12-07 20:45:00',
            ]));

            DB::table('casos_etica')->insert($base([
                'folio' => $folio(),
                'tipo_oficio' => 'CITACION',
                'estado' => 'CITADO',
                'club_id' => $carmelo->id,
                'nombre_involucrado' => 'Pedro Mesías',
                'tipo_involucrado' => 'DIRIGENTE',
                'asunto' => self::ASUNTO_CITACION_PRESIDENTE,
                'descripcion' => 'Se cita al Sr. Pedro Mesías, Presidente del Club, a la Asociación de Fútbol.',
            ]));
        });
    }

    public function down(): void
    {
        // Carga de datos: no se revierte automáticamente (se corrige desde el sistema si hace falta).
    }
};
