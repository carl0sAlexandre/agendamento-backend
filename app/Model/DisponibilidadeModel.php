<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\Validacao;
use DateTimeImmutable;
use Projeto\entitys\Agendamento;
use Projeto\entitys\Bloqueio;
use Projeto\entitys\Escala;
use Projeto\entitys\Estabelecimento;
use Projeto\entitys\Profissional;
use Projeto\entitys\Servico;

class DisponibilidadeModel extends Agendamento
{
    public const DIAS_MAXIMOS = 90;

    protected function contextoServico($servicoId, $prestadorId = null, bool $exigirAtivo = true): array
    {
        $servico = (new Servico())->BuscarServico($servicoId);
        if (!$servico || ($exigirAtivo && !$servico['ativo'])) {
            throw HttpException::naoEncontrado('Serviço não encontrado ou indisponível');
        }
        $estabelecimento = (new Estabelecimento())->BuscarEstabelecimento($servico['estabelecimento_id']);
        if (!$estabelecimento || !$estabelecimento['ativo']) {
            throw HttpException::naoEncontrado('Estabelecimento indisponível');
        }
        $ativos = array_column((new Profissional())->ProfissionaisDoEstabelecimento($estabelecimento['id'], true), 'id');
        $candidatos = array_values(array_intersect($servico['profissionais'], $ativos));
        if ($prestadorId !== null) {
            if (!in_array((int) $prestadorId, $candidatos, true)) {
                throw HttpException::invalido('Este profissional não atende o serviço escolhido');
            }
            $candidatos = [(int) $prestadorId];
        }
        return [$servico, $estabelecimento, $candidatos];
    }

    public function horariosLivres($servicoId, $data, $prestadorId = null, $ignorarId = null, bool $aplicarAntecedencia = true): array
    {
        Validacao::data($data);
        [$servico, $estabelecimento, $candidatos] = $this->contextoServico($servicoId, $prestadorId);
        $duracao = $servico['duracao_estimada'];
        $minimo = $this->inicioMinimo($data, $estabelecimento, $aplicarAntecedencia);
        if ($minimo === null || !$candidatos) {
            return [];
        }

        $diaSemana = (int) (new DateTimeImmutable($data))->format('w');
        $escalas = (new Escala())->EscalasDosProfissionais($candidatos, $diaSemana);
        $bloqueios = (new Bloqueio())->BloqueiosNoPeriodo($candidatos, $data, $data);
        $ocupados = $this->OcupadosNaData($candidatos, $data, $ignorarId);
        $passo = $estabelecimento['intervalo_agenda_min'];

        $livres = [];
        foreach ($escalas as $jornada) {
            $fimJornada = Validacao::minutos($jornada['hora_fim']);
            for ($inicio = Validacao::minutos($jornada['hora_inicio']); $inicio + $duracao <= $fimJornada; $inicio += $passo) {
                if ($inicio < $minimo) {
                    continue;
                }
                $pid = $jornada['prestador_id'];
                if (!$this->bloqueado($pid, $inicio, $inicio + $duracao, $bloqueios) && !$this->ocupado($pid, $inicio, $inicio + $duracao, $ocupados)) {
                    $livres[$inicio][] = $pid;
                }
            }
        }
        ksort($livres);

        $resultado = [];
        foreach ($livres as $inicio => $prestadores) {
            $resultado[] = [
                'horario_inicio' => Validacao::horaDeMinutos($inicio),
                'horario_fim' => Validacao::horaDeMinutos($inicio + $duracao),
                'prestadores' => array_values(array_unique($prestadores)),
            ];
        }
        return $resultado;
    }

    public function diasDisponiveis($servicoId, $prestadorId = null, int $dias = 14): array
    {
        $dias = max(1, min($dias, self::DIAS_MAXIMOS));
        $hoje = new DateTimeImmutable('today');
        $resultado = [];
        for ($i = 0; $i < $dias; $i++) {
            $data = $hoje->modify("+{$i} day")->format('Y-m-d');
            $total = count($this->horariosLivres($servicoId, $data, $prestadorId));
            if ($total > 0) {
                $resultado[] = ['data' => $data, 'horarios_livres' => $total];
            }
        }
        return $resultado;
    }

