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
      // Datas e horários da agenda são locais: localtimestamp passa a ser o horário de Brasília
      self::$pdo->exec("SET TIME ZONE " . self::$pdo->quote(Env::get('APP_TIMEZONE', 'America/Sao_Paulo')));
    }
    return self::$pdo;
  }

  /**
   * Executa $fn dentro de uma transação. Se já houver uma aberta (operação
   * composta, ex.: cadastrar negócio = usuário + estabelecimento), apenas
   * participa dela, e o commit fica com quem a abriu.
   */
  public function transacao(callable $fn)
  {
    $pdo = $this->conexao();
    if ($pdo->inTransaction()) {
      return $fn($pdo);
    }
    $pdo->beginTransaction();
    try {
      $resultado = $fn($pdo);
      $pdo->commit();
      return $resultado;
    } catch (\Throwable $th) {
      $pdo->rollBack();
      throw $th;
    }
  }
}
