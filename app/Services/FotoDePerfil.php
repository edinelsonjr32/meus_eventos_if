<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Foto de perfil. A imagem é refeita em um quadrado pequeno antes de ser guardada: isso reduz o tamanho e
 * descarta os dados escondidos do arquivo original (local onde a foto foi tirada, modelo do aparelho...).
 */
class FotoDePerfil
{
    private const LADO = 400;

    /** @throws \DomainException quando o arquivo não pode ser lido como imagem */
    public function salvar(User $usuario, UploadedFile $arquivo): void
    {
        // Foto de 20 MB (câmeras de muitos megapixels) precisa de mais memória para ser decodificada
        $memoria = $this->bytesIni((string) ini_get('memory_limit'));
        if ($memoria > 0 && $memoria < 512 * 1048576) {
            @ini_set('memory_limit', '512M');
        }
        $origem = @imagecreatefromstring((string) file_get_contents($arquivo->getRealPath()));
        if (!$origem) {
            throw new \DomainException('Não foi possível ler a imagem. Envie outro arquivo JPG, PNG ou WEBP.');
        }
        $origem = $this->endireitar($origem, $arquivo);

        // recorte central
        $lado = min(imagesx($origem), imagesy($origem));
        $destino = imagecreatetruecolor(self::LADO, self::LADO);
        imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));   // fundo de PNG transparente
        imagecopyresampled($destino, $origem, 0, 0, intdiv(imagesx($origem) - $lado, 2), intdiv(imagesy($origem) - $lado, 2), self::LADO, self::LADO, $lado, $lado);

        ob_start();
        imagejpeg($destino, null, 85);
        $conteudo = ob_get_clean();

        $caminho = 'perfis/' . Str::random(32) . '.jpg';
        Storage::disk('public')->put($caminho, $conteudo);

        $this->apagarArquivo($usuario);
        $usuario->forceFill(['foto_perfil' => $caminho])->save();
    }

    private function bytesIni(string $valor): int
    {
        $n = (int) $valor;
        return match (strtoupper(substr(trim($valor), -1))) { 'G' => $n * 1073741824, 'M' => $n * 1048576, 'K' => $n * 1024, default => $n };
    }

    public function remover(User $usuario): void
    {
        $this->apagarArquivo($usuario);
        $usuario->forceFill(['foto_perfil' => null])->save();
    }

    private function apagarArquivo(User $usuario): void
    {
        if ($usuario->foto_perfil) {
            Storage::disk('public')->delete($usuario->foto_perfil);
        }
    }

    /** Fotos de celular guardam a rotação à parte; sem aplicá-la a pessoa apareceria deitada. */
    private function endireitar(\GdImage $imagem, UploadedFile $arquivo): \GdImage
    {
        if (!function_exists('exif_read_data') || $arquivo->getMimeType() !== 'image/jpeg') {
            return $imagem;
        }
        $angulo = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($arquivo->getRealPath())['Orientation'] ?? 1] ?? 0;

        return $angulo ? imagerotate($imagem, $angulo, 0) : $imagem;
    }
}
