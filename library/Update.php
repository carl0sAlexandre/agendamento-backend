<?php

namespace Library;

class Update extends ConnectBd
{
    public function update($table, $columns, $WHERE)
    {
        $array = array_map(function($valor) {
            return "'{$valor}'";
        }, $columns);
        $values = implode(",", array_values($array));
        $column = '';
        $count = 0;
        foreach($columns as $key => $values){
            if($count == 0){
                $column =  "{$key}  =  '{$values}'";
            };
            if($count > 0){
                $column = "{$column}, {$key}  =  '{$values}'";
            }
            $count++;
        }
        $sql = "UPDATE {$table} SET {$column} WHERE {$WHERE} ";
        return $sql;
    }
}
