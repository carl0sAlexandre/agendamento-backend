<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\RelatorioModel;

class RelatorioController extends RelatorioModel
{
    public function painel($query)
    {
        try {
            return $this->painelDoDia($query);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function relatorio($query)
    {
        try {
            return $this->relatorioDoPeriodo($query);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
