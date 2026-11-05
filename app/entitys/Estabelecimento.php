<?php

namespace Projeto\entitys;

use core\execultarQuery;
use core\Pg;
use PDO;

class Estabelecimento extends execultarQuery
{
    private const COLUNAS = 'id, administrador_id, nome, categoria, descricao, telefone, endereco, cidade,
        abertura, fechamento, dias_funcionamento, intervalo_agenda_min, antecedencia_reserva_min,
        antecedencia_cancelamento_horas, confirmacao_automatica, permissoes_profissional, ativo, foto';

    /** Campos que o administrador pode alterar em Configurações */
    public const EDITAVEIS = [
        'nome', 'categoria', 'descricao', 'telefone', 'endereco', 'cidade', 'abertura', 'fechamento',
        'dias_funcionamento', 'intervalo_agenda_min', 'antecedencia_reserva_min',
        'antecedencia_cancelamento_horas', 'confirmacao_automatica',
    ];

    public function criarEstabelecimento($adminId, array $dados)
    {
        $campos = array_intersect_key($dados, array_flip(self::EDITAVEIS));
        $campos['administrador_id'] = (int) $adminId;
        if (isset($campos['dias_funcionamento'])) {
            $campos['dias_funcionamento'] = Pg::phpParaArray($campos['dias_funcionamento']);
        }
        $colunas = implode(', ', array_keys($campos));
        $valores = implode(', ', array_map(fn($c) => ":{$c}", array_keys($campos)));
        $stmt = $this->conexao()->prepare("INSERT INTO estabelecimento ({$colunas}) VALUES ({$valores}) RETURNING id");
        $this->bind($stmt, $campos)->execute();
        return (int) $stmt->fetchColumn();
    }

    public function BuscarEstabelecimento($id)
    {
        $stmt = $this->conexao()->prepare('SELECT ' . self::COLUNAS . ' FROM estabelecimento WHERE id = :id');
        $stmt->execute(['id' => (int) $id]);
        $linha = $stmt->fetch(PDO::FETCH_ASSOC);
        return $linha ? self::formatar($linha) : null;
    }

    /** Lista pública para o cliente (RF06): busca por nome, categoria, descrição ou cidade */
    public function EstabelecimentosAtivos($busca = '', $categoria = '')
    {
        $sql = 'SELECT ' . self::COLUNAS . ' FROM estabelecimento WHERE ativo';
        $bind = [];
        if ($busca !== '') {
            $sql .= " AND unaccent_lower(nome || ' ' || categoria || ' ' || COALESCE(descricao,'') || ' ' || cidade) LIKE unaccent_lower(:busca)";
            $bind['busca'] = '%' . $busca . '%';
        }
        if ($categoria !== '') {
            $sql .= ' AND categoria = :categoria';
            $bind['categoria'] = $categoria;
        }
        $stmt = $this->conexao()->prepare($sql . ' ORDER BY nome');
        $stmt->execute($bind);
        return array_map([self::class, 'formatar'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function modfyEstabelecimento($id, array $campos)
    {
        $campos = array_intersect_key($campos, array_flip(self::EDITAVEIS));
        if (isset($campos['dias_funcionamento'])) {
            $campos['dias_funcionamento'] = Pg::phpParaArray($campos['dias_funcionamento']);
        }
        if ($campos) {
            $set = implode(', ', array_map(fn($c) => "{$c} = :{$c}", array_keys($campos)));
            $stmt = $this->conexao()->prepare("UPDATE estabelecimento SET {$set} WHERE id = :id");
            $this->bind($stmt, $campos + ['id' => (int) $id])->execute();
        }
        return $this->BuscarEstabelecimento($id);
    }

    /** Troca a foto do estabelecimento e devolve o caminho da anterior */
    public function definirFoto($id, ?string $caminho): ?string
    {
        $stmt = $this->conexao()->prepare(
            'UPDATE estabelecimento e SET foto = :foto FROM estabelecimento antigo WHERE e.id = antigo.id AND e.id = :id RETURNING antigo.foto'
        );
        $stmt->execute(['foto' => $caminho, 'id' => (int) $id]);
        return $stmt->fetchColumn() ?: null;
    }

    public function definirPermissoes($id, array $permissoes)
    {
        $stmt = $this->conexao()->prepare('UPDATE estabelecimento SET permissoes_profissional = :permissoes WHERE id = :id');
        $stmt->execute(['permissoes' => Pg::phpParaArray($permissoes), 'id' => (int) $id]);
    }

    private function bind(\PDOStatement $stmt, array $campos): \PDOStatement
    {
        foreach ($campos as $campo => $valor) {
            $tipo = is_bool($valor) ? PDO::PARAM_BOOL : (is_int($valor) ? PDO::PARAM_INT : (is_null($valor) ? PDO::PARAM_NULL : PDO::PARAM_STR));
            $stmt->bindValue($campo, $valor, $tipo);
        }
        return $stmt;
    }

    public static function formatar(array $e): array
    {
        $e['id'] = (int) $e['id'];
        $e['administrador_id'] = $e['administrador_id'] !== null ? (int) $e['administrador_id'] : null;
        $e['abertura'] = substr($e['abertura'], 0, 5);
        $e['fechamento'] = substr($e['fechamento'], 0, 5);
        $e['dias_funcionamento'] = array_map('intval', Pg::arrayParaPhp($e['dias_funcionamento']));
        $e['permissoes_profissional'] = Pg::arrayParaPhp($e['permissoes_profissional']);
        foreach (['intervalo_agenda_min', 'antecedencia_reserva_min', 'antecedencia_cancelamento_horas'] as $c) {
            $e[$c] = (int) $e[$c];
        }
        $e['funcionamento'] = self::descreverFuncionamento($e['dias_funcionamento'], $e['abertura'], $e['fechamento']);
        return $e;
    }

    /** Ex.: "Seg a sáb, 09:00–19:00" */
    public static function descreverFuncionamento(array $dias, string $abertura, string $fechamento): string
    {
        $nomes = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
        sort($dias);
        if (!$dias) {
            return 'Sem dias de atendimento';
        }
        $sequencia = range(min($dias), max($dias));
        $texto = count($dias) > 2 && $dias === $sequencia
            ? $nomes[min($dias)] . ' a ' . mb_strtolower($nomes[max($dias)])
            : implode(', ', array_map(fn($d) => $nomes[$d], $dias));
        return "{$texto}, {$abertura}–{$fechamento}";
    }
}
