<?php

namespace Projeto\token;

use core\Env;
use DateTimeImmutable;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Hmac\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;

class Token
{
    public static function configuration(): Configuration
    {
        $secret = Env::get('JWT_SECRET');
        if (!$secret || strlen($secret) < 32) {
            throw new \RuntimeException('JWT_SECRET não configurado no .env (mínimo de 32 caracteres)');
        }
        return Configuration::forSymmetricSigner(new Sha256(), InMemory::plainText($secret));
    }

    public function create(int $usuarioId, string $tipo): array
    {
        $config = self::configuration();
        $now = new DateTimeImmutable();
        $expiraEm = $now->modify('+' . (int) Env::get('JWT_TTL_MIN', 480) . ' minutes');
        $appUrl = Env::get('APP_URL', 'http://localhost');

        $token = $config->builder()
            ->issuedBy($appUrl)
            ->permittedFor($appUrl)
            ->identifiedBy(bin2hex(random_bytes(16)))
            ->relatedTo((string) $usuarioId)
            ->issuedAt($now)
            ->canOnlyBeUsedAfter($now)
            ->expiresAt($expiraEm)
            ->withClaim('tipo', $tipo)
            ->getToken($config->signer(), $config->signingKey());

        return [
            'token' => $token->toString(),
            'expira_em' => $expiraEm,
        ];
    }
}
