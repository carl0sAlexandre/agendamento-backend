<?php

namespace Library;

use core\Env;
use PDO;

class ConnectBd
{
  private static $pdo = null;

  public function conexao()
  {
    if (self::$pdo === null) {
      $dsn = sprintf(
        'pgsql:host=%s;port=%s;dbname=%s',
        Env::get('DB_HOST', 'localhost'),
        Env::get('DB_PORT', '5432'),
        Env::get('DB_NAME', 'agendamento_db')
      );
      self::$pdo = new PDO($dsn, Env::get('DB_USER', 'postgres'), Env::get('DB_PASSWORD', ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      ]);
    }
    return self::$pdo;
  }
}
