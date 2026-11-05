<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\BloqueioModel;

class BloqueioController extends BloqueioModel
{
    public function index($query)
    {
        try {
            return $this->listarBloqueios();
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function store($params)
    {
        try {
            return Response::created($this->novoBloqueio($params));
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function destroy($id, $params)
    {
        try {
            return $this->excluirBloqueio($id);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
