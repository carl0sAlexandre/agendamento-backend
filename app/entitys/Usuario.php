<?php

namespace Projeto\entitys;
use PDO;
use core\execultarQuery;
use core\Pg;

class Usuario extends execultarQuery
{
    private const COLUNAS_PUBLICAS = 'id, nome, email, telefone, foto, tipo, status_lgpd, status_lgpd_em, ativo, criado_em';
    private const TIPOS = ['cliente', 'prestador', 'administrador'];
    private const ALGORITMO_SENHA = PASSWORD_ARGON2ID;

    public function BuscarUsuario($id)
    {
        $stmt = $this->conexao()->prepare('SELECT ' . self::COLUNAS_PUBLICAS . ' FROM usuario WHERE id = :id');
        $stmt->execute(['id' => (int) $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function Usuario($params)
    {
        $stmt = $this->conexao()->prepare(
            'SELECT id, nome, email, senha_hash, tipo, ativo FROM usuario WHERE email = :email'
        );
        $stmt->execute(['email' => self::normalizarEmail($params['email'] ?? '')]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Perfil, estabelecimento e permissões usados pelo middleware a cada requisição.
     * O administrador é ligado ao estabelecimento que administra; o profissional, ao que pertence.
     */
    public function contextoAcesso($id)
    {
        $stmt = $this->conexao()->prepare(
            'SELECT u.id, u.nome, u.tipo, u.ativo,
                    COALESCE(ea.id, p.estabelecimento_id) AS estabelecimento_id,
                    COALESCE(ea.permissoes_profissional, ep.permissoes_profissional) AS permissoes,
                    (p.usuario_id IS NOT NULL) AS atende
               FROM usuario u
               LEFT JOIN prestador p ON p.usuario_id = u.id
               LEFT JOIN estabelecimento ea ON ea.administrador_id = u.id
               LEFT JOIN estabelecimento ep ON ep.id = p.estabelecimento_id
              WHERE u.id = :id'
        );
        $stmt->execute(['id' => (int) $id]);
        $contexto = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($contexto) {
            $contexto['permissoes'] = $contexto['tipo'] === 'administrador'
                ? ['agenda', 'confirmar', 'bloquear', 'contas', 'relatorios']
                : Pg::arrayParaPhp($contexto['permissoes']);
        }
        return $contexto;
    }

    /**
     * Cria o usuário e a linha da especialização (cliente ou prestador)
     * na mesma transação. A senha chega em texto e é gravada só como hash (RNF07).
     */
    public function UsuarioCreate($dataUsuario)
    {
        $tipo = $dataUsuario['tipo'] ?? 'cliente';
        if (!in_array($tipo, self::TIPOS, true)) {
            throw new \InvalidArgumentException("Tipo de usuário inválido ({$tipo})");
        }
        $consentiu = filter_var($dataUsuario['status_lgpd'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $id = $this->transacao(function (PDO $pdo) use ($dataUsuario, $tipo, $consentiu) {
            $stmt = $pdo->prepare(
                'INSERT INTO usuario (nome, email, senha_hash, telefone, tipo, status_lgpd, status_lgpd_em)
                 VALUES (:nome, :email, :senha_hash, :telefone, :tipo, :status_lgpd,
                         CASE WHEN :status_lgpd_em THEN now() END)
                 RETURNING id'
            );
            $stmt->bindValue('nome', trim((string) $dataUsuario['nome']));
            $stmt->bindValue('email', self::normalizarEmail($dataUsuario['email']));
            $stmt->bindValue('senha_hash', password_hash((string) $dataUsuario['senha'], self::ALGORITMO_SENHA));
            $stmt->bindValue('telefone', $dataUsuario['telefone'] ?? null);
            $stmt->bindValue('tipo', $tipo);
            $stmt->bindValue('status_lgpd', $consentiu, PDO::PARAM_BOOL);
            $stmt->bindValue('status_lgpd_em', $consentiu, PDO::PARAM_BOOL);
            $stmt->execute();
            $id = (int) $stmt->fetchColumn();

            if ($tipo === 'cliente') {
                $pdo->prepare('INSERT INTO cliente (usuario_id) VALUES (:id)')->execute(['id' => $id]);
            }
            if ($tipo === 'prestador') {
                $stmt = $pdo->prepare(
                    'INSERT INTO prestador (usuario_id, estabelecimento_id, especialidade, descricao, localizacao, convite_pendente)
                     VALUES (:id, :estabelecimento_id, :especialidade, :descricao, :localizacao, :convite_pendente)'
                );
                $stmt->bindValue('id', $id);
                $stmt->bindValue('estabelecimento_id', (int) $dataUsuario['estabelecimento_id']);
                $stmt->bindValue('especialidade', $dataUsuario['especialidade'] ?? null);
                $stmt->bindValue('descricao', $dataUsuario['descricao'] ?? null);
                $stmt->bindValue('localizacao', $dataUsuario['localizacao'] ?? null);
                $stmt->bindValue('convite_pendente', !empty($dataUsuario['convite_pendente']), PDO::PARAM_BOOL);
                $stmt->execute();
            }
            return $id;
        });
        return $this->BuscarUsuario($id);
    }

    public function senhaHash($id)
    {
        $stmt = $this->conexao()->prepare('SELECT senha_hash FROM usuario WHERE id = :id');
        $stmt->execute(['id' => (int) $id]);
        return $stmt->fetchColumn();
    }

    public function createPassword($id, $senha)
    {
        $stmt = $this->conexao()->prepare('UPDATE usuario SET senha_hash = :senha_hash WHERE id = :id');
        $stmt->execute([
            'senha_hash' => password_hash((string) $senha, self::ALGORITMO_SENHA),
            'id' => (int) $id,
        ]);
        return $stmt->rowCount() > 0;
    }

    public function modfyUsuario($id, $params)
    {
        $permitidos = ['nome', 'email', 'telefone'];
        $campos = array_intersect_key((array) $params, array_flip($permitidos));
        if (isset($campos['email'])) {
            $campos['email'] = self::normalizarEmail($campos['email']);
        }
        if (!$campos) {
            return $this->BuscarUsuario($id);
        }

        $set = implode(', ', array_map(fn($coluna) => "{$coluna} = :{$coluna}", array_keys($campos)));
        $stmt = $this->conexao()->prepare("UPDATE usuario SET {$set} WHERE id = :id");
        $stmt->execute($campos + ['id' => (int) $id]);
        return $this->BuscarUsuario($id);
    }

    /** Desativa o usuário e encerra todas as sessões abertas dele. */
    public function disableUsuario($id, $ativo = false)
    {
        $this->transacao(function (PDO $pdo) use ($id, $ativo) {
            $stmt = $pdo->prepare('UPDATE usuario SET ativo = :ativo WHERE id = :id');
            $stmt->bindValue('ativo', (bool) $ativo, PDO::PARAM_BOOL);
            $stmt->bindValue('id', (int) $id, PDO::PARAM_INT);
            $stmt->execute();
            if (!$ativo) {
                $pdo->prepare('UPDATE sessao SET revogado = TRUE WHERE usuario_id = :id AND NOT revogado')->execute(['id' => (int) $id]);
            }
        });
        return $this->BuscarUsuario($id);
    }

    public function Usuarios($tipo = null)
    {
        $sql = 'SELECT ' . self::COLUNAS_PUBLICAS . ' FROM usuario';
        $bind = [];
        if ($tipo !== null) {
            $sql .= ' WHERE tipo = :tipo';
            $bind['tipo'] = $tipo;
        }
        $stmt = $this->conexao()->prepare($sql . ' ORDER BY nome');
        $stmt->execute($bind);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Usuários ligados ao estabelecimento: o administrador, os profissionais
     * e os clientes que já agendaram nele.
     */
    public function UsuariosDoEstabelecimento($estabelecimentoId)
    {
        $stmt = $this->conexao()->prepare(
            "SELECT u.id, u.nome, u.email, u.foto, u.tipo, u.ativo, COALESCE(p.convite_pendente, FALSE) AS convite_pendente
               FROM usuario u
               LEFT JOIN prestador p ON p.usuario_id = u.id
              WHERE u.id = (SELECT administrador_id FROM estabelecimento WHERE id = :id1)
                 OR p.estabelecimento_id = :id2
                 OR u.id IN (SELECT cliente_id FROM agendamento WHERE estabelecimento_id = :id3 AND cliente_id IS NOT NULL)
              ORDER BY CASE u.tipo WHEN 'administrador' THEN 0 WHEN 'prestador' THEN 1 ELSE 2 END, u.nome"
        );
        $stmt->execute(['id1' => (int) $estabelecimentoId, 'id2' => (int) $estabelecimentoId, 'id3' => (int) $estabelecimentoId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function emailExists($email)
    {
        $stmt = $this->conexao()->prepare('SELECT 1 FROM usuario WHERE email = :email');
        $stmt->execute(['email' => self::normalizarEmail($email)]);
        return (bool) $stmt->fetchColumn();
    }

    /** Profissional convidado deixa de estar "pendente" no primeiro login */
    public function aceitarConvite($id)
    {
        $this->conexao()->prepare('UPDATE prestador SET convite_pendente = FALSE WHERE usuario_id = :id AND convite_pendente')
            ->execute(['id' => (int) $id]);
    }

    /** Troca a foto do usuário e devolve o caminho da anterior (para apagar o arquivo) */
    public function definirFoto($id, ?string $caminho): ?string
    {
        $stmt = $this->conexao()->prepare(
            'UPDATE usuario u SET foto = :foto FROM usuario antigo WHERE u.id = antigo.id AND u.id = :id RETURNING antigo.foto'
        );
        $stmt->execute(['foto' => $caminho, 'id' => (int) $id]);
        return $stmt->fetchColumn() ?: null;
    }

    /** Aceite do termo geral (RF11) com data e hora */
    public function registrarConsentimento($id)
    {
        $this->conexao()->prepare('UPDATE usuario SET status_lgpd = TRUE, status_lgpd_em = now() WHERE id = :id')
            ->execute(['id' => (int) $id]);
    }

    /** Consentimento específico do cliente para observações técnicas (LGPD art. 11, I) */
    public function consentimentoSensivel($id, bool $consentiu)
    {
        $this->conexao()->prepare(
            'UPDATE cliente SET consentimento_sensivel_em = CASE WHEN :consentiu THEN now() END WHERE usuario_id = :id'
        )->execute(['consentiu' => $consentiu ? 'true' : 'false', 'id' => (int) $id]);
    }

    public function consentimentoSensivelEm($id)
    {
        $stmt = $this->conexao()->prepare('SELECT consentimento_sensivel_em FROM cliente WHERE usuario_id = :id');
        $stmt->execute(['id' => (int) $id]);
        return $stmt->fetchColumn() ?: null;
    }

    /**
     * Eliminação da conta (LGPD art. 18, VI): os dados pessoais são
     * anonimizados e os agendamentos permanecem só para estatística.
     */
    public function anonimizar($id)
    {
        $this->transacao(function (PDO $pdo) use ($id) {
            $pdo->prepare(
                "UPDATE usuario
                    SET nome = 'Usuário removido', email = 'removido+' || id || '@anonimo.invalid',
                        telefone = NULL, foto = NULL, senha_hash = :hash, ativo = FALSE
                  WHERE id = :id"
            )->execute(['hash' => password_hash(bin2hex(random_bytes(16)), self::ALGORITMO_SENHA), 'id' => (int) $id]);
            $pdo->prepare('UPDATE agendamento SET observacoes = NULL, cliente_nome = NULL, cliente_telefone = NULL WHERE cliente_id = :id')
                ->execute(['id' => (int) $id]);
            $pdo->prepare('UPDATE cliente SET consentimento_sensivel_em = NULL WHERE usuario_id = :id')->execute(['id' => (int) $id]);
            $pdo->prepare('DELETE FROM notificacao WHERE usuario_id = :id')->execute(['id' => (int) $id]);
            $pdo->prepare('UPDATE sessao SET revogado = TRUE WHERE usuario_id = :id')->execute(['id' => (int) $id]);
        });
    }

    private static function normalizarEmail($email): string
    {
        return mb_strtolower(trim((string) $email));
    }
}
