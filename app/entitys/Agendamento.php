<?php

namespace Projeto\entitys;

use core\execultarQuery;
use PDO;

class Agendamento extends execultarQuery
{
    public const ATIVOS = ['pendente', 'confirmado'];

    private const SELECT = "SELECT a.id, a.estabelecimento_id, e.nome AS estabelecimento, a.servico_id, s.nome AS servico,
               s.duracao_estimada, a.prestador_id, up.nome AS profissional, a.cliente_id,
               COALESCE(uc.nome, a.cliente_nome) AS cliente, COALESCE(uc.telefone, a.cliente_telefone) AS telefone,
               a.data, a.horario_inicio, a.horario_fim, a.status, a.valor, a.presenca_confirmada,
               a.observacoes, a.observacoes_registradas_em, a.criado_em
          FROM agendamento a
          JOIN estabelecimento e ON e.id = a.estabelecimento_id
          JOIN servico s ON s.id = a.servico_id
          JOIN usuario up ON up.id = a.prestador_id
          LEFT JOIN usuario uc ON uc.id = a.cliente_id";

    /**
     * Filtros aceitos: estabelecimento_id, prestador_id, cliente_id, data, de, ate,
     * status (array) e busca (cliente, serviço ou profissional, sem acento)
     */
    public function AgendamentosFiltrados(array $filtros, string $ordem = 'ASC', int $limite = 500)
    {
        $where = [];
        $bind = [];
        foreach (['estabelecimento_id', 'prestador_id', 'cliente_id'] as $campo) {
            if (isset($filtros[$campo])) {
                $where[] = "a.{$campo} = :{$campo}";
                $bind[$campo] = (int) $filtros[$campo];
            }
        }
        if (!empty($filtros['data'])) {
            $where[] = 'a.data = :data';
            $bind['data'] = $filtros['data'];
        }
        if (!empty($filtros['de'])) {
            $where[] = 'a.data >= :de';
            $bind['de'] = $filtros['de'];
        }
        if (!empty($filtros['ate'])) {
            $where[] = 'a.data <= :ate';
            $bind['ate'] = $filtros['ate'];
        }
        if (!empty($filtros['status'])) {
            $marcadores = [];
            foreach (array_values($filtros['status']) as $i => $status) {
                $marcadores[] = ":status{$i}";
                $bind["status{$i}"] = $status;
            }
            $where[] = 'a.status IN (' . implode(',', $marcadores) . ')';
        }
        if (!empty($filtros['busca'])) {
            $where[] = "unaccent_lower(COALESCE(uc.nome, a.cliente_nome, '') || ' ' || COALESCE(uc.telefone, a.cliente_telefone, '') || ' ' || s.nome || ' ' || up.nome) LIKE unaccent_lower(:busca)";
            $bind['busca'] = '%' . $filtros['busca'] . '%';
        }
        $ordem = $ordem === 'DESC' ? 'DESC' : 'ASC';
        $sql = self::SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY a.data {$ordem}, a.horario_inicio {$ordem} LIMIT " . (int) $limite;
        $stmt = $this->conexao()->prepare($sql);
        $stmt->execute($bind);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function BuscarAgendamento($id)
    {
        $stmt = $this->conexao()->prepare(self::SELECT . ' WHERE a.id = :id');
        $stmt->execute(['id' => (int) $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** A constraint no_double_booking do banco é a garantia final contra conflito (RF10) */
    public function criarAgendamento(array $d)
    {
        $stmt = $this->conexao()->prepare(
            'INSERT INTO agendamento (estabelecimento_id, servico_id, prestador_id, cliente_id, cliente_nome, cliente_telefone,
                                      data, horario_inicio, horario_fim, status, valor, criado_por)
             VALUES (:estabelecimento_id, :servico_id, :prestador_id, :cliente_id, :cliente_nome, :cliente_telefone,
                     :data, :horario_inicio, :horario_fim, :status, :valor, :criado_por)
             RETURNING id'
        );
        $stmt->execute([
            'estabelecimento_id' => (int) $d['estabelecimento_id'],
            'servico_id' => (int) $d['servico_id'],
            'prestador_id' => (int) $d['prestador_id'],
            'cliente_id' => $d['cliente_id'] ?? null,
            'cliente_nome' => $d['cliente_nome'] ?? null,
            'cliente_telefone' => $d['cliente_telefone'] ?? null,
            'data' => $d['data'],
            'horario_inicio' => $d['horario_inicio'],
            'horario_fim' => $d['horario_fim'],
            'status' => $d['status'],
            'valor' => $d['valor'],
            'criado_por' => $d['criado_por'] ?? null,
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function reagendarAgendamento($id, $prestadorId, $data, $inicio, $fim)
    {
        $this->conexao()->prepare(
            'UPDATE agendamento SET prestador_id = :prestador, data = :data, horario_inicio = :inicio, horario_fim = :fim,
                    presenca_confirmada = FALSE
              WHERE id = :id'
        )->execute(['prestador' => (int) $prestadorId, 'data' => $data, 'inicio' => $inicio, 'fim' => $fim, 'id' => (int) $id]);
    }

    public function alterarStatus($id, $status, $presenca = null)
    {
        $stmt = $this->conexao()->prepare(
            'UPDATE agendamento SET status = :status, presenca_confirmada = COALESCE(:presenca, presenca_confirmada) WHERE id = :id'
        );
        $stmt->bindValue('status', $status);
        $stmt->bindValue('presenca', $presenca, $presenca === null ? PDO::PARAM_NULL : PDO::PARAM_BOOL);
        $stmt->bindValue('id', (int) $id, PDO::PARAM_INT);
        $stmt->execute();
    }

    public function registrarObservacoes($id, $texto, $autorId)
    {
        $this->conexao()->prepare(
            'UPDATE agendamento SET observacoes = :texto, observacoes_registradas_em = now(), observacoes_autor_id = :autor WHERE id = :id'
        )->execute(['texto' => $texto !== '' ? $texto : null, 'autor' => (int) $autorId, 'id' => (int) $id]);
    }

    /** Horários já ocupados (pendentes ou confirmados) dos profissionais na data */
    public function OcupadosNaData(array $prestadorIds, $data, $ignorarId = null)
    {
        if (!$prestadorIds) {
            return [];
        }
        $marcadores = implode(',', array_fill(0, count($prestadorIds), '?'));
        $stmt = $this->conexao()->prepare(
            "SELECT id, prestador_id, horario_inicio, horario_fim FROM agendamento
              WHERE prestador_id IN ({$marcadores}) AND data = ? AND status IN ('pendente','confirmado') AND id <> ?"
        );
        $stmt->execute([...array_map('intval', $prestadorIds), $data, (int) ($ignorarId ?? 0)]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Clientes atendidos pelo profissional, agrupados (conta ou nome+telefone do balcão) */
    public function HistoricoClientes($prestadorId, $busca = '')
    {
        $sql = "SELECT COALESCE(a.cliente_id::text, 'balcao:' || lower(a.cliente_nome) || ':' || COALESCE(a.cliente_telefone,'')) AS chave,
                       MAX(COALESCE(uc.nome, a.cliente_nome)) AS nome,
                       MAX(COALESCE(uc.telefone, a.cliente_telefone)) AS telefone,
                       COUNT(*) FILTER (WHERE a.status = 'concluido') AS atendimentos,
                       MAX(a.data) FILTER (WHERE a.status = 'concluido') AS ultima_data,
                       (ARRAY_AGG(s.nome ORDER BY a.data DESC, a.horario_inicio DESC) FILTER (WHERE a.status = 'concluido'))[1] AS ultimo_servico,
                       BOOL_OR(a.observacoes IS NOT NULL) AS possui_observacoes
                  FROM agendamento a
                  JOIN servico s ON s.id = a.servico_id
                  LEFT JOIN usuario uc ON uc.id = a.cliente_id
                 WHERE a.prestador_id = :prestador
                 GROUP BY 1";
        $bind = ['prestador' => (int) $prestadorId];
        if ($busca !== '') {
            $sql = "SELECT * FROM ({$sql}) h WHERE unaccent_lower(COALESCE(nome,'') || ' ' || COALESCE(telefone,'') || ' ' || COALESCE(ultimo_servico,'')) LIKE unaccent_lower(:busca)";
            $bind['busca'] = '%' . $busca . '%';
        }
        $stmt = $this->conexao()->prepare("SELECT * FROM ({$sql}) x ORDER BY ultima_data DESC NULLS LAST, nome");
        $stmt->execute($bind);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Atendimentos anteriores do mesmo cliente com o profissional */
    public function HistoricoDoCliente($prestadorId, array $agendamento)
    {
        $sql = self::SELECT . ' WHERE a.prestador_id = :prestador AND a.id <> :id AND ';
        $bind = ['prestador' => (int) $prestadorId, 'id' => (int) $agendamento['id']];
        if ($agendamento['cliente_id']) {
            $sql .= 'a.cliente_id = :cliente';
            $bind['cliente'] = (int) $agendamento['cliente_id'];
        } else {
            $sql .= 'a.cliente_id IS NULL AND lower(a.cliente_nome) = lower(:nome)';
            $bind['nome'] = (string) $agendamento['cliente'];
        }
        $stmt = $this->conexao()->prepare($sql . ' ORDER BY a.data DESC, a.horario_inicio DESC LIMIT 20');
        $stmt->execute($bind);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Cancela os horários futuros do cliente (usado na exclusão da conta) e devolve os ids */
    public function cancelarFuturosDoCliente($clienteId)
    {
        $stmt = $this->conexao()->prepare(
            "UPDATE agendamento SET status = 'cancelado'
              WHERE cliente_id = :id AND status IN ('pendente','confirmado') AND (data + horario_inicio) > localtimestamp
              RETURNING id"
        );
        $stmt->execute(['id' => (int) $clienteId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
