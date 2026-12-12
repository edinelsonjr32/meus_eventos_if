<?php

namespace App\Support;

/** Carga horária em horas, com frações (0,5 = 30 minutos): leitura do que foi digitado e texto para exibir. */
final class Horas
{
    /** Número no padrão brasileiro, para os modelos de certificado ("{CARGA_HORARIA} horas"): 0,5 · 2 · 1,75. */
    public static function formatar(float|int|string|null $horas): string
    {
        return rtrim(rtrim(number_format(round((float) $horas, 2), 2, ',', ''), '0'), ',');
    }

    /** Texto curto para telas: 30min · 1h30 · 2h. */
    public static function curto(float|int|string|null $horas): string
    {
        $minutos = (int) round((float) $horas * 60);
        $h = intdiv($minutos, 60);
        $resto = $minutos % 60;

        if ($h === 0) {
            return $resto . 'min';
        }

        return $resto > 0 ? $h . 'h' . str_pad((string) $resto, 2, '0', STR_PAD_LEFT) : $h . 'h';
    }

    /** "0,5" digitado com vírgula vira "0.5"; outros valores seguem como vieram. */
    public static function normalizar(mixed $valor): mixed
    {
        return is_string($valor) ? str_replace(',', '.', trim($valor)) : $valor;
    }
}
