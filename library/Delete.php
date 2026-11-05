<?php

namespace Library;

class Delete extends ConnectBd
{
    public function delete($table,$where = '')
    {
        $sql = "DELETE FROM {$table} ";
        if ($where) {
            $sql .= "WHERE {$where}";
        }
        return $sql;
    }
}
