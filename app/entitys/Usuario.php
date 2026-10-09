<?php

namespace Projeto\entitys;
use PDO;
use core\execultarQuery;

class Usuario extends execultarQuery
{
    private const COLUNAS_PUBLICAS = 'id, nome, email, telefone, tipo, status_lgpd, status_lgpd_em, ativo, criado_em';
    private const TIPOS = ['cliente', 'prestador', 'administrador'];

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

    public function UsuarioCreate($dataUsuario)
    {
        $tipo = $dataUsuario['tipo'] ?? 'cliente';
        if (!in_array($tipo, self::TIPOS, true)) {
            throw new \InvalidArgumentException("Tipo de usuário inválido ({$tipo})");
        }
        $consentiu = filter_var($dataUsuario['status_lgpd'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $pdo = $this->conexao();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO usuario (nome, email, senha_hash, telefone, tipo, status_lgpd, status_lgpd_em)
                 VALUES (:nome, :email, :senha_hash, :telefone, :tipo, :status_lgpd,
                         CASE WHEN :status_lgpd_em THEN now() END)
                 RETURNING id'
            );
            $stmt->bindValue('nome', trim((string) $dataUsuario['nome']));
            $stmt->bindValue('email', self::normalizarEmail($dataUsuario['email']));
            $stmt->bindValue('senha_hash', password_hash((string) $dataUsuario['senha'], PASSWORD_ARGON2ID));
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
                $pdo->prepare(
                    'INSERT INTO prestador (usuario_id, especialidade, descricao, localizacao)
                     VALUES (:id, :especialidade, :descricao, :localizacao)'
                )->execute([
                    'id' => $id,
                    'especialidade' => $dataUsuario['especialidade'] ?? null,
                    'descricao' => $dataUsuario['descricao'] ?? null,
                    'localizacao' => $dataUsuario['localizacao'] ?? null,
                ]);
            }

            $pdo->commit();
        } catch (\Throwable $th) {
            $pdo->rollBack();
            throw $th;
        }
        return $this->BuscarUsuario($id);
    }

    public function createPassword($id, $senha)
    {
        $stmt = $this->conexao()->prepare('UPDATE usuario SET senha_hash = :senha_hash WHERE id = :id');
        $stmt->execute([
            'senha_hash' => password_hash((string) $senha, PASSWORD_BCRYPT),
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

    public function disableUsuario($id)
    {
        $pdo = $this->conexao();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE usuario SET ativo = FALSE WHERE id = :id')->execute(['id' => (int) $id]);
            $pdo->prepare('UPDATE sessao SET revogado = TRUE WHERE usuario_id = :id AND NOT revogado')->execute(['id' => (int) $id]);
            $pdo->commit();
        } catch (\Throwable $th) {
            $pdo->rollBack();
            throw $th;
        }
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

    public function emailExists($email)
    {
        $stmt = $this->conexao()->prepare('SELECT 1 FROM usuario WHERE email = :email');
        $stmt->execute(['email' => self::normalizarEmail($email)]);
        return (bool) $stmt->fetchColumn();
    }

    private static function normalizarEmail($email): string
    {
        return mb_strtolower(trim((string) $email));
    }
}
