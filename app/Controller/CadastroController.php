<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\CadastroModel;

class CadastroController extends CadastroModel
{
    public function cliente($params)
    {
        try {
            return Response::created($this->cadastrarCliente($params));
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function negocio($params)
    {
        try {
            return Response::created($this->cadastrarNegocio($params));
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
