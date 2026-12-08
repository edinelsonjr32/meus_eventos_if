<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Distribuição de voluntários — {{ $evento->titulo }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #111827; margin: 0; }
        .topo { border-bottom: 3px solid #059669; padding-bottom: 3mm; margin-bottom: 5mm; }
        .instituicao { font-size: 8.5pt; color: #047857; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        h1 { font-size: 15pt; margin: 1mm 0; }
        h2 { font-size: 11pt; margin: 4mm 0 1mm; color: #065f46; }
        .sub { color: #6b7280; font-size: 8.5pt; }
        .atividade { border: 1px solid #d1d5db; border-radius: 2mm; padding: 2mm 3mm; margin-top: 4mm; background: #f9fafb; }
        .atividade .t { font-weight: bold; font-size: 10pt; }
        .atividade .d { color: #4b5563; font-size: 8.5pt; }
        table { width: 100%; border-collapse: collapse; margin-top: 2mm; }
        th { text-align: left; font-size: 8pt; text-transform: uppercase; color: #4b5563; border-bottom: 1px solid #9ca3af; padding: 1.2mm 2mm; }
        td { border-bottom: 1px solid #e5e7eb; padding: 1.4mm 2mm; vertical-align: top; }
        tr { page-break-inside: avoid; }
        .alerta { color: #b45309; font-size: 8pt; }
        .vazio { color: #9ca3af; font-style: italic; font-size: 8.5pt; }
        .rodape { position: fixed; bottom: -9mm; left: 0; right: 0; text-align: center; font-size: 7.5pt; color: #9ca3af; }
    </style>
</head>
<body>
    <div class="rodape">Distribuição de voluntários · gerada em {{ now()->format('d/m/Y \à\s H:i') }}</div>

    <div class="topo">
        <div class="instituicao">Instituto Federal do Pará — Campus Óbidos</div>
        <h1>{{ $evento->titulo }}</h1>
        <div class="sub">Distribuição de voluntários por atividade · {{ $totalAprovados }} aprovado(s) · {{ $totalVinculos }} vínculo(s){{ $totalVagas ? ' · ' . $totalVinculos . '/' . $totalVagas . ' vagas (atividades com limite)' : '' }}</div>
    </div>

    @foreach($demandas as $d)
        <div class="atividade">
            <div class="t">{{ $d->titulo }}</div>
            <div class="d">
                @if($d->data_inicio){{ $d->quando() }} · @endif
                @if($d->local){{ $d->local }} · @endif
                {{ rtrim(rtrim(number_format($d->carga_horaria, 1, ',', ''), '0'), ',') }} h
                · {{ $d->voluntarios->count() }}{{ $d->vagas ? '/' . $d->vagas : '' }} voluntário(s)
                @if($d->responsavel_nome) · Responsável: {{ $d->responsavel_nome }}@endif
            </div>
        </div>
        @if($d->voluntarios->isEmpty())
            <p class="vazio">Nenhum voluntário vinculado.</p>
        @else
            <table>
                <thead><tr><th style="width:4%">#</th><th style="width:40%">Voluntário</th><th style="width:26%">WhatsApp</th><th style="width:30%">Observação</th></tr></thead>
                <tbody>
                    @foreach($d->voluntarios->sortBy(fn ($v) => mb_strtolower($v->usuario->name))->values() as $i => $vol)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ $vol->usuario->name }}</td>
                            <td>{{ $vol->telefone ?: '—' }}</td>
                            <td>{!! $vol->faltaDisponibilidade($d) ? '<span class="alerta">fora da disponibilidade informada</span>' : '—' !!}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach

    <h2>Aprovados sem atividade ({{ $semAtividade->count() }})</h2>
    @if($semAtividade->isEmpty())
        <p class="vazio">Todos os aprovados estão em alguma atividade.</p>
    @else
        <table>
            <thead><tr><th style="width:4%">#</th><th style="width:46%">Voluntário</th><th style="width:50%">WhatsApp</th></tr></thead>
            <tbody>
                @foreach($semAtividade as $i => $vol)
                    <tr><td>{{ $i + 1 }}</td><td>{{ $vol->usuario->name }}</td><td>{{ $vol->telefone ?: '—' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
