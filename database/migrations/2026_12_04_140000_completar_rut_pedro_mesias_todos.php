<?php

use App\Helpers\RutHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carga de datos (no cambia tablas): completa el RUT de Pedro Mesías en TODOS sus expedientes
 * de Ética y sanciones del Tribunal que lo nombran sin RUT (la migración 2026_12_04_120000
 * solo corregía los dos expedientes cargados desde el acta; en producción hay otros creados
 * desde el sistema, como ETICA-2026-00022, que seguían diciendo "RUT No registrado").
 *
 * Está registrado como "Pedro Mesias Castro" en CD Carmelo de Praga. Se toman los registros
 * cuyo nombre es "Pedro Mesías" o "Pedro Mesías Castro" (con o sin tilde), del club Carmelo
 * de Praga o sin club, y sin RUT válido.
 *
 * No hace nada si la base no tiene estos datos (pruebas) o si no queda nada por corregir.
 */
return new class extends Migration
{
    public function up(): void
    {
        $norm = fn (?string $s) => preg_replace('/\s+/', ' ', trim(Str::lower(Str::ascii((string) $s))));

        $carmelo = DB::table('clubes')->get()->first(fn ($c) => $norm($c->name) === $norm('CD Carmelo de Praga'));
        if (! $carmelo) {
            return; // base sin datos (pruebas o instalación nueva)
        }

        $esPedro = fn ($r) => in_array($norm($r->nombre_involucrado), ['pedro mesias', 'pedro mesias castro'], true)
            && ($r->club_id === null || (int) $r->club_id === (int) $carmelo->id)
            && (empty($r->rut_involucrado) || RutHelper::esPendiente($r->rut_involucrado));

        $buscar = fn (string $tabla) => DB::table($tabla)
            ->whereNotNull('nombre_involucrado')
            ->where('nombre_involucrado', 'like', '%Mes%')
            ->get(['id', 'nombre_involucrado', 'rut_involucrado', 'club_id'])
            ->filter($esPedro)
            ->pluck('id');

        $casos = $buscar('casos_etica');
        $sanciones = $buscar('sanciones');
        if ($casos->isEmpty() && $sanciones->isEmpty()) {
            return; // nada por corregir
        }

        $jugadores = DB::table('jugadores')->where('club_id', $carmelo->id)->get()
            ->filter(fn ($j) => $norm($j->nombre) === $norm('Pedro Mesias Castro'));
        if ($jugadores->count() !== 1) {
            throw new RuntimeException("RUT Pedro Mesías: se esperaba 1 \"Pedro Mesias Castro\" en {$carmelo->name} y hay {$jugadores->count()}.");
        }
        $rut = $jugadores->first()->rut;
        if (empty($rut) || RutHelper::esPendiente($rut)) {
            throw new RuntimeException('RUT Pedro Mesías: "Pedro Mesias Castro" no tiene un RUT válido registrado.');
        }

        $datos = [
            'nombre_involucrado' => 'Pedro Mesías Castro',
            'rut_involucrado' => RutHelper::normalizar($rut),
            'updated_at' => now(),
        ];

        DB::transaction(function () use ($casos, $sanciones, $datos) {
            DB::table('casos_etica')->whereIn('id', $casos)->update($datos);
            DB::table('sanciones')->whereIn('id', $sanciones)->update($datos);
        });
    }

    public function down(): void
    {
        // Carga de datos: no se revierte automáticamente (se corrige desde el sistema si hace falta).
    }
};
