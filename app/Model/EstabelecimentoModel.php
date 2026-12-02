<?php

namespace Projeto\Model;

use core\http\HttpException;
use core\TratamentoImagem;
use core\Validacao;
use Projeto\entitys\Escala;
use Projeto\entitys\Estabelecimento;
use Projeto\entitys\LogAcesso;
use Projeto\entitys\Profissional;
use Projeto\entitys\Servico;
use Projeto\middleware\Jwt;

class EstabelecimentoModel extends Estabelecimento
{
    public const CATEGORIAS = ['Barbearia', 'Salão de beleza', 'Clínica de estética', 'Oficina', 'Pet shop', 'Outro'];

    public function explorar($query)
    {
        $lista = $this->EstabelecimentosAtivos(trim((string) ($query['busca'] ?? '')), trim((string) ($query['categoria'] ?? '')));
        return array_map([self::class, 'publico'], $lista);
    }

    public function detalhePublico($id)
    {
        $estabelecimento = $this->BuscarEstabelecimento($id);
        if (!$estabelecimento || !$estabelecimento['ativo']) {
            throw HttpException::naoEncontrado('Estabelecimento não encontrado');
        }
        $profissionais = (new Profissional())->ProfissionaisDoEstabelecimento($estabelecimento['id'], true);
        $ativos = array_column($profissionais, 'id');
        $servicos = array_values(array_filter(array_map(function ($s) use ($ativos) {
            $s['profissionais'] = array_values(array_intersect($s['profissionais'], $ativos));
            return $s;
        }, (new Servico())->ServicosDoEstabelecimento($estabelecimento['id'], true)), fn($s) => $s['profissionais']));

        return self::publico($estabelecimento) + [
            'servicos' => $servicos,
            'profissionais' => array_map(fn($p) => [
                'id' => $p['id'],
                'nome' => $p['nome'],
                'especialidade' => $p['especialidade'],
                'descricao' => $p['descricao'],
                'foto' => $p['foto'],
            ], $profissionais),
        ];
    }

    public function meuEstabelecimento()
    {
        return $this->BuscarEstabelecimento(Jwt::estabelecimentoId());
    }

    public function configurar($params)
    {
        $campos = self::validar((array) $params, $this->meuEstabelecimento());
        $estabelecimento = $this->modfyEstabelecimento(Jwt::estabelecimentoId(), $campos);
        $ajustados = [];
        if (array_intersect_key($campos, array_flip(['abertura', 'fechamento', 'dias_funcionamento']))) {
            $ajustados = (new Escala())->ajustarAoFuncionamento(
                $estabelecimento['id'], $estabelecimento['abertura'], $estabelecimento['fechamento'], $estabelecimento['dias_funcionamento']
            );
            if ($ajustados) {
                (new LogAcesso())->registrar(Jwt::id(), 'escala_alterada', count($ajustados) . ' jornada(s) ajustada(s) ao novo horário de funcionamento', Jwt::estabelecimentoId());
            }
        }
        $estabelecimento['jornadas_ajustadas'] = count($ajustados);
        (new LogAcesso())->registrar(Jwt::id(), 'configuracao_alterada', 'Alterou as configurações do estabelecimento', Jwt::estabelecimentoId());
        return $estabelecimento;
    }

    public function enviarFoto()
    {
        $caminho = TratamentoImagem::salvarFoto('foto', 'estabelecimentos');
        try {
            TratamentoImagem::removerFoto($this->definirFoto(Jwt::estabelecimentoId(), $caminho));
        } catch (\Throwable $th) {
            TratamentoImagem::removerFoto($caminho);
            throw $th;
        }
        (new LogAcesso())->registrar(Jwt::id(), 'configuracao_alterada', 'Alterou a foto do estabelecimento', Jwt::estabelecimentoId());
        return $this->meuEstabelecimento();
    }

    public function removerFotoEstabelecimento()
    {
        TratamentoImagem::removerFoto($this->definirFoto(Jwt::estabelecimentoId(), null));
        return $this->meuEstabelecimento();
    }

