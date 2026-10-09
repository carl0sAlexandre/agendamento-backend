<?php

namespace Library;

class Insert extends ConnectBd
{
    public function insert($table,$values,$returning = 'returning id')
    {
       
        $arrayComAspas = array_map(function($valor) {
            return "'{$valor}'";
        }, $values);
        $columns = implode(",",array_keys($values));
        $values = implode(",", array_values($arrayComAspas));
        $sql = "INSERT INTO {$table} ({$columns}) VALUES ({$values}) {$returning} ";
        return $sql;
    }
}