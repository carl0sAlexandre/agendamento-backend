<?php

namespace Projeto\Model;

use core\Email;
use core\Env;
use core\http\HttpException;
use core\Validacao;
use DateTimeImmutable;
use Projeto\entitys\LogAcesso;
use Projeto\entitys\RecuperacaoSenha;
use Projeto\entitys\Sessao;
use Projeto\entitys\Usuario;

class RecuperacaoSenhaModel extends RecuperacaoSenha
{
    private const VALIDADE_MIN = 60;
    private const MAX_PEDIDOS_POR_HORA = 3;
    private const RESPOSTA = 'Se o e-mail estiver cadastrado, você receberá um link para criar uma nova senha. O link vale por 1 hora.';

    public function solicitarRecuperacao($params)
    {
        Validacao::obrigatorios($params, ['email' => 'E-mail']);
        $email = Validacao::email($params['email']);
        $usuarioEntity = new Usuario();
        $usuario = $usuarioEntity->Usuario(['email' => $email]);

        if ($usuario && $usuario['ativo'] && $this->pedidosRecentes((int) $usuario['id'], 60) < self::MAX_PEDIDOS_POR_HORA) {
            $token = bin2hex(random_bytes(32));
            $expiraEm = (new DateTimeImmutable())->modify('+' . self::VALIDADE_MIN . ' minutes');
            $this->criarPedido((int) $usuario['id'], $token, $expiraEm, $_SERVER['REMOTE_ADDR'] ?? null);
            $contexto = $usuarioEntity->contextoAcesso($usuario['id']);
            try {
                $this->enviarEmail($usuario, $token);
                (new LogAcesso())->registrar($usuario['id'], 'senha_recuperacao_solicitada', 'Pediu link para redefinir a senha', $contexto['estabelecimento_id']);
            } catch (\Throwable $th) {
                error_log('Falha ao enviar e-mail de recuperação de senha: ' . $th->getMessage());
                (new LogAcesso())->registrar($usuario['id'], 'senha_recuperacao_falha', 'Não foi possível enviar o e-mail de recuperação', $contexto['estabelecimento_id']);
            }
        }
        return ['message' => self::RESPOSTA];
    }

    public function validarLink($params)
    {
        $pedido = $this->pedidoValido((string) ($params['token'] ?? ''));
        if (!$pedido) {
            throw HttpException::invalido('Este link é inválido ou já expirou. Peça um novo link de recuperação.');
        }
        return ['valido' => true, 'nome' => $pedido['nome']];
    }

    public function redefinirSenha($params)
    {
        Validacao::obrigatorios($params, ['token' => 'Link de recuperação', 'nova_senha' => 'Nova senha']);
        $senha = Validacao::senha($params['nova_senha']);
        $pedido = $this->pedidoValido((string) $params['token']);
        if (!$pedido || !$this->marcarUsado((int) $pedido['id'])) {
            throw HttpException::invalido('Este link é inválido ou já expirou. Peça um novo link de recuperação.');
        }
        $usuario = new Usuario();
        $usuario->createPassword($pedido['usuario_id'], $senha);
        (new Sessao())->revogarTodas((int) $pedido['usuario_id']);
        $contexto = $usuario->contextoAcesso($pedido['usuario_id']);
        (new LogAcesso())->registrar($pedido['usuario_id'], 'senha_redefinida', 'Redefiniu a senha pelo link enviado por e-mail', $contexto['estabelecimento_id']);
        return ['message' => 'Senha alterada. Entre com a nova senha.', 'tipo' => $contexto['tipo']];
    }

    private function enviarEmail(array $usuario, string $token): void
    {
        $base = rtrim((string) Env::get('FRONTEND_URL', Env::get('CORS_ORIGIN', 'http://localhost:5173')), '/');
        $link = "{$base}/redefinir-senha?token={$token}";
        $nome = htmlspecialchars(explode(' ', trim($usuario['nome']))[0], ENT_QUOTES, 'UTF-8');
        $linkHtml = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
        $html = <<<HTML
            <div style="font-family:Arial,sans-serif;max-width:520px;margin:0 auto;color:#0f2026">
              <h2 style="color:#0e4d5a">Redefinição de senha</h2>
              <p>Olá, {$nome}.</p>
              <p>Recebemos um pedido para criar uma nova senha na sua conta da Agenda Local.</p>
              <p style="margin:28px 0">
                <a href="{$linkHtml}" style="background:#0e4d5a;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:bold">Criar nova senha</a>
              </p>
              <p style="font-size:13px;color:#5b6b70">O link vale por 1 hora e só pode ser usado uma vez. Se você não pediu, ignore este e-mail: sua senha continua a mesma.</p>
              <p style="font-size:12px;color:#5b6b70">Se o botão não funcionar, copie este endereço no navegador:<br>{$linkHtml}</p>
            </div>
            HTML;
        $texto = "Olá, {$usuario['nome']}.\n\nRecebemos um pedido para criar uma nova senha na sua conta da Agenda Local.\n\n"
            . "Abra o link abaixo para criar a nova senha (vale por 1 hora e só pode ser usado uma vez):\n{$link}\n\n"
            . "Se você não pediu, ignore este e-mail: sua senha continua a mesma.";
        Email::enviar($usuario['email'], $usuario['nome'], 'Redefinição de senha — Agenda Local', $html, $texto);
    }
}
