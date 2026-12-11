<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Evento;
use App\Models\NoticiaAnexo;
use App\Models\NoticiaEvento;
use App\Services\NotificadorDeNoticias;
use App\Support\HtmlSeguro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Notícias e informações do evento, publicadas ao longo do tempo na página pública. */
class NoticiaEventoController extends Controller
{
    public const DISCO = 'local';          // privado: o arquivo só sai pela rota de download da notícia
    public const MAX_ANEXOS = 10;          // por notícia
    public const MAX_KB = 20480;           // 20 MB cada
    public const EXTENSOES = 'pdf,jpg,jpeg,png,gif,webp,doc,docx,xls,xlsx,ppt,pptx,odt,ods,odp,txt,csv,zip';

    public function index(Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        $noticias = $evento->noticias()->orderByDesc('fixada')->orderByDesc('publicado_em')->orderByDesc('id')->paginate(15);

        $totalDestinatarios = app(NotificadorDeNoticias::class)->destinatarios($evento)->count();

        return view('admin.noticias.index', compact('evento', 'noticias', 'totalDestinatarios'));
    }

    public function store(Request $request, Evento $evento)
    {
        $this->authorize('gerenciar', $evento);

        $dados = $this->dados($request);
        $anexos = $this->validarAnexos($request);

        $noticia = $evento->noticias()->create($dados + ['criado_por' => $request->user()->id]);
        $this->guardarAnexos($noticia, $anexos);

        return redirect()->route('admin.noticias.index', $evento)->with('success', 'Notícia salva.' . $this->avisar($noticia));
    }

    public function edit(Evento $evento, NoticiaEvento $noticia)
    {
        $this->conferir($evento, $noticia);

        $totalDestinatarios = app(NotificadorDeNoticias::class)->destinatarios($evento)->count();

        return view('admin.noticias.edit', compact('evento', 'noticia', 'totalDestinatarios'));
    }

    public function update(Request $request, Evento $evento, NoticiaEvento $noticia)
    {
        $this->conferir($evento, $noticia);

        $dados = $this->dados($request, $noticia);
        $anexos = $this->validarAnexos($request, $noticia);

        $noticia->update($dados);
        $this->removerAnexos($noticia, (array) $request->input('remover_anexos', []));
        $this->guardarAnexos($noticia, $anexos);

        return redirect()->route('admin.noticias.index', $evento)->with('success', 'Notícia atualizada.' . $this->avisar($noticia));
    }

    /** Botão "Reenviar aviso". */
    public function avisarDeNovo(Evento $evento, NoticiaEvento $noticia, NotificadorDeNoticias $notificador)
    {
        $this->conferir($evento, $noticia);

        try {
            $n = $notificador->reenviar($noticia);
        } catch (\DomainException $e) {
            return redirect()->route('admin.noticias.index', $evento)->withErrors(['aviso' => $e->getMessage()]);
        }

        return redirect()->route('admin.noticias.index', $evento)
            ->with('success', $n ? "{$n} e-mail(s) aos inscritos colocado(s) na fila de envio." : 'Não há inscritos com e-mail para avisar.');
    }

    public function destroy(Evento $evento, NoticiaEvento $noticia)
    {
        $this->conferir($evento, $noticia);
        $caminhos = $noticia->anexos()->pluck('caminho')->all();
        $noticia->delete();
        Storage::disk(self::DISCO)->delete($caminhos);

        return redirect()->route('admin.noticias.index', $evento)->with('success', 'Notícia excluída.');
    }

    /** Envia o aviso (se marcado e a notícia já estiver no ar) e devolve a frase para a mensagem de sucesso. */
    private function avisar(NoticiaEvento $noticia): string
    {
        if ($noticia->notificado_em) {
            return '';
        }
        if (!$noticia->notificar_inscritos) {
            return ' Nenhum e-mail foi enviado: a opção "Avisar os inscritos por e-mail" está desligada. Para avisar, edite a notícia, ligue a opção e salve.';
        }
        if ($noticia->situacao() === 'agendada') {
            return ' Os inscritos serão avisados por e-mail quando ela entrar no ar.';
        }
        if ($noticia->situacao() === 'rascunho') {
            return ' O e-mail aos inscritos só sai quando a notícia ficar visível no site.';
        }
        $n = app(NotificadorDeNoticias::class)->notificar($noticia);

        return $n ? " {$n} e-mail(s) aos inscritos colocado(s) na fila de envio." : ' Não há inscritos com e-mail para avisar.';
    }

