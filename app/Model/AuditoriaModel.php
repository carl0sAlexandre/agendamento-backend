<?php

namespace Projeto\Model;

use core\Validacao;
use DateTimeImmutable;
use Projeto\entitys\LogAcesso;
use Projeto\middleware\Jwt;

class AuditoriaModel extends LogAcesso
{
    private const CATEGORIAS = [
        'login_sucesso' => ['Autenticação', 'Login'],
        'login_falha' => ['Autenticação', 'Falha de login'],
        'logout' => ['Autenticação', 'Logout'],
        'senha_alterada' => ['Autenticação', 'Senha'],
        'senha_recuperacao_solicitada' => ['Autenticação', 'Recuperação de senha'],
        'senha_recuperacao_falha' => ['Autenticação', 'Recuperação de senha'],
        'senha_redefinida' => ['Autenticação', 'Senha'],
        'agendamento_criado' => ['Agenda', 'Criação'],
        'agendamento_reagendado' => ['Agenda', 'Atualização'],
        'agendamento_status' => ['Agenda', 'Atualização'],
        'agendamento_cancelado' => ['Agenda', 'Cancelamento'],
        'bloqueio_criado' => ['Agenda', 'Bloqueio'],
        'escala_alterada' => ['Agenda', 'Escala'],
        'servico_salvo' => ['Serviços', 'Edição'],
        'profissional_convidado' => ['Usuários', 'Convite'],
        'profissional_atualizado' => ['Usuários', 'Edição'],
        'permissoes_alteradas' => ['Usuários', 'Permissões'],
        'configuracao_alterada' => ['Configurações', 'Edição'],
        'observacoes_registradas' => ['Dados sensíveis', 'Registro'],
        'dados_exportados' => ['Privacidade', 'Exportação'],
        'conta_excluida' => ['Privacidade', 'Exclusão'],
    ];

    public function registros($query)
    {
        $periodo = Validacao::opcao($query['periodo'] ?? 'hoje', ['hoje', '7dias', '30dias'], 'Período');
        $dias = ['hoje' => 0, '7dias' => 6, '30dias' => 29][$periodo];
        $desde = (new DateTimeImmutable('today'))->modify("-{$dias} days")->format('Y-m-d 00:00:00');
        $categoria = trim((string) ($query['categoria'] ?? ''));

        $lista = [];
        foreach ($this->LogsDoEstabelecimento(Jwt::estabelecimentoId(), $desde) as $log) {
            [$grupo, $sub] = self::CATEGORIAS[$log['acao']] ?? ['Outros', $log['acao']];
            if ($categoria !== '' && $grupo !== $categoria) {
                continue;
            }
            $quando = new DateTimeImmutable($log['criado_em']);
            $lista[] = [
                'id' => (int) $log['id'],
                'data' => $quando->format('Y-m-d'),
                'hora' => $quando->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('H:i'),
                'usuario' => $log['usuario'],
                'acao' => $log['detalhe'] ?? $log['acao'],
                'categoria' => "{$grupo} • {$sub}",
                'ip_origem' => $log['ip_origem'],
            ];
        }
        return $lista;
    }
}
