<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

// Controllers Administrativos
use App\Http\Controllers\Admin\EventoController;
use App\Http\Controllers\Admin\AtividadeController;
use App\Http\Controllers\Admin\EquipeController;
use App\Http\Controllers\Admin\CredenciamentoController;

// Controllers Públicos
use App\Http\Controllers\Publico\FrequenciaController;
use App\Http\Controllers\Publico\CertificadoController;
use App\Http\Controllers\Publico\EventoPublicoController;

// Controller do Inscrito (Área Logada)
use App\Http\Controllers\Inscrito\AgendaController;
use App\Http\Controllers\ProfileController;

/*
|--------------------------------------------------------------------------
| Rotas Públicas (Acesso livre)
|--------------------------------------------------------------------------
*/

// Ícone do site (favicon)
Route::get('/robots.txt', [\App\Http\Controllers\Publico\SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [\App\Http\Controllers\Publico\SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/icone.svg', [\App\Http\Controllers\IconeController::class, 'svg'])->name('icone.svg');
Route::get('/icone.png', [\App\Http\Controllers\IconeController::class, 'png'])->name('icone.png');

// Política de Privacidade (LGPD)
Route::view('/privacidade', 'privacidade')->name('privacidade');

// Portal de Eventos (página inicial pública)
Route::get('/', [\App\Http\Controllers\Publico\PortalController::class, 'home'])->name('home');

// Confirmação de recebimento do aviso de sala e horário (o código secreto do e-mail é a chave)
Route::middleware('throttle:60,1')->group(function () {
    $c = \App\Http\Controllers\ApresentacaoConfirmacaoController::class;
    Route::get('/apresentacoes/confirmar/{token}', [$c, 'mostrar'])->where('token', '[A-Za-z0-9]{40}')->name('apresentacao.confirmar');
    Route::post('/apresentacoes/confirmar/{token}', [$c, 'confirmar'])->where('token', '[A-Za-z0-9]{40}')->name('apresentacao.confirmar.registrar');
});

// Anais de Trabalhos (públicos somente após a publicação pela gestão)
// Endereço antigo (/anais) continua funcionando: redireciona para o novo
Route::get('e/{slug}/anais/{resto?}', function (string $slug, ?string $resto = null) {
    return redirect('/e/' . $slug . '/trabalhos-publicados' . ($resto ? '/' . $resto : ''), 301);
})->where('resto', '.*');

Route::prefix('e/{slug}/trabalhos-publicados')->name('anais.')->middleware('throttle:anais')->group(function () {
    $c = \App\Http\Controllers\Publico\AnaisController::class;
    Route::get('/', [$c, 'index'])->name('index');
    Route::get('/pdf', [$c, 'pdfAnais'])->name('pdf');
    Route::get('/{codigo}', [$c, 'show'])->name('show');
    Route::get('/{codigo}/pdf', [$c, 'pdfTrabalho'])->name('trabalho.pdf');
    Route::post('/{codigo}/certificado', [$c, 'certificado'])->middleware('throttle:anais-certificado')->name('certificado');
});

// Landing Pages de Eventos Específicos & Inscrição
Route::prefix('e')->group(function () {
    Route::get('/{slug}', [EventoPublicoController::class, 'show'])->name('evento.publico.show');
    Route::get('/{slug}/programacao', [EventoPublicoController::class, 'programacao'])->name('evento.publico.programacao');
    Route::get('/{slug}/apresentacoes', [EventoPublicoController::class, 'apresentacoes'])->name('evento.publico.apresentacoes');
    Route::get('/{slug}/resultados', [EventoPublicoController::class, 'resultados'])->name('evento.publico.resultados');
    Route::get('/{slug}/noticias/{noticia}/anexos/{anexo}', [EventoPublicoController::class, 'anexoNoticia'])->whereNumber(['noticia', 'anexo'])->name('evento.publico.noticia.anexo');
    // A inscrição exige conta: quem não está logado é levado ao login/cadastro e volta ao evento depois
    Route::post('/{slug}', [EventoPublicoController::class, 'store'])->middleware('auth')->name('evento.publico.store');
    Route::get('/{slug}/inscrever', [EventoPublicoController::class, 'inscrever'])->middleware('auth')->name('evento.publico.inscrever');
    Route::get('/{slug}/acesso/{modo}', [EventoPublicoController::class, 'acesso'])->where('modo', 'entrar|cadastrar')->name('evento.publico.acesso');
    Route::get('/{slug}/confirmado', [EventoPublicoController::class, 'sucesso'])->name('evento.publico.sucesso');
});

// Registro de Frequência (QR Code)
Route::get('/frequencia/sucesso', function () {
    return view('publico.sucesso');
})->name('frequencia.sucesso');

// Registrar presença digitando o número da tela (QR rotativo), no navegador em que já está logado
Route::middleware('auth')->group(function () {
    Route::get('/presenca', [FrequenciaController::class, 'numero'])->name('presenca.numero');
    Route::post('/presenca', [FrequenciaController::class, 'usarNumero'])->middleware('throttle:10,1')->name('presenca.numero.usar');
});

Route::get('/frequencia/{token}', [FrequenciaController::class, 'index'])->name('frequencia.form');
Route::get('/frequencia/{token}/confirmada', [FrequenciaController::class, 'confirmada'])->middleware('auth')->name('frequencia.confirmada');
Route::get('/frequencia/{token}/situacao', [FrequenciaController::class, 'situacao'])->middleware('auth')->name('frequencia.situacao');
Route::get('/frequencia/{token}/csrf', [FrequenciaController::class, 'csrf'])->name('frequencia.csrf');
Route::get('/frequencia/{token}/acesso/{modo}', [FrequenciaController::class, 'acesso'])->where('modo', 'entrar|cadastrar')->name('frequencia.acesso');
// A presença exige conta: sem login a requisição é barrada (JSON recebe 401)
Route::post('/frequencia/{token}', [FrequenciaController::class, 'store'])->middleware('auth')->name('frequencia.store');

// Formulários abertos a visitantes: veem o formulário com aviso de login; enviar exige conta (os POST ficam na área logada)
Route::get('/e/{slug}/trabalhos/submeter', [\App\Http\Controllers\TrabalhoController::class, 'create'])->name('trabalhos.create');
Route::get('/propostas/chamada/{chamada}', [\App\Http\Controllers\PropostaController::class, 'create'])->name('propostas.create');
Route::get('/voluntariado/chamada/{chamada}', [\App\Http\Controllers\VoluntarioController::class, 'create'])->name('voluntariado.create');

// Certificados de trabalhos (código aleatório; limite de requisições contra enumeração)
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/certificado-trabalho/validar/{hash}', [\App\Http\Controllers\Publico\CertificadoTrabalhoController::class, 'validar'])->name('certificado.trabalho.validar');
    Route::get('/certificado-trabalho/download/{hash}', [\App\Http\Controllers\Publico\CertificadoTrabalhoController::class, 'download'])->name('certificado.trabalho.download');
    Route::get('/certificado-premiacao/validar/{hash}', [\App\Http\Controllers\Publico\CertificadoPremiacaoController::class, 'validar'])->name('certificado.premiacao.validar');
Route::get('/certificado-equipe/validar/{hash}', [\App\Http\Controllers\Publico\CertificadoEquipeController::class, 'validar'])->name('certificado.equipe.validar');
    Route::get('/certificado-equipe/download/{hash}', [\App\Http\Controllers\Publico\CertificadoEquipeController::class, 'download'])->name('certificado.equipe.download');
    Route::get('/certificado-premiacao/download/{hash}', [\App\Http\Controllers\Publico\CertificadoPremiacaoController::class, 'download'])->name('certificado.premiacao.download');
});

// Validação e Download de Certificados
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/certificado-avaliador/validar/{hash}', [\App\Http\Controllers\Publico\CertificadoAvaliadorController::class, 'validar'])->name('certificado.avaliador.validar');
    Route::get('/certificado-avaliador/download/{hash}', [\App\Http\Controllers\Publico\CertificadoAvaliadorController::class, 'download'])->name('certificado.avaliador.download');
    Route::get('/certificado-atividade/validar/{hash}', [\App\Http\Controllers\Publico\CertificadoAtividadeController::class, 'validar'])->name('certificado.atividade.validar');
    Route::get('/certificado-atividade/download/{hash}', [\App\Http\Controllers\Publico\CertificadoAtividadeController::class, 'download'])->name('certificado.atividade.download');
});
Route::get('/certificado/validar/{hash}', [CertificadoController::class, 'validar'])->name('certificado.validar');
Route::get('/certificado/download/{hash}', [CertificadoController::class, 'download'])->name('certificado.download');


