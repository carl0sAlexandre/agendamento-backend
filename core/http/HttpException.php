<?php

namespace core\http;

/**
 * Erro de regra de negócio com o status HTTP que deve ser devolvido
 * (404 não encontrado, 409 conflito, 422 dados inválidos...).
 */
class HttpException extends \Exception
{
    public function __construct(string $message, int $status = 400)
    {
        parent::__construct($message, $status);
    }

    public static function naoEncontrado(string $message = 'Registro não encontrado'): self
    {
        return new self($message, 404);
    }

    public static function proibido(string $message = 'Acesso não permitido para este perfil'): self
    {
        return new self($message, 403);
    }

    public static function conflito(string $message): self
    {
        return new self($message, 409);
    }

    public static function invalido(string $message): self
    {
        return new self($message, 422);
    }
}
