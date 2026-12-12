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
        th.dia { font-size: 11pt; text-transform: none; background: #d1fae5; color: #065f46; padding: 2mm 3mm; border-bottom: 0; }
        table { margin-top: 5mm; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 8pt; text-transform: uppercase; color: #4b5563; border-bottom: 1px solid #9ca3af; padding: 1.5mm 2mm; }
        td { border-bottom: 1px solid #e5e7eb; padding: 1.8mm 2mm; vertical-align: top; word-wrap: break-word; }
        tr { page-break-inside: avoid; }
        .tipo { color: #6b7280; font-size: 8pt; }
        .turnos { font-size: 8pt; font-weight: bold; }
        .legenda { border: 1px solid #d1d5db; border-radius: 2mm; padding: 2mm 3mm; font-size: 8.5pt; margin-bottom: 2mm; }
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

    @if($porDia->flatten(1)->contains(fn ($a) => $a->partes > 1))
        <div class="legenda">Linhas <strong>coloridas, com faixa à esquerda</strong>, são atividades com <strong>mais de um turno</strong>: a mesma cor aparece em todos os turnos e dias dela.</div>
    @endif

    @foreach($porDia as $dia => $itens)
        <table>
            <thead><tr><th colspan="6" class="dia">{{ \Illuminate\Support\Str::ucfirst(mb_strtolower(\Illuminate\Support\Carbon::parse($dia)->translatedFormat('l, d \d\e F'))) }}</th></tr><tr><th style="width:13%">Horário</th><th style="width:37%">Atividade</th><th style="width:24%">Ministrante(s)</th><th style="width:16%">Local</th><th style="width:5%">C.H.</th><th style="width:5%">Vagas</th></tr></thead>
            <tbody>
                @foreach($itens as $a)
                    @php $varias = $a->partes > 1; @endphp
                    <tr @if($varias) style="background-color: {{ $a->cor_turnos[1] }}" @endif>
                        <td @if($varias) style="border-left: 2mm solid {{ $a->cor_turnos[0] }}" @endif>{{ $a->data_inicio->format('H:i') }} – {{ $a->data_fim->format('H:i') }}</td>
                        <td><strong>{{ $a->titulo }}</strong><br><span class="tipo">{{ $a->tipoRotulo() }}</span>@if($varias)<br><span class="turnos" style="color: {{ $a->cor_turnos[0] }}">TURNO {{ $a->parte }} DE {{ $a->partes }} · {{ $a->quando() }}</span>@endif</td>
                        <td>{{ $a->responsavel ?: '—' }}</td>
                        <td>{{ $a->local ?: 'A definir' }}</td>
                        <td>{{ \App\Support\Horas::curto($a->carga_horaria) }}</td>
                        <td>{{ $a->vagas ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
</body>
</html>
