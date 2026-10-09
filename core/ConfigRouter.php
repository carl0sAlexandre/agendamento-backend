<?php

namespace core;

use core\http\Response;

abstract class ConfigRouter
{
    public $routes = [];

    protected function addNewRoute($route, $method, $controller, $functionController, $middleware = null, $boAdm = false)
    {
        $this->routes[] = [
            "route" => $route,
            "method" => $method,
            "controller" => $controller,
            "functionController" => $functionController,
            "middleware" => $middleware,
            "boAdm" => $boAdm
        ];
    }

    public function execute($method, $uri)
    {
        try {
            $path = parse_url($uri, PHP_URL_PATH) ?? '/';
            $url = explode('/', $path);
            $params = [];
            foreach ($this->routes as $route) {
                $routeParts = explode('/', $route['route']);
                if ($method != $route['method'] || ($url[1] ?? '') != $routeParts[0]) {
                    continue;
                }
                if (isset($url[2]) && $url[2] !== '') {
                    $params[] = $url[2];
                }
                if ($route['middleware']) {
                    $middleware = new $route['middleware'];
                    $isPermited = $middleware->verify($route['boAdm']);
                    if ($isPermited === 'forbidden') {
                        return $this->showResponse(Response::forbidden());
                    }
                    if ($isPermited !== true) {
                        return $this->showResponse(Response::unauthorized());
                    }
                }
                $controller = new $route["controller"]();
                $requestBody = json_decode(file_get_contents('php://input'), true);

                $hasFile = TratamentoImagem::hasFile($_FILES);
                if ($hasFile) {
                    $requestBody = $_POST;
                }

                if ('GET' == $method && count($params)) {
                    $response =  call_user_func_array([$controller, $route['functionController']], [current($params)],);
                }
                if ('PUT' == $method) {
                    $response =  call_user_func_array([$controller, $route['functionController']], [current($params), $requestBody]);
                }
                if ('POST' == $method) {
                    $response =  call_user_func_array([$controller, $route['functionController']], [$requestBody]);
                }
                if ('DELETE' == $method && count($params)) {
                    $response =  call_user_func_array([$controller, $route['functionController']], [current($params)]);
                }
                if ('GET' == $method && !count($params)) {
                    $response =  call_user_func_array([$controller, $route['functionController']], [$requestBody]);
                }
                return $this->showResponse($response ?? Response::notFound());
            }
            return $this->showResponse(Response::notFound());
        } catch (\Throwable $th) {
            return $this->showResponse(Response::badRequest($th));
        }
    }

    private function showResponse($response)
    {
        return print json_encode($response);
    }
}
