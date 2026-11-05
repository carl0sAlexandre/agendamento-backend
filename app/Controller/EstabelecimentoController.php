<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\EstabelecimentoModel;

class EstabelecimentoController extends EstabelecimentoModel
{
    public function index($query)
    {
        try {
            return $this->explorar($query);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function show($id, $query)
    {
        try {
            return $this->detalhePublico($id);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function meu($query)
    {
        try {
            return $this->meuEstabelecimento();
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function atualizar($params)
    {
        try {
            return $this->configurar($params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function permissoesProfissional($query)
    {
        try {
            return $this->permissoes();
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function salvarPermissoesProfissional($params)
    {
        try {
            return $this->salvarPermissoes($params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function foto($params)
    {
        try {
            return $this->enviarFoto();
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function removerFoto($params)
    {
        try {
            return $this->removerFotoEstabelecimento();
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
