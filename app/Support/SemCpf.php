<?php

namespace App\Support;

/**
 * O CPF não deve aparecer no texto dos certificados. Modelos antigos, salvos pela gestão, ainda podem ter o
 * trecho "inscrito(a) sob o CPF nº {CPF}" ou o marcador {CPF}: aqui eles são removidos antes de montar o texto.
 */
class SemCpf
{
    public static function remover(string $modelo): string
    {
        // "…, inscrito(a) sob o CPF nº <b>{CPF}</b>," / ", CPF {CPF}," / "CPF: {CPF}" (com ou sem negrito)
        $modelo = preg_replace_callback(
            '/,?\s*(?:inscrit[oa](?:\(a\))?\s+(?:sob\s+o\s+|no\s+|com\s+o\s+)?)?(?:CPF|C\.P\.F\.)\s*(?:sob\s+o\s+|n[ºo°.]*\s*)*[:\s]*(?:<(?:b|strong)>)?\s*\{CPF\}\s*(?:<\/(?:b|strong)>)?\s*(,?)/iu',
            fn ($m) => $m[1] === ',' ? ' ' : '',
            $modelo
        );

        // Qualquer {CPF} que sobrou (modelo com outra redação) some, em vez de aparecer literal ou com o número
        return str_replace('{CPF}', '', $modelo);
    }
}
