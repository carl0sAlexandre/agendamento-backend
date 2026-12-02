<?php

namespace Projeto\entitys;

use DateTimeImmutable;
use Library\ConnectBd;
use PDO;

class RecuperacaoSenha extends ConnectBd
{
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function pedidosRecentes(int $usuarioId, int $minutos): int
    {
        $stmt = $this->conexao()->prepare(
            'SELECT count(*) FROM recuperacao_senha WHERE usuario_id = :id AND criado_em > now() - make_interval(mins => :minutos)'
        );
        $stmt->execute(['id' => $usuarioId, 'minutos' => $minutos]);
        return (int) $stmt->fetchColumn();
    }

    public function criarPedido(int $usuarioId, string $token, DateTimeImmutable $expiraEm, ?string $ip): void
    {
        $this->transacao(function (PDO $pdo) use ($usuarioId, $token, $expiraEm, $ip) {
            $pdo->prepare('UPDATE recuperacao_senha SET usado_em = now() WHERE usuario_id = :id AND usado_em IS NULL')
                ->execute(['id' => $usuarioId]);
            $pdo->prepare(
                'INSERT INTO recuperacao_senha (usuario_id, token_hash, expira_em, ip_origem) VALUES (:id, :hash, :expira, :ip)'
            )->execute(['id' => $usuarioId, 'hash' => self::hashToken($token), 'expira' => $expiraEm->format(DATE_ATOM), 'ip' => $ip]);
        });
    }

    public function pedidoValido(string $token)
    {
        $stmt = $this->conexao()->prepare(
            'SELECT r.id, r.usuario_id, u.nome, u.email
               FROM recuperacao_senha r
               JOIN usuario u ON u.id = r.usuario_id
              WHERE r.token_hash = :hash AND r.usado_em IS NULL AND r.expira_em > now() AND u.ativo'
        );
        $stmt->execute(['hash' => self::hashToken($token)]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function marcarUsado(int $id): bool
    {
        $stmt = $this->conexao()->prepare('UPDATE recuperacao_senha SET usado_em = now() WHERE id = :id AND usado_em IS NULL');
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }
}
