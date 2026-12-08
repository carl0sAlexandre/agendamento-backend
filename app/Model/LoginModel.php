<?php

namespace Projeto\Model;

use core\Env;
use core\http\HttpException;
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
        $this->exigirLimiteDeTentativas($result ? (int) $result['id'] : null);
        if (!$result || !$result['ativo'] || !password_verify((string) $params['password'], $result['senha_hash'])) {
            $contexto = $result ? $this->contextoAcesso($result['id']) : null;
            (new LogAcesso())->registrar($result['id'] ?? null, 'login_falha', $result
                ? 'Tentativa de login com senha incorreta ou conta inativa'
                : 'Tentativa de login com e-mail não cadastrado', $contexto['estabelecimento_id'] ?? null);
            throw new \Exception("E-mail ou senha inválidos", 1);
        }
        $this->aceitarConvite($result['id']);
        return $this->emitirSessao((int) $result['id']);
    }

    /**
     * Freia força bruta: muitas falhas seguidas na mesma conta, ou vindas do mesmo IP,
     * bloqueiam novas tentativas (inclusive com a senha certa) até a janela passar.
     */
    private function exigirLimiteDeTentativas(?int $usuarioId): void
    {
        $janela = (int) Env::get('LOGIN_JANELA_MIN', 15);
        $porConta = (int) Env::get('LOGIN_MAX_FALHAS_CONTA', 5);
        $porIp = (int) Env::get('LOGIN_MAX_FALHAS_IP', 50);
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        $sql = "SELECT count(*) FILTER (WHERE usuario_id = :usuario) AS conta,
                       count(*) FILTER (WHERE ip_origem = :ip) AS ip
                  FROM log_acesso
                 WHERE acao = 'login_falha' AND criado_em > now() - make_interval(mins => :janela)";
        $stmt = $this->conexao()->prepare($sql);
        $stmt->execute(['usuario' => $usuarioId, 'ip' => $ip, 'janela' => $janela]);
        $falhas = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (($usuarioId !== null && $falhas['conta'] >= $porConta) || ($ip !== null && $falhas['ip'] >= $porIp)) {
            if ($usuarioId !== null) {
                $contexto = $this->contextoAcesso($usuarioId);
                (new LogAcesso())->registrar($usuarioId, 'login_bloqueado', 'Login bloqueado temporariamente por excesso de tentativas', $contexto['estabelecimento_id']);
            }
            throw new HttpException("Muitas tentativas de login. Aguarde {$janela} minutos e tente de novo.", 429);
        }
    }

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
                'atende' => (bool) $contexto['atende'],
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
