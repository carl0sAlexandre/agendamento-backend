<?php

namespace Projeto\Model;

use Projeto\entitys\LogAcesso;
use Projeto\entitys\Sessao;
use Projeto\entitys\Usuario;
use Projeto\middleware\Jwt;
use Projeto\token\Token;

class LoginModel extends Usuario
{
    public function logar($params)
    {
        $this->validateData($params);
        $result = $this->Usuario($params);
        if (!$result || !$result['ativo'] || !password_verify($params['password'], $result['senha_hash'])) {
            if ($result) {
                $contexto = $this->contextoAcesso($result['id']);
                (new LogAcesso())->registrar($result['id'], 'login_falha', 'Tentativa de login com senha incorreta ou conta inativa', $contexto['estabelecimento_id']);
            }
            throw new \Exception("E-mail ou senha inválidos", 1);
        }
        $this->aceitarConvite($result['id']);
        return $this->emitirSessao((int) $result['id']);
    }

    /** Gera token e sessão para o usuário (login e cadastro) e registra o acesso */
    public function emitirSessao(int $usuarioId)
    {
        $contexto = $this->contextoAcesso($usuarioId);
        $usuario = $this->BuscarUsuario($usuarioId);
        $token = (new Token())->create($usuarioId, $contexto['tipo']);
        (new Sessao())->criar($usuarioId, $token['token'], $token['expira_em'], $_SERVER['REMOTE_ADDR'] ?? null);
        (new LogAcesso())->registrar($usuarioId, 'login_sucesso', "Entrou no sistema ({$contexto['tipo']})", $contexto['estabelecimento_id']);

        return [
            'token' => $token['token'],
            'expira_em' => $token['expira_em']->format(DATE_ATOM),
            'usuario' => [
                'id' => $usuarioId,
                'nome' => $usuario['nome'],
                'email' => $usuario['email'],
                'foto' => $usuario['foto'],
                'tipo' => $contexto['tipo'],
                'estabelecimento_id' => $contexto['estabelecimento_id'] !== null ? (int) $contexto['estabelecimento_id'] : null,
                'permissoes' => $contexto['permissoes'],
            ],
        ];
    }

    public function deslogar()
    {
        (new Sessao())->revogar(Jwt::$token);
        (new LogAcesso())->registrar(Jwt::id(), 'logout', 'Saiu do sistema', Jwt::estabelecimentoId());
        return ['message' => 'Sessão encerrada'];
    }

    public function usuarioLogado()
    {
        return (new PerfilModel())->meuPerfil();
    }

    public static function validateData($params)
    {
        $invalidFields = [];
        if (empty($params['email'])) {
            $invalidFields[] = "E-mail";
        }
        if (empty($params['password'])) {
            $invalidFields[] = "Senha";
        }

        if (!empty($invalidFields)) {
            $erros = implode(", ", array_values($invalidFields));
            throw new \Exception("Existem campos não definidos ou não estão corretos ({$erros})", 1);
        }
    }
}
