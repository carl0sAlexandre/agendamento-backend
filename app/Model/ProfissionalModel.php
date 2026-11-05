<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\Validacao;
use Projeto\entitys\Escala;
use Projeto\entitys\Estabelecimento;
use Projeto\entitys\LogAcesso;
use Projeto\entitys\Profissional;
use Projeto\entitys\Usuario;
use Projeto\middleware\Jwt;

/** Equipe do estabelecimento (tela Profissionais) */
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

    /**
     * Cria a conta do profissional com uma senha temporária, devolvida uma
     * única vez para o administrador repassar. A conta fica "convidada" até
     * o primeiro login. A jornada inicial copia o horário do estabelecimento.
     */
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
                'telefone' => trim((string) ($params['telefone'] ?? '')) ?: null,
                'tipo' => 'prestador',
                'estabelecimento_id' => $estabelecimento['id'],
                'especialidade' => trim((string) ($params['especialidade'] ?? '')) ?: null,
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
        if ($mudaAtivo) {
            (new Usuario())->disableUsuario($profissional['id'], Validacao::booleano($params['ativo']));
        }
        (new LogAcesso())->registrar(Jwt::id(), 'profissional_atualizado', "Atualizou o profissional {$profissional['nome']}", Jwt::estabelecimentoId());
        return $this->comJornada($this->BuscarProfissional(Jwt::estabelecimentoId(), $profissional['id']));
    }

    private function comJornada(array $profissional): array
    {
        $escala = (new Escala())->EscalasDosProfissionais([$profissional['id']]);
        $profissional['jornada'] = self::descreverJornada($escala);
        $profissional['escala'] = $escala;
        return $profissional;
    }

    /** Ex.: "Seg a sex, 09:00–18:00; Sáb, 09:00–13:00" */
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
