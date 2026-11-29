<?php

namespace core;

use core\http\HttpException;

class Validacao
{
    public static function obrigatorios($params, array $campos): void
    {
        $faltando = [];
        foreach ($campos as $campo => $rotulo) {
            $valor = $params[$campo] ?? null;
            if ($valor === null || (is_string($valor) && trim($valor) === '') || $valor === []) {
                $faltando[] = $rotulo;
            }
        }
        if ($faltando) {
            throw HttpException::invalido('Existem campos não definidos ou não estão corretos (' . implode(', ', $faltando) . ')');
        }
    }

    public static function email($email): string
    {
        $email = mb_strtolower(trim((string) $email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw HttpException::invalido('E-mail inválido');
        }
        return $email;
    }

    public static function senha($senha): string
    {
        if (mb_strlen((string) $senha) < 8) {
            throw HttpException::invalido('A senha deve ter no mínimo 8 caracteres');
        }
        return (string) $senha;
    }

    public static function data($data, string $rotulo = 'Data'): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $data);
        if (!$d || $d->format('Y-m-d') !== $data) {
            throw HttpException::invalido("{$rotulo} inválida (use AAAA-MM-DD)");
        }
        return $data;
    }

    public static function hora($hora, string $rotulo = 'Horário'): string
    {
        if (!is_string($hora) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', substr($hora, 0, 5))) {
            throw HttpException::invalido("{$rotulo} inválido (use HH:MM)");
        }
        return substr($hora, 0, 5);
    }

    public static function inteiro($valor, string $rotulo, int $min = 0, ?int $max = null): int
    {
        if (filter_var($valor, FILTER_VALIDATE_INT) === false || $valor < $min || ($max !== null && $valor > $max)) {
            throw HttpException::invalido("{$rotulo} inválido");
        }
        return (int) $valor;
    }

    public static function decimal($valor, string $rotulo, float $min = 0, ?float $max = null): float
    {
        if (!is_numeric($valor) || $valor < $min || ($max !== null && $valor > $max)) {
            throw HttpException::invalido("{$rotulo} inválido");
        }
        return round((float) $valor, 2);
    }

    /** Texto opcional: devolve null se vazio e recusa (422) acima de $max caracteres. */
    public static function texto($valor, string $rotulo, int $max): ?string
    {
        if (is_array($valor)) {
            throw HttpException::invalido("{$rotulo} inválido");
        }
        $texto = trim((string) ($valor ?? ''));
        if (mb_strlen($texto) > $max) {
            throw HttpException::invalido("{$rotulo} pode ter no máximo {$max} caracteres");
        }
        return $texto === '' ? null : $texto;
    }

    public static function booleano($valor): bool
    {
        return filter_var($valor, FILTER_VALIDATE_BOOLEAN);
    }

    public static function opcao($valor, array $opcoes, string $rotulo)
    {
        if (!in_array($valor, $opcoes, true)) {
            throw HttpException::invalido("{$rotulo} inválido");
        }
        return $valor;
    }

    public static function minutos(string $hora): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($hora, 0, 5)));
        return $h * 60 + $m;
    }

    public static function horaDeMinutos(int $minutos): string
    {
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }
}
