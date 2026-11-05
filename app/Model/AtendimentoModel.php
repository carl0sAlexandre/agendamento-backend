<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\Validacao;
use Projeto\entitys\Usuario;
use Projeto\middleware\Jwt;

/** Área do profissional: a própria agenda, status dos atendimentos e histórico (RF12) */
class AtendimentoModel extends AgendamentoBaseModel
{
    public function listarAtendimentos($query)
    {
        $lista = $this->AgendamentosFiltrados(['prestador_id' => Jwt::id()] + $this->filtrosPeriodo($query));
        return array_map(fn($a) => $this->formatar($a), $lista);
    }

    public function detalheAtendimento($id)
    {
        $atendimento = $this->carregarAtendimento($id);
        $saida = $this->formatar($atendimento, true);
        $saida['cliente_autorizou_observacoes'] = $this->clienteAutorizou($atendimento);
        $saida['historico'] = array_map(fn($a) => [
            'id' => (int) $a['id'],
            'data' => $a['data'],
            'servico' => $a['servico'],
            'status' => $a['status'],
        ], $this->HistoricoDoCliente(Jwt::id(), $atendimento));
        return $saida;
    }

    public function statusAtendimento($id, $params)
    {
        Validacao::obrigatorios($params, ['status' => 'Status']);
        $atendimento = $this->carregarAtendimento($id);
        if ($params['status'] === 'cancelado') {
            $this->exigirPrazo($atendimento);
        }
        $atualizado = $this->mudarStatus($atendimento, $params['status'], !empty($params['presenca']));
        $this->registrarLog('agendamento_status', "Atendimento de {$atualizado['cliente']} em " . $this->dataHora($atualizado) . " marcado como {$atualizado['status']}");
        return $this->formatar($atualizado, true);
    }

    /**
     * Observações técnicas podem conter dado sensível (alergias, reações):
     * exigem a confirmação de base legal pelo profissional e, para clientes
     * com conta, o consentimento específico dado por eles (LGPD art. 11, I).
     */
    public function observacoesAtendimento($id, $params)
    {
        $atendimento = $this->carregarAtendimento($id);
        if (!Validacao::booleano($params['base_legal'] ?? false)) {
            throw HttpException::invalido('Confirme que há permissão e base legal para este registro');
        }
        if (!$this->clienteAutorizou($atendimento)) {
            throw HttpException::invalido('O cliente ainda não autorizou o registro de observações técnicas no perfil dele');
        }
        $texto = trim((string) ($params['observacoes'] ?? ''));
        if (mb_strlen($texto) > 1000) {
            throw HttpException::invalido('As observações podem ter no máximo 1000 caracteres');
        }
        $this->registrarObservacoes($atendimento['id'], $texto, Jwt::id());
        $this->registrarLog('observacoes_registradas', "Observações técnicas registradas no atendimento de {$atendimento['cliente']} (" . $this->dataHora($atendimento) . ')');
        return $this->formatar($this->BuscarAgendamento($atendimento['id']), true);
    }

    /** Totais do histórico do profissional (tela Histórico) */
    public function resumoAtendimentos($query)
    {
        $lista = $this->AgendamentosFiltrados(['prestador_id' => Jwt::id()] + $this->filtrosPeriodo($query), 'DESC', 5000);
        $resumo = ['concluidos' => 0, 'cancelados' => 0, 'no_show' => 0, 'faturado' => 0.0];
        foreach ($lista as $a) {
            if ($a['status'] === 'concluido') {
                $resumo['concluidos']++;
                $resumo['faturado'] += (float) $a['valor'];
            }
            if ($a['status'] === 'cancelado') {
                $resumo['cancelados']++;
            }
            if ($a['status'] === 'no_show') {
                $resumo['no_show']++;
            }
        }
        return $resumo;
    }

    public function clientesAtendidos($query)
    {
        return array_map(fn($c) => [
            'chave' => $c['chave'],
            'nome' => $c['nome'],
            'telefone' => $c['telefone'],
            'atendimentos' => (int) $c['atendimentos'],
            'ultimo' => $c['ultima_data'] ? ['data' => $c['ultima_data'], 'servico' => $c['ultimo_servico']] : null,
            'possui_observacoes' => (bool) $c['possui_observacoes'],
        ], $this->HistoricoClientes(Jwt::id(), trim((string) ($query['busca'] ?? ''))));
    }

    private function carregarAtendimento($id): array
    {
        $atendimento = $this->BuscarAgendamento($id);
        if (!$atendimento || (int) $atendimento['prestador_id'] !== Jwt::id()) {
            throw HttpException::naoEncontrado('Atendimento não encontrado');
        }
        return $atendimento;
    }

    private function clienteAutorizou(array $atendimento): bool
    {
        // Cliente de balcão (sem conta): o consentimento é colhido presencialmente e confirmado pela base legal
        return !$atendimento['cliente_id'] || (new Usuario())->consentimentoSensivelEm($atendimento['cliente_id']) !== null;
    }

    private function filtrosPeriodo($query): array
    {
        $filtros = [];
        foreach (['data', 'de', 'ate'] as $campo) {
            if (!empty($query[$campo])) {
                $filtros[$campo] = Validacao::data($query[$campo]);
            }
        }
        if (!empty($query['status'])) {
            $filtros['status'] = $this->filtroStatus($query['status']);
        }
        return $filtros;
    }
}
