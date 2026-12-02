<?php

namespace Projeto\entitys;

use DateTimeImmutable;
use Library\ConnectBd;

class Sessao extends ConnectBd
{
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function criar(int $usuarioId, string $token, DateTimeImmutable $expiraEm, ?string $ip)
    {
        $stmt = $this->conexao()->prepare(
            'INSERT INTO sessao (usuario_id, token_hash, expira_em, ip_origem)
             VALUES (:usuario_id, :token_hash, :expira_em, :ip) RETURNING id'
        );
        $stmt->execute([
            'usuario_id' => $usuarioId,
            'token_hash' => self::hashToken($token),
            'expira_em' => $expiraEm->format(DATE_ATOM),
            'ip' => $ip,
        ]);
        return $stmt->fetch();
    }

    public function validarERenovar(string $token, int $inatividadeMin): bool
    {
        $stmt = $this->conexao()->prepare(
            "UPDATE sessao SET ultima_atividade_em = now()
             WHERE token_hash = :token_hash
               AND NOT revogado
               AND expira_em > now()
               AND ultima_atividade_em > now() - make_interval(mins => :inatividade)
             RETURNING id"
        );
        $stmt->execute([
            'token_hash' => self::hashToken($token),
            'inatividade' => $inatividadeMin,
        ]);
        return (bool) $stmt->fetch();
    }

    public function revogar(string $token): bool
    {
        $stmt = $this->conexao()->prepare(
            'UPDATE sessao SET revogado = TRUE WHERE token_hash = :token_hash AND NOT revogado'
        );
        $stmt->execute(['token_hash' => self::hashToken($token)]);
        return $stmt->rowCount() > 0;
    }

    public function revogarOutras(int $usuarioId, string $tokenAtual): int
    {
        $stmt = $this->conexao()->prepare(
            'UPDATE sessao SET revogado = TRUE WHERE usuario_id = :usuario AND token_hash <> :token_hash AND NOT revogado'
        );
        $stmt->execute(['usuario' => $usuarioId, 'token_hash' => self::hashToken($tokenAtual)]);
        return $stmt->rowCount();
    }

    public function revogarTodas(int $usuarioId): int
    {
        $stmt = $this->conexao()->prepare('UPDATE sessao SET revogado = TRUE WHERE usuario_id = :usuario AND NOT revogado');
        $stmt->execute(['usuario' => $usuarioId]);
        return $stmt->rowCount();
    }
}
