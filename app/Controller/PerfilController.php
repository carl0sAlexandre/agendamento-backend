<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\PerfilModel;

class PerfilController extends PerfilModel
{
    public function atualizar($params)
    {
        try {
            return $this->atualizarPerfil($params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function senha($params)
    {
        try {
            return $this->alterarSenha($params);
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function exportar($query)
    {
        try {
            return $this->exportarDados();
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function excluir($params)
    {
        try {
            return $this->excluirConta($params);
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
            return $this->removerMinhaFoto();
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }
}
