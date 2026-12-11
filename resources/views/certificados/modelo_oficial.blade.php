<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Certificado</title>
    <style>
        /* Zera margens da página para o fundo cobrir tudo */
        @page { margin: 0cm 0cm; }
        body { font-family: 'Times New Roman', serif; margin: 0; padding: 0; }

        /* --- CORREÇÃO DO TAMANHO DA IMAGEM DE FUNDO --- */
        .background-full {
            position: fixed; /* Fixa em relação à página */
            top: 0cm;
            left: 0cm;
            /* Força as dimensões exatas de uma folha A4 Paisagem */
            width: 297mm;
            height: 210mm;
            z-index: -1000; /* Garante que fique atrás de tudo */
        }

        /* Layout Principal */
        .container {
            /* Padding ajustado para não ficar muito na borda do papel */
            padding: 40px 60px;
            text-align: center;
            position: relative;
            z-index: 10;
        }

        .header { margin-bottom: 30px; margin-top: 20px; }
        .brasao { height: 90px; margin-bottom: 10px; }

        .content-text {
            font-size: 20px;
            line-height: 1.6; /* Espaçamento ligeiramente reduzido para caber melhor */
            text-align: justify;
            margin-bottom: 40px;
            margin-top: 30px;
        }
        .highlight { font-weight: bold; }

        /* Assinaturas */
        .signatures-table { width: 100%; margin-top: 40px; border-collapse: collapse; page-break-inside: avoid; }
        .signatures-table td { text-align: center; vertical-align: bottom; padding: 0 10px; }
        /* Limita o tamanho das imagens de assinatura também */
        .sig-img { height: 60px; width: auto; display: block; margin: 0 auto 5px auto; max-width: 180px; }
        .sig-line { border-top: 1px solid #000; width: 90%; margin: 5px auto; }
        .sig-name { font-weight: bold; font-size: 14px; margin-top: 5px; }
        .sig-role { font-size: 12px; color: #555; }

        /* Rodapé */
        .footer-validation {
            position: absolute; bottom: 25px; left: 60px; right: 60px;
            font-size: 10px; text-align: left; color: #666;
        }
        /* Limita o tamanho do QR Code */
        .qr-code { float: right; width: 70px; height: 70px; margin-top: -20px; }

        /* 2ª página opcional: lista de trabalhos avaliados (mesmo fundo e mesma identidade da 1ª) */
        .pagina-lista { page-break-before: always; padding: 45px 60px 0 60px; text-align: center; position: relative; z-index: 10; }
        .pagina-lista h2 { text-transform: uppercase; color: #064e3b; font-size: 26px; margin: 8px 0 4px 0; border-bottom: 2px solid #daa520; display: inline-block; padding-bottom: 4px; }
        .pagina-lista .sub { font-size: 13px; color: #444; margin: 8px 0 14px 0; }
        .lista-trabalhos { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; }
        .lista-trabalhos th { background: #064e3b; color: #fff; padding: 6px 8px; font-size: 12px; text-transform: uppercase; }
        .lista-trabalhos td { padding: 5px 8px; border-bottom: 1px solid #daa520; vertical-align: top; }
        .lista-trabalhos tr.zebra td { background: rgba(6, 78, 59, 0.06); }
        .lista-rodape { position: absolute; bottom: 25px; left: 60px; right: 60px; font-size: 10px; text-align: left; color: #666; }
    </style>
</head>
<body>
    @php
        // Aceita certificado de frequência ($frequencia) ou dados avulsos (equipe): código, link e data de emissão
        $hashCert = $hashCert ?? $frequencia->hash_validacao;
        $urlValidacao = $urlValidacao ?? route('certificado.validar', $hashCert);
        $emitidoEm = $emitidoEm ?? $frequencia->created_at;
    @endphp

    @if($imgFundo)
        <img src="{{ $imgFundo }}" class="background-full">
    @else
        <div style="position:fixed; top:0; left:0; width:297mm; height:210mm; border: 15px solid #064e3b; z-index:-1000; background: #fff; box-sizing: border-box;"></div>
    @endif

    <div class="container">

        <div class="header">
            @if($imgBrasao)
                <img src="{{ $imgBrasao }}" class="brasao">
            @else
                <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/b/bc/Coat_of_arms_of_Brazil.svg/1200px-Coat_of_arms_of_Brazil.svg.png" class="brasao">
            @endif

            <div class="institute-name" style="margin-top: 10px; font-size: 14px; line-height: 1.3;">
                {!! nl2br(e($textoCabecalho)) !!}
            </div>

            <h1 style="text-transform: uppercase; color: #064e3b; margin-top: 15px; font-size: 42px; border-bottom: 2px solid #daa520; display: inline-block; padding-bottom: 5px;">CERTIFICADO</h1>
        </div>

        <div class="content-text">
            {!! nl2br($textoCorpo) !!}
        </div>

        @if($assinaturas->count() > 0)
            <table class="signatures-table">
                <tr>
                    @foreach($assinaturas as $ass)
                        <td width="{{ 100 / $assinaturas->count() }}%">
                            @if(isset($ass->img_base64) && $ass->img_base64)
                                <img src="{{ $ass->img_base64 }}" class="sig-img">
                            @else
                                <div style="height: 60px;"></div>
                            @endif

                            <div class="sig-name">{{ $ass->nome }}</div>
                            <div class="sig-role">{{ $ass->cargo }}</div>
                        </td>
                    @endforeach
                </tr>
            </table>
        @endif

        <div class="footer-validation">
            <img src="data:image/svg+xml;base64,{{ base64_encode((string) \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(150)->margin(0)->generate($urlValidacao)) }}" class="qr-code">

            <strong>Registro de Autenticidade:</strong> {{ $hashCert }} <br>
            Verifique em: {{ $urlValidacao }}<br>

            @if($textoRodape)
                <br><span style="color: #888;">{!! nl2br(e($textoRodape)) !!}</span>
            @endif

            <br>Emitido eletronicamente em: {{ $emitidoEm->format('d/m/Y H:i') }}
        </div>

    </div>

    @if(!empty($trabalhosAvaliados) && $trabalhosAvaliados->isNotEmpty())
        @foreach($trabalhosAvaliados->chunk(9) as $grupo)
            <div class="pagina-lista">
                @if($imgBrasao)
                    <img src="{{ $imgBrasao }}" style="height: 55px;">
                @endif
                <div><h2>Trabalhos avaliados</h2></div>
                <div class="sub">
                    Relação dos {{ $trabalhosAvaliados->count() }} {{ $trabalhosAvaliados->count() === 1 ? 'trabalho avaliado' : 'trabalhos avaliados' }} na fase de avaliação escrita
                    @if($trabalhosAvaliados->count() > 9) · página {{ $loop->iteration }} de {{ $loop->count }} @endif
                </div>
                <table class="lista-trabalhos">
                    <thead><tr><th width="6%">Nº</th><th width="14%">Código</th><th>Título do trabalho</th><th width="24%">Área temática</th></tr></thead>
                    <tbody>
                        @foreach($grupo as $t)
                            <tr class="{{ $loop->odd ? '' : 'zebra' }}">
                                <td>{{ ($loop->parent->iteration - 1) * 9 + $loop->iteration }}</td>
                                <td>{{ $t->codigo }}</td>
                                <td>{{ \Illuminate\Support\Str::limit($t->titulo, 140) }}</td>
                                <td>{{ $t->area?->nome ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="lista-rodape">
                    <strong>Registro de Autenticidade:</strong> {{ $hashCert }} · Verifique em: {{ $urlValidacao }}
                </div>
            </div>
        @endforeach
    @endif
</body>
</html>
