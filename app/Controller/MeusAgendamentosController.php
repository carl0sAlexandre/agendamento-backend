<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\MeusAgendamentosModel;

class MeusAgendamentosController extends MeusAgendamentosModel
{
    public function index($query)
    {
        try {
            return $this->listarMeus($query);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function show($id, $query)
    {
        try {
            return $this->detalheMeu($id);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function store($params)
    {
        try {
            return Response::created($this->agendarMeu($params));
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function reagendar($id, $params)
    {
        try {
            return $this->reagendarMeu($id, $params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function cancelar($id, $params)
    {
        try {
            return $this->cancelarMeu($id);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
