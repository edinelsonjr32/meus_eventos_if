<?php

namespace App\Console\Commands;

use App\Models\AreaTematica;
use App\Models\Evento;
use App\Models\Trabalho;
use App\Models\TrabalhoHistorico;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Vincula a área temática dos trabalhos a partir de um CSV "protocolo;area" (definição feita pela organização).
 * Sem --aplicar é só uma SIMULAÇÃO: mostra o que mudaria e não grava nada.
 */
class VincularAreasTrabalhos extends Command
{
    protected $signature = 'trabalhos:vincular-areas
        {evento : slug ou id do evento}
        {--arquivo= : CSV com as colunas protocolo;area (padrão: database/dados/areas_trabalhos_sctc_2026.csv)}
        {--criar-areas : cria as áreas que ainda não existem no evento (sem isso, áreas ausentes impedem a gravação)}
        {--aplicar : grava as alterações (sem esta opção apenas simula)}';

    protected $description = 'Vincula a área temática dos trabalhos de um evento a partir de um CSV protocolo;area (simulação por padrão)';

    private function normalizar(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($s))));
    }

    public function handle(): int
    {
        $arg = (string) $this->argument('evento');
        $evento = Evento::where('slug', $arg)->orWhere('id', ctype_digit($arg) ? (int) $arg : 0)->first();
        if (!$evento) {
            $this->error("Evento não encontrado: {$arg}");

            return self::FAILURE;
        }

        $arquivo = $this->option('arquivo') ?: database_path('dados/areas_trabalhos_sctc_2026.csv');
        if (!is_file($arquivo)) {
            $this->error("Arquivo não encontrado: {$arquivo}");

            return self::FAILURE;
        }

        // ---- leitura do CSV
        $mapa = [];
        $h = fopen($arquivo, 'r');
        $cab = fgetcsv($h, 0, ';');
        if (!$cab || array_map(fn ($c) => Str::lower(trim((string) $c, "\xEF\xBB\xBF \t")), $cab) !== ['protocolo', 'area']) {
            $this->error('O CSV precisa ter o cabeçalho "protocolo;area".');

            return self::FAILURE;
        }
        while (($l = fgetcsv($h, 0, ';')) !== false) {
            if (count($l) >= 2 && trim($l[0]) !== '' && trim($l[1]) !== '') {
                $mapa[trim($l[0])] = trim($l[1]);
            }
        }
        fclose($h);
        if (!$mapa) {
            $this->error('O CSV não tem nenhuma linha de dados.');

            return self::FAILURE;
        }

        $this->info("Evento: {$evento->titulo} (id {$evento->id})");
        $this->line('Arquivo: ' . $arquivo . ' · ' . count($mapa) . ' trabalho(s)');

        // ---- áreas: casa pelo nome, sem acento nem maiúsculas
        $existentes = $evento->areasTematicas()->get();
        $porNome = $existentes->keyBy(fn ($a) => $this->normalizar($a->nome));
        $faltam = [];
        foreach (array_unique(array_values($mapa)) as $nome) {
            if (!$porNome->has($this->normalizar($nome))) {
                $faltam[$this->normalizar($nome)] = $nome;
            }
        }
        $this->newLine();
        $this->line('<options=bold>Áreas</>');
        foreach (array_unique(array_values($mapa)) as $nome) {
            $a = $porNome->get($this->normalizar($nome));
            $this->line(($a ? "  ✔ {$nome}" . ($a->nome !== $nome ? " (já existe como \"{$a->nome}\")" : '') : "  ! {$nome} — NÃO existe no evento"));
        }
        if ($faltam && !$this->option('criar-areas')) {
            $this->warn('Há áreas que não existem no evento. Use --criar-areas para criá-las, ou cadastre-as em Gestão de trabalhos → Configurações.');
        }

        // ---- trabalhos
        $trabalhos = Trabalho::where('evento_id', $evento->id)->whereIn('codigo', array_keys($mapa))->get()->keyBy('codigo');
        $naoEncontrados = array_values(array_diff(array_keys($mapa), $trabalhos->keys()->all()));

        $mudam = []; $iguais = 0;
        foreach ($mapa as $codigo => $nomeArea) {
            $t = $trabalhos->get($codigo);
            if (!$t) {
                continue;
            }
            $alvo = $porNome->get($this->normalizar($nomeArea));
            if ($alvo && (int) $t->area_tematica_id === (int) $alvo->id) {
                $iguais++;

                continue;
            }
            $mudam[] = [$t, $nomeArea, $alvo];
        }

        $this->newLine();
        $this->line('<options=bold>Trabalhos</>');
        $this->line('  Encontrados: ' . $trabalhos->count() . ' de ' . count($mapa) . ' · já na área certa: ' . $iguais . ' · serão alterados: ' . count($mudam));
        if ($naoEncontrados) {
            $this->warn('  Protocolos que não existem neste evento (' . count($naoEncontrados) . '): ' . implode(', ', $naoEncontrados));
        }
        $anteriores = $evento->areasTematicas()->pluck('nome', 'id');
        foreach (array_slice($mudam, 0, 400) as [$t, $nomeArea]) {
            $this->line(sprintf('  %s: %s → %s', $t->codigo, $anteriores[$t->area_tematica_id] ?? '(sem área)', $nomeArea));
        }
        $this->line('  Áreas com trabalhos em ' . $trabalhos->count() . ' trabalho(s) — resumo: ' . collect($mapa)->filter(fn ($_, $c) => $trabalhos->has($c))->countBy()->map(fn ($n, $a) => "{$a}: {$n}")->implode(' | '));

        if (!$this->option('aplicar')) {
            $this->newLine();
            $this->comment('SIMULAÇÃO: nada foi gravado. Para gravar, rode de novo com --aplicar' . ($faltam ? ' --criar-areas' : '') . '.');

            return self::SUCCESS;
        }
        if ($faltam && !$this->option('criar-areas')) {
            $this->error('Nada foi gravado: faltam áreas no evento (use --criar-areas).');

            return self::FAILURE;
        }

        // ---- gravação (tudo ou nada) + arquivo para desfazer
        $desfazer = storage_path('app/private/areas_antes_' . $evento->id . '_' . now()->format('Ymd_His') . '.csv');
        @mkdir(dirname($desfazer), 0775, true);
        $f = fopen($desfazer, 'w');
        fputcsv($f, ['protocolo', 'area_tematica_id_anterior'], ';');

        DB::transaction(function () use ($evento, $faltam, &$porNome, $mudam, $f, $anteriores) {
            $ordem = (int) $evento->areasTematicas()->max('ordem');
            foreach ($faltam as $chave => $nome) {
                $porNome->put($chave, AreaTematica::create(['evento_id' => $evento->id, 'nome' => $nome, 'ordem' => ++$ordem]));
                $this->line("  + área criada: {$nome}");
            }
            foreach ($mudam as [$t, $nomeArea]) {
                $alvo = $porNome->get($this->normalizar($nomeArea));
                fputcsv($f, [$t->codigo, $t->area_tematica_id], ';');
                $de = $anteriores[$t->area_tematica_id] ?? 'sem área';
                $t->forceFill(['area_tematica_id' => $alvo->id])->save();
                TrabalhoHistorico::create([
                    'trabalho_id' => $t->id, 'usuario_id' => null, 'de' => $t->status, 'para' => $t->status, 'created_at' => now(),
                    'justificativa' => "Área temática definida pela organização: {$de} → {$alvo->nome}.",
                ]);
            }
        });
        fclose($f);

        $this->newLine();
        $this->info('Gravado: ' . count($mudam) . ' trabalho(s) atualizado(s).');
        $this->line('Para desfazer, guarde o arquivo: ' . $desfazer);

        return self::SUCCESS;
    }
}
