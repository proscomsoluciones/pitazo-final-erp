<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carga de datos (no cambia tablas): cierra la inhabilitación de Pedro Mesías (Presidente del
 * Club Carmelo de Praga), que regía "hasta el cierre del proceso de investigación". En la
 * sesión del 07-12-2026 el Comité de Ética cerró ese proceso y le aplicó carta de amonestación
 * en segunda instancia y condicionalidad de 5 meses (Art. 207), sin inhabilitación.
 *
 * Toma todas sus inhabilitaciones aún vigentes (nombre "Pedro Mesías" o "Pedro Mesías Castro",
 * con o sin tilde, del club Carmelo de Praga o sin club): les pone término el 07-12-2026 y
 * las deja resueltas. No hace nada si la base no tiene estos datos o si ya están cerradas.
 */
return new class extends Migration
{
    private const CIERRE = '2026-12-07';

    public function up(): void
    {
        $norm = fn (?string $s) => preg_replace('/\s+/', ' ', trim(Str::lower(Str::ascii((string) $s))));

        $carmelo = DB::table('clubes')->get()->first(fn ($c) => $norm($c->name) === $norm('CD Carmelo de Praga'));
        if (! $carmelo) {
            return; // base sin datos (pruebas o instalación nueva)
        }

        $casos = DB::table('casos_etica')
            ->where('tipo_oficio', 'INHABILITACION')
            ->where('estado', 'INHABILITADO')
            ->where('nombre_involucrado', 'like', '%Mes%')
            ->get()
            ->filter(fn ($c) => in_array($norm($c->nombre_involucrado), ['pedro mesias', 'pedro mesias castro'], true)
                && ($c->club_id === null || (int) $c->club_id === (int) $carmelo->id));
        if ($casos->isEmpty()) {
            return; // no hay inhabilitaciones vigentes o ya se cerraron
        }

        $resolucion = DB::table('casos_etica')
            ->where('tipo_oficio', 'RESOLUCION')
            ->where('club_id', $carmelo->id)
            ->where('asunto', 'Hechos del partido Carmelo de Praga vs Santa Margarita (29-11-2026)')
            ->get()
            ->first(fn ($c) => in_array($norm($c->nombre_involucrado), ['pedro mesias', 'pedro mesias castro'], true));

        $nota = 'Inhabilitación cerrada el 07-12-2026: en esa sesión el Comité de Ética cerró el proceso de investigación'
            . ($resolucion ? " (resolución {$resolucion->folio})" : '')
            . ' y aplicó el Art. 207 con carta de amonestación en segunda instancia y condicionalidad de 5 meses, sin inhabilitación.';

        DB::transaction(function () use ($casos, $nota) {
            foreach ($casos as $caso) {
                DB::table('casos_etica')->where('id', $caso->id)->update([
                    'estado' => 'RESUELTO',
                    'fecha_fin_inhabilitacion' => self::CIERRE,
                    'observaciones' => trim(($caso->observaciones ?? '') . ' ' . $nota),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Carga de datos: no se revierte automáticamente (se corrige desde el sistema si hace falta).
    }
};
