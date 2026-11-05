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

    /**
     * Converte qualquer erro em resposta. Erros de banco não expõem o SQL:
     * a trava anti-double-booking (23P01) e unicidade (23505) viram 409.
     */
    public static function erro(\Throwable $th): array
    {
        if ($th instanceof HttpException) {
            http_response_code($th->getCode());
            return $th->getCode() === 409
                ? ["message" => $th->getMessage(), "conflito" => true]
                : ["message" => $th->getMessage()];
        }
        if ($th instanceof \PDOException) {
            $estado = $th->errorInfo[0] ?? $th->getCode();
            if ($estado === '23P01') {
                http_response_code(409);
                return ["message" => 'Este horário acabou de ser ocupado. Escolha outro horário.', "conflito" => true];
            }
            if ($estado === '23505') {
                http_response_code(409);
                return ["message" => 'Registro duplicado'];
            }
            error_log($th->getMessage());
            http_response_code(500);
            return ["message" => 'Erro interno ao acessar o banco de dados'];
        }
        return self::badRequest($th);
    }
}
