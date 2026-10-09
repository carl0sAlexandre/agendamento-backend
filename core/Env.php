<?php

namespace core;

class Env
{
    public static function get(string $key, $default = null)
    {
        $value = $_ENV[$key] ?? getenv($key);
        if ($value === false || $value === '') {
            return $default;
        }
        return $value;
    }
}
