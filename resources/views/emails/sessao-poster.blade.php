@php
    $atualizacao = $tipo === 'atualizacao';
    $titulo = $atualizacao ? 'A sessão de apresentação do seu pôster foi atualizada' : 'Sessão e horário da apresentação do seu pôster';
    $linhas = ['Evento' => $trabalho->evento->titulo, 'Protocolo' => $trabalho->codigo, 'Trabalho' => $trabalho->titulo, 'Sessão' => $sessao->titulo];
    foreach ($periodos as $i => $p) {
        $quando = ucfirst($p[0]->translatedFormat('l, d \d\e F')) . ' · ' . $p[0]->format('H:i') . ($p[1] ? ' às ' . $p[1]->format('H:i') : '');
        $linhas[$periodos->count() > 1 ? 'Turno ' . ($i + 1) : 'Dia e horário'] = $quando;
    }
    $linhas['Local'] = $sessao->local;
    $primeiro = $periodos->first()[0];
@endphp
<x-email.layout :titulo="$titulo" :preheader="$trabalho->codigo . ' · ' . $sessao->titulo . ' · ' . ucfirst($primeiro->translatedFormat('d/m'))">
    <x-email.dados :linhas="array_filter($linhas)" />

    @if($atualizacao)
        <x-email.aviso tipo="alerta">O dia, o turno ou o local da sessão mudaram. Considere esta mensagem no lugar das anteriores.</x-email.aviso>
    @else
        <x-email.aviso tipo="info">Confira o dia, o turno e o local da sessão do seu pôster. Se houver qualquer mudança, você receberá um novo aviso.</x-email.aviso>
    @endif

    <x-email.perfil area="Meus Trabalhos" :href="route('trabalhos.index')" />
</x-email.layout>
