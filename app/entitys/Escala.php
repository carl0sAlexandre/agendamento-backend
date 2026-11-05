<?php

namespace Projeto\entitys;

use core\execultarQuery;
use PDO;

/** Jornada semanal dos profissionais (RF04) */
class Escala extends execultarQuery
{
    /** @param int[] $prestadorIds */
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

    /** Substitui toda a jornada semanal do profissional */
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
