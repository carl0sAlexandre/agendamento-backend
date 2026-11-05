<?php

namespace Projeto\entitys;

use core\execultarQuery;
use PDO;

/** Central de notificações (RF05) */
class Notificacao extends execultarQuery
{
    public function criarNotificacao($usuarioId, $tipo, $titulo, $detalhe, $agendamentoId = null)
    {
        $this->conexao()->prepare(
            'INSERT INTO notificacao (usuario_id, agendamento_id, tipo, titulo, detalhe) VALUES (:usuario, :agendamento, :tipo, :titulo, :detalhe)'
        )->execute([
            'usuario' => (int) $usuarioId,
            'agendamento' => $agendamentoId,
            'tipo' => $tipo,
            'titulo' => $titulo,
            'detalhe' => $detalhe,
        ]);
    }

    public function NotificacoesDoUsuario($usuarioId, $somenteNaoLidas = false)
    {
        $sql = 'SELECT id, agendamento_id, tipo, titulo, detalhe, lida, criado_em FROM notificacao WHERE usuario_id = :id';
        if ($somenteNaoLidas) {
            $sql .= ' AND NOT lida';
        }
        $stmt = $this->conexao()->prepare($sql . ' ORDER BY criado_em DESC, id DESC LIMIT 100');
        $stmt->execute(['id' => (int) $usuarioId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function marcarLidas($usuarioId, $id = null)
    {
        $sql = 'UPDATE notificacao SET lida = TRUE WHERE usuario_id = :usuario AND NOT lida';
        $bind = ['usuario' => (int) $usuarioId];
        if ($id !== null) {
            $sql .= ' AND id = :id';
            $bind['id'] = (int) $id;
        }
        $stmt = $this->conexao()->prepare($sql);
        $stmt->execute($bind);
        return $stmt->rowCount();
    }
}
