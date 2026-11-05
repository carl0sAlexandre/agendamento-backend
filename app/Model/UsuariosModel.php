<?php

namespace Projeto\Model;

use Projeto\entitys\Usuario;
use Projeto\middleware\Jwt;

/** Tela Usuários: quem tem acesso aos dados do estabelecimento */
class UsuariosModel extends Usuario
{
    private const PERFIS = ['administrador' => 'Administrador', 'prestador' => 'Profissional', 'cliente' => 'Cliente'];

    public function listarUsuarios()
    {
        return array_map(fn($u) => [
            'id' => (int) $u['id'],
            'nome' => $u['nome'],
            'email' => $u['email'],
            'tipo' => $u['tipo'],
            'perfil' => self::PERFIS[$u['tipo']],
            'foto' => $u['foto'],
            'status' => !$u['ativo'] ? 'inativo' : ($u['convite_pendente'] ? 'convidado' : 'ativo'),
        ], $this->UsuariosDoEstabelecimento(Jwt::estabelecimentoId()));
    }
}
