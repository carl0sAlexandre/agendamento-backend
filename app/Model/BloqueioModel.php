<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\Validacao;
use DateTimeImmutable;
use Projeto\entitys\Agendamento;
use Projeto\entitys\Bloqueio;
use Projeto\entitys\LogAcesso;
use Projeto\middleware\Jwt;

/** Bloqueio manual de dias ou intervalos na agenda do profissional (RF08) */
class BloqueioModel extends Bloqueio
{
    public function listarBloqueios()
    {
        return $this->BloqueiosDoProfissional(Jwt::id(), (new DateTimeImmutable('today'))->format('Y-m-d'));
    }

    /**
     * Agendamentos que já existem no período não são cancelados: a resposta
     * informa quantos são para o profissional decidir o que fazer com eles.
     */
    public function novoBloqueio($params)
    {
        $tipo = Validacao::opcao($params['tipo'] ?? 'dia', ['dia', 'intervalo'], 'Tipo de bloqueio');
        Validacao::obrigatorios($params, ['data_inicio' => 'Data inicial']);
        $dados = [
            'data_inicio' => Validacao::data($params['data_inicio'], 'Data inicial'),
            'data_fim' => Validacao::data($params['data_fim'] ?? $params['data_inicio'], 'Data final'),
            'hora_inicio' => null,
            'hora_fim' => null,
            'motivo' => mb_substr(trim((string) ($params['motivo'] ?? '')), 0, 150) ?: null,
        ];
        if ($dados['data_fim'] < $dados['data_inicio']) {
            throw HttpException::invalido('O fim do bloqueio precisa ser depois do início');
        }
        if ($dados['data_fim'] < (new DateTimeImmutable('today'))->format('Y-m-d')) {
            throw HttpException::invalido('Não é possível bloquear datas que já passaram');
        }
        if ($tipo === 'intervalo') {
            Validacao::obrigatorios($params, ['hora_inicio' => 'Início', 'hora_fim' => 'Fim']);
            $dados['hora_inicio'] = Validacao::hora($params['hora_inicio'], 'Início');
            $dados['hora_fim'] = Validacao::hora($params['hora_fim'], 'Fim');
            if ($dados['hora_fim'] <= $dados['hora_inicio']) {
                throw HttpException::invalido('O fim do bloqueio precisa ser depois do início');
            }
        }

        $bloqueio = $this->criarBloqueio(Jwt::id(), $dados);
        $bloqueio['agendamentos_afetados'] = $this->afetados($bloqueio);
        (new LogAcesso())->registrar(Jwt::id(), 'bloqueio_criado', "Bloqueou a agenda de {$dados['data_inicio']} a {$dados['data_fim']}", Jwt::estabelecimentoId());
        return $bloqueio;
    }

    public function excluirBloqueio($id)
    {
        if (!$this->removerBloqueio(Jwt::id(), $id)) {
            throw HttpException::naoEncontrado('Bloqueio não encontrado');
        }
        return ['message' => 'Bloqueio removido'];
    }

    private function afetados(array $bloqueio): int
    {
        $agendamentos = (new Agendamento())->AgendamentosFiltrados([
            'prestador_id' => Jwt::id(),
            'de' => $bloqueio['data_inicio'],
            'ate' => $bloqueio['data_fim'],
            'status' => Agendamento::ATIVOS,
        ]);
        if ($bloqueio['tipo'] === 'dia') {
            return count($agendamentos);
        }
        return count(array_filter($agendamentos, fn($a) => substr($a['horario_inicio'], 0, 5) < $bloqueio['hora_fim']
            && $bloqueio['hora_inicio'] < substr($a['horario_fim'], 0, 5)));
    }
}
