<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\NotificacaoModel;

class NotificacaoController extends NotificacaoModel
{
    public function index($query)
    {
        try {
            return $this->minhasNotificacoes($query);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function lerTodas($params)
    {
        try {
            return $this->marcarTodasComoLidas();
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function lerUma($id, $params)
    {
        try {
            return $this->marcarComoLida($id);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
