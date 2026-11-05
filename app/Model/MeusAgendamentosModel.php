<?php

namespace Projeto\Model;

use core\http\HttpException;
use Projeto\entitys\Usuario;
use Projeto\middleware\Jwt;

/** Área do cliente: agendar, consultar, reagendar e cancelar os próprios horários (RF02, RF07) */
class MeusAgendamentosModel extends AgendamentoBaseModel
{
    private const ABAS = [
        'proximos' => ['pendente', 'confirmado'],
        'anteriores' => ['concluido', 'no_show'],
        'cancelados' => ['cancelado'],
    ];

    public function listarMeus($query)
    {
        $aba = $query['aba'] ?? null;
        if ($aba !== null && !isset(self::ABAS[$aba])) {
            throw HttpException::invalido('Aba inválida (proximos, anteriores ou cancelados)');
        }
        $lista = $this->AgendamentosFiltrados(
            ['cliente_id' => Jwt::id(), 'status' => $aba ? self::ABAS[$aba] : []],
            $aba === 'proximos' ? 'ASC' : 'DESC'
        );
        return array_map(fn($a) => $this->formatar($a), $lista);
    }

    public function detalheMeu($id)
    {
        return $this->formatar($this->carregarMeu($id));
    }

    public function agendarMeu($params)
    {
        $this->exigirConsentimento($params);
        $agendamento = $this->agendar($params, ['cliente_id' => Jwt::id()], true);
        return $this->formatar($agendamento);
    }

    public function reagendarMeu($id, $params)
    {
        $agendamento = $this->carregarMeu($id);
        $this->exigirPrazo($agendamento);
        unset($params['prestador_id']);
        $atualizado = $this->remarcar($agendamento, $params, true);
        $this->registrarLog('agendamento_reagendado', "Cliente reagendou {$atualizado['servico']} para " . $this->dataHora($atualizado), $atualizado['estabelecimento_id']);
        return $this->formatar($atualizado);
    }

    public function cancelarMeu($id)
    {
        $agendamento = $this->carregarMeu($id);
        $this->exigirPrazo($agendamento);
        $atualizado = $this->mudarStatus($agendamento, 'cancelado');
        $this->registrarLog('agendamento_cancelado', "Cliente cancelou {$atualizado['servico']} de " . $this->dataHora($atualizado), $atualizado['estabelecimento_id']);
        return $this->formatar($atualizado);
    }

    private function carregarMeu($id): array
    {
        $agendamento = $this->BuscarAgendamento($id);
        if (!$agendamento || (int) $agendamento['cliente_id'] !== Jwt::id()) {
            throw HttpException::naoEncontrado('Agendamento não encontrado');
        }
        return $agendamento;
    }

    /** RF11: sem aceite do termo não há tratamento de dados; aceita no ato da reserva se ainda não houver */
    private function exigirConsentimento($params): void
    {
        $usuario = new Usuario();
        if ($usuario->BuscarUsuario(Jwt::id())['status_lgpd']) {
            return;
        }
        if (empty($params['consentimento'])) {
            throw HttpException::invalido('É necessário aceitar o termo de consentimento para agendar');
        }
        $usuario->registrarConsentimento(Jwt::id());
    }
}
