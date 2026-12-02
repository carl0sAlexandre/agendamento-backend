<?php

namespace Projeto\entitys;

use core\execultarQuery;
use PDO;

class Escala extends execultarQuery
{
    public function EscalasDosProfissionais(array $prestadorIds, $diaSemana = null)
    {
        if (!$prestadorIds) {
            return [];
        }
        $marcadores = implode(',', array_fill(0, count($prestadorIds), '?'));
        $sql = "SELECT id, prestador_id, dia_semana, hora_inicio, hora_fim FROM escala WHERE prestador_id IN ({$marcadores})";
        $bind = array_map('intval', $prestadorIds);
        if ($diaSemana !== null) {
            $sql .= ' AND dia_semana = ?';
            $bind[] = (int) $diaSemana;
        }
        $stmt = $this->conexao()->prepare($sql . ' ORDER BY prestador_id, dia_semana, hora_inicio');
        $stmt->execute($bind);
        return array_map([self::class, 'formatar'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function ajustarAoFuncionamento($estabelecimentoId, string $abertura, string $fechamento, array $dias): array
    {
        return $this->transacao(function (PDO $pdo) use ($estabelecimentoId, $abertura, $fechamento, $dias) {
            $daEquipe = 'prestador_id IN (SELECT usuario_id FROM prestador WHERE estabelecimento_id = :estab)';
            $foraDoDia = $dias ? 'dia_semana <> ALL(:dias::smallint[])' : 'TRUE';
            $bind = ['estab' => (int) $estabelecimentoId, 'abertura' => $abertura, 'fechamento' => $fechamento];
            if ($dias) {
                $bind['dias'] = '{' . implode(',', array_map('intval', $dias)) . '}';
            }
            $stmt = $pdo->prepare(
                "SELECT DISTINCT prestador_id FROM escala
                  WHERE {$daEquipe} AND ({$foraDoDia} OR hora_inicio < :abertura OR hora_fim > :fechamento)"
            );
            $stmt->execute($bind);
            $afetados = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            if (!$afetados) {
                return [];
            }
            $pdo->prepare(
                "DELETE FROM escala WHERE {$daEquipe} AND ({$foraDoDia} OR hora_fim <= :abertura OR hora_inicio >= :fechamento)"
            )->execute($bind);
            unset($bind['dias']);
            $pdo->prepare(
                "UPDATE escala SET hora_inicio = GREATEST(hora_inicio, :abertura::time), hora_fim = LEAST(hora_fim, :fechamento::time)
                  WHERE {$daEquipe} AND (hora_inicio < :abertura OR hora_fim > :fechamento)"
            )->execute($bind);
            return $afetados;
        });
    }

    public function substituirEscala($prestadorId, array $jornadas)
    {
        $this->transacao(function (PDO $pdo) use ($prestadorId, $jornadas) {
            $pdo->prepare('DELETE FROM escala WHERE prestador_id = :id')->execute(['id' => (int) $prestadorId]);
            $insert = $pdo->prepare(
                'INSERT INTO escala (prestador_id, dia_semana, hora_inicio, hora_fim) VALUES (:prestador, :dia, :inicio, :fim)'
            );
            foreach ($jornadas as $j) {
                $insert->execute([
                    'prestador' => (int) $prestadorId,
                    'dia' => (int) $j['dia_semana'],
                    'inicio' => $j['hora_inicio'],
                    'fim' => $j['hora_fim'],
                ]);
            }
        });
        return $this->EscalasDosProfissionais([$prestadorId]);
    }

    public static function formatar(array $e): array
    {
        return [
            'id' => (int) $e['id'],
            'prestador_id' => (int) $e['prestador_id'],
            'dia_semana' => (int) $e['dia_semana'],
            'hora_inicio' => substr($e['hora_inicio'], 0, 5),
            'hora_fim' => substr($e['hora_fim'], 0, 5),
        ];
    }
}
