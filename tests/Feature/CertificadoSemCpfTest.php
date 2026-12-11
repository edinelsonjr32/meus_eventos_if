<?php

use App\Support\SemCpf;

it('remove o trecho do CPF dos modelos, com ou sem negrito e vírgulas', function (string $modelo, string $esperado) {
    expect(preg_replace('/\s+/', ' ', trim(SemCpf::remover($modelo))))->toBe($esperado);
})->with([
    'padrão antigo' => ['Certificamos que <b>{PARTICIPANTE}</b>, inscrito(a) sob o CPF nº <b>{CPF}</b>, participou da atividade', 'Certificamos que <b>{PARTICIPANTE}</b> participou da atividade'],
    'CPF simples' => ['Certificamos que <b>{AUTOR}</b>, CPF {CPF}, participou como', 'Certificamos que <b>{AUTOR}</b> participou como'],
    'dois pontos' => ['Fulano, CPF: {CPF}, atuou', 'Fulano atuou'],
    'inscrito no CPF sob o' => ['Fulano, inscrito(a) no CPF sob o nº {CPF}, participou', 'Fulano participou'],
    'sem o trecho' => ['Certificamos que Fulano participou', 'Certificamos que Fulano participou'],
    'marcador solto' => ['Documento {CPF} do participante', 'Documento do participante'],
]);

it('nenhum texto padrão de certificado cita CPF', function () {
    foreach ([
        \App\Services\CertificadoEquipeService::CORPO_PADRAO, \App\Services\CertificadoEquipeService::CORPO_MINISTRANTE,
        \App\Services\CertificadoEquipeService::CORPO_VOLUNTARIO, \App\Models\TrabalhoConfig::CERT_CORPO_PADRAO,
    ] as $texto) {
        expect(stripos($texto, 'cpf'))->toBeFalse();
    }
});
