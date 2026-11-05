<?php

namespace Projeto\middleware;

use core\Env;
use Lcobucci\Clock\SystemClock;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\IssuedBy;
use Lcobucci\JWT\Validation\Constraint\PermittedFor;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Constraint\StrictValidAt;
use Projeto\entitys\Sessao;
use Projeto\entitys\Usuario;
use Projeto\token\Token;

class Jwt
{
    public const PERMISSOES = ['agenda', 'confirmar', 'bloquear', 'contas', 'relatorios'];

    /**
     * Usuário autenticado na requisição atual, carregado do banco:
     * id, nome, tipo, estabelecimento_id, permissoes
     */
    public static $usuario = null;
    public static $token = null;

    /**
     * @param bool|array $perfis   true = só administrador; false = qualquer perfil; array = perfis aceitos
     * @param string|null $permissao permissão exigida do profissional (administrador tem todas)
     * @return true|string true se permitido; 'unauthorized' ou 'forbidden' caso contrário
     */
    public function verify($perfis = false, $permissao = null)
    {
        $tokenString = $this->getBearerToken();
        if (!$tokenString) {
            return 'unauthorized';
        }

        try {
            $configuration = Token::configuration();
            $token = $configuration->parser()->parse($tokenString);
            if (!$token instanceof UnencryptedToken) {
                return 'unauthorized';
            }
            $appUrl = Env::get('APP_URL', 'http://localhost');

            $configuration->validator()->assert(
                $token,
                new SignedWith($configuration->signer(), $configuration->signingKey()),
                new StrictValidAt(SystemClock::fromSystemTimezone()),
                new IssuedBy($appUrl),
                new PermittedFor($appUrl)
            );
        } catch (\Throwable $e) {
            return 'unauthorized';
        }

        $inatividade = (int) Env::get('SESSAO_INATIVIDADE_MIN', 30);
        if (!(new Sessao())->validarERenovar($tokenString, $inatividade)) {
            return 'unauthorized';
        }

        // Perfil e permissões vêm do banco, não do token: uma alteração feita
        // pelo administrador vale na próxima requisição
        $contexto = (new Usuario())->contextoAcesso((int) $token->claims()->get('sub'));
        if (!$contexto || !$contexto['ativo']) {
            return 'unauthorized';
        }
        self::$token = $tokenString;
        self::$usuario = $contexto;

        if ($perfis === false) {
            return true;
        }
        $aceitos = $perfis === true ? ['administrador'] : (array) $perfis;
        if (!in_array($contexto['tipo'], $aceitos, true)) {
            return 'forbidden';
        }
        if ($contexto['tipo'] !== 'cliente' && !$contexto['estabelecimento_id']) {
            return 'forbidden';
        }
        if ($permissao && $contexto['tipo'] === 'prestador' && !in_array($permissao, $contexto['permissoes'], true)) {
            return 'forbidden';
        }
        return true;
    }

    public static function id(): int
    {
        return (int) self::$usuario['id'];
    }

    public static function tipo(): string
    {
        return self::$usuario['tipo'];
    }

    public static function estabelecimentoId(): ?int
    {
        return self::$usuario['estabelecimento_id'] ? (int) self::$usuario['estabelecimento_id'] : null;
    }

    public function getAuthorizationHeader()
    {
        $headers = null;
        if (isset($_SERVER['Authorization'])) {
            $headers = trim($_SERVER["Authorization"]);
        } else if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $headers = trim($_SERVER["HTTP_AUTHORIZATION"]);
        } elseif (function_exists('apache_request_headers')) {
            $requestHeaders = apache_request_headers();
            $requestHeaders = array_combine(array_map('ucwords', array_keys($requestHeaders)), array_values($requestHeaders));
            if (isset($requestHeaders['Authorization'])) {
                $headers = trim($requestHeaders['Authorization']);
            }
        }
        return $headers;
    }

    public function getBearerToken()
    {
        $headers = $this->getAuthorizationHeader();
        if (!empty($headers)) {
            if (preg_match('/Bearer\s(\S+)/', $headers, $matches)) {
                return $matches[1];
            }
        }
        return null;
    }
}
