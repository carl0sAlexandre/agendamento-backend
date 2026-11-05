<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\Validacao;
use DateTimeImmutable;
use Projeto\entitys\Estabelecimento;
use Projeto\entitys\LogAcesso;
use Projeto\entitys\Notificacao;
use Projeto\middleware\Jwt;

/**
 * Regras de agendamento compartilhadas pelas áreas do cliente,
 * do profissional e do administrador.
 */
class AgendamentoBaseModel extends DisponibilidadeModel
{
    /** Transições de status permitidas */
    protected const TRANSICOES = [
        'pendente' => ['confirmado', 'cancelado'],
        'confirmado' => ['confirmado', 'concluido', 'no_show', 'cancelado'],
        'concluido' => [],
        'cancelado' => [],
        'no_show' => [],
    ];

    /**
     * Cria o agendamento depois de validar o horário. Sem profissional
     * escolhido ("sem preferência"), usa o primeiro livre no horário.
     */
    protected function agendar(array $params, array $cliente, bool $aplicarAntecedencia, ?int $estabelecimentoId = null): array
    {
        Validacao::obrigatorios($params, ['servico_id' => 'Serviço', 'data' => 'Data', 'horario_inicio' => 'Horário']);
        $data = Validacao::data($params['data']);
        $inicio = Validacao::hora($params['horario_inicio']);
        $prestadorId = !empty($params['prestador_id']) && $params['prestador_id'] !== 'sem-preferencia'
            ? Validacao::inteiro($params['prestador_id'], 'Profissional', 1)
            : null;

        [$servico, $estabelecimento] = $this->contextoServico($params['servico_id'], $prestadorId);
        if ($estabelecimentoId !== null && $estabelecimentoId !== $estabelecimento['id']) {
            throw HttpException::naoEncontrado('Serviço não encontrado ou indisponível');
        }
        if ($prestadorId === null) {
            $prestadorId = $this->primeiroLivre($servico['id'], $data, $inicio, $aplicarAntecedencia);
        }
        $fim = $this->validarHorario($servico, $estabelecimento, $prestadorId, $data, $inicio, null, $aplicarAntecedencia);
        $status = $estabelecimento['confirmacao_automatica'] ? 'confirmado' : 'pendente';

        $id = $this->criarAgendamento([
            'estabelecimento_id' => $estabelecimento['id'],
            'servico_id' => $servico['id'],
            'prestador_id' => $prestadorId,
            'cliente_id' => $cliente['cliente_id'] ?? null,
            'cliente_nome' => $cliente['cliente_nome'] ?? null,
            'cliente_telefone' => $cliente['cliente_telefone'] ?? null,
            'data' => $data,
            'horario_inicio' => $inicio,
            'horario_fim' => $fim,
            'status' => $status,
            'valor' => $servico['preco'],
            'criado_por' => Jwt::id(),
        ]);

        $agendamento = $this->BuscarAgendamento($id);
        $status === 'confirmado'
            ? $this->notificarCliente($agendamento, 'confirmado', 'Agendamento confirmado', $this->descricaoCurta($agendamento))
            : $this->notificarCliente($agendamento, 'pendente', 'Agendamento recebido', $this->descricaoCurta($agendamento) . ' • aguardando confirmação');
        return $agendamento;
    }

    private function primeiroLivre($servicoId, string $data, string $inicio, bool $aplicarAntecedencia): int
    {
        foreach ($this->horariosLivres($servicoId, $data, null, null, $aplicarAntecedencia) as $slot) {
            if ($slot['horario_inicio'] === $inicio) {
                return $slot['prestadores'][0];
            }
        }
        throw HttpException::conflito('Nenhum profissional livre neste horário. Escolha outro horário.');
    }

    /** Muda data/horário (e opcionalmente o profissional) revalidando a disponibilidade */
    protected function remarcar(array $agendamento, array $params, bool $aplicarAntecedencia): array
    {
        Validacao::obrigatorios($params, ['data' => 'Data', 'horario_inicio' => 'Horário']);
        if (!in_array($agendamento['status'], self::ATIVOS, true)) {
            throw HttpException::invalido('Só é possível remarcar agendamentos pendentes ou confirmados');
        }
        $data = Validacao::data($params['data']);
        $inicio = Validacao::hora($params['horario_inicio']);
        $prestadorId = !empty($params['prestador_id'])
            ? Validacao::inteiro($params['prestador_id'], 'Profissional', 1)
            : (int) $agendamento['prestador_id'];

        [$servico, $estabelecimento] = $this->contextoServico($agendamento['servico_id'], $prestadorId, false);
        $fim = $this->validarHorario($servico, $estabelecimento, $prestadorId, $data, $inicio, $agendamento['id'], $aplicarAntecedencia);
        $this->reagendarAgendamento($agendamento['id'], $prestadorId, $data, $inicio, $fim);

        $atualizado = $this->BuscarAgendamento($agendamento['id']);
        $this->notificarCliente($atualizado, 'alterado', 'Horário alterado', "{$atualizado['servico']} mudou para " . $this->dataHora($atualizado));
        return $atualizado;
    }

