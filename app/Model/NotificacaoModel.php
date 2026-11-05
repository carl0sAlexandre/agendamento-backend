<?php

namespace Projeto\Model;

use core\http\HttpException;
use Projeto\entitys\Notificacao;
use Projeto\middleware\Jwt;

class NotificacaoModel extends Notificacao
{
    public function minhasNotificacoes($query)
    {
        $lista = $this->NotificacoesDoUsuario(Jwt::id(), ($query['filtro'] ?? '') === 'nao-lidas');
        return array_map(fn($n) => [
            'id' => (int) $n['id'],
            'agendamento_id' => $n['agendamento_id'] !== null ? (int) $n['agendamento_id'] : null,
            'tipo' => $n['tipo'],
            'titulo' => $n['titulo'],
            'detalhe' => $n['detalhe'],
            'lida' => (bool) $n['lida'],
            'criado_em' => $n['criado_em'],
        ], $lista);
    }

    public function marcarTodasComoLidas()
    {
        return ['marcadas' => $this->marcarLidas(Jwt::id())];
    }

    public function marcarComoLida($id)
    {
        if (!$this->marcarLidas(Jwt::id(), $id)) {
            throw HttpException::naoEncontrado('Notificação não encontrada ou já lida');
        }
        return ['marcadas' => 1];
    }
}
