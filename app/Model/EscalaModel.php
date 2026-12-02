<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\Validacao;
use DateTimeImmutable;
use Projeto\entitys\Agendamento;
use Projeto\entitys\Bloqueio;
use Projeto\entitys\Escala;
use Projeto\entitys\Estabelecimento;
use Projeto\entitys\LogAcesso;
use Projeto\entitys\Profissional;
use Projeto\middleware\Jwt;

class EscalaModel extends Escala
{
    public function escalaSemanal($query)
    {
        $referencia = new DateTimeImmutable(!empty($query['semana']) ? Validacao::data($query['semana'], 'Semana') : 'today');
        $segunda = $referencia->modify('-' . (((int) $referencia->format('N')) - 1) . ' days');
        $dias = [];
        for ($i = 0; $i < 7; $i++) {
            $dias[] = $segunda->modify("+{$i} days")->format('Y-m-d');
        }

        $equipe = (new Profissional())->ProfissionaisDoEstabelecimento(Jwt::estabelecimentoId());
        $ids = array_column($equipe, 'id');
        $escalas = $this->EscalasDosProfissionais($ids);
        $bloqueios = (new Bloqueio())->BloqueiosNoPeriodo($ids, $dias[0], $dias[6]);

        $linhas = [];
        foreach ($equipe as $p) {
            $turnos = [];
            foreach ($dias as $data) {
                $diaSemana = (int) (new DateTimeImmutable($data))->format('w');
                $turnos[] = [
                    'data' => $data,
                    'jornadas' => array_values(array_map(
                        fn($e) => ['hora_inicio' => $e['hora_inicio'], 'hora_fim' => $e['hora_fim']],
                        array_filter($escalas, fn($e) => $e['prestador_id'] === $p['id'] && $e['dia_semana'] === $diaSemana)
                    )),
                    'bloqueios' => array_values(array_filter(
                        $bloqueios,
                        fn($b) => $b['prestador_id'] === $p['id'] && $b['data_inicio'] <= $data && $b['data_fim'] >= $data
                    )),
                ];
            }
            $linhas[] = ['prestador_id' => $p['id'], 'profissional' => $p['nome'], 'status' => $p['status'], 'turnos' => $turnos];
        }

        $conflitos = $this->conflitos($dias, $escalas, $bloqueios);
        $estabelecimento = (new Estabelecimento())->BuscarEstabelecimento(Jwt::estabelecimentoId());
        return [
            'funcionamento' => array_intersect_key($estabelecimento, array_flip(['abertura', 'fechamento', 'dias_funcionamento', 'funcionamento'])),
            'semana_inicio' => $dias[0],
            'semana_fim' => $dias[6],
            'dias' => $dias,
            'linhas' => $linhas,
            'conflitos' => count($conflitos),
            'agendamentos_em_conflito' => $conflitos,
        ];
    }

    public function definirEscala($prestadorId, $params)
    {
        $profissional = (new Profissional())->BuscarProfissional(Jwt::estabelecimentoId(), $prestadorId);
        if (!$profissional) {
            throw HttpException::naoEncontrado('Profissional não encontrado');
        }
        $escala = $this->substituirEscala($profissional['id'], $this->validarJornadas($params));
        (new LogAcesso())->registrar(Jwt::id(), 'escala_alterada', "Alterou a jornada de {$profissional['nome']}", Jwt::estabelecimentoId());
        return $escala;
    }

    public function minhaEscala()
    {
        return $this->EscalasDosProfissionais([Jwt::id()]);
    }

    public function definirMinhaEscala($params)
    {
        $escala = $this->substituirEscala(Jwt::id(), $this->validarJornadas($params));
        (new LogAcesso())->registrar(Jwt::id(), 'escala_alterada', 'Alterou a própria jornada', Jwt::estabelecimentoId());
        return $escala;
    }

