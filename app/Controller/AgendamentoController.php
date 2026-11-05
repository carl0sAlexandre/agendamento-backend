<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\AgendamentoModel;

class AgendamentoController extends AgendamentoModel
{
    public function index($query)
    {
        try {
            return $this->listarAgendamentos($query);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function show($id, $query)
    {
        try {
            return $this->detalheAgendamento($id);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function store($params)
    {
        try {
            return Response::created($this->novoAgendamento($params));
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function update($id, $params)
    {
        try {
            return $this->remarcarAgendamento($id, $params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function status($id, $params)
    {
        try {
            return $this->statusAgendamento($id, $params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
