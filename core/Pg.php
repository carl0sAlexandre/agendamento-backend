<?php

namespace core;

/** Conversão de arrays do PostgreSQL (text[], smallint[]) para PHP e vice-versa. */
class Pg
{
    public static function arrayParaPhp($valor): array
    {
        if ($valor === null || $valor === '{}' || $valor === '') {
            return [];
        }
        return array_map(fn($item) => trim($item, '"'), explode(',', trim((string) $valor, '{}')));
    }

    /** Só para valores simples (identificadores e números), que são os usados no projeto */
    public static function phpParaArray(array $valores): string
    {
        return '{' . implode(',', $valores) . '}';
    }
}
