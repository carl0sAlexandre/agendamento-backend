<?php

namespace Projeto\entitys;

use core\execultarQuery;
use core\Pg;
use PDO;

/** Serviços do estabelecimento e os profissionais que os atendem (servico_prestador) */
class Servico extends execultarQuery
{
    private const SELECT = "SELECT s.id, s.estabelecimento_id, s.nome, s.descricao, s.preco, s.duracao_estimada, s.ativo,
               COALESCE(array_agg(sp.prestador_id ORDER BY sp.prestador_id) FILTER (WHERE sp.prestador_id IS NOT NULL), '{}') AS profissionais
          FROM servico s
          LEFT JOIN servico_prestador sp ON sp.servico_id = s.id";

    public function ServicosDoEstabelecimento($estabelecimentoId, $somenteAtivos = false)
    {
        $sql = self::SELECT . ' WHERE s.estabelecimento_id = :id' . ($somenteAtivos ? ' AND s.ativo' : '');
        $stmt = $this->conexao()->prepare($sql . ' GROUP BY s.id ORDER BY s.nome');
        $stmt->execute(['id' => (int) $estabelecimentoId]);
        return array_map([self::class, 'formatar'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function BuscarServico($id)
    {
        $stmt = $this->conexao()->prepare(self::SELECT . ' WHERE s.id = :id GROUP BY s.id');
        $stmt->execute(['id' => (int) $id]);
        $linha = $stmt->fetch(PDO::FETCH_ASSOC);
        return $linha ? self::formatar($linha) : null;
    }

    /** Insere ou atualiza o serviço e substitui a lista de profissionais que o atendem */
    public function salvarServico($estabelecimentoId, array $dados, $id = null)
    {
        return $this->transacao(function (PDO $pdo) use ($estabelecimentoId, $dados, $id) {
            $campos = [
                'nome' => $dados['nome'],
                'descricao' => $dados['descricao'],
                'preco' => $dados['preco'],
                'duracao_estimada' => $dados['duracao_estimada'],
            ];
            if ($id === null) {
                $stmt = $pdo->prepare(
                    'INSERT INTO servico (estabelecimento_id, nome, descricao, preco, duracao_estimada, ativo)
                     VALUES (:estab, :nome, :descricao, :preco, :duracao_estimada, :ativo) RETURNING id'
                );
                $stmt->bindValue('estab', (int) $estabelecimentoId, PDO::PARAM_INT);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE servico SET nome = :nome, descricao = :descricao, preco = :preco,
                            duracao_estimada = :duracao_estimada, ativo = :ativo
                      WHERE id = :id RETURNING id'
                );
                $stmt->bindValue('id', (int) $id, PDO::PARAM_INT);
            }
            foreach ($campos as $campo => $valor) {
                $stmt->bindValue($campo, $valor);
            }
            $stmt->bindValue('ativo', (bool) $dados['ativo'], PDO::PARAM_BOOL);
            $stmt->execute();
            $servicoId = (int) $stmt->fetchColumn();

            $pdo->prepare('DELETE FROM servico_prestador WHERE servico_id = :id')->execute(['id' => $servicoId]);
            $insert = $pdo->prepare('INSERT INTO servico_prestador (servico_id, prestador_id) VALUES (:servico, :prestador)');
            foreach ($dados['profissionais'] as $prestadorId) {
                $insert->execute(['servico' => $servicoId, 'prestador' => (int) $prestadorId]);
            }
            return $servicoId;
        });
    }

    public static function formatar(array $s): array
    {
        $s['id'] = (int) $s['id'];
        $s['estabelecimento_id'] = (int) $s['estabelecimento_id'];
        $s['preco'] = (float) $s['preco'];
        $s['duracao_estimada'] = (int) $s['duracao_estimada'];
        $s['profissionais'] = array_map('intval', Pg::arrayParaPhp($s['profissionais']));
        return $s;
    }
}
