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
                "message" => self::mensagemSegura($message)
            ]
        ];
    }

    /**
     * Erros do PHP (TypeError, ValueError...) trazem nomes de classes e caminhos de arquivo:
     * vão para o log do servidor e o cliente recebe uma mensagem genérica.
     */
    private static function mensagemSegura(\Throwable $th): string
    {
        if ($th instanceof \Error) {
            error_log((string) $th);
            return 'Requisição inválida. Confira os dados enviados.';
        }
        return $th->getMessage();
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
            "message" => self::mensagemSegura($message)
        ];
    }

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
            if (in_array($estado, ['22001', '22003', '22P02'], true)) {
                error_log($th->getMessage());
                http_response_code(422);
                return ["message" => 'Algum campo está com valor ou tamanho acima do permitido'];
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