    protected function validarHorario(array $servico, array $estabelecimento, int $prestadorId, string $data, string $inicio, $ignorarId, bool $aplicarAntecedencia): string
    {
        $inicioMin = Validacao::minutos($inicio);
        $fimMin = $inicioMin + $servico['duracao_estimada'];
        if ($fimMin > 24 * 60) {
            throw HttpException::invalido('O atendimento precisa terminar no mesmo dia');
        }

        $minimo = $this->inicioMinimo($data, $estabelecimento, $aplicarAntecedencia);
        if ($minimo === null || $inicioMin < $minimo) {
            $aviso = $aplicarAntecedencia && $estabelecimento['antecedencia_reserva_min'] > 0
                ? " (antecedência mínima de {$estabelecimento['antecedencia_reserva_min']} minutos)"
                : '';
            throw HttpException::invalido('Este horário não está mais disponível para reserva' . $aviso);
        }

        $diaSemana = (int) (new DateTimeImmutable($data))->format('w');
        $dentroDaJornada = false;
        foreach ((new Escala())->EscalasDosProfissionais([$prestadorId], $diaSemana) as $jornada) {
            if (Validacao::minutos($jornada['hora_inicio']) <= $inicioMin && $fimMin <= Validacao::minutos($jornada['hora_fim'])) {
                $dentroDaJornada = true;
                break;
            }
        }
        if (!$dentroDaJornada) {
            throw HttpException::invalido('O horário está fora da jornada do profissional');
        }

        if ($this->bloqueado($prestadorId, $inicioMin, $fimMin, (new Bloqueio())->BloqueiosNoPeriodo([$prestadorId], $data, $data))) {
            throw HttpException::conflito('O profissional bloqueou a agenda neste horário. Escolha outro horário.');
        }
        if ($this->ocupado($prestadorId, $inicioMin, $fimMin, $this->OcupadosNaData([$prestadorId], $data, $ignorarId))) {
            throw HttpException::conflito('Este horário já está ocupado. Escolha outro horário.');
        }
        return Validacao::horaDeMinutos($fimMin);
    }

    protected function inicioMinimo(string $data, array $estabelecimento, bool $aplicarAntecedencia): ?int
    {
        $agora = new DateTimeImmutable();
        $hoje = $agora->format('Y-m-d');
        if ($data < $hoje || $data > $agora->modify('+' . self::DIAS_MAXIMOS . ' days')->format('Y-m-d')) {
            return null;
        }
        $antecedencia = $aplicarAntecedencia ? $estabelecimento['antecedencia_reserva_min'] : 0;
        $limite = $agora->modify("+{$antecedencia} minutes");
        if ($limite->format('Y-m-d') > $data) {
            return null;
        }
        if ($limite->format('Y-m-d') < $data) {
            return -1;
        }
        return Validacao::minutos($limite->format('H:i')) + ($limite->format('s') > 0 ? 1 : 0);
    }

    private function bloqueado(int $prestadorId, int $inicio, int $fim, array $bloqueios): bool
    {
        foreach ($bloqueios as $b) {
            if ($b['prestador_id'] !== $prestadorId) {
                continue;
            }
            if ($b['tipo'] === 'dia') {
                return true;
            }
            if ($inicio < Validacao::minutos($b['hora_fim']) && Validacao::minutos($b['hora_inicio']) < $fim) {
                return true;
            }
        }
        return false;
    }

    private function ocupado(int $prestadorId, int $inicio, int $fim, array $ocupados): bool
    {
        foreach ($ocupados as $o) {
            if ((int) $o['prestador_id'] === $prestadorId
                && $inicio < Validacao::minutos($o['horario_fim'])
                && Validacao::minutos($o['horario_inicio']) < $fim) {
                return true;
            }
        }
        return false;
    }
}
