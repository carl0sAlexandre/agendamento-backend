<?php
namespace core;
use Library\ConnectBd;
use PDO;

class execultarQuery extends ConnectBd
{
    public function executarQuery($query)
    {
        $dados = $this->conexao()->query($query);
        $result = $dados->fetch(PDO::FETCH_ASSOC);
        return $result;
    }
}
