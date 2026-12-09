<?php

use App\Helpers\RutHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carga de datos (no cambia tablas): resoluciones del Comité de Ética en la sesión del
 * lunes 07-12-2026, transcritas desde el acta manuscrita, por el partido del domingo
 * 29-11-2026 entre Carmelo de Praga y Santa Margarita (fecha 5 del Torneo Clausura).
 * Se aplica el Art. 207: carta de amonestación, condicionalidad de 5 meses y, a dos de
 * ellos, suspensión de 5 partidos.
 *
 * Solo crea las resoluciones de Ética (no carga sanciones del Tribunal).
 * Busca clubes y jugadores por nombre. No hace nada si la base no tiene estos datos
 * (pruebas) o si las resoluciones ya existen. Si algo no calza, falla sin guardar nada.
 */
return new class extends Migration
{
    private const ASUNTO = 'Hechos del partido Carmelo de Praga vs Santa Margarita (29-11-2026)';

    private const CONDICIONALIDAD = 'condicionalidad de 5 meses de no participar en ningún hecho de indisciplina, dentro o fuera de un recinto deportivo';

    // [club, nombre, tipo_involucrado, ¿registrado como jugador del club?, medida]
    private const RESOLUCIONES = [
        ['CD Carmelo de Praga', 'José Contreras Díaz',        'JUGADOR',   true,  'carta de amonestación y ' . self::CONDICIONALIDAD],
        ['CD Carmelo de Praga', 'Pedro Mesías Castro',        'DIRIGENTE', true,  'carta de amonestación en segunda instancia y ' . self::CONDICIONALIDAD],
        ['CD Carmelo de Praga', 'Polette Castro Aranda',      'JUGADOR',   false, 'carta de amonestación, suspensión de 5 partidos y ' . self::CONDICIONALIDAD],
        ['CD Santa Margarita',  'Nelson Pérez Cea',           'JUGADOR',   true,  'carta de amonestación y ' . self::CONDICIONALIDAD],
        ['CD Santa Margarita',  'Miguel Pérez Carrizo',       'JUGADOR',   true,  'carta de amonestación y ' . self::CONDICIONALIDAD],
        ['CD Santa Margarita',  'Francisco Aguilera Allende', 'JUGADOR',   false, 'carta de amonestación, suspensión de 5 partidos y ' . self::CONDICIONALIDAD],
    ];

    public function up(): void
    {
        $camp = DB::table('campeonatos')->where('nombre', 'Campeonato oficial 2026')->first();
        $fase = $camp ? DB::table('fases')->where('campeonato_id', $camp->id)->where('nombre', 'Clausura')->first() : null;
        if (! $camp || ! $fase) {
            return; // base sin datos (pruebas o instalación nueva)
        }
        if (DB::table('casos_etica')->where('asunto', self::ASUNTO)->exists()) {
            return; // ya cargado
        }

        $norm = fn (?string $s) => preg_replace('/\s+/', ' ', trim(Str::lower(Str::ascii((string) $s))));
        $fail = fn (string $msg) => throw new RuntimeException("Ética 07-12-2026: $msg");
        $clubes = DB::table('clubes')->get()->keyBy(fn ($c) => $norm($c->name));
        $jugadores = DB::table('jugadores')->get();

        $filas = [];
        foreach (self::RESOLUCIONES as [$clubNombre, $nombre, $tipo, $registrado, $medida]) {
            $club = $clubes[$norm($clubNombre)] ?? $fail("no existe el club \"$clubNombre\".");
            $jugador = null;
            if ($registrado) {
                $enClub = $jugadores->filter(fn ($j) => (int) $j->club_id === (int) $club->id && $norm($j->nombre) === $norm($nombre));
                if ($enClub->count() !== 1) {
                    $fail("se esperaba 1 \"$nombre\" en {$club->name} y hay {$enClub->count()}.");
                }
                $jugador = $enClub->first();
            }
            $filas[] = [$club, $nombre, $tipo, $jugador, $medida];
        }

        $ahora = now();
        $folio = function () use ($ahora) {
            $year = $ahora->year;
            $maxNum = DB::table('casos_etica')->where('folio', 'like', "ETICA-$year-%")->pluck('folio')
                ->map(fn ($f) => (int) Str::afterLast($f, '-'))->max() ?? 0;
            $count = DB::table('casos_etica')->whereYear('created_at', $year)->count();

            return sprintf('ETICA-%s-%05d', $year, max($maxNum, $count) + 1);
        };

        $descripcion = 'En sesión del lunes 07-12-2026, en dependencias de la Asociación de Fútbol de Catemu, el Comité de Ética se reúne en pleno, '
            . 'de acuerdo con las investigaciones al árbitro del encuentro Sr. Alfredo Flores, a la turno Sra. Paola Zamora, al Directorio del Club Santa Margarita '
            . 'y al Presidente del Club Carmelo de Praga Sr. Pedro Mesías, y considerando que el Presidente de la Asociación de Fútbol Sr. Juan Cornejo Guerra '
            . 'y el Presidente del Comité de Ética Sr. Javier Albornoz estuvieron presentes el día del partido, jugado el domingo 29-11-2026 entre el Club '
            . 'Carmelo de Praga y el Club Santa Margarita, fecha N° 5 del Torneo Clausura.';

        DB::transaction(function () use ($filas, $folio, $camp, $fase, $descripcion, $ahora) {
            foreach ($filas as [$club, $nombre, $tipo, $jugador, $medida]) {
                // Pedro Mesías es dirigente (Presidente del club): se guarda su nombre y RUT sin vincularlo como jugador.
                $comoJugador = $jugador && $tipo === 'JUGADOR';
                $rut = $jugador && ! RutHelper::esPendiente($jugador->rut) ? RutHelper::normalizar($jugador->rut) : null;

                DB::table('casos_etica')->insert([
                    'folio' => $folio(),
                    'tipo_oficio' => 'RESOLUCION',
                    'estado' => 'RESUELTO',
                    'club_id' => $club->id,
                    'jugador_id' => $comoJugador ? $jugador->id : null,
                    'nombre_involucrado' => $nombre,
                    'rut_involucrado' => $rut,
                    'tipo_involucrado' => $tipo,
                    'articulo_reglamento' => 'Art. 207',
                    'campeonato_id' => $camp->id, 'fase_id' => $fase->id, 'numero_fecha' => 5,
                    'asunto' => self::ASUNTO,
                    'lugar_citacion' => 'Sede Oficial de la Asociación',
                    'descripcion' => $descripcion,
                    'detalles_resolucion' => 'se resuelve en pleno, en sesión del lunes 07 de diciembre de 2026 y de acuerdo con las investigaciones realizadas respecto del partido '
                        . 'jugado el domingo 29 de noviembre de 2026 entre el Club Carmelo de Praga y el Club Santa Margarita (fecha N° 5 del Torneo Clausura), '
                        . "aplicar el Art. 207: $medida.",
                    'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Carga de datos: no se revierte automáticamente (se corrige desde el sistema si hace falta).
    }
};
