<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\AtendimentoModel;

class AtendimentoController extends AtendimentoModel
{
    public function index($query)
    {
        try {
            return $this->listarAtendimentos($query);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function show($id, $query)
    {
        try {
            return $this->detalheAtendimento($id);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function status($id, $params)
    {
        try {
            return $this->statusAtendimento($id, $params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function observacoes($id, $params)
    {
        try {
            return $this->observacoesAtendimento($id, $params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function resumo($query)
    {
        try {
            return $this->resumoAtendimentos($query);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function clientes($query)
    {
        try {
            return $this->clientesAtendidos($query);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
