<?php

namespace core;

class Env
{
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
