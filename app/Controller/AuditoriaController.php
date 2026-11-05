<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\AuditoriaModel;

class AuditoriaController extends AuditoriaModel
{
    public function index($query)
    {
        try {
            return $this->registros($query);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
