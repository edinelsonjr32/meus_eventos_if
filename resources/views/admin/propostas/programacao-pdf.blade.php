<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Programação dos minicursos — {{ $evento->titulo }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #111827; margin: 0; }
        .topo { border-bottom: 3px solid #059669; padding-bottom: 3mm; margin-bottom: 5mm; }
        .instituicao { font-size: 8.5pt; color: #047857; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        h1 { font-size: 15pt; margin: 1mm 0; }
        .sub { color: #6b7280; font-size: 8.5pt; }
        h2 { font-size: 11pt; background: #d1fae5; color: #065f46; padding: 2mm 3mm; margin: 5mm 0 0; page-break-after: avoid; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th { text-align: left; font-size: 8pt; text-transform: uppercase; color: #4b5563; border-bottom: 1px solid #9ca3af; padding: 1.5mm 2mm; }
        td { border-bottom: 1px solid #e5e7eb; padding: 1.8mm 2mm; vertical-align: top; word-wrap: break-word; }
        tr { page-break-inside: avoid; }
        .tipo { color: #6b7280; font-size: 8pt; }
        .rodape { position: fixed; bottom: -9mm; left: 0; right: 0; text-align: center; font-size: 7.5pt; color: #9ca3af; }
    </style>
</head>
<body>
    <div class="rodape">Programação sujeita a alterações · gerada em {{ now()->format('d/m/Y \à\s H:i') }}</div>

    <div class="topo">
        <div class="instituicao">Instituto Federal do Pará — Campus Óbidos</div>
        <h1>{{ $evento->titulo }}</h1>
        <div class="sub">Programação {{ $tipo ? 'de ' . mb_strtolower($tipos[$tipo]) . 's' : 'dos minicursos e oficinas' }} · {{ $total }} atividade(s)</div>
    </div>

    @foreach($porDia as $dia => $itens)
        <h2>{{ \Illuminate\Support\Str::ucfirst(mb_strtolower(\Illuminate\Support\Carbon::parse($dia)->translatedFormat('l, d \d\e F'))) }}</h2>
        <table>
            <thead><tr><th style="width:13%">Horário</th><th style="width:37%">Atividade</th><th style="width:24%">Ministrante(s)</th><th style="width:16%">Local</th><th style="width:5%">C.H.</th><th style="width:5%">Vagas</th></tr></thead>
            <tbody>
                @foreach($itens as $a)
                    <tr>
                        <td>{{ $a->data_inicio->format('H:i') }} – {{ $a->data_fim->format('H:i') }}</td>
                        <td><strong>{{ $a->titulo }}</strong><br><span class="tipo">{{ $a->tipoRotulo() }}@if($a->partes > 1) · turno {{ $a->parte }} de {{ $a->partes }}@endif</span></td>
                        <td>{{ $a->responsavel ?: '—' }}</td>
                        <td>{{ $a->local ?: 'A definir' }}</td>
                        <td>{{ (float) $a->carga_horaria }}h</td>
                        <td>{{ $a->vagas ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
</body>
</html>