    protected function mudarStatus(array $agendamento, string $status, bool $presenca = false): array
    {
        Validacao::opcao($status, ['confirmado', 'concluido', 'no_show', 'cancelado'], 'Status');
        if (!in_array($status, self::TRANSICOES[$agendamento['status']], true)) {
            throw HttpException::invalido("Não é possível mudar de \"{$agendamento['status']}\" para \"{$status}\"");
        }
        if (in_array($status, ['concluido', 'no_show'], true) && $this->inicio($agendamento) > new DateTimeImmutable()) {
            throw HttpException::invalido('Só é possível concluir ou registrar falta depois do início do atendimento');
        }
        $this->alterarStatus($agendamento['id'], $status, $presenca ?: null);
        $atualizado = $this->BuscarAgendamento($agendamento['id']);

        if ($status === 'cancelado') {
            $this->notificarCliente($atualizado, 'cancelado', 'Agendamento cancelado', "{$atualizado['servico']} de " . $this->dataHora($atualizado) . ' foi cancelado');
        }
        if ($status === 'confirmado' && $agendamento['status'] === 'pendente') {
            $this->notificarCliente($atualizado, 'confirmado', 'Agendamento confirmado', $this->descricaoCurta($atualizado));
        }
        return $atualizado;
    }

    /** RF07: cliente e profissional só alteram até X horas antes do início */
    protected function podeAlterar(array $agendamento, ?int $antecedenciaHoras = null): bool
    {
        if (!in_array($agendamento['status'], self::ATIVOS, true)) {
            return false;
        }
        $antecedenciaHoras ??= $this->antecedenciaCancelamento($agendamento['estabelecimento_id']);
        return $this->inicio($agendamento) >= (new DateTimeImmutable())->modify("+{$antecedenciaHoras} hours");
    }

    protected function exigirPrazo(array $agendamento): void
    {
        $horas = $this->antecedenciaCancelamento($agendamento['estabelecimento_id']);
        if (!$this->podeAlterar($agendamento, $horas)) {
            throw HttpException::invalido("Alterações e cancelamentos só são aceitos até {$horas}h antes do início do atendimento. Fale diretamente com o estabelecimento.");
        }
    }

    private array $cacheAntecedencia = [];

    protected function antecedenciaCancelamento($estabelecimentoId): int
    {
        return $this->cacheAntecedencia[$estabelecimentoId]
            ??= (new Estabelecimento())->BuscarEstabelecimento($estabelecimentoId)['antecedencia_cancelamento_horas'];
    }

    protected function inicio(array $agendamento): DateTimeImmutable
    {
        return new DateTimeImmutable($agendamento['data'] . ' ' . substr($agendamento['horario_inicio'], 0, 5));
    }

    protected function notificarCliente(array $agendamento, string $tipo, string $titulo, string $detalhe): void
    {
        if ($agendamento['cliente_id']) {
            (new Notificacao())->criarNotificacao($agendamento['cliente_id'], $tipo, $titulo, $detalhe, $agendamento['id']);
        }
    }

    protected function registrarLog(string $acao, string $detalhe, ?int $estabelecimentoId = null): void
    {
        (new LogAcesso())->registrar(Jwt::id(), $acao, $detalhe, $estabelecimentoId ?? Jwt::estabelecimentoId());
    }

    /** "Corte + barba • 22/10 às 15:20" */
    protected function descricaoCurta(array $a): string
    {
        return "{$a['servico']} • " . $this->dataHora($a);
    }

    protected function dataHora(array $a): string
    {
        return (new DateTimeImmutable($a['data']))->format('d/m') . ' às ' . substr($a['horario_inicio'], 0, 5);
    }

    /**
     * Formato devolvido às telas. Observações técnicas (dado potencialmente
     * sensível) só aparecem para profissional e administrador.
     */
    protected function formatar(array $a, bool $comObservacoes = false): array
    {
        $saida = [
            'id' => (int) $a['id'],
            'estabelecimento_id' => (int) $a['estabelecimento_id'],
            'estabelecimento' => $a['estabelecimento'],
            'servico_id' => (int) $a['servico_id'],
            'servico' => $a['servico'],
            'duracao' => (int) $a['duracao_estimada'],
            'prestador_id' => (int) $a['prestador_id'],
            'profissional' => $a['profissional'],
            'cliente_id' => $a['cliente_id'] !== null ? (int) $a['cliente_id'] : null,
            'cliente' => $a['cliente'],
            'telefone' => $a['telefone'],
            'data' => $a['data'],
            'horario_inicio' => substr($a['horario_inicio'], 0, 5),
            'horario_fim' => substr($a['horario_fim'], 0, 5),
            'status' => $a['status'],
            'valor' => (float) $a['valor'],
            'presenca_confirmada' => (bool) $a['presenca_confirmada'],
            'pode_alterar' => $this->podeAlterar($a),
            'antecedencia_cancelamento_horas' => $this->antecedenciaCancelamento($a['estabelecimento_id']),
        ];
        if ($comObservacoes) {
            $saida['observacoes'] = $a['observacoes'];
            $saida['observacoes_registradas_em'] = $a['observacoes_registradas_em'];
        }
        return $saida;
    }

    /** Converte "a,b" ou ['a','b'] em lista de status válidos */
    protected function filtroStatus($valor): array
    {
        $lista = is_array($valor) ? $valor : array_filter(explode(',', (string) $valor));
        foreach ($lista as $status) {
            Validacao::opcao($status, ['pendente', 'confirmado', 'cancelado', 'concluido', 'no_show'], 'Status');
        }
        return array_values($lista);
    }
}
