<?php

namespace core;

class Pg
{
    public static function arrayParaPhp($valor): array
    {
        if ($valor === null || $valor === '{}' || $valor === '') {
            return [];
        }
        return array_map(fn($item) => trim($item, '"'), explode(',', trim((string) $valor, '{}')));
    }

    public static function phpParaArray(array $valores): string
    {
        return '{' . implode(',', $valores) . '}';
    }
}
