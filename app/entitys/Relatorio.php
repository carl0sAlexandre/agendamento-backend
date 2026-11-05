<?php

namespace Projeto\entitys;

use core\execultarQuery;
use PDO;

/**
 * Consultas agregadas dos relatórios gerenciais (RF09). Valores são
 * estimados a partir dos serviços agendados: não há pagamento na plataforma.
 */
class Relatorio extends execultarQuery
{
    private function filtro($estabelecimentoId, $de, $ate, $prestadorId): array
    {
        $where = 'a.estabelecimento_id = :estab AND a.data BETWEEN :de AND :ate';
        $bind = ['estab' => (int) $estabelecimentoId, 'de' => $de, 'ate' => $ate];
        if ($prestadorId) {
            $where .= ' AND a.prestador_id = :prestador';
            $bind['prestador'] = (int) $prestadorId;
        }
        return [$where, $bind];
    }

    public function Indicadores($estabelecimentoId, $de, $ate, $prestadorId = null)
    {
        [$where, $bind] = $this->filtro($estabelecimentoId, $de, $ate, $prestadorId);
        $stmt = $this->conexao()->prepare(
            "SELECT COUNT(*) AS total,
                    COUNT(*) FILTER (WHERE a.status NOT IN ('cancelado','no_show')) AS atendimentos,
                    COUNT(*) FILTER (WHERE a.status = 'concluido') AS concluidos,
                    COUNT(*) FILTER (WHERE a.status = 'pendente') AS pendentes,
                    COUNT(*) FILTER (WHERE a.status = 'cancelado') AS cancelamentos,
                    COUNT(*) FILTER (WHERE a.status = 'no_show') AS faltas,
                    COALESCE(SUM(a.valor) FILTER (WHERE a.status NOT IN ('cancelado','no_show')), 0) AS faturamento_estimado,
                    COALESCE(SUM(a.valor) FILTER (WHERE a.status = 'concluido'), 0) AS faturamento_realizado
               FROM agendamento a WHERE {$where}"
        );
        $stmt->execute($bind);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /** Agendamentos (não cancelados) por dia da semana, 0=domingo ... 6=sábado */
    public function PorDiaDaSemana($estabelecimentoId, $de, $ate, $prestadorId = null)
    {
        [$where, $bind] = $this->filtro($estabelecimentoId, $de, $ate, $prestadorId);
        $stmt = $this->conexao()->prepare(
            "SELECT EXTRACT(DOW FROM a.data)::int AS dia_semana, COUNT(*) AS total
               FROM agendamento a WHERE {$where} AND a.status NOT IN ('cancelado','no_show')
              GROUP BY 1"
        );
        $stmt->execute($bind);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function MaisProcurados($estabelecimentoId, $de, $ate, $prestadorId = null)
    {
        [$where, $bind] = $this->filtro($estabelecimentoId, $de, $ate, $prestadorId);
        $stmt = $this->conexao()->prepare(
            "SELECT s.id AS servico_id, s.nome AS servico, COUNT(*) AS total
               FROM agendamento a JOIN servico s ON s.id = a.servico_id
              WHERE {$where} AND a.status NOT IN ('cancelado','no_show')
              GROUP BY s.id, s.nome ORDER BY total DESC, s.nome LIMIT 10"
        );
        $stmt->execute($bind);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function PorProfissional($estabelecimentoId, $de, $ate, $prestadorId = null)
    {
        [$where, $bind] = $this->filtro($estabelecimentoId, $de, $ate, $prestadorId);
        $stmt = $this->conexao()->prepare(
            "SELECT a.prestador_id, u.nome AS profissional,
                    COUNT(*) AS atendimentos,
                    COUNT(*) FILTER (WHERE a.status = 'concluido') AS concluidos,
                    COALESCE(SUM(a.valor), 0) AS faturamento_estimado
               FROM agendamento a JOIN usuario u ON u.id = a.prestador_id
              WHERE {$where} AND a.status NOT IN ('cancelado','no_show')
              GROUP BY a.prestador_id, u.nome ORDER BY atendimentos DESC, u.nome"
        );
        $stmt->execute($bind);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