    public function permissoes()
    {
        return ['permissoes' => $this->meuEstabelecimento()['permissoes_profissional'], 'disponiveis' => Jwt::PERMISSOES];
    }

    public function salvarPermissoes($params)
    {
        if (!isset($params['permissoes']) || !is_array($params['permissoes'])) {
            throw HttpException::invalido('Envie a lista de permissões');
        }
        $permissoes = array_values(array_unique($params['permissoes']));
        foreach ($permissoes as $permissao) {
            Validacao::opcao($permissao, Jwt::PERMISSOES, 'Permissão');
        }
        $this->definirPermissoes(Jwt::estabelecimentoId(), $permissoes);
        (new LogAcesso())->registrar(Jwt::id(), 'permissoes_alteradas', 'Permissões dos profissionais: ' . (implode(', ', $permissoes) ?: 'nenhuma'), Jwt::estabelecimentoId());
        return $this->permissoes();
    }

    public static function validar(array $params, ?array $atual = null): array
    {
        $campos = array_intersect_key($params, array_flip(self::EDITAVEIS));
        $limites = ['nome' => ['Nome', 150], 'descricao' => ['Descrição', 2000], 'telefone' => ['Telefone', 20], 'endereco' => ['Endereço', 200], 'cidade' => ['Cidade', 100]];
        foreach ($limites as $texto => [$rotulo, $max]) {
            if (array_key_exists($texto, $campos)) {
                $campos[$texto] = Validacao::texto($campos[$texto], $rotulo, $max);
            }
        }
        if (array_key_exists('nome', $campos) && !$campos['nome']) {
            throw HttpException::invalido('Informe o nome do estabelecimento');
        }
        if (array_key_exists('cidade', $campos) && !$campos['cidade']) {
            unset($campos['cidade']);
        }
        if (isset($campos['categoria'])) {
            Validacao::opcao($campos['categoria'], self::CATEGORIAS, 'Categoria');
        }
        foreach (['abertura', 'fechamento'] as $hora) {
            if (isset($campos[$hora])) {
                $campos[$hora] = Validacao::hora($campos[$hora], ucfirst($hora));
            }
        }
        $abertura = $campos['abertura'] ?? $atual['abertura'] ?? '09:00';
        $fechamento = $campos['fechamento'] ?? $atual['fechamento'] ?? '18:00';
        if ($fechamento <= $abertura) {
            throw HttpException::invalido('O fechamento precisa ser depois da abertura');
        }
        if (isset($campos['dias_funcionamento'])) {
            $dias = array_values(array_unique(array_map(fn($d) => Validacao::inteiro($d, 'Dia de funcionamento', 0, 6), (array) $campos['dias_funcionamento'])));
            sort($dias);
            $campos['dias_funcionamento'] = $dias;
        }
        if (isset($campos['intervalo_agenda_min'])) {
            $campos['intervalo_agenda_min'] = Validacao::inteiro($campos['intervalo_agenda_min'], 'Intervalo da agenda', 5, 240);
        }
        if (isset($campos['antecedencia_reserva_min'])) {
            $campos['antecedencia_reserva_min'] = Validacao::inteiro($campos['antecedencia_reserva_min'], 'Antecedência de reserva', 0, 10080);
        }
        if (isset($campos['antecedencia_cancelamento_horas'])) {
            $campos['antecedencia_cancelamento_horas'] = Validacao::inteiro($campos['antecedencia_cancelamento_horas'], 'Antecedência de cancelamento', 0, 168);
        }
        if (array_key_exists('confirmacao_automatica', $campos)) {
            $campos['confirmacao_automatica'] = Validacao::booleano($campos['confirmacao_automatica']);
        }
        return $campos;
    }

    public static function publico(array $e): array
    {
        return array_intersect_key($e, array_flip([
            'id', 'nome', 'categoria', 'descricao', 'telefone', 'endereco', 'cidade', 'abertura', 'fechamento',
            'dias_funcionamento', 'funcionamento', 'antecedencia_reserva_min', 'antecedencia_cancelamento_horas', 'foto',
        ]));
    }
}
