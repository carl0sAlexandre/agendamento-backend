<?php

namespace core;

use core\http\Response;

abstract class ConfigRouter
{
    public $routes = [];

    protected function addNewRoute($route, $method, $controller, $functionController, $middleware = null, $boAdm = false, $permissao = null)
    {
        $this->routes[] = [
            "route" => $route,
            "method" => $method,
            "controller" => $controller,
            "functionController" => $functionController,
            "middleware" => $middleware,
            "boAdm" => $boAdm,
            "permissao" => $permissao
        ];
    }

    public function execute($method, $uri)
    {
        try {
            $path = parse_url($uri, PHP_URL_PATH) ?? '/';
            $url = array_values(array_filter(explode('/', $path), fn($parte) => $parte !== ''));
            foreach ($this->routes as $route) {
                if ($method != $route['method']) {
                    continue;
                }
                $params = $this->match(explode('/', $route['route']), $url);
                if ($params === null) {
                    continue;
                }
                if ($route['middleware']) {
                    $middleware = new $route['middleware'];
                    $isPermited = $middleware->verify($route['boAdm'], $route['permissao']);
                    if ($isPermited === 'forbidden') {
                        return $this->showResponse(Response::forbidden());
                    }
                    if ($isPermited !== true) {
                        return $this->showResponse(Response::unauthorized());
                    }
                }
                $controller = new $route["controller"]();
                $requestBody = json_decode(file_get_contents('php://input'), true);
                if (!is_array($requestBody)) {
                    $requestBody = [];
                }

                $hasFile = TratamentoImagem::hasFile($_FILES);
                if ($hasFile) {
                    $requestBody = $_POST;
                }

                if ('GET' == $method) {
                    $response =  call_user_func_array([$controller, $route['functionController']], [...$params, $_GET]);
                }
                if ('PUT' == $method || 'POST' == $method || 'DELETE' == $method) {
                    $response =  call_user_func_array([$controller, $route['functionController']], [...$params, $requestBody ?? []]);
                }
                return $this->showResponse($response ?? Response::notFound());
            }
            return $this->showResponse(Response::notFound());
        } catch (\Throwable $th) {
            return $this->showResponse(Response::erro($th));
        }
    }

    private function match(array $routeParts, array $url): ?array
    {
        if (count($routeParts) !== count($url)) {
            return null;
        }
        $params = [];
        foreach ($routeParts as $i => $parte) {
            if (preg_match('/^\{\w+\}$/', $parte)) {
                $params[] = urldecode($url[$i]);
                continue;
            }
            if ($parte !== $url[$i]) {
                return null;
            }
        }
        return $params;
    }

    private function showResponse($response)
    {
        return print json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }
}
