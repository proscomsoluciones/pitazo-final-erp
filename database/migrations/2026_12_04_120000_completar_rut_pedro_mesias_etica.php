<?php

use App\Helpers\RutHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carga de datos (no cambia tablas): la inhabilitación y la citación de Pedro Mesías
 * (migración 2026_12_03_120000) se cargaron solo con el nombre. Está registrado como
 * "Pedro Mesias Castro" en CD Carmelo de Praga, así que se completa su nombre y su RUT
 * en esos expedientes para que salgan en los oficios.
 *
 * No hace nada si la base no tiene estos datos (pruebas) o si ya está corregido.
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

        $casos = DB::table('casos_etica')
            ->where('club_id', $carmelo->id)
            ->where('nombre_involucrado', 'Pedro Mesías')
            ->whereIn('asunto', ['Inhabilitación por ingreso de denuncia por oficio', 'Citación al Presidente del Club'])
            ->whereNull('rut_involucrado')
            ->pluck('id');
        if ($casos->isEmpty()) {
            return; // no están cargados o ya se corrigieron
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

        DB::table('casos_etica')->whereIn('id', $casos)->update([
            'nombre_involucrado' => 'Pedro Mesías Castro',
            'rut_involucrado' => RutHelper::normalizar($rut),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Carga de datos: no se revierte automáticamente (se corrige desde el sistema si hace falta).
    }
};
