<?php

namespace core;

class TratamentoImagem
{
    public static function tratarImagem(): array
    {
        $imagens = $_FILES;
        $nomesTratados = [];

        foreach ($imagens as $key => $imagem) {
            $imagem[$key]['name'] = uniqid().$imagem['name'];
            $nomeImagem = basename($imagem[$key]['name']);
            $nomeTratado = str_replace(' ', '', $nomeImagem);
            $imagem[$key]['full_path'] = "../public/img/{$nomeTratado}";
            $nomesTratados[] = $nomeTratado;
            move_uploaded_file($imagem['tmp_name'], $imagem[$key]['full_path']);
        }
        return $nomesTratados;
    }
    public static function hasFile(array $file): bool
    {
        return count($file) > 0;
    }
}