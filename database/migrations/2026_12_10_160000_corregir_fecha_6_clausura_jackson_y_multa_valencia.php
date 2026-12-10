<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carga de datos (no cambia tablas): correcciones a la 6a fecha del Clausura 2026.
 *
 * 1) Jackson Parada Thomas (CD Unión 28 de Marzo, Art. 211 Letra P): se cargó desde el sistema
 *    con 3 partidos (base 1 + 1 por cada una de sus 2 sanciones previas), que el acta muestra
 *    como "2+1". La reincidencia suma siempre +1, sin importar cuántas sanciones previas haya:
 *    queda en 1+1 = 2 partidos, y su habilitación se adelanta una fecha.
 * 2) Agrega la multa a Club Valencia por no presentación de su serie Senior ($50.000).
 *
 * La sanción de Jackson se cargó directo en producción: si la base no la tiene, ese paso no hace
 * nada. Escribe en la salida del deploy qué corrigió. No repite nada si ya está corregido.
 */
return new class extends Migration
{
    private const FECHA = 6;
    private const MULTA = 'Se multa a Club Valencia por no presentacion de su serie Senior, multa segun bases $50.000';

    public function up(): void
    {
        $camp = DB::table('campeonatos')->where('nombre', 'Campeonato oficial 2026')->first();
        $fase = $camp ? DB::table('fases')->where('campeonato_id', $camp->id)->where('nombre', 'Clausura')->first() : null;
        if (! $camp || ! $fase) {
            return; // base sin datos (pruebas o instalación nueva)
        }

        $norm = fn (?string $s) => preg_replace('/\s+/', ' ', trim(Str::lower(Str::ascii((string) $s))));
        $clubes = DB::table('clubes')->get()->keyBy(fn ($c) => $norm($c->name));
        $union28 = $clubes[$norm('CD Unión 28 de Marzo')] ?? throw new RuntimeException('Fecha 6 Clausura: no existe el club "CD Unión 28 de Marzo".');
        $valencia = $clubes[$norm('CD Valencia')] ?? throw new RuntimeException('Fecha 6 Clausura: no existe el club "CD Valencia".');
        $donde = ['campeonato_id' => $camp->id, 'fase_id' => $fase->id, 'numero_fecha' => self::FECHA];
        $ahora = now();

        DB::transaction(function () use ($donde, $fase, $union28, $valencia, $norm, $ahora) {
            // 1) Jackson Parada Thomas: 3 partidos -> 2 (1 + 1 por reincidencia)
            $nombres = DB::table('jugadores')->where('club_id', $union28->id)->pluck('nombre', 'id');
            $sanciones = DB::table('sanciones')->where($donde)->where('club_id', $union28->id)
                ->where('tipo_sancion', 'PARTIDOS')
                ->get()
                ->filter(fn ($s) => $norm($nombres[$s->jugador_id] ?? $s->nombre_involucrado) === 'jackson parada thomas'
                    && preg_match('/211.*\bP\b/i', (string) $s->articulo_reglamento));

            if ($sanciones->count() > 1) {
                throw new RuntimeException('Fecha 6 Clausura: hay ' . $sanciones->count() . ' sanciones Art. 211 P de Jackson Parada Thomas.');
            }
            $s = $sanciones->first();
            if (! $s) {
                $this->informar('Jackson Parada Thomas: no hay sanción en la fecha 6 de esta base, nada que corregir.');
            } elseif ((int) $s->cantidad_sancion !== 3) {
                $this->informar("Jackson Parada Thomas: la sanción #{$s->id} tiene {$s->cantidad_sancion} partidos, no se cambia.");
            } else {
                $obs = (string) $s->observacion;
                $nota = '[Base: 1 partido(s) + Reincidencia: +1 partido = Total: 2 partidos]';
                $obs = preg_match('/\[Base:.*?\]/', $obs) ? preg_replace('/\[Base:.*?\]/', $nota, $obs) : trim("$obs $nota");
                $obs .= ' Corregida de 3 a 2 partidos: la reincidencia suma siempre +1.';

                $cambios = ['cantidad_sancion' => 2, 'observacion' => trim($obs), 'updated_at' => $ahora];
                if ((int) $s->partidos_cumplidos >= 2 && $s->estado === 'ACTIVO') {
                    $cambios['estado'] = 'CUMPLIDO';
                }
                // La habilitación sugerida era fecha 6 + 3 + 1 = 10; con 2 partidos es la 9.
                if ((int) $s->habilitado_fase_id === (int) $fase->id && (int) $s->habilitado_numero_fecha === 10) {
                    $cambios['habilitado_numero_fecha'] = 9;
                }
                DB::table('sanciones')->where('id', $s->id)->update($cambios);
                $this->informar("Jackson Parada Thomas: sanción #{$s->id} corregida a 1+1 = 2 partidos"
                    . (isset($cambios['habilitado_numero_fecha']) ? ', habilitado en la fecha 9.' : '.'));
            }

            // 2) Multa a Valencia por no presentación de su serie Senior
            if (DB::table('nota_disciplinas')->where($donde)->where('club_id', $valencia->id)->where('nota', self::MULTA)->exists()) {
                $this->informar('Multa a Valencia: ya estaba cargada.');
            } else {
                DB::table('nota_disciplinas')->insert($donde + [
                    'club_id' => $valencia->id, 'nota' => self::MULTA, 'monto' => 50000,
                    'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
                $this->informar('Multa a Valencia: agregada a la fecha 6.');
            }
        });
    }

    private function informar(string $texto): void
    {
        fwrite(STDOUT, "  [fecha 6] $texto\n");
    }

    public function down(): void
    {
        // Carga de datos: no se revierte automáticamente (se corrige desde el sistema si hace falta).
    }
};
