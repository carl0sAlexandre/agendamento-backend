<?php
namespace Projeto\Controller;
use core\http\Response;
use Projeto\Model\LoginModel;

class LoginController extends LoginModel
{
    public function login($params)
    {
        try {
            return $this->logar($params);
        } catch (\core\http\HttpException $th) {
            return Response::erro($th);
        } catch (\Throwable $th) {
            return Response::notAcceptable($th);
        }
    }
    public function logout()
    {
        try {
            return $this->deslogar();
        } catch (\Throwable $th) {
            return Response::badRequest($th);
        }
    }
    public function me()
    {
        try {
            return $this->usuarioLogado();
        } catch (\Throwable $th) {
            return Response::badRequest($th);
        }
    }
}
