<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\TratamentoImagem;
use core\Validacao;
use Projeto\entitys\Agendamento;
use Projeto\entitys\Estabelecimento;
use Projeto\entitys\LogAcesso;
use Projeto\entitys\Notificacao;
use Projeto\entitys\Profissional;
use Projeto\entitys\Sessao;
use Projeto\entitys\Usuario;
use Projeto\middleware\Jwt;

/** Perfil do usuário logado e direitos do titular (LGPD art. 18) */
class PerfilModel extends Usuario
{
    public function meuPerfil()
    {
        $perfil = $this->BuscarUsuario(Jwt::id());
        $perfil['id'] = (int) $perfil['id'];
        $perfil['permissoes'] = Jwt::$usuario['permissoes'];
        $perfil['estabelecimento'] = null;
        if (Jwt::estabelecimentoId()) {
            $estabelecimento = (new Estabelecimento())->BuscarEstabelecimento(Jwt::estabelecimentoId());
            $perfil['estabelecimento'] = ['id' => $estabelecimento['id'], 'nome' => $estabelecimento['nome']];
        }
        if (Jwt::$usuario['atende']) {
            $profissional = (new Profissional())->BuscarProfissional(Jwt::estabelecimentoId(), Jwt::id());
            $perfil['especialidade'] = $profissional['especialidade'];
            $perfil['descricao'] = $profissional['descricao'];
        }
        if ($perfil['tipo'] === 'cliente') {
            $perfil['consentimento_observacoes_em'] = $this->consentimentoSensivelEm(Jwt::id());
        }
        return $perfil;
    }

    public function atualizarPerfil($params)
    {
        $params = (array) $params;
        $campos = [];
        if (array_key_exists('nome', $params)) {
            $campos['nome'] = mb_substr(trim((string) $params['nome']), 0, 150);
            if ($campos['nome'] === '') {
                throw HttpException::invalido('Informe o nome');
            }
        }
        if (array_key_exists('email', $params)) {
            $campos['email'] = Validacao::email($params['email']);
            $atual = $this->BuscarUsuario(Jwt::id());
            if ($campos['email'] !== $atual['email'] && $this->emailExists($campos['email'])) {
                throw HttpException::conflito('Já existe uma conta com este e-mail');
            }
        }
        if (array_key_exists('telefone', $params)) {
            $campos['telefone'] = trim((string) $params['telefone']) ?: null;
        }

        $this->transacao(function () use ($campos, $params) {
            $this->modfyUsuario(Jwt::id(), $campos);
            if (Jwt::$usuario['atende']) {
                (new Profissional())->modfyProfissional(Jwt::id(), array_intersect_key($params, array_flip(['especialidade', 'descricao'])));
            }
            if (Jwt::tipo() === 'cliente' && array_key_exists('consentimento_observacoes', $params)) {
                $this->consentimentoSensivel(Jwt::id(), Validacao::booleano($params['consentimento_observacoes']));
            }
        });
        return $this->meuPerfil();
    }

    /** Foto de perfil do próprio usuário (qualquer perfil) */
    public function enviarFoto()
    {
        $caminho = TratamentoImagem::salvarFoto('foto', 'usuarios');
        try {
            TratamentoImagem::removerFoto($this->definirFoto(Jwt::id(), $caminho));
        } catch (\Throwable $th) {
            TratamentoImagem::removerFoto($caminho);
            throw $th;
        }
        return $this->meuPerfil();
    }

    public function removerMinhaFoto()
    {
        TratamentoImagem::removerFoto($this->definirFoto(Jwt::id(), null));
        return $this->meuPerfil();
    }

    /** Troca a senha e encerra as outras sessões abertas */
    public function alterarSenha($params)
    {
        Validacao::obrigatorios($params, ['senha_atual' => 'Senha atual', 'nova_senha' => 'Nova senha']);
        if (!password_verify((string) $params['senha_atual'], $this->senhaHash(Jwt::id()))) {
            throw HttpException::invalido('A senha atual não confere');
        }
        $this->createPassword(Jwt::id(), Validacao::senha($params['nova_senha']));
        (new Sessao())->revogarOutras(Jwt::id(), Jwt::$token);
        (new LogAcesso())->registrar(Jwt::id(), 'senha_alterada', 'Alterou a própria senha', Jwt::estabelecimentoId());
        return ['message' => 'Senha alterada. As outras sessões foram encerradas.'];
    }

    /** Acesso e portabilidade (LGPD art. 18, II e V): tudo que a plataforma guarda sobre o titular */
    public function exportarDados()
    {
        $agendamentos = (new Agendamento())->AgendamentosFiltrados(['cliente_id' => Jwt::id()], 'DESC', 5000);
        (new LogAcesso())->registrar(Jwt::id(), 'dados_exportados', 'Exportou os próprios dados pessoais', Jwt::estabelecimentoId());
        return [
            'gerado_em' => (new \DateTimeImmutable())->format(DATE_ATOM),
            'usuario' => $this->meuPerfil(),
            'agendamentos' => array_map(fn($a) => [
                'estabelecimento' => $a['estabelecimento'],
                'servico' => $a['servico'],
                'profissional' => $a['profissional'],
                'data' => $a['data'],
                'horario_inicio' => substr($a['horario_inicio'], 0, 5),
                'status' => $a['status'],
                'valor' => (float) $a['valor'],
                'observacoes' => $a['observacoes'],
            ], $agendamentos),
            'notificacoes' => (new Notificacao())->NotificacoesDoUsuario(Jwt::id()),
        ];
    }

    /**
     * Eliminação (LGPD art. 18, VI): disponível para clientes. Horários
     * futuros são cancelados e os dados pessoais anonimizados; os
     * agendamentos passados permanecem só para estatística.
     */
    public function excluirConta($params)
    {
        if (Jwt::tipo() !== 'cliente') {
            throw HttpException::proibido('Contas da equipe são removidas pelo administrador do estabelecimento');
        }
        Validacao::obrigatorios($params, ['senha' => 'Senha']);
        if (!password_verify((string) $params['senha'], $this->senhaHash(Jwt::id()))) {
            throw HttpException::invalido('Senha incorreta');
        }
        $cancelados = (new Agendamento())->cancelarFuturosDoCliente(Jwt::id());
        (new LogAcesso())->registrar(Jwt::id(), 'conta_excluida', 'Cliente excluiu a conta (dados anonimizados)');
        $foto = $this->BuscarUsuario(Jwt::id())['foto'];
        $this->anonimizar(Jwt::id());
        TratamentoImagem::removerFoto($foto);
        return ['message' => 'Conta excluída e dados pessoais anonimizados', 'agendamentos_cancelados' => count($cancelados)];
    }
}
