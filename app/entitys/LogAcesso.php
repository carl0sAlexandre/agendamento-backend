<?php

namespace Projeto\entitys;

use core\execultarQuery;
use PDO;

/**
 * Trilha de auditoria (RF14; LGPD art. 37): login, logout e operações
 * sensíveis. Os registros só são inseridos, nunca alterados.
 */
class LogAcesso extends execultarQuery
{
    public function registrar($usuarioId, string $acao, ?string $detalhe = null, $estabelecimentoId = null)
    {
        $this->conexao()->prepare(
            'INSERT INTO log_acesso (usuario_id, acao, detalhe, ip_origem, estabelecimento_id) VALUES (:usuario, :acao, :detalhe, :ip, :estab)'
        )->execute([
            'usuario' => $usuarioId !== null ? (int) $usuarioId : null,
            'acao' => $acao,
            'detalhe' => $detalhe,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            'estab' => $estabelecimentoId !== null ? (int) $estabelecimentoId : null,
        ]);
    }

    public function LogsDoEstabelecimento($estabelecimentoId, $desde)
    {
        $stmt = $this->conexao()->prepare(
            "SELECT l.id, l.acao, l.detalhe, l.ip_origem, l.criado_em, COALESCE(u.nome, 'Usuário removido') AS usuario
               FROM log_acesso l
               LEFT JOIN usuario u ON u.id = l.usuario_id
              WHERE l.estabelecimento_id = :id AND l.criado_em >= :desde
              ORDER BY l.criado_em DESC LIMIT 500"
        );
        $stmt->execute(['id' => (int) $estabelecimentoId, 'desde' => $desde]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