/*
|--------------------------------------------------------------------------
| Rotas Autenticadas (Inscritos e Admins)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified'])->group(function () {

    // Central de notificações da plataforma (avisos de status de trabalho para a gestão)
    Route::get('/notificacoes', [\App\Http\Controllers\NotificacaoController::class, 'index'])->name('notificacoes.index');
    Route::post('/notificacoes/{id}/lida', [\App\Http\Controllers\NotificacaoController::class, 'lida'])->name('notificacoes.lida');
    Route::post('/notificacoes/ler-todas', [\App\Http\Controllers\NotificacaoController::class, 'lerTodas'])->name('notificacoes.ler-todas');

    // Redirecionamento Inteligente (Roteador de Dashboard)
    // Decide para onde o usuário vai baseada no papel (role)
    Route::get('/dashboard', function () {
        if (Auth::user()->role === 'admin') {
            return redirect()->route('admin.dashboard');
        }
        return redirect()->route('inscrito.dashboard');
    })->name('dashboard');

    // --- ÁREA DO INSCRITO (Minha Conta) ---
    Route::get('/minha-area/certificado-atividade/{registro}', [\App\Http\Controllers\Publico\CertificadoAtividadeController::class, 'meu'])->name('certificado.atividade.meu');

    Route::prefix('minha-area')->name('inscrito.')->group(function () {
        Route::get('/', [AgendaController::class, 'index'])->name('dashboard');
        Route::post('/atividade/{atividade}/toggle', [AgendaController::class, 'toggleAtividade'])->name('atividade.toggle');
    });

    // Mantém o login vivo enquanto a pessoa preenche formulários longos
    Route::get('/sessao/ping', fn () => response()->noContent())->name('sessao.ping');

    // --- TRABALHOS (autor) ---
    Route::get('/minha-area/trabalhos', [\App\Http\Controllers\TrabalhoController::class, 'index'])->name('trabalhos.index');
    Route::post('/e/{slug}/trabalhos', [\App\Http\Controllers\TrabalhoController::class, 'store'])->name('trabalhos.store');
    Route::get('/trabalhos/{trabalho}', [\App\Http\Controllers\TrabalhoController::class, 'show'])->name('trabalhos.show');
    Route::get('/trabalhos/{trabalho}/editar', [\App\Http\Controllers\TrabalhoController::class, 'edit'])->name('trabalhos.edit');
    Route::put('/trabalhos/{trabalho}', [\App\Http\Controllers\TrabalhoController::class, 'update'])->name('trabalhos.update');
    Route::get('/trabalhos/{trabalho}/arquivo', [\App\Http\Controllers\TrabalhoController::class, 'arquivo'])->name('trabalhos.arquivo');
    Route::post('/trabalhos/{trabalho}/autorizacao-publicacao', [\App\Http\Controllers\TrabalhoController::class, 'autorizarPublicacao'])->name('trabalhos.autorizacao-publicacao');
    Route::post('/trabalhos/{trabalho}/versao-final', [\App\Http\Controllers\TrabalhoController::class, 'enviarVersaoFinal'])->name('trabalhos.versao-final');
    Route::post('/trabalhos/{trabalho}/retirar', [\App\Http\Controllers\TrabalhoController::class, 'retirar'])->name('trabalhos.retirar');
    Route::post('/trabalhos/{trabalho}/recurso', [\App\Http\Controllers\TrabalhoRecursoController::class, 'store'])->name('trabalhos.recurso');
    Route::delete('/trabalhos/{trabalho}', [\App\Http\Controllers\TrabalhoController::class, 'excluir'])->name('trabalhos.excluir');

    // --- PROPOSTAS DE MINICURSO/OFICINA (proponente) ---
    Route::get('/minha-area/propostas', [\App\Http\Controllers\PropostaController::class, 'minhas'])->name('propostas.minhas');
    Route::post('/propostas/chamada/{chamada}', [\App\Http\Controllers\PropostaController::class, 'store'])->name('propostas.store');
    Route::get('/propostas/{proposta}', [\App\Http\Controllers\PropostaController::class, 'show'])->name('propostas.show');
    Route::get('/propostas/{proposta}/editar', [\App\Http\Controllers\PropostaController::class, 'edit'])->name('propostas.edit');
    Route::put('/propostas/{proposta}', [\App\Http\Controllers\PropostaController::class, 'update'])->name('propostas.update');
    Route::post('/propostas/{proposta}/retirar', [\App\Http\Controllers\PropostaController::class, 'retirar'])->name('propostas.retirar');
    Route::delete('/propostas/{proposta}', [\App\Http\Controllers\PropostaController::class, 'excluir'])->name('propostas.excluir');

    // --- VOLUNTARIADO (voluntário) ---
    Route::get('/minha-area/voluntariado', [\App\Http\Controllers\VoluntarioController::class, 'meu'])->name('voluntariado.meu');
    Route::post('/voluntariado/chamada/{chamada}', [\App\Http\Controllers\VoluntarioController::class, 'store'])->name('voluntariado.store');
    Route::delete('/voluntariado/{voluntario}', [\App\Http\Controllers\VoluntarioController::class, 'excluir'])->name('voluntariado.excluir');
    Route::post('/voluntariado/{voluntario}/desistir', [\App\Http\Controllers\VoluntarioController::class, 'desistir'])->name('voluntariado.desistir');
    Route::get('/voluntariado/{voluntario}/certificado', [\App\Http\Controllers\VoluntarioController::class, 'certificado'])->name('voluntariado.certificado');

    // --- Entrar na sala da apresentação virtual (autor, avaliador da apresentação ou gestão) ---
    Route::get('/apresentacoes/{trabalho}/sala', [\App\Http\Controllers\ApresentacaoSalaController::class, 'entrar'])->name('apresentacao.sala');

    // --- Inscrição como avaliador(a) das apresentações (a pessoa escolhe trabalhos; a gestão aprova os vínculos) ---
    Route::prefix('avaliador/inscricao-apresentacao/{evento}')->name('avaliador.inscricao-apresentacao.')->group(function () {
        $c = \App\Http\Controllers\Avaliador\InscricaoApresentacaoController::class;
        // o código secreto na URL libera o formulário (o link não é divulgado em nenhuma página pública)
        Route::get('/{token?}', [$c, 'show'])->where('token', '[A-Za-z0-9]{40}')->name('show');
        Route::post('/{token?}', [$c, 'store'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1')->name('store');
        Route::delete('/escolhas/{item}', [$c, 'cancelar'])->name('cancelar');
    });

    // --- AVALIADOR (somente as próprias avaliações; autorização por Policy) ---
    Route::prefix('avaliador/avaliacoes')->name('avaliador.avaliacoes.')->group(function () {
        $c = \App\Http\Controllers\Avaliador\AvaliacaoController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/{avaliacao}', [$c, 'show'])->name('show');
        Route::get('/{avaliacao}/arquivo', [$c, 'arquivo'])->name('arquivo');
        Route::post('/{avaliacao}/salvar', [$c, 'salvar'])->name('salvar');
        Route::post('/{avaliacao}/concluir', [$c, 'concluir'])->name('concluir');
        Route::post('/{avaliacao}/atualizar', [$c, 'atualizar'])->name('atualizar');
        Route::post('/{avaliacao}/reabrir', [$c, 'reabrir'])->name('reabrir');
        Route::post('/{avaliacao}/recusar', [$c, 'recusar'])->name('recusar');
    });

    Route::prefix('avaliador/apresentacoes')->name('avaliador.apresentacoes.')->group(function () {
        $c = \App\Http\Controllers\Avaliador\ApresentacaoAvaliacaoController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/{avaliacao}', [$c, 'show'])->name('show');
        Route::get('/{avaliacao}/arquivo', [$c, 'arquivo'])->name('arquivo');
        Route::post('/{avaliacao}/salvar', [$c, 'salvar'])->name('salvar');
        Route::post('/{avaliacao}/concluir', [$c, 'concluir'])->name('concluir');
        Route::post('/{avaliacao}/recusar', [$c, 'recusar'])->name('recusar');
    });

    // --- GESTÃO DE TRABALHOS (gestor de trabalhos, dono e co-administradores; autorização por Policy) ---
    Route::prefix('gestao/trabalhos')->name('gestao.trabalhos.')->group(function () {
        $c = \App\Http\Controllers\Gestao\TrabalhoGestaoController::class;
        Route::get('/', [$c, 'eventos'])->name('eventos');
        Route::get('/evento/{evento}', [$c, 'index'])->name('index');
        Route::post('/{trabalho}/arquivo-anonimo', [$c, 'enviarAnonimo'])->name('arquivo-anonimo');
        Route::get('/{trabalho}/arquivo-anonimo', [$c, 'baixarAnonimo'])->name('arquivo-anonimo.baixar');
        Route::get('/evento/{evento}/config', [$c, 'config'])->name('config');
        Route::put('/evento/{evento}/config', [$c, 'updateConfig'])->name('config.update');
        $a = \App\Http\Controllers\Gestao\ApresentacaoCertificadoController::class;
        Route::get('/evento/{evento}/certificados', [$a, 'index'])->name('certificados.index');
        $ia = \App\Http\Controllers\Gestao\InscricaoAvaliadorGestaoController::class;
        Route::get('/evento/{evento}/inscricoes-avaliadores', [$ia, 'index'])->name('inscricoes-avaliadores.index');
        Route::put('/evento/{evento}/inscricoes-avaliadores/config', [$ia, 'config'])->name('inscricoes-avaliadores.config');
        Route::post('/evento/{evento}/inscricoes-avaliadores/decidir', [$ia, 'decidir'])->name('inscricoes-avaliadores.decidir');
        Route::post('/evento/{evento}/inscricoes-avaliadores/novo-link', [$ia, 'novoLink'])->name('inscricoes-avaliadores.novo-link');
        Route::post('/evento/{evento}/inscricoes-avaliadores/{item}/desfazer', [$ia, 'desfazer'])->name('inscricoes-avaliadores.desfazer');
        Route::delete('/evento/{evento}/inscricoes-avaliadores/{item}/excluir', [$ia, 'excluirEscolha'])->name('inscricoes-avaliadores.excluir');
        Route::post('/evento/{evento}/inscricoes-avaliadores/{inscricao}/liberar-edicao', [$ia, 'liberarEdicao'])->name('inscricoes-avaliadores.liberar-edicao');
        Route::post('/evento/{evento}/inscricoes-avaliadores/{inscricao}/bloquear-edicao', [$ia, 'bloquearEdicao'])->name('inscricoes-avaliadores.bloquear-edicao');
        $av = \App\Http\Controllers\Gestao\CertificadoAvaliadorGestaoController::class;
        Route::get('/evento/{evento}/certificados-avaliadores', [$av, 'index'])->name('avaliadores-certificados.index');
        Route::post('/evento/{evento}/certificados-avaliadores', [$av, 'emitir'])->name('avaliadores-certificados.emitir');
        Route::post('/evento/{evento}/certificados-avaliadores/{certificado}/revogar', [$av, 'revogar'])->name('avaliadores-certificados.revogar');
        Route::post('/evento/{evento}/certificados/lote', [$a, 'lote'])->name('certificados.lote');
        Route::post('/certificados/{certificado}/revogar', [$a, 'revogar'])->name('certificados.revogar');
        $n = \App\Http\Controllers\Gestao\AnaisGestaoController::class;
        Route::get('/evento/{evento}/anais', [$n, 'edit'])->name('anais.edit');
        Route::put('/evento/{evento}/anais', [$n, 'update'])->name('anais.update');
        Route::post('/evento/{evento}/anais/gerar', [$n, 'gerar'])->name('anais.gerar');
        Route::get('/evento/{evento}/anais/pdf', [$n, 'pdf'])->name('anais.pdf');
        Route::get('/evento/{evento}/anais/pdf/status', [$n, 'statusPdf'])->name('anais.pdf-status');
        Route::post('/evento/{evento}/anais/pdf/agora', [$n, 'gerarAgora'])->name('anais.gerar-agora');
        Route::post('/evento/{evento}/anais/pdf/cancelar', [$n, 'cancelarPdf'])->name('anais.cancelar-pdf');
        Route::post('/evento/{evento}/anais/publicar', [$n, 'publicar'])->name('anais.publicar');
        Route::post('/evento/{evento}/anais/despublicar', [$n, 'despublicar'])->name('anais.despublicar');
        Route::post('/evento/{evento}/anais/dados-publicacao', [$n, 'dadosPublicacao'])->name('anais.dados-publicacao');
        Route::post('/evento/{evento}/anais/solicitar-autorizacao', [$n, 'solicitarAutorizacao'])->name('anais.solicitar-autorizacao');
        Route::get('/evento/{evento}/exportar', [$c, 'exportar'])->name('exportar');
        Route::post('/evento/{evento}/lote', [$c, 'lote'])->name('lote');
        Route::get('/evento/{evento}/ranking', [$c, 'ranking'])->name('ranking');
        $pr = \App\Http\Controllers\Gestao\PremiacaoGestaoController::class;
        Route::get('/evento/{evento}/premiacao', [$pr, 'index'])->name('premiacao.index');
        Route::put('/evento/{evento}/premiacao', [$pr, 'salvar'])->name('premiacao.salvar');
        Route::post('/evento/{evento}/premiacao/sugerir', [$pr, 'sugerir'])->name('premiacao.sugerir');
        Route::post('/evento/{evento}/premiacao/divulgar', [$pr, 'divulgar'])->name('premiacao.divulgar');
        $rf = \App\Http\Controllers\Gestao\ResultadoFaseGestaoController::class;
        Route::get('/evento/{evento}/resultados', [$rf, 'index'])->name('resultados.index');
        Route::post('/evento/{evento}/resultados/{fase}/publicar', [$rf, 'publicar'])->whereIn('fase', ['triagem', 'escrita', 'apresentacao'])->name('resultados.publicar');
        Route::delete('/evento/{evento}/resultados/{fase}', [$rf, 'ocultar'])->whereIn('fase', ['triagem', 'escrita', 'apresentacao'])->name('resultados.ocultar');
        Route::post('/evento/{evento}/premiacao/ocultar', [$pr, 'ocultar'])->name('premiacao.ocultar');
        Route::put('/evento/{evento}/premiacao/modelo', [$pr, 'modelo'])->name('premiacao.modelo');
        Route::get('/evento/{evento}/premiacao/certificados', [$pr, 'imprimir'])->name('premiacao.imprimir');
        Route::get('/premiacao/certificado/{certificado}', [$pr, 'certificado'])->name('premiacao.certificado');
        Route::get('/evento/{evento}/exportar-notas', [$c, 'exportarNotas'])->name('exportar-notas');
        $pi = \App\Http\Controllers\Gestao\ProjetosIntegradoresController::class;
        Route::get('/evento/{evento}/projetos-integradores', [$pi, 'index'])->name('projetos-integradores.index');
        Route::get('/evento/{evento}/projetos-integradores/exportar', [$pi, 'exportar'])->name('projetos-integradores.exportar');
        $ap = \App\Http\Controllers\Gestao\ApresentacaoAvaliacaoGestaoController::class;
        $ag = \App\Http\Controllers\Gestao\AgendaApresentacaoController::class;
        Route::get('/evento/{evento}/agenda-virtual', [$ag, 'index'])->name('agenda.index');
        // endereço antigo da agenda (links já compartilhados continuam funcionando)
        Route::get('/evento/{evento}/agenda-orais', fn (\App\Models\Evento $evento) => redirect()->route('gestao.trabalhos.agenda.index', $evento));
        Route::post('/evento/{evento}/agenda-virtual/salas', [$ag, 'salaSalvar'])->name('agenda.salas.store');
        Route::put('/evento/{evento}/agenda-virtual/salas/{sala}', [$ag, 'salaSalvar'])->name('agenda.salas.update');
        Route::delete('/evento/{evento}/agenda-virtual/salas/{sala}', [$ag, 'salaExcluir'])->name('agenda.salas.destroy');
        Route::post('/evento/{evento}/agenda-virtual/programar', [$ag, 'programar'])->name('agenda.programar');
        Route::post('/evento/{evento}/agenda-virtual/notificar', [$ag, 'notificar'])->name('agenda.notificar');
        Route::post('/evento/{evento}/agenda-virtual/{trabalho}/reenviar', [$ag, 'reenviar'])->name('agenda.reenviar');
        Route::put('/evento/{evento}/agenda-virtual/{trabalho}', [$ag, 'editar'])->name('agenda.editar');
        Route::delete('/evento/{evento}/agenda-virtual/{trabalho}', [$ag, 'limpar'])->name('agenda.limpar');
        Route::get('/evento/{evento}/apresentacoes', [$ap, 'index'])->name('apresentacoes.index');
        Route::put('/evento/{evento}/apresentacoes/config', [$ap, 'salvarConfig'])->name('apresentacoes.config');
        Route::put('/evento/{evento}/apresentacoes/divulgacao', [$ap, 'divulgacao'])->name('apresentacoes.divulgacao');
        Route::post('/evento/{evento}/apresentacoes/avisar-sessao', [$ap, 'avisarSessao'])->name('apresentacoes.avisar-sessao');
        Route::post('/evento/{evento}/apresentacoes/lote', [$ap, 'lote'])->name('apresentacoes.lote');
        Route::post('/apresentacoes/{trabalho}/avaliadores', [$ap, 'atribuir'])->name('apresentacoes.atribuir');
        Route::post('/apresentacoes/{trabalho}/desempate', [$ap, 'desempate'])->name('apresentacoes.desempate');
        Route::delete('/apresentacoes/avaliacao/{avaliacao}', [$ap, 'remover'])->name('apresentacoes.remover');
        Route::get('/evento/{evento}/novo', [$c, 'novo'])->name('novo');
        Route::post('/evento/{evento}/novo', [$c, 'criar'])->name('criar');
        Route::get('/{trabalho}', [$c, 'show'])->name('show');
        Route::get('/{trabalho}/editar', [$c, 'editar'])->name('editar');
        Route::put('/{trabalho}', [$c, 'atualizar'])->name('atualizar');
        Route::post('/{trabalho}/triagem', [$c, 'triagem'])->name('triagem');
        Route::post('/{trabalho}/avaliadores', [$c, 'atribuir'])->name('avaliadores.store');
        Route::post('/{trabalho}/desempate', [$c, 'desempate'])->name('desempate');
        Route::post('/{trabalho}/apresentador', [$c, 'definirApresentador'])->name('apresentador');
        Route::post('/{trabalho}/encerrar-avaliacao', [$c, 'encerrarAvaliacao'])->name('encerrar');
        Route::post('/{trabalho}/decisao', [$c, 'decisao'])->name('decisao');
        Route::post('/{trabalho}/alterar-status', [$c, 'alterarStatus'])->name('alterar-status');
        Route::post('/{trabalho}/avaliacoes/{avaliacao}/edicao', [$c, 'edicaoAvaliacao'])->name('avaliacoes.edicao');
        Route::post('/{trabalho}/recursos/{recurso}/decidir', [\App\Http\Controllers\Gestao\TrabalhoRecursoGestaoController::class, 'decidir'])->name('recursos.decidir');
        Route::post('/{trabalho}/prorrogar-correcao', [$c, 'prorrogarCorrecao'])->name('prorrogar');
        Route::post('/{trabalho}/versao-final/aceitar', [$c, 'aceitarVersaoFinal'])->name('versao-final.aceitar');
        Route::post('/{trabalho}/versao-final/recusar', [$c, 'recusarVersaoFinal'])->name('versao-final.recusar');
        Route::post('/{trabalho}/reavaliar', [$c, 'reavaliar'])->name('reavaliar');
        Route::post('/{trabalho}/arquivo-final', [$n, 'arquivoFinal'])->name('arquivo-final');
        Route::get('/{trabalho}/arquivo-final', [$n, 'baixarFinal'])->name('arquivo-final.baixar');
        Route::post('/{trabalho}/apresentacao', [$a, 'apresentacao'])->name('apresentacao');
        Route::post('/{trabalho}/certificados', [$a, 'emitir'])->name('certificados.emitir');
        Route::delete('/{trabalho}/avaliadores/{avaliacao}', [$c, 'removerAvaliador'])->name('avaliadores.destroy');
    });

    // --- PERFIL DO USUÁRIO ---
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // Corrigir tipo de cadastro, matrícula, curso e turma sem sair da tela de frequência/inscrição (modal)
    Route::post('/profile/vinculo', [ProfileController::class, 'atualizarVinculo'])->name('profile.vinculo');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/profile/foto', [ProfileController::class, 'foto'])->name('profile.foto');
    Route::delete('/profile/foto', [ProfileController::class, 'removerFoto'])->name('profile.foto.remover');
});


/*
|--------------------------------------------------------------------------
| Credenciamento / recepção (check-in): administrador do evento OU usuário com o papel "Recepção" no evento.
| Mantém as URLs /admin/eventos/{evento}/credenciamento/* e os nomes admin.*; a autorização é a Policy "credenciar".
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function () {
    // --- Credenciamento (Modo Quiosque) ---
    Route::prefix('eventos/{evento}/credenciamento')->name('eventos.credenciamento.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\CredenciamentoController::class, 'index'])->name('index');
        Route::get('/search', [\App\Http\Controllers\Admin\CredenciamentoController::class, 'search'])->name('search');
        Route::get('/stats', [\App\Http\Controllers\Admin\CredenciamentoController::class, 'stats'])->name('stats');
        Route::get('/lista', [\App\Http\Controllers\Admin\CredenciamentoController::class, 'lista'])->name('lista');
        Route::get('/lista/exportar', [\App\Http\Controllers\Admin\CredenciamentoController::class, 'exportarLista'])->name('lista.exportar');
        Route::post('/store', [\App\Http\Controllers\Admin\CredenciamentoController::class, 'store'])->name('store');

        // Ações
        Route::post('/checkin/{participante}', [\App\Http\Controllers\Admin\CredenciamentoController::class, 'checkin'])->name('checkin');
        Route::get('/etiqueta/{participante}', [\App\Http\Controllers\Admin\CredenciamentoController::class, 'etiqueta'])->name('etiqueta');

        // NOVIDADES (Substitui o Modal)
        Route::get('/cadastrar', [\App\Http\Controllers\Admin\CredenciamentoController::class, 'create'])->name('create');
        Route::post('/cadastrar', [\App\Http\Controllers\Admin\CredenciamentoController::class, 'storeManual'])->name('storeManual');
    });
});

// Gestor de Frequência (QR Code e presença manual); a autorização é a Policy "gerirFrequencia"
Route::middleware(['auth', 'verified'])->prefix('gestao/frequencia')->name('gestao.frequencia.')->group(function () {
    $f = \App\Http\Controllers\Gestao\FrequenciaGestaoController::class;
    Route::get('/', [$f, 'index'])->name('index');
    Route::get('/{atividade}/qr', [$f, 'qr'])->name('qr');
    Route::get('/{atividade}/qr/atual', [$f, 'qrAtual'])->name('qr.atual');
    Route::get('/{atividade}/manual', [$f, 'manual'])->name('manual');
    Route::get('/{atividade}/pendentes', [$f, 'pendentes'])->name('pendentes');
    Route::post('/{atividade}/pendentes/{acesso}/aprovar', [$f, 'aprovar'])->name('aprovar');
    Route::post('/{atividade}/pendentes/{acesso}/recusar', [$f, 'recusar'])->name('recusar');
    Route::delete('/{atividade}/presencas/{frequencia}', [$f, 'remover'])->name('remover');
    Route::post('/{atividade}/manual', [$f, 'novo'])->name('novo');
    Route::post('/{atividade}/manual/{participante}', [$f, 'registrar'])->name('registrar');
});

Route::middleware(['auth', 'verified'])->get('/recepcao', [\App\Http\Controllers\RecepcaoController::class, 'index'])->name('recepcao.index');

/*
|--------------------------------------------------------------------------
| Rotas Administrativas (Apenas Role 'admin')
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'admin'])->prefix('admin')->name('admin.')->group(function () {

    // Gestão de usuários: administradores reais (contas fictícias de teste ficam de fora)
    Route::resource('users', \App\Http\Controllers\Admin\UserController::class)
        ->middleware('can:gerir-usuarios')
        ->names('users')
        ->except(['show']);

    // Imagens inseridas no editor de texto da descrição do evento
    Route::post('eventos/imagens', [\App\Http\Controllers\Admin\EventoImagemController::class, 'store'])->middleware('throttle:40,1')->name('eventos.imagens.store');

    // Cursos e turmas (cadastro de alunos)
    Route::get('cursos', [\App\Http\Controllers\Admin\CursoController::class, 'index'])->name('cursos.index');
    Route::post('cursos', [\App\Http\Controllers\Admin\CursoController::class, 'store'])->name('cursos.store');
    Route::put('cursos/{curso}', [\App\Http\Controllers\Admin\CursoController::class, 'update'])->name('cursos.update');
    Route::delete('cursos/{curso}', [\App\Http\Controllers\Admin\CursoController::class, 'destroy'])->name('cursos.destroy');
    Route::post('cursos/{curso}/turmas', [\App\Http\Controllers\Admin\CursoController::class, 'storeTurma'])->name('turmas.store');
    Route::put('turmas/{turma}', [\App\Http\Controllers\Admin\CursoController::class, 'updateTurma'])->name('turmas.update');
    Route::delete('turmas/{turma}', [\App\Http\Controllers\Admin\CursoController::class, 'destroyTurma'])->name('turmas.destroy');

    Route::get('relatorios/frequencia', [\App\Http\Controllers\Admin\RelatorioController::class, 'index'])
        ->name('relatorios.frequencia.index');

    Route::post('relatorios/frequencia/exportar', [\App\Http\Controllers\Admin\RelatorioController::class, 'exportar'])
        ->name('relatorios.frequencia.exportar');

    // Dashboard Geral
    Route::get('/dashboard', [\App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('dashboard');

    // Gestão de Eventos (CRUD Completo)
    Route::resource('eventos', EventoController::class);

    // NOVIDADE: Rota dedicada para Certificado
    Route::get('eventos/{evento}/certificado', [App\Http\Controllers\Admin\EventoController::class, 'editCertificado'])->name('eventos.certificado.edit');
    Route::put('eventos/{evento}/certificado', [App\Http\Controllers\Admin\EventoController::class, 'updateCertificado'])->name('eventos.certificado.update');

    // Gestão de Atividades (Aninhada em Eventos)
    // Ex: admin.eventos.atividades.store
    Route::get('eventos/{evento}/locais', [\App\Http\Controllers\Admin\LocalController::class, 'index'])->name('locais.index');
    Route::post('eventos/{evento}/locais', [\App\Http\Controllers\Admin\LocalController::class, 'store'])->name('locais.store');
    Route::put('eventos/{evento}/locais/{local}', [\App\Http\Controllers\Admin\LocalController::class, 'update'])->name('locais.update');
    Route::delete('eventos/{evento}/locais/{local}', [\App\Http\Controllers\Admin\LocalController::class, 'destroy'])->name('locais.destroy');
    Route::get('eventos/{evento}/atividades/qrcodes/pdf', [AtividadeController::class, 'qrcodesPdf'])->name('eventos.atividades.qrcodes');
    // Só os métodos que existem; quem digitar o endereço de listagem/criação/detalhe volta ao painel do evento (antes dava erro 500)
    Route::resource('eventos.atividades', AtividadeController::class)->shallow()->only(['store', 'edit', 'update', 'destroy']);
    Route::get('eventos/{evento}/atividades', fn (\App\Models\Evento $evento) => redirect()->route('admin.eventos.show', $evento));
    Route::post('eventos/{evento}/atividades/liberar-frequencia', [AtividadeController::class, 'liberarFrequencias'])->name('eventos.atividades.liberar-frequencia');
    Route::post('eventos/{evento}/atividades/lote', [AtividadeController::class, 'lote'])->name('eventos.atividades.lote');
    Route::get('eventos/{evento}/atividades/create', fn (\App\Models\Evento $evento) => redirect()->route('admin.eventos.show', $evento));
    Route::get('atividades/{atividade}', fn (\App\Models\Atividade $atividade) => redirect()->route('admin.eventos.show', $atividade->evento_id));

    // --- Gestão de Participantes (Lista de Presença) ---
    Route::prefix('atividades/{atividade}')->name('atividades.')->group(function () {
        // Visualizar Lista
        Route::get('/participantes', [AtividadeController::class, 'participantes'])->name('participantes');
        // Remover da atividade quem se inscreveu e ainda não registrou presença
        Route::delete('/inscritos/{participante}', [AtividadeController::class, 'destroyInscrito'])->name('inscritos.destroy');
        // Cadastro Manual (POST)
        Route::post('/participantes', [AtividadeController::class, 'storeManual'])->name('participantes.store');
        // Tela de Cadastro Manual (GET)
        Route::get('/manual', [AtividadeController::class, 'createManual'])->name('manual');
        // Exportar Excel/CSV
        Route::get('/exportar', [AtividadeController::class, 'exportar'])->name('exportar');
        // Encerrar/reabrir a frequência (QR Code)
        Route::post('/frequencia/liberar', [AtividadeController::class, 'liberarFrequencia'])->name('frequencia.liberar');
        Route::post('/frequencia/fechar', [AtividadeController::class, 'fecharFrequencia'])->name('frequencia.fechar');
        Route::post('/frequencia/reabrir', [AtividadeController::class, 'reabrirFrequencia'])->name('frequencia.reabrir');
        // Concluir (encerra a frequência, emite os certificados da equipe e trava a edição) e reabrir para ajustes
        Route::post('/concluir', [AtividadeController::class, 'concluir'])->name('concluir');
        Route::post('/reabrir', [AtividadeController::class, 'reabrir'])->name('reabrir');
    });

    // Check-in Rápido (Converte inscrição em presença)
    Route::post('atividades/{atividade}/checkin/{participante}', [\App\Http\Controllers\Admin\AtividadeController::class, 'storeCheckin'])
        ->name('atividades.checkin');

    // Ações em Frequências Específicas
    Route::delete('frequencias/{id}', [AtividadeController::class, 'destroyFrequencia'])->name('frequencias.destroy');
    Route::patch('frequencias/{id}/role', [AtividadeController::class, 'updateRole'])->name('frequencias.role');

    // Busca de pessoas em tempo real (Select2) para equipe e papéis
    Route::get('eventos/{evento}/buscar-pessoas', \App\Http\Controllers\Admin\BuscaPessoaController::class)->middleware('throttle:60,1')->name('eventos.buscar-pessoas');
    $eq = \App\Http\Controllers\Admin\AtividadeEquipeController::class;
    Route::post('atividades/{atividade}/equipe', [$eq, 'presenca'])->name('atividades.equipe.presenca');
    Route::post('atividades/{atividade}/equipe/{registro}/certificado', [$eq, 'certificado'])->name('atividades.equipe.certificado');
    Route::delete('atividades/{atividade}/equipe/{registro}', [$eq, 'destroy'])->name('atividades.equipe.destroy');
    Route::get('eventos/{evento}/buscar-responsaveis', \App\Http\Controllers\Admin\BuscaResponsavelController::class)->middleware('throttle:120,1')->name('eventos.buscar-responsaveis');

    // --- Gestão de Equipe / Staff ---
    // Propostas de minicurso/oficina e voluntários (por evento)
    Route::prefix('eventos/{evento}')->group(function () {
        $p = \App\Http\Controllers\Admin\PropostaGestaoController::class;
        Route::get('propostas', [$p, 'index'])->name('propostas.index');
        Route::post('propostas/chamadas', [$p, 'storeChamada'])->name('propostas.chamadas.store');
        Route::put('propostas/chamadas/{chamada}', [$p, 'updateChamada'])->name('propostas.chamadas.update');
        Route::delete('propostas/chamadas/{chamada}', [$p, 'destroyChamada'])->name('propostas.chamadas.destroy');
        Route::post('propostas/apoios/{apoio}/evento', [$p, 'apoioAoEvento'])->name('propostas.apoio-evento');
        Route::post('propostas/apoios/{apoio}/funcao', [$p, 'funcaoApoio'])->name('propostas.apoio-funcao');
        Route::get('propostas/programacao', [$p, 'programacao'])->name('propostas.programacao');
        Route::get('propostas/programacao/pdf', [$p, 'programacaoPdf'])->name('propostas.programacao.pdf');
        Route::get('propostas/{proposta}', [$p, 'show'])->name('propostas.show');
        Route::post('propostas/{proposta}/decisao', [$p, 'decisao'])->name('propostas.decisao');

        $m = \App\Http\Controllers\Admin\MinistranteEventoController::class;
        Route::get('ministrantes', [$m, 'index'])->name('ministrantes.index');
        Route::post('ministrantes', [$m, 'salvar'])->name('ministrantes.salvar');
        Route::delete('ministrantes/{ministrante}', [$m, 'destroy'])->name('ministrantes.destroy');

        $n = \App\Http\Controllers\Admin\NoticiaEventoController::class;
        Route::get('noticias', [$n, 'index'])->name('noticias.index');
        Route::post('noticias', [$n, 'store'])->name('noticias.store');
        Route::get('noticias/{noticia}/editar', [$n, 'edit'])->name('noticias.edit');
        Route::put('noticias/{noticia}', [$n, 'update'])->name('noticias.update');
        Route::delete('noticias/{noticia}', [$n, 'destroy'])->name('noticias.destroy');
        Route::get('noticias/{noticia}/anexos/{anexo}', [$n, 'baixarAnexo'])->name('noticias.anexo');
        Route::post('noticias/{noticia}/avisar', [$n, 'avisarDeNovo'])->name('noticias.avisar');

        $v = \App\Http\Controllers\Admin\VoluntarioGestaoController::class;
        Route::get('voluntarios', [$v, 'index'])->name('voluntarios.index');
        Route::post('voluntarios/chamadas', [$v, 'storeChamada'])->name('voluntarios.chamadas.store');
        Route::put('voluntarios/chamadas/{chamada}', [$v, 'updateChamada'])->name('voluntarios.chamadas.update');
        Route::delete('voluntarios/chamadas/{chamada}', [$v, 'destroyChamada'])->name('voluntarios.chamadas.destroy');
        Route::get('voluntarios/listagem', [$v, 'listagem'])->name('voluntarios.listagem');
        Route::get('voluntarios/distribuicao', [$v, 'distribuicao'])->name('voluntarios.distribuicao');
        Route::get('voluntarios/distribuicao/pdf', [$v, 'distribuicaoPdf'])->name('voluntarios.distribuicao.pdf');
        Route::post('voluntarios/lote', [$v, 'lote'])->name('voluntarios.lote');
        Route::post('voluntarios/distribuir-automatico', [$v, 'distribuirAutomatico'])->name('voluntarios.distribuir');
        Route::post('voluntarios/chamadas/{chamada}/grupo-whatsapp', [$v, 'enviarGrupo'])->name('voluntarios.chamadas.grupo');
        Route::post('voluntarios/demandas', [$v, 'storeDemanda'])->name('voluntarios.demandas.store');
        Route::post('voluntarios/demandas/gerar', [$v, 'gerarDemandas'])->name('voluntarios.demandas.gerar');
        Route::put('voluntarios/demandas/{demanda}', [$v, 'updateDemanda'])->name('voluntarios.demandas.update');
        Route::delete('voluntarios/demandas/{demanda}', [$v, 'destroyDemanda'])->name('voluntarios.demandas.destroy');
        Route::post('voluntarios/{voluntario}/decisao', [$v, 'decisao'])->name('voluntarios.decisao');
        Route::post('voluntarios/demandas/{demanda}/alocar', [$v, 'alocarNaDemanda'])->name('voluntarios.demandas.alocar');
        Route::post('voluntarios/{voluntario}/alocar', [$v, 'alocar'])->name('voluntarios.alocar');
        Route::delete('voluntarios/{voluntario}/demandas/{demanda}', [$v, 'desalocar'])->name('voluntarios.desalocar');
        Route::post('voluntarios/{voluntario}/certificado', [$v, 'certificado'])->name('voluntarios.certificado');
    });

    Route::get('eventos/{evento}/equipe', [EquipeController::class, 'index'])->name('eventos.equipe.index');
    Route::post('eventos/{evento}/equipe', [EquipeController::class, 'store'])->name('eventos.equipe.store');
    Route::post('eventos/{evento}/equipe/exibicao', [EquipeController::class, 'exibicao'])->name('eventos.equipe.exibicao');
    Route::put('equipe/{equipe}', [EquipeController::class, 'update'])->name('equipe.update');
    Route::delete('equipe/{equipe}', [EquipeController::class, 'destroy'])->name('equipe.destroy');
    Route::post('equipe/{equipe}/certificado', [EquipeController::class, 'emitir'])->name('equipe.emitir');
    Route::post('equipe/{equipe}/certificado/revogar', [EquipeController::class, 'revogar'])->name('equipe.revogar');
    Route::get('equipe/{equipe}/certificado', [EquipeController::class, 'certificado'])->name('equipe.certificado');
    Route::post('eventos/{evento}/equipe/certificados', [EquipeController::class, 'emitirTodos'])->name('eventos.equipe.emitir-todos');
    Route::put('eventos/{evento}/equipe/modelo', [EquipeController::class, 'modelo'])->name('eventos.equipe.modelo');

    // --- Papéis por evento (co-administrador, gestor de trabalhos, avaliador) ---
    Route::get('eventos/{evento}/papeis', [\App\Http\Controllers\Admin\EventoPapelController::class, 'index'])->name('eventos.papeis.index');
    Route::post('eventos/{evento}/papeis', [\App\Http\Controllers\Admin\EventoPapelController::class, 'store'])->name('eventos.papeis.store');
    Route::delete('eventos/{evento}/papeis/{user}/atividade/{atividade}', [\App\Http\Controllers\Admin\EventoPapelController::class, 'removerAtividade'])->name('eventos.papeis.atividade.destroy');
    Route::delete('eventos/{evento}/papeis/{user}/{papel}', [\App\Http\Controllers\Admin\EventoPapelController::class, 'destroy'])->name('eventos.papeis.destroy');

    // Listagem de Inscritos Geral
    Route::get('eventos/{evento}/inscritos', [\App\Http\Controllers\Admin\EventoController::class, 'inscritos'])
        ->name('eventos.inscritos');

    Route::get('eventos/{evento}/inscritos/exportar', [\App\Http\Controllers\Admin\EventoController::class, 'exportarInscritos'])
        ->name('eventos.inscritos.exportar');
});

// Rotas de Autenticação do Breeze (Login, Register, Password Reset)
require __DIR__ . '/auth.php';
