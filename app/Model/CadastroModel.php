<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\Validacao;
use Projeto\entitys\Escala;
use Projeto\entitys\Estabelecimento;
use Projeto\entitys\Profissional;
use Projeto\entitys\Usuario;

/** Cadastros públicos: cliente e novo negócio (administrador + estabelecimento) */
class CadastroModel extends Usuario
{
    public function cadastrarCliente($params)
    {
        $dados = $this->validarConta($params, ['telefone' => 'Telefone']);
        $usuario = $this->UsuarioCreate($dados + ['tipo' => 'cliente']);
        return (new LoginModel())->emitirSessao((int) $usuario['id']);
    }

    /**
     * Cria o administrador e o estabelecimento na mesma transação. Se o dono
     * também atende ("atende": true), ele entra na equipe com a jornada do
     * horário de funcionamento.
     */
    public function cadastrarNegocio($params)
    {
        $dados = $this->validarConta($params);
        $negocio = (array) ($params['estabelecimento'] ?? []);
        Validacao::obrigatorios($negocio, ['nome' => 'Nome do estabelecimento']);
        $camposNegocio = EstabelecimentoModel::validar($negocio);
        $atende = Validacao::booleano($params['atende'] ?? false);

        $adminId = $this->transacao(function () use ($dados, $camposNegocio, $atende, $params) {
            $admin = $this->UsuarioCreate($dados + ['tipo' => 'administrador']);
            $estabelecimento = new Estabelecimento();
            $estabelecimentoId = $estabelecimento->criarEstabelecimento($admin['id'], $camposNegocio);
            if ($atende) {
                $criado = $estabelecimento->BuscarEstabelecimento($estabelecimentoId);
                (new Profissional())->vincular($admin['id'], $estabelecimentoId, trim((string) ($params['especialidade'] ?? '')) ?: null);
                (new Escala())->substituirEscala($admin['id'], array_map(fn($dia) => [
                    'dia_semana' => $dia,
                    'hora_inicio' => $criado['abertura'],
                    'hora_fim' => $criado['fechamento'],
                ], $criado['dias_funcionamento']));
            }
            return (int) $admin['id'];
        });
        return (new LoginModel())->emitirSessao($adminId);
    }

    /** Campos comuns da conta; RF11: sem aceite do termo não há cadastro */
    private function validarConta($params, array $extras = []): array
    {
        Validacao::obrigatorios($params, ['nome' => 'Nome', 'email' => 'E-mail', 'senha' => 'Senha'] + $extras);
        if (!Validacao::booleano($params['consentimento'] ?? false)) {
            throw HttpException::invalido('É necessário aceitar os termos e a política de privacidade');
        }
        $email = Validacao::email($params['email']);
        if ($this->emailExists($email)) {
            throw HttpException::conflito('Já existe uma conta com este e-mail');
        }
        return [
            'nome' => mb_substr(trim((string) $params['nome']), 0, 150),
            'email' => $email,
            'senha' => Validacao::senha($params['senha']),
            'telefone' => trim((string) ($params['telefone'] ?? '')) ?: null,
            'status_lgpd' => true,
        ];
    }
}
