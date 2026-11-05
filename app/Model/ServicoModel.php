<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\Validacao;
use Projeto\entitys\LogAcesso;
use Projeto\entitys\Profissional;
use Projeto\entitys\Servico;
use Projeto\middleware\Jwt;

/** Catálogo de serviços do estabelecimento (RF03) */
class ServicoModel extends Servico
{
    public function listarServicos($query)
    {
        $lista = $this->ServicosDoEstabelecimento(Jwt::estabelecimentoId());
        $busca = trim((string) ($query['busca'] ?? ''));
        if ($busca === '') {
            return $lista;
        }
        $nomes = array_column((new Profissional())->ProfissionaisDoEstabelecimento(Jwt::estabelecimentoId()), 'nome', 'id');
        $termo = self::normalizar($busca);
        return array_values(array_filter($lista, function ($s) use ($nomes, $termo) {
            $profissionais = implode(' ', array_map(fn($id) => $nomes[$id] ?? '', $s['profissionais']));
            return str_contains(self::normalizar("{$s['nome']} {$s['descricao']} {$profissionais}"), $termo);
        }));
    }

    public function detalheServico($id)
    {
        return $this->carregarDoEstabelecimento($id);
    }

    public function criarServico($params)
    {
        $id = $this->salvarServico(Jwt::estabelecimentoId(), $this->validar($params));
        $servico = $this->BuscarServico($id);
        $this->log("Cadastrou o serviço {$servico['nome']}");
        return $servico;
    }

    public function atualizarServico($id, $params)
    {
        $atual = $this->carregarDoEstabelecimento($id);
        $this->salvarServico(Jwt::estabelecimentoId(), $this->validar($params + $atual), $atual['id']);
        $servico = $this->BuscarServico($atual['id']);
        $this->log("Alterou o serviço {$servico['nome']}");
        return $servico;
    }

    private function validar($params): array
    {
        Validacao::obrigatorios($params, [
            'nome' => 'Nome do serviço',
            'duracao_estimada' => 'Duração estimada',
            'preco' => 'Preço',
            'profissionais' => 'Profissionais que atendem',
        ]);
        $profissionais = array_values(array_unique(array_map('intval', (array) $params['profissionais'])));
        $daEquipe = array_column((new Profissional())->ProfissionaisDoEstabelecimento(Jwt::estabelecimentoId()), 'id');
        if (array_diff($profissionais, $daEquipe)) {
            throw HttpException::invalido('Selecione apenas profissionais da sua equipe');
        }
        return [
            'nome' => mb_substr(trim((string) $params['nome']), 0, 150),
            'descricao' => trim((string) ($params['descricao'] ?? '')) ?: null,
            'duracao_estimada' => Validacao::inteiro($params['duracao_estimada'], 'Duração estimada', 5, 600),
            'preco' => Validacao::decimal($params['preco'], 'Preço'),
            'profissionais' => $profissionais,
            'ativo' => array_key_exists('ativo', $params) ? Validacao::booleano($params['ativo']) : true,
        ];
    }

    private function carregarDoEstabelecimento($id): array
    {
        $servico = $this->BuscarServico($id);
        if (!$servico || $servico['estabelecimento_id'] !== Jwt::estabelecimentoId()) {
            throw HttpException::naoEncontrado('Serviço não encontrado');
        }
        return $servico;
    }

    private function log(string $detalhe): void
    {
        (new LogAcesso())->registrar(Jwt::id(), 'servico_salvo', $detalhe, Jwt::estabelecimentoId());
    }

    private static function normalizar(string $texto): string
    {
        return mb_strtolower(strtr($texto, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ç' => 'c']));
    }
}
