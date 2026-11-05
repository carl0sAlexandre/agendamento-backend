<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\UsuariosModel;

class UsuariosController extends UsuariosModel
{
    public function index($query)
    {
        try {
            return $this->listarUsuarios();
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
