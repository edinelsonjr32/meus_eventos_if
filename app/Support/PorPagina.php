<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Quantidade de itens por página nas listas da gestão (escolhida na tela, até 200). */
class PorPagina
{
    public const OPCOES = [20, 50, 100, 200];

    public static function valor(Request $request, int $padrao = 20): int
    {
        $v = (int) $request->input('por_pagina');

        return in_array($v, self::OPCOES, true) ? $v : $padrao;
    }
}
