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
use Projeto\token\Token;

class Jwt
{
    public static $usuario = null;
    public static $token = null;

    public function verify($admin = false)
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

        $claims = $token->claims();
        self::$token = $tokenString;
        self::$usuario = [
            'id' => (int) $claims->get('sub'),
            'tipo' => $claims->get('tipo'),
        ];

        if ($admin && self::$usuario['tipo'] !== 'administrador') {
            return 'forbidden';
        }
        return true;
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
