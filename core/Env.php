<?php

namespace core;

class Env
{
    /**
     * Ordem: variável de ambiente do processo (permite DB_NAME=... php -S),
     * depois o .env carregado pelo Dotenv. getenv($key, true) lê o ambiente
     * do processo mesmo no servidor embutido do PHP.
     */
    public static function get(string $key, $default = null)
    {
        foreach ([getenv($key, true), $_ENV[$key] ?? false, $_SERVER[$key] ?? false] as $value) {
            if ($value !== false && $value !== '') {
                return $value;
            }
        }
        return $default;
    }
}
