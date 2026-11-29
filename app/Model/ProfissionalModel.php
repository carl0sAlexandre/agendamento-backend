<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\Validacao;
use Projeto\entitys\Agendamento;
use Projeto\entitys\Escala;
use Projeto\entitys\Estabelecimento;
use Projeto\entitys\LogAcesso;
use Projeto\entitys\Notificacao;
use Projeto\entitys\Profissional;
use Projeto\entitys\Usuario;
use Projeto\middleware\Jwt;

class ProfissionalModel extends Profissional
{
    public function listarEquipe()
    {
        $equipe = $this->ProfissionaisDoEstabelecimento(Jwt::estabelecimentoId());
        $escalas = (new Escala())->EscalasDosProfissionais(array_column($equipe, 'id'));
        foreach ($equipe as &$profissional) {
            $doProfissional = array_values(array_filter($escalas, fn($e) => $e['prestador_id'] === $profissional['id']));
            $profissional['jornada'] = self::descreverJornada($doProfissional);
            $profissional['escala'] = $doProfissional;
        }
        return $equipe;
    }

    public function convidarProfissional($params)
    {
        Validacao::obrigatorios($params, ['nome' => 'Nome', 'email' => 'E-mail']);
        $email = Validacao::email($params['email']);
        $usuario = new Usuario();
        if ($usuario->emailExists($email)) {
            throw HttpException::conflito('Já existe uma conta com este e-mail');
        }
        $senhaTemporaria = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(12))), 0, 10);
        $estabelecimento = (new Estabelecimento())->BuscarEstabelecimento(Jwt::estabelecimentoId());

        $criado = $this->transacao(function () use ($usuario, $params, $email, $senhaTemporaria, $estabelecimento) {
            $criado = $usuario->UsuarioCreate([
                'nome' => trim((string) $params['nome']),
                'email' => $email,
                'senha' => $senhaTemporaria,
                'telefone' => Validacao::texto($params['telefone'] ?? null, 'Telefone', 20),
                'tipo' => 'prestador',
                'estabelecimento_id' => $estabelecimento['id'],
                'especialidade' => Validacao::texto($params['especialidade'] ?? null, 'Especialidade', 120),
                'convite_pendente' => true,
            ]);
            (new Escala())->substituirEscala($criado['id'], array_map(fn($dia) => [
                'dia_semana' => $dia,
                'hora_inicio' => $estabelecimento['abertura'],
                'hora_fim' => $estabelecimento['fechamento'],
            ], $estabelecimento['dias_funcionamento']));
            return $criado;
        });

        (new LogAcesso())->registrar(Jwt::id(), 'profissional_convidado', "Convidou {$criado['nome']} para a equipe", Jwt::estabelecimentoId());
        $profissional = $this->comJornada($this->BuscarProfissional(Jwt::estabelecimentoId(), $criado['id']));
        $profissional['senha_temporaria'] = $senhaTemporaria;
        return $profissional;
    }

    public function atualizarProfissional($id, $params)
    {
        $profissional = $this->BuscarProfissional(Jwt::estabelecimentoId(), $id);
        if (!$profissional) {
            throw HttpException::naoEncontrado('Profissional não encontrado');
        }
        $mudaAtivo = array_key_exists('ativo', (array) $params);
        if ($mudaAtivo && $profissional['id'] === Jwt::id()) {
            throw HttpException::invalido('Você não pode desativar a sua própria conta por aqui');
        }
        $this->modfyProfissional($profissional['id'], (array) $params);
        $cancelados = [];
        if ($mudaAtivo) {
            $ativo = Validacao::booleano($params['ativo']);
            (new Usuario())->disableUsuario($profissional['id'], $ativo);
            if (!$ativo) {
                $cancelados = $this->cancelarAgendaDoDesativado($profissional);
            }
        }
        (new LogAcesso())->registrar(Jwt::id(), 'profissional_atualizado', "Atualizou o profissional {$profissional['nome']}", Jwt::estabelecimentoId());
        $saida = $this->comJornada($this->BuscarProfissional(Jwt::estabelecimentoId(), $profissional['id']));
        $saida['agendamentos_cancelados'] = count($cancelados);
        return $saida;
    }

    /**
     * Profissional desativado não atende mais: os horários futuros dele são cancelados
     * e cada cliente com conta recebe a notificação (RF05).
     */
    private function cancelarAgendaDoDesativado(array $profissional): array
    {
        $agendamento = new Agendamento();
        $cancelados = $agendamento->cancelarFuturosDoPrestador($profissional['id']);
        foreach ($cancelados as $id) {
            $a = $agendamento->BuscarAgendamento($id);
            if ($a && $a['cliente_id']) {
                $quando = (new \DateTimeImmutable($a['data']))->format('d/m') . ' às ' . substr($a['horario_inicio'], 0, 5);
                (new Notificacao())->criarNotificacao($a['cliente_id'], 'cancelado', 'Agendamento cancelado',
                    "{$a['servico']} de {$quando} foi cancelado: {$profissional['nome']} não atende mais no estabelecimento. Escolha um novo horário.", $a['id']);
            }
        }
        if ($cancelados) {
            (new LogAcesso())->registrar(Jwt::id(), 'agendamento_cancelado', count($cancelados) . " agendamento(s) futuro(s) de {$profissional['nome']} cancelado(s) ao desativar o profissional", Jwt::estabelecimentoId());
        }
        return $cancelados;
    }

    private function comJornada(array $profissional): array
    {
        $escala = (new Escala())->EscalasDosProfissionais([$profissional['id']]);
        $profissional['jornada'] = self::descreverJornada($escala);
        $profissional['escala'] = $escala;
        return $profissional;
    }

    public static function descreverJornada(array $escalas): string
    {
        if (!$escalas) {
            return 'Jornada a definir';
        }
        $grupos = [];
        foreach ($escalas as $e) {
            $grupos["{$e['hora_inicio']}|{$e['hora_fim']}"][] = $e['dia_semana'];
        }
        $partes = [];
        foreach ($grupos as $horario => $dias) {
            [$inicio, $fim] = explode('|', $horario);
            $partes[] = Estabelecimento::descreverFuncionamento(array_unique($dias), $inicio, $fim);
        }
        return implode('; ', $partes);
    }
}
