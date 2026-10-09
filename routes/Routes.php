<?php

namespace Routes;
use core\ConfigRouter;
use Projeto\Controller\LoginController;
use Projeto\middleware\Jwt;


class Routes extends ConfigRouter
{
   public function __construct()
   {
      $this->addNewRoute("Login","POST",LoginController::class,'login',null,false);
      $this->addNewRoute("Logout","POST",LoginController::class,'logout',Jwt::class,false);
      $this->addNewRoute("Me","GET",LoginController::class,'me',Jwt::class,false);
   }
}
