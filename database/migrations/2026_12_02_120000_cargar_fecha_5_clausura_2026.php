<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carga de datos (no cambia tablas): 5a fecha del Clausura, Campeonato oficial 2026,
 * jugada el domingo 29-11-2026 (reunión 30-11-2026). Transcrita desde el acta manuscrita.
 *
 * - Busca campeonato, fase, clubes y jugadores por nombre, no por id.
 * - No hace nada si el campeonato/fase no existen (bases de prueba) o si la fecha 5
 *   ya tiene sanciones, notas o fondos (evita duplicar).
 * - Si un jugador está duplicado en su club o registrado en otro club, falla y no
 *   guarda nada (el deploy se detiene y producción sigue en la versión anterior).
 */
return new class extends Migration
{
    private const FECHA = 5;
    private const RESOLUCION = '2026-11-29';

    // [club, jugador, articulo, tipo_falta, partidos base, reincidencia (marca R), nota extra]
    private const SANCIONES = [
        ['CD Arcoíris',          'Bryan Gomez Vargas',          'Art. 211 Letra N', 'Faltas reiteradas',        1, true,  null],
        ['CD Valencia',          'Daniel Nishihara Loayza',     'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
        ['CD Valencia',          'Cesar Pasten Verdejo',        'Art. 211 Letra Q', 'Conducta antideportiva',   2, true,  null],
        ['CD Alfredo Riesco',    'Hernan Salazar Huerta',       'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
        ['CD Alfredo Riesco',    'Kiara Herrera Salas',         'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
        ['CD Ñilhue',            'Damian Fredes Herrera',       'Art. 211 Letra F', 'Conducta grosera',         3, false, 'Serie Infantil.'],
        ['CD Ñilhue',            'Jorge Gonzalez Vera',         'Art. 211 Letra A', 'Juego brusco',             1, false, null],
        ['CD Ñilhue',            'Sergio Zamora Pacheco',       'Art. 211 Letra F', 'Conducta grosera',         1, false, null],
        ['CD Peñarol Reinoso',   'Rodrigo Montaner Aguilera',   'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
        ['CD Peñarol Reinoso',   'Ronald Arancibia Bustamante', 'Art. 211 Letra A', 'Juego brusco',             1, false, null],
        ['CD Unión 28 de Marzo', 'Jose Perez Perez',            'Art. 211 Letra A', 'Juego brusco',             1, false, null],
        ['CD Unión 28 de Marzo', 'Pedro Salinas Arevalo',       'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
        ['CD Alianza',           'Luis Vergara Henriquez',      'Art. 211 Letra A', 'Juego brusco',             1, false, null],
        ['CD Santa Rosa',        'Victor Muñoz Calderon',       'Art. 211 Letra P', 'Doble amonestacion',       1, false, 'Serie Infantil.'],
        ['CD Santa Rosa',        'Paulina Vera Zamora',         'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
        ['CD Santa Rosa',        'Emerson Varas Tapia',         'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
        ['CD Unión Compuertas',  'Daniela Cereceda Tapia',      'Art. 211 Letra P', 'Doble amonestacion',       1, false, null],
        ['CD Santa Margarita',   'Vicente Neira Araya',         'Art. 211 Letra P', 'Doble amonestacion',       1, false, 'Serie Infantil.'],
        ['CD Santa Margarita',   'Eduardo Suarez Romero',       'Art. 211 Letra P', 'Doble amonestacion',       1, true,  null],
        ['CD Santa Margarita',   'Wladimir Martinez Nieto',     'Art. 210 Letra G', 'Agresion frustrada',       4, true,  null],
        ['CD Santa Margarita',   'Bernardo Valdivia Suarez',    'Art. 211 Letra A', 'Juego brusco grave',       2, true,  null],
        ['CD Carmelo de Praga',  'Brayson Figueroa Maldonado',  'Art. 211 Letra N', 'Faltas reiteradas',        1, false, null],
    ];

    // Amonestaciones escritas: [club o null, tipo_involucrado, nombre, motivo]
    private const AMONESTACIONES = [
        ['CD Valencia',          'DIRIGENTE', 'Jose Gonzalez', 'Insulto a guardalínea como DT de 1a serie Infantil'],
        ['CD Alianza',           'DIRIGENTE', 'Marcos Vargas', 'Insulto al árbitro como DT de serie Senior'],
        ['CD Estrella de Chile', 'DIRIGENTE', 'Juan Cabrera',  'Como jefe de delegación de serie Femenina, hizo jugar a jugadora con carnet de extranjería en vez de su credencial'],
        [null,                   'TURNO',     'Paola Zamora',  'Borrones en papeleta y mala redacción de informes'],
    ];

    private const NOTAS = [
        ['CD Santa Margarita',   'Se multa a Club Santa Margarita por no presentacion de su serie Femenina, multa segun bases $50.000 (Carmelo v/s Santa Margarita)', 50000],
        ['CD Alfredo Riesco',    'Se multa a Club Alfredo Riesco por no presentacion de su 2a serie Infantil, multa segun bases $25.000 (Valencia v/s Alfredo Riesco)', 25000],
        ['CD Carmelo de Praga',  'Se multa a Club Carmelo de Praga por no permanecer el tiempo reglamentario en su 2a serie Infantil, multa segun bases $25.000', 25000],
        ['CD Estrella de Chile', 'Se multa a Club Estrella de Chile con barra incorrecta leve, por lanzar completo a barra rival, multa segun bases $50.000', 50000],
        ['CD Carmelo de Praga',  'Se multa a Club Carmelo de Praga con barra incorrecta, por ingreso de barra al campo de juego post partido, multa segun bases $100.000', 100000],
        ['CD Santa Margarita',   'Se multa a Club Santa Margarita con barra incorrecta, por ingreso de barra al campo de juego post partido, multa segun bases $100.000', 100000],
        ['CD Valencia',          'Carta de amonestacion al Sr. Jose Gonzalez, DT de 1a serie Infantil de Club Valencia, por insulto a guardalinea, multa $10.000', 10000],
        ['CD Alianza',           'Carta de amonestacion al Sr. Marcos Vargas, DT de serie Senior de Club Alianza, por insulto al arbitro, multa $10.000', 10000],
        ['CD Estrella de Chile', 'Carta de amonestacion al Sr. Juan Cabrera, jefe de delegacion en serie Femenina de Club Estrella de Chile, por hacer jugar a jugadora con carnet de extranjeria en vez de su credencial, multa $10.000', 10000],
        [null,                   'Carta de amonestacion a la Turno Sra. Paola Zamora por borrones en papeleta y mala redaccion de informes', null],
    ];

    // [club, numero, rut, nombre, tipo_beneficio, monto]
    private const FONDOS = [
        ['CD Unión Compuertas', 38, '16.552.528-0', 'Harry Zamora Vargas', '200%', 10000],
    ];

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
            return; // la fecha 5 ya está cargada
        }

        $usados = DB::table('fondo_solidarios')->whereIn('numero_fondo', array_column(self::FONDOS, 1))->pluck('numero_fondo')->all();
        if ($usados) {
            throw new RuntimeException('Fecha 5 Clausura: ya existen fondos solidarios N° ' . implode(', ', $usados) . '.');
        }

        $norm = fn (string $s) => preg_replace('/\s+/', ' ', trim(Str::lower(Str::ascii($s))));
        $clubes = DB::table('clubes')->get()->keyBy(fn ($c) => $norm($c->name));
        $club = fn (?string $nombre) => $nombre === null ? null : ($clubes[$norm($nombre)]
            ?? throw new RuntimeException("Fecha 5 Clausura: no existe el club \"$nombre\"."));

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
                    throw new RuntimeException("Fecha 5 Clausura: hay {$enClub->count()} jugadores \"$nombre\" en {$c->name} (ids " . $enClub->pluck('id')->implode(', ') . ').');
                }
                if ($enClub->isEmpty() && $mismoNombre->isNotEmpty()) {
                    throw new RuntimeException("Fecha 5 Clausura: \"$nombre\" está registrado en otro club (ids " . $mismoNombre->pluck('id')->implode(', ') . "), no en {$c->name}.");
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
