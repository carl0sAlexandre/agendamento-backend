<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\ProfissionalModel;

class ProfissionalController extends ProfissionalModel
{
    public function index($query)
    {
        try {
            return $this->listarEquipe();
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function store($params)
    {
        try {
            return Response::created($this->convidarProfissional($params));
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function update($id, $params)
    {
        try {
            return $this->atualizarProfissional($id, $params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
