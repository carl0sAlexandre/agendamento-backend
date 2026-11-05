<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\ServicoModel;

class ServicoController extends ServicoModel
{
    public function index($query)
    {
        try {
            return $this->listarServicos($query);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function show($id, $query)
    {
        try {
            return $this->detalheServico($id);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function store($params)
    {
        try {
            return Response::created($this->criarServico($params));
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function update($id, $params)
    {
        try {
            return $this->atualizarServico($id, $params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
