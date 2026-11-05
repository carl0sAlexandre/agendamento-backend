<?php

namespace Library;

class Select extends ConnectBd
{
    public function select($table, $where = '', $columns = "*",$join = "")
    {
        $sql = "SELECT {$columns} FROM {$table}";
        if ($where !== '' && $join === '') {
            $sql .= " WHERE {$where}";
        }
        if ($join !== '') {
            $sql .= " join {$join} WHERE {$where}";
        }

        return $sql;
    }
}
