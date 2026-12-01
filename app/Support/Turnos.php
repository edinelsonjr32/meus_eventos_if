<?php

namespace App\Support;

use App\Models\Voluntario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Dias e turnos de uma atividade: manhã 08–12, tarde 14–18 e noite 18–22 (os mesmos da disponibilidade). */
class Turnos
{
    /** @return Collection<int, array{0: Carbon, 1: Carbon}> um intervalo por dia e turno, em ordem */
    public static function periodos(?array $turnos): Collection
    {
        return collect(Disponibilidade::normalizar($turnos))->flatMap(fn (array $doDia, string $dia) => collect($doDia)->map(fn (string $t) => [
            Carbon::parse($dia)->setTime(Voluntario::PERIODOS[$t]['de'], 0),
            Carbon::parse($dia)->setTime(Voluntario::PERIODOS[$t]['ate'], 0),
        ]))->values();
    }

    /** Total de horas somando os turnos marcados. */
    public static function horas(?array $turnos): int
    {
        return (int) self::periodos($turnos)->sum(fn ($p) => $p[0]->diffInHours($p[1]));
    }

    /** Algum intervalo de um lado coincide com algum do outro? (encostar não é coincidir) */
    public static function sobrepoe(Collection $a, Collection $b): bool
    {
        return $a->contains(fn ($x) => $b->contains(fn ($y) => $x[0]->lt($y[1]) && $x[1]->gt($y[0])));
    }
}
