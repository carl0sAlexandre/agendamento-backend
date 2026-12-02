<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\RecuperacaoSenhaModel;

class RecuperacaoSenhaController extends RecuperacaoSenhaModel
{
    public function recuperar($params)
    {
        try {
            return $this->solicitarRecuperacao($params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function validar($params)
    {
        try {
            return $this->validarLink($params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function redefinir($params)
    {
        try {
            return $this->redefinirSenha($params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
