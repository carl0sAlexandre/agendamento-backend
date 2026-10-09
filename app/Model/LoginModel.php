<?php

namespace Projeto\Model;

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
            throw new \Exception("E-mail ou senha inválidos", 1);
        }

        $token = (new Token())->create((int) $result['id'], $result['tipo']);
        (new Sessao())->criar((int) $result['id'], $token['token'], $token['expira_em'], $_SERVER['REMOTE_ADDR'] ?? null);

        return [
            'token' => $token['token'],
            'expira_em' => $token['expira_em']->format(DATE_ATOM),
            'usuario' => [
                'id' => (int) $result['id'],
                'nome' => $result['nome'],
                'email' => $result['email'],
                'tipo' => $result['tipo'],
            ],
        ];
    }

    public function deslogar()
    {
        (new Sessao())->revogar(Jwt::$token);
        return ['message' => 'Sessão encerrada'];
    }

    public function usuarioLogado()
    {
        return $this->BuscarUsuario(Jwt::$usuario['id']);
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
