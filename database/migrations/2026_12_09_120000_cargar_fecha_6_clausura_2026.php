<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carga de datos (no cambia tablas): 6a fecha del Clausura, Campeonato oficial 2026,
 * jugada el domingo 06-12-2026 (reunión 07-12-2026). Transcrita desde el acta manuscrita.
 *
 * - Busca campeonato, fase, clubes y jugadores por nombre, no por id.
 * - No hace nada si el campeonato/fase no existen (bases de prueba) o si la fecha 6
 *   ya tiene sanciones, notas o fondos (evita duplicar).
 * - Si un jugador está duplicado en su club o registrado en otro club, falla y no
 *   guarda nada (el deploy se detiene y producción sigue en la versión anterior).
 */
return new class extends Migration
{
    private const FECHA = 6;
    private const RESOLUCION = '2026-12-06';

    // [club, jugador, articulo, tipo_falta, partidos base, reincidencia (marca R), nota extra]
    private const SANCIONES = [
        ['CD Valencia',          'Fernando Arredondo Morales',  'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
        ['CD Peñarol Reinoso',   'Bastian Cisternas Vega',      'Art. 211 Letra A', 'Juego brusco',             1, true,  null],
        ['CD Peñarol Reinoso',   'Bastian Herrera Sepulveda',   'Art. 211 Letra A', 'Juego brusco',             1, true,  null],
        ['CD Unión Compuertas',  'Nicolas Zuñiga Alfaro',       'Art. 211 Letra A', 'Juego brusco',             1, false, null],
        ['CD Unión Compuertas',  'Pedro Garcia Aspee',          'Art. 211 Letra A', 'Juego brusco',             1, false, null],
        ['CD Alianza',           'Mercedes Rodriguez',          'Art. 207',         'Sancion segun Art. 207',   1, false, null],
        ['CD Alianza',           'Carlos Miranda Rodriguez',    'Art. 207',         'Sancion segun Art. 207',   1, false, null],
        ['CD Ñilhue',            'Bryan Herrera',               'Art. 207',         'Sancion segun Art. 207',   5, false, null],
        ['CD Arcoíris',          'Juan Vergara Olivares',       'Art. 211 Letra A', 'Juego brusco',             1, true,  null],
        ['CD Arcoíris',          'Carlos Grandon Vicencio',     'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
        ['CD Arcoíris',          'Pascale Reyes Cespedes',      'Art. 211 Letra P', 'Doble amonestacion',       1, true,  null],
        ['CD Arcoíris',          'Cristian Castillo Romero',    'Art. 211 Letra N', 'Faltas reiteradas',        1, false, null],
        ['CD La Colonia',        'Yustin Reyes Vera',           'Art. 211 Letra Z', 'Motivo no especificado',   1, false, null],
        ['CD La Colonia',        'Felipe Medina Vega',          'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
        ['CD La Colonia',        'Carlos Vera Zamora',          'Art. 211 Letra P', 'Doble amonestacion',       1, true,  null],
        ['CD Estrella de Chile', 'Luis Tapia Moreno',           'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
        ['CD Estrella de Chile', 'Carlos Fernandez Cortez',     'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
    ];

    // Amonestaciones escritas: [club o null, tipo_involucrado, nombre, motivo]
    private const AMONESTACIONES = [
        ['CD La Colonia', 'DIRIGENTE', 'Gonzalo Donoso', 'Reclamos reiterados'],
    ];

    private const NOTAS = [
        ['CD Alianza',    'Se multa a Club Alianza por no presentacion de su 3a serie Infantil, multa segun bases $25.000', 25000],
        ['CD Alianza',    'Se multa a Club Alianza por no presentacion de su 1a serie Adulta, multa segun bases $50.000', 50000],
        ['CD La Colonia', 'Carta de amonestacion al Sr. Gonzalo Donoso de Club Colonia por reclamos reiterados, multa $10.000', 10000],
    ];

    // [club, numero, rut, nombre, tipo_beneficio, monto]
    private const FONDOS = [];

    public function up(): void
    {
        $camp = DB::table('campeonatos')->where('nombre', 'Campeonato oficial 2026')->first();
        $fase = $camp ? DB::table('fases')->where('campeonato_id', $camp->id)->where('nombre', 'Clausura')->first() : null;
        if (! $camp || ! $fase) {
            return; // base sin datos (pruebas o instalación nueva)
        }

        $donde = ['campeonato_id' => $camp->id, 'fase_id' => $fase->id, 'numero_fecha' => self::FECHA];
        $previas = DB::table('sanciones')->where($donde)->count()
            + DB::table('nota_disciplinas')->where($donde)->count()
            + DB::table('fondo_solidarios')->where($donde)->count();
        if ($previas > 0) {
            return; // la fecha 6 ya está cargada
        }

        $usados = empty(self::FONDOS) ? [] : DB::table('fondo_solidarios')->whereIn('numero_fondo', array_column(self::FONDOS, 1))->pluck('numero_fondo')->all();
        if ($usados) {
            throw new RuntimeException('Fecha 6 Clausura: ya existen fondos solidarios N° ' . implode(', ', $usados) . '.');
        }

        $norm = fn (string $s) => preg_replace('/\s+/', ' ', trim(Str::lower(Str::ascii($s))));
        $clubes = DB::table('clubes')->get()->keyBy(fn ($c) => $norm($c->name));
        $club = fn (?string $nombre) => $nombre === null ? null : ($clubes[$norm($nombre)]
            ?? throw new RuntimeException("Fecha 6 Clausura: no existe el club \"$nombre\"."));

        $jugadores = DB::table('jugadores')->get();
        $pendiente = (int) $jugadores
            ->map(fn ($j) => preg_match('/^PENDIENTE-(\d+)$/i', (string) $j->rut, $m) ? (int) $m[1] : 0)
            ->max();
        $ahora = now();
        $marcas = ['created_at' => $ahora, 'updated_at' => $ahora];

        DB::transaction(function () use ($donde, $club, $jugadores, $norm, &$pendiente, $marcas) {
            foreach (self::SANCIONES as [$clubNombre, $nombre, $art, $falta, $base, $reinc, $extra]) {
                $c = $club($clubNombre);
                $mismoNombre = $jugadores->filter(fn ($j) => $norm($j->nombre) === $norm($nombre));
                $enClub = $mismoNombre->where('club_id', $c->id);

                if ($enClub->count() > 1) {
                    throw new RuntimeException("Fecha 6 Clausura: hay {$enClub->count()} jugadores \"$nombre\" en {$c->name} (ids " . $enClub->pluck('id')->implode(', ') . ').');
                }
                if ($enClub->isEmpty() && $mismoNombre->isNotEmpty()) {
                    throw new RuntimeException("Fecha 6 Clausura: \"$nombre\" está registrado en otro club (ids " . $mismoNombre->pluck('id')->implode(', ') . "), no en {$c->name}.");
                }

                if ($enClub->isNotEmpty()) {
                    $j = $enClub->first();
                    [$jugadorId, $rut, $nombreFinal] = [$j->id, $j->rut, $j->nombre];
                } else {
                    $rut = sprintf('PENDIENTE-%04d', ++$pendiente);
                    $nombreFinal = $nombre;
                    $jugadorId = DB::table('jugadores')->insertGetId(['nombre' => $nombre, 'club_id' => $c->id, 'rut' => $rut] + $marcas);
                }

                $total = $base + ($reinc ? 1 : 0);
                $tipoFalta = $reinc
                    ? "$falta ($base " . ($base == 1 ? 'partido' : 'partidos') . " + 1 por reincidencia = $total)"
                    : $falta;
                $obs = 'Transcrito desde acta manuscrita.'
                    . ($reinc ? ' [Reincidencia: sancion agravada +1 segun marca R en el acta].' : '')
                    . ($extra ? " $extra" : '');

                DB::table('sanciones')->insert($donde + [
                    'jugador_id' => $jugadorId, 'club_id' => $c->id, 'tipo_involucrado' => 'JUGADOR',
                    'nombre_involucrado' => $nombreFinal, 'rut_involucrado' => $rut,
                    'articulo_reglamento' => $art, 'tipo_falta' => $tipoFalta,
                    'tipo_sancion' => 'PARTIDOS', 'cantidad_sancion' => $total, 'unidad_tiempo' => 'PARTIDOS',
                    'fecha_resolucion' => self::RESOLUCION, 'partidos_cumplidos' => 0, 'estado' => 'ACTIVO',
                    'observacion' => $obs,
                ] + $marcas);
            }

            foreach (self::AMONESTACIONES as [$clubNombre, $tipo, $nombre, $motivo]) {
                DB::table('sanciones')->insert($donde + [
                    'club_id' => $club($clubNombre)?->id, 'tipo_involucrado' => $tipo, 'nombre_involucrado' => $nombre,
                    'articulo_reglamento' => 'Art 207', 'tipo_falta' => 'Comunica Resolución',
                    'tipo_sancion' => 'AMONESTACION', 'cantidad_sancion' => 1, 'unidad_tiempo' => 'AMONESTACION',
                    'fecha_resolucion' => self::RESOLUCION, 'partidos_cumplidos' => 0, 'estado' => 'CUMPLIDO',
                    'resolucion_texto' => $motivo,
                ] + $marcas);
            }

            foreach (self::NOTAS as [$clubNombre, $texto, $monto]) {
                DB::table('nota_disciplinas')->insert($donde + [
                    'club_id' => $club($clubNombre)?->id, 'nota' => $texto, 'monto' => $monto,
                ] + $marcas);
            }

            foreach (self::FONDOS as [$clubNombre, $num, $rut, $nombre, $tipo, $monto]) {
                DB::table('fondo_solidarios')->insert($donde + [
                    'club_id' => $club($clubNombre)->id, 'numero_fondo' => $num, 'jugador_rut' => $rut,
                    'jugador_nombre' => $nombre, 'diagnostico' => "Transcrito desde acta manuscrita (Fondo Solidario N$num)",
                    'tipo_beneficio' => $tipo, 'monto_asignado' => $monto, 'estado' => 'PENDIENTE',
                ] + $marcas);
            }
        });
    }

    public function down(): void
    {
        // Carga de datos: no se revierte automáticamente (se corrige desde el sistema si hace falta).
    }
};
