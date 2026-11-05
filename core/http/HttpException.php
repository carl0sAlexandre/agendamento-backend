<?php

namespace core\http;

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