    /** Valida os arquivos novos junto com os campos, antes de gravar qualquer coisa. */
    private function validarAnexos(Request $request, ?NoticiaEvento $atual = null): array
    {
        $request->validate([
            'anexos' => ['nullable', 'array', 'max:' . self::MAX_ANEXOS],
            'anexos.*' => ['file', 'mimes:' . self::EXTENSOES, 'max:' . self::MAX_KB],
        ], [
            'anexos.max' => 'Envie no máximo ' . self::MAX_ANEXOS . ' arquivos por vez.',
            'anexos.*.mimes' => 'Tipo de arquivo não permitido. Use PDF, imagem, documento do Office, TXT, CSV ou ZIP.',
            'anexos.*.max' => 'Cada arquivo pode ter no máximo ' . (self::MAX_KB / 1024) . ' MB.',
            'anexos.*.file' => 'Não foi possível enviar um dos arquivos.',
        ]);

        $novos = array_values(array_filter((array) $request->file('anexos')));
        $mantidos = $atual ? $atual->anexos()->whereNotIn('id', array_map('intval', (array) $request->input('remover_anexos', [])))->count() : 0;
        if ($mantidos + count($novos) > self::MAX_ANEXOS) {
            throw \Illuminate\Validation\ValidationException::withMessages(['anexos' => 'Uma notícia pode ter no máximo ' . self::MAX_ANEXOS . ' anexos.']);
        }

        return $novos;
    }

    private function guardarAnexos(NoticiaEvento $noticia, array $arquivos): void
    {
        foreach ($arquivos as $arq) {
            $caminho = $arq->store("noticias/{$noticia->evento_id}/{$noticia->id}", self::DISCO);
            $noticia->anexos()->create([
                'nome_original' => mb_substr(basename($arq->getClientOriginalName()), 0, 200),
                'caminho' => $caminho,
                'mime' => $arq->getMimeType(),
                'tamanho' => $arq->getSize(),
            ]);
        }
    }

    /** Remove só anexos desta notícia (ids de outra notícia são ignorados). */
    private function removerAnexos(NoticiaEvento $noticia, array $ids): void
    {
        $alvo = $noticia->anexos()->whereIn('id', array_map('intval', $ids))->get();
        foreach ($alvo as $a) {
            Storage::disk(self::DISCO)->delete($a->caminho);
            $a->delete();
        }
    }

    public function baixarAnexo(Evento $evento, NoticiaEvento $noticia, NoticiaAnexo $anexo)
    {
        $this->conferir($evento, $noticia);
        abort_unless($anexo->noticia_id === $noticia->id, 404);

        return $this->entregar($anexo);
    }

    public static function entregar(NoticiaAnexo $anexo)
    {
        abort_unless(Storage::disk(self::DISCO)->exists($anexo->caminho), 404);
        $inline = $anexo->ehImagem() || $anexo->mime === 'application/pdf';

        return Storage::disk(self::DISCO)->response($anexo->caminho, $anexo->nome_original, [
            'Content-Type' => $anexo->mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ], $inline ? 'inline' : 'attachment');
    }

    private function conferir(Evento $evento, NoticiaEvento $noticia): void
    {
        $this->authorize('gerenciar', $evento);
        abort_unless($noticia->evento_id === $evento->id, 404);
    }

    private function dados(Request $request, ?NoticiaEvento $atual = null): array
    {
        $d = $request->validate([
            'titulo' => ['required', 'string', 'max:160'],
            'conteudo' => ['required', 'string', 'max:60000'],
            'publicado_em' => ['nullable', 'date'],
        ], ['titulo.required' => 'Informe o título.', 'conteudo.required' => 'Escreva o texto da notícia.']);

        $d['conteudo'] = HtmlSeguro::limpar($d['conteudo']);
        if ($d['conteudo'] === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['conteudo' => 'Escreva o texto da notícia.']);
        }
        $d['publicado_em'] = $d['publicado_em'] ?? $atual?->publicado_em ?? now();
        $d['publicada'] = $request->boolean('publicada');
        $d['fixada'] = $request->boolean('fixada');
        if (!$atual?->notificado_em) {   // depois de enviado, o aviso não se repete nem se desfaz
            $d['notificar_inscritos'] = $request->boolean('notificar_inscritos');
        }

        return $d;
    }
}
