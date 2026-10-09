<?php

namespace core\http;


class Response
{
    public static function ok(array $data = []): array
    {
        http_response_code(200);
        return $data;
    }
    public static function created(array $data = []): array
    {
        http_response_code(201);
        return $data;
    }
    public static function badRequest(\Throwable $message)
    {
        http_response_code(400);
        return [
            "error" => [
                "message" => $message->getMessage()
            ]
        ];
    }
    public static function unauthorized(string $message = 'Token de acesso inválido ou expirado')
    {
        http_response_code(401);
        return [
            "message" => $message
        ];
    }
    public static function forbidden(string $message = 'Acesso não permitido para este perfil')
    {
        http_response_code(403);
        return [
            "message" => $message
        ];
    }
    public static function notFound(string $message = 'Rota não encontrada')
    {
        http_response_code(404);
        return [
            "message" => $message
        ];
    }
    public static function notAcceptable(\Throwable $message)
    {
        http_response_code(406);
        return [
            "message" => $message->getMessage()
        ];
    }
}