    private const NOMES_DIAS = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];

    private function validarJornadas($params): array
    {
        if (!isset($params['jornadas']) || !is_array($params['jornadas'])) {
            throw HttpException::invalido('Envie a lista de jornadas (dia_semana, hora_inicio, hora_fim)');
        }
        $estabelecimento = (new Estabelecimento())->BuscarEstabelecimento(Jwt::estabelecimentoId());
        $jornadas = [];
        foreach ($params['jornadas'] as $j) {
            Validacao::obrigatorios($j, ['hora_inicio' => 'Início', 'hora_fim' => 'Fim']);
            $jornada = [
                'dia_semana' => Validacao::inteiro($j['dia_semana'] ?? null, 'Dia da semana', 0, 6),
                'hora_inicio' => Validacao::hora($j['hora_inicio'], 'Início'),
                'hora_fim' => Validacao::hora($j['hora_fim'], 'Fim'),
            ];
            if ($jornada['hora_fim'] <= $jornada['hora_inicio']) {
                throw HttpException::invalido('O fim da jornada precisa ser depois do início');
            }
            $dia = self::NOMES_DIAS[$jornada['dia_semana']];
            if (!in_array($jornada['dia_semana'], $estabelecimento['dias_funcionamento'], true)) {
                throw HttpException::invalido("O estabelecimento não abre {$dia}. Funcionamento: {$estabelecimento['funcionamento']}");
            }
            if ($jornada['hora_inicio'] < $estabelecimento['abertura'] || $jornada['hora_fim'] > $estabelecimento['fechamento']) {
                throw HttpException::invalido("A jornada de {$dia} precisa ficar dentro do horário de funcionamento ({$estabelecimento['abertura']}–{$estabelecimento['fechamento']})");
            }
            foreach ($jornadas as $outra) {
                if ($outra['dia_semana'] === $jornada['dia_semana'] && $jornada['hora_inicio'] < $outra['hora_fim'] && $outra['hora_inicio'] < $jornada['hora_fim']) {
                    throw HttpException::invalido('Há jornadas sobrepostas no mesmo dia');
                }
            }
            $jornadas[] = $jornada;
        }
        return $jornadas;
    }

    private function conflitos(array $dias, array $escalas, array $bloqueios): array
    {
        $agendamentos = (new Agendamento())->AgendamentosFiltrados([
            'estabelecimento_id' => Jwt::estabelecimentoId(),
            'de' => $dias[0],
            'ate' => $dias[6],
            'status' => Agendamento::ATIVOS,
        ]);
        $conflitos = [];
        foreach ($agendamentos as $a) {
            $pid = (int) $a['prestador_id'];
            $inicio = substr($a['horario_inicio'], 0, 5);
            $fim = substr($a['horario_fim'], 0, 5);
            $diaSemana = (int) (new DateTimeImmutable($a['data']))->format('w');

            $naJornada = false;
            foreach ($escalas as $e) {
                if ($e['prestador_id'] === $pid && $e['dia_semana'] === $diaSemana && $e['hora_inicio'] <= $inicio && $fim <= $e['hora_fim']) {
                    $naJornada = true;
                }
            }
            $bloqueado = false;
            foreach ($bloqueios as $b) {
                if ($b['prestador_id'] === $pid && $b['data_inicio'] <= $a['data'] && $b['data_fim'] >= $a['data']
                    && ($b['tipo'] === 'dia' || ($inicio < $b['hora_fim'] && $b['hora_inicio'] < $fim))) {
                    $bloqueado = true;
                }
            }
            if (!$naJornada || $bloqueado) {
                $conflitos[] = [
                    'agendamento_id' => (int) $a['id'],
                    'profissional' => $a['profissional'],
                    'cliente' => $a['cliente'],
                    'data' => $a['data'],
                    'horario_inicio' => $inicio,
                    'motivo' => $bloqueado ? 'Dentro de um bloqueio' : 'Fora da jornada',
                ];
            }
        }
        return $conflitos;
    }
}
