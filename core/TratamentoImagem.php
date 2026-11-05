<?php

namespace core;

use core\http\HttpException;

class TratamentoImagem
{
    public const TAMANHO_MAXIMO = 2 * 1024 * 1024;
    private const LADO_MAXIMO = 800;
    private const PIXELS_MAXIMOS = 8000;
    private const TIPOS = ['image/jpeg', 'image/png', 'image/webp'];

    public static function hasFile(array $file): bool
    {
        return count($file) > 0;
    }

    public static function salvarFoto(string $campo, string $pasta): string
    {
        $arquivo = $_FILES[$campo] ?? null;
        if (!$arquivo || is_array($arquivo['error'])) {
            throw HttpException::invalido('Envie a imagem no campo "' . $campo . '"');
        }
        if (in_array($arquivo['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $arquivo['size'] > self::TAMANHO_MAXIMO) {
            throw HttpException::invalido('A imagem deve ter no máximo 2 MB');
        }
        if ($arquivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'])) {
            throw HttpException::invalido('Não foi possível receber a imagem. Tente novamente.');
        }

        $tipo = (new \finfo(FILEINFO_MIME_TYPE))->file($arquivo['tmp_name']);
        $dimensoes = @getimagesize($arquivo['tmp_name']);
        if (!in_array($tipo, self::TIPOS, true) || !$dimensoes) {
            throw HttpException::invalido('Formato não aceito. Envie uma foto JPG, PNG ou WebP.');
        }
        [$largura, $altura] = $dimensoes;
        if ($largura > self::PIXELS_MAXIMOS || $altura > self::PIXELS_MAXIMOS) {
            throw HttpException::invalido('A imagem é grande demais (máximo de 8000 pixels por lado)');
        }

        $origem = match ($tipo) {
            'image/jpeg' => @imagecreatefromjpeg($arquivo['tmp_name']),
            'image/png' => @imagecreatefrompng($arquivo['tmp_name']),
            'image/webp' => @imagecreatefromwebp($arquivo['tmp_name']),
        };
        if (!$origem) {
            throw HttpException::invalido('A imagem está corrompida ou não pôde ser lida');
        }

        $escala = min(1, self::LADO_MAXIMO / max($largura, $altura));
        $novaLargura = max(1, (int) round($largura * $escala));
        $novaAltura = max(1, (int) round($altura * $escala));
        $destino = imagecreatetruecolor($novaLargura, $novaAltura);
        imagealphablending($destino, false);
        imagesavealpha($destino, true);
        imagecopyresampled($destino, $origem, 0, 0, 0, 0, $novaLargura, $novaAltura, $largura, $altura);

        $diretorio = self::raiz() . "/{$pasta}";
        if (!is_dir($diretorio) && !mkdir($diretorio, 0755, true) && !is_dir($diretorio)) {
            throw new \RuntimeException('Não foi possível criar a pasta de uploads');
        }
        $nome = bin2hex(random_bytes(16)) . '.webp';
        if (!imagewebp($destino, "{$diretorio}/{$nome}", 82)) {
            throw new \RuntimeException('Não foi possível salvar a imagem');
        }
        return "/uploads/{$pasta}/{$nome}";
    }

    public static function removerFoto(?string $caminho): void
    {
        if (!$caminho || !preg_match('#^/uploads/[a-z]+/[a-f0-9]{32}\.webp$#', $caminho)) {
            return;
        }
        $arquivo = self::raiz() . substr($caminho, strlen('/uploads'));
        if (is_file($arquivo)) {
            unlink($arquivo);
        }
    }

    private static function raiz(): string
    {
        return dirname(__DIR__) . '/public/uploads';
    }
}
