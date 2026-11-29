<?php

namespace Projeto\entitys;

use core\execultarQuery;
use PDO;

class Profissional extends execultarQuery
{
    private const SELECT = "SELECT u.id, u.nome, u.email, u.telefone, u.foto, u.ativo, p.especialidade, p.descricao,
               p.convite_pendente, p.estabelecimento_id,
               (u.id = e.administrador_id) AS administrador
          FROM prestador p
          JOIN usuario u ON u.id = p.usuario_id
          JOIN estabelecimento e ON e.id = p.estabelecimento_id";

    public function ProfissionaisDoEstabelecimento($estabelecimentoId, $somenteAtivos = false)
    {
        $sql = self::SELECT . ' WHERE p.estabelecimento_id = :id';
        if ($somenteAtivos) {
            $sql .= ' AND u.ativo AND NOT p.convite_pendente';
        }
        $stmt = $this->conexao()->prepare($sql . ' ORDER BY u.nome');
        $stmt->execute(['id' => (int) $estabelecimentoId]);
        return array_map([self::class, 'formatar'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function BuscarProfissional($estabelecimentoId, $id)
    {
        $stmt = $this->conexao()->prepare(self::SELECT . ' WHERE p.estabelecimento_id = :estab AND p.usuario_id = :id');
        $stmt->execute(['estab' => (int) $estabelecimentoId, 'id' => (int) $id]);
        $linha = $stmt->fetch(PDO::FETCH_ASSOC);
        return $linha ? self::formatar($linha) : null;
    }

    public function modfyProfissional($id, array $campos)
    {
        $campos = array_intersect_key($campos, array_flip(['especialidade', 'descricao']));
        if (array_key_exists('especialidade', $campos)) {
            $campos['especialidade'] = \core\Validacao::texto($campos['especialidade'], 'Especialidade', 120);
        }
        if ($campos) {
            $set = implode(', ', array_map(fn($c) => "{$c} = :{$c}", array_keys($campos)));
            $this->conexao()->prepare("UPDATE prestador SET {$set} WHERE usuario_id = :id")
                ->execute($campos + ['id' => (int) $id]);
        }
    }

    public function vincular($usuarioId, $estabelecimentoId, $especialidade = null)
    {
        $this->conexao()->prepare(
            'INSERT INTO prestador (usuario_id, estabelecimento_id, especialidade) VALUES (:id, :estab, :especialidade)'
        )->execute(['id' => (int) $usuarioId, 'estab' => (int) $estabelecimentoId, 'especialidade' => $especialidade]);
    }

    public static function formatar(array $p): array
    {
        $p['id'] = (int) $p['id'];
        $p['estabelecimento_id'] = (int) $p['estabelecimento_id'];
        $p['status'] = !$p['ativo'] ? 'inativo' : ($p['convite_pendente'] ? 'convidado' : 'ativo');
        return $p;
    }
}
