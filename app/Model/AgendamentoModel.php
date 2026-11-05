<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\Validacao;
use Projeto\middleware\Jwt;

/** Área do administrador: todos os agendamentos do estabelecimento */
class AgendamentoModel extends AgendamentoBaseModel
{
    public function listarAgendamentos($query)
    {
        $filtros = ['estabelecimento_id' => Jwt::estabelecimentoId()];
        foreach (['data', 'de', 'ate'] as $campo) {
            if (!empty($query[$campo])) {
                $filtros[$campo] = Validacao::data($query[$campo]);
            }
        }
        if (!empty($query['status'])) {
            $filtros['status'] = $this->filtroStatus($query['status']);
        }
        if (!empty($query['prestador_id'])) {
            $filtros['prestador_id'] = Validacao::inteiro($query['prestador_id'], 'Profissional', 1);
        }
        if (!empty($query['busca'])) {
            $filtros['busca'] = trim((string) $query['busca']);
        }
        return array_map(fn($a) => $this->formatar($a), $this->AgendamentosFiltrados($filtros));
    }

    public function detalheAgendamento($id)
    {
        return $this->formatar($this->carregarDoEstabelecimento($id), true);
    }

    /**
     * Agendamento registrado pelo balcão ou telefone: o cliente pode não ter
     * conta, então basta o nome (e o telefone, se houver). A antecedência
     * mínima de reserva vale só para o cliente.
     */
    public function novoAgendamento($params)
    {
        Validacao::obrigatorios($params, ['cliente_nome' => 'Cliente']);
        $cliente = [
            'cliente_nome' => trim((string) $params['cliente_nome']),
            'cliente_telefone' => trim((string) ($params['cliente_telefone'] ?? '')) ?: null,
        ];
        $agendamento = $this->agendar($params, $cliente, false, Jwt::estabelecimentoId());
        $this->registrarLog('agendamento_criado', "Agendou {$agendamento['servico']} para {$agendamento['cliente']} em " . $this->dataHora($agendamento));
        return $this->formatar($agendamento, true);
    }

    public function remarcarAgendamento($id, $params)
    {
        $agendamento = $this->carregarDoEstabelecimento($id);
        $atualizado = $this->remarcar($agendamento, $params, false);
        $this->registrarLog('agendamento_reagendado', "Alterou o horário de {$atualizado['cliente']} para " . $this->dataHora($atualizado) . " com {$atualizado['profissional']}");
        return $this->formatar($atualizado, true);
    }

    public function statusAgendamento($id, $params)
    {
        Validacao::obrigatorios($params, ['status' => 'Status']);
        $agendamento = $this->carregarDoEstabelecimento($id);
        $atualizado = $this->mudarStatus($agendamento, $params['status'], !empty($params['presenca']));
        $acao = $atualizado['status'] === 'cancelado' ? 'agendamento_cancelado' : 'agendamento_status';
        $this->registrarLog($acao, "Atendimento de {$atualizado['cliente']} em " . $this->dataHora($atualizado) . " marcado como {$atualizado['status']}");
        return $this->formatar($atualizado, true);
    }

    private function carregarDoEstabelecimento($id): array
    {
        $agendamento = $this->BuscarAgendamento($id);
        if (!$agendamento || (int) $agendamento['estabelecimento_id'] !== Jwt::estabelecimentoId()) {
            throw HttpException::naoEncontrado('Agendamento não encontrado');
        }
        return $agendamento;
    }
}
