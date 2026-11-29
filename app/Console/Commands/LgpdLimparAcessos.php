<?php

namespace App\Console\Commands;

use App\Services\Lgpd\TitularService;
use Illuminate\Console\Command;

class LgpdLimparAcessos extends Command
{
    protected $signature = 'lgpd:limpar-acessos {--dias= : Idade mínima em dias (padrão: config privacidade.dias_acessos_presenca)}';

    protected $description = 'Apaga localização, IP e aparelho dos acessos à presença mais antigos que o prazo de retenção';

    public function handle(TitularService $titular): int
    {
        $dias = (int) ($this->option('dias') ?: config('privacidade.dias_acessos_presenca'));
        $total = $titular->limparAcessosDePresenca($dias);
        $this->info("{$total} acesso(s) com mais de {$dias} dias tiveram os dados técnicos apagados.");

        return self::SUCCESS;
    }
}
