<?php

namespace Projeto\entitys;

use core\execultarQuery;
use PDO;

/** Bloqueios de agenda do profissional (RF08) */
class Bloqueio extends execultarQuery
{
    public function BloqueiosDoProfissional($prestadorId, $aPartirDe = null)
    {
        $sql = 'SELECT id, prestador_id, data_inicio, data_fim, hora_inicio, hora_fim, motivo FROM bloqueio WHERE prestador_id = :id';
        $bind = ['id' => (int) $prestadorId];
        if ($aPartirDe) {
            $sql .= ' AND data_fim >= :desde';
            $bind['desde'] = $aPartirDe;
        }
        $stmt = $this->conexao()->prepare($sql . ' ORDER BY data_inicio, hora_inicio NULLS FIRST');
        $stmt->execute($bind);
        return array_map([self::class, 'formatar'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Bloqueios de vários profissionais que tocam o intervalo de datas */
    public function BloqueiosNoPeriodo(array $prestadorIds, $dataInicio, $dataFim)
    {
        if (!$prestadorIds) {
            return [];
        }
        $marcadores = implode(',', array_fill(0, count($prestadorIds), '?'));
        $stmt = $this->conexao()->prepare(
            "SELECT id, prestador_id, data_inicio, data_fim, hora_inicio, hora_fim, motivo FROM bloqueio
              WHERE prestador_id IN ({$marcadores}) AND data_inicio <= ? AND data_fim >= ?"
        );
        $stmt->execute([...array_map('intval', $prestadorIds), $dataFim, $dataInicio]);
        return array_map([self::class, 'formatar'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function criarBloqueio($prestadorId, array $dados)
    {
        $stmt = $this->conexao()->prepare(
            'INSERT INTO bloqueio (prestador_id, data_inicio, data_fim, hora_inicio, hora_fim, motivo)
             VALUES (:prestador, :data_inicio, :data_fim, :hora_inicio, :hora_fim, :motivo)
             RETURNING id, prestador_id, data_inicio, data_fim, hora_inicio, hora_fim, motivo'
        );
        $stmt->execute([
            'prestador' => (int) $prestadorId,
            'data_inicio' => $dados['data_inicio'],
            'data_fim' => $dados['data_fim'],
            'hora_inicio' => $dados['hora_inicio'],
            'hora_fim' => $dados['hora_fim'],
            'motivo' => $dados['motivo'],
        ]);
        return self::formatar($stmt->fetch(PDO::FETCH_ASSOC));
    }

    public function removerBloqueio($prestadorId, $id)
    {
        $stmt = $this->conexao()->prepare('DELETE FROM bloqueio WHERE id = :id AND prestador_id = :prestador');
        $stmt->execute(['id' => (int) $id, 'prestador' => (int) $prestadorId]);
        return $stmt->rowCount() > 0;
    }

    public static function formatar(array $b): array
    {
        return [
            'id' => (int) $b['id'],
            'prestador_id' => (int) $b['prestador_id'],
            'tipo' => $b['hora_inicio'] === null ? 'dia' : 'intervalo',
            'data_inicio' => $b['data_inicio'],
            'data_fim' => $b['data_fim'],
            'hora_inicio' => $b['hora_inicio'] !== null ? substr($b['hora_inicio'], 0, 5) : null,
            'hora_fim' => $b['hora_fim'] !== null ? substr($b['hora_fim'], 0, 5) : null,
            'motivo' => $b['motivo'],
        ];
    }
}
