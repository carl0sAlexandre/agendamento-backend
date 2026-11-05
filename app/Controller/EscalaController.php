<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\EscalaModel;

class EscalaController extends EscalaModel
{
    public function semana($query)
    {
        try {
            return $this->escalaSemanal($query);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function definir($id, $params)
    {
        try {
            return $this->definirEscala($id, $params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function minha($query)
    {
        try {
            return $this->minhaEscala();
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function definirMinha($params)
    {
        try {
            return $this->definirMinhaEscala($params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
