<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\Validacao;
use DateTimeImmutable;
use Projeto\entitys\Agendamento;
use Projeto\entitys\Relatorio;
use Projeto\middleware\Jwt;

/** Painel do dia e relatórios gerenciais (RF09) */
class RelatorioModel extends Relatorio
{
    public function painelDoDia($query)
    {
        $data = !empty($query['data']) ? Validacao::data($query['data']) : (new DateTimeImmutable('today'))->format('Y-m-d');
        $estab = Jwt::estabelecimentoId();
        $indicadores = $this->Indicadores($estab, $data, $data);
        $agenda = (new Agendamento())->AgendamentosFiltrados(['estabelecimento_id' => $estab, 'data' => $data]);

        return [
            'data' => $data,
            'indicadores' => [
                'agendamentos' => (int) $indicadores['atendimentos'],
                'concluidos' => (int) $indicadores['concluidos'],
                'pendentes' => (int) $indicadores['pendentes'],
                'faturamento_estimado' => (float) $indicadores['faturamento_estimado'],
                'faturamento_realizado' => (float) $indicadores['faturamento_realizado'],
            ],
            'agenda' => array_map(fn($a) => [
                'id' => (int) $a['id'],
                'horario_inicio' => substr($a['horario_inicio'], 0, 5),
                'horario_fim' => substr($a['horario_fim'], 0, 5),
                'cliente' => $a['cliente'],
                'servico' => $a['servico'],
                'profissional' => $a['profissional'],
                'prestador_id' => (int) $a['prestador_id'],
                'valor' => (float) $a['valor'],
                'status' => $a['status'],
            ], $agenda),
            'produtividade' => $this->produtividade($this->PorProfissional($estab, $data, $data)),
        ];
    }

    /**
     * periodo=mes (do dia 1 até hoje) ou semana (de segunda até hoje), ou
     * de/ate explícitos. A variação compara com o período anterior de mesmo tamanho.
     */
    public function relatorioDoPeriodo($query)
    {
        [$de, $ate] = $this->periodo($query);
        $prestadorId = !empty($query['prestador_id']) ? Validacao::inteiro($query['prestador_id'], 'Profissional', 1) : null;
        $estab = Jwt::estabelecimentoId();

        $dias = (new DateTimeImmutable($de))->diff(new DateTimeImmutable($ate))->days + 1;
        $anteriorAte = (new DateTimeImmutable($de))->modify('-1 day');
        $anteriorDe = $anteriorAte->modify('-' . ($dias - 1) . ' days');

        $atual = $this->numeros($this->Indicadores($estab, $de, $ate, $prestadorId));
        $anterior = $this->numeros($this->Indicadores($estab, $anteriorDe->format('Y-m-d'), $anteriorAte->format('Y-m-d'), $prestadorId));

        $porDia = $this->PorDiaDaSemana($estab, $de, $ate, $prestadorId);
        $nomes = [1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 0 => 'Domingo'];
        $porDiaSemana = [];
        foreach ($nomes as $dow => $nome) {
            $porDiaSemana[] = ['dia_semana' => $dow, 'dia' => $nome, 'total' => (int) ($porDia[$dow] ?? 0)];
        }

        $procurados = $this->MaisProcurados($estab, $de, $ate, $prestadorId);
        $totalProcurados = array_sum(array_column($procurados, 'total')) ?: 1;

        return [
            'periodo' => ['de' => $de, 'ate' => $ate],
            'indicadores' => [
                'faturamento_estimado' => ['valor' => $atual['faturamento_estimado'], 'variacao_percentual' => $this->variacao($atual['faturamento_estimado'], $anterior['faturamento_estimado'])],
                'atendimentos' => ['valor' => $atual['atendimentos'], 'variacao_percentual' => $this->variacao($atual['atendimentos'], $anterior['atendimentos'])],
                'ticket_medio' => ['valor' => $atual['ticket_medio'], 'variacao_percentual' => $this->variacao($atual['ticket_medio'], $anterior['ticket_medio'])],
                'cancelamentos' => ['valor' => $atual['cancelamentos'], 'percentual_dos_horarios' => $atual['total'] ? round($atual['cancelamentos'] * 100 / $atual['total']) : 0],
            ],
            'por_dia_semana' => $porDiaSemana,
            'mais_procurados' => array_map(fn($s) => [
                'servico_id' => (int) $s['servico_id'],
                'servico' => $s['servico'],
                'total' => (int) $s['total'],
                'percentual' => (int) round($s['total'] * 100 / $totalProcurados),
            ], $procurados),
            'por_profissional' => $this->produtividade($this->PorProfissional($estab, $de, $ate, $prestadorId)),
        ];
    }

    private function periodo($query): array
    {
        $hoje = new DateTimeImmutable('today');
        if (!empty($query['de']) || !empty($query['ate'])) {
            Validacao::obrigatorios($query, ['de' => 'Data inicial', 'ate' => 'Data final']);
            $de = Validacao::data($query['de'], 'Data inicial');
            $ate = Validacao::data($query['ate'], 'Data final');
            if ($ate < $de) {
                throw HttpException::invalido('A data final precisa ser depois da inicial');
            }
            return [$de, $ate];
        }
        $periodo = Validacao::opcao($query['periodo'] ?? 'mes', ['mes', 'semana'], 'Período');
        $inicio = $periodo === 'mes'
            ? $hoje->modify('first day of this month')
            : $hoje->modify('-' . (((int) $hoje->format('N')) - 1) . ' days');
        return [$inicio->format('Y-m-d'), $hoje->format('Y-m-d')];
    }

    private function numeros(array $i): array
    {
        $atendimentos = (int) $i['atendimentos'];
        $faturamento = (float) $i['faturamento_estimado'];
        return [
            'total' => (int) $i['total'],
            'atendimentos' => $atendimentos,
            'cancelamentos' => (int) $i['cancelamentos'],
            'faturamento_estimado' => $faturamento,
            'ticket_medio' => $atendimentos ? round($faturamento / $atendimentos, 2) : 0.0,
        ];
    }

    private function variacao($atual, $anterior): ?int
    {
        return $anterior > 0 ? (int) round(($atual - $anterior) * 100 / $anterior) : null;
    }

    private function produtividade(array $linhas): array
    {
        return array_map(fn($p) => [
            'prestador_id' => (int) $p['prestador_id'],
            'profissional' => $p['profissional'],
            'atendimentos' => (int) $p['atendimentos'],
            'concluidos' => (int) $p['concluidos'],
            'faturamento_estimado' => (float) $p['faturamento_estimado'],
        ], $linhas);
    }
}
