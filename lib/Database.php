<?php

class Database
{
    private $link;
    private $stmt;
    public $lastError = '';

    public function __construct(?array $config = null)
    {
        $host = $config['host'] ?? DB_HOST;
        $user = $config['user'] ?? DB_USER;
        $pass = array_key_exists('pass', $config ?? []) ? $config['pass'] : DB_PASS;
        $name = trim((string) ($config['name'] ?? ''));
        if ($name === '') {
            throw new RuntimeException('Database name is required');
        }
        $dsn = 'mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4';
        try {
            $this->link = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => true,
            ]);
        } catch (PDOException $e) {
            if (!empty($config['quiet'])) {
                throw new RuntimeException('Unable to connect to database ' . $name);
            }
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status'  => 'error',
                'message' => 'Unable to connect to database ' . $name,
                'data'    => [],
            ]);
            exit;
        }
    }

    public function query($sql)
    {
        $this->stmt = $this->link->prepare($sql);
        return $this->stmt;
    }

    public function bind($param, $value, $type = null)
    {
        if ($type === null) {
            $type = $this->paramType($value);
        }
        $this->stmt->bindValue($param, $value, $type);
    }

    public function execute(): bool
    {
        try {
            return $this->stmt->execute();
        } catch (PDOException $e) {
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    public function stmt_fetch()
    {
        return $this->stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function stmt_fetch_all()
    {
        return $this->stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function insert($table, array $variables): bool
    {
        $this->lastError = '';
        if ($variables === []) {
            return false;
        }
        $cols = array_keys($variables);
        $colList = '`' . implode('`, `', $cols) . '`';
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $sql = "INSERT INTO `{$table}` ({$colList}) VALUES ({$placeholders})";
        try {
            $stmt = $this->link->prepare($sql);
            $i = 1;
            foreach ($variables as $value) {
                $stmt->bindValue($i, $value, $this->paramType($value));
                $i++;
            }
            return $stmt->execute();
        } catch (PDOException $e) {
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    public function update($table, array $variables, array $where): bool
    {
        $this->lastError = '';
        if ($variables === [] || $where === []) {
            return false;
        }
        $set = [];
        foreach (array_keys($variables) as $i => $col) {
            $set[] = "`{$col}` = :s{$i}";
        }
        $w = [];
        foreach (array_keys($where) as $i => $col) {
            $w[] = "`{$col}` = :w{$i}";
        }
        $sql = "UPDATE `{$table}` SET " . implode(', ', $set) . ' WHERE ' . implode(' AND ', $w);
        try {
            $stmt = $this->link->prepare($sql);
            $i = 0;
            foreach ($variables as $value) {
                $stmt->bindValue(':s' . $i, $value, $this->paramType($value));
                $i++;
            }
            $i = 0;
            foreach ($where as $value) {
                $stmt->bindValue(':w' . $i, $value, $this->paramType($value));
                $i++;
            }
            return $stmt->execute();
        } catch (PDOException $e) {
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    public function delete($table, array $where): bool
    {
        $this->lastError = '';
        if ($where === []) {
            return false;
        }
        $w = [];
        foreach (array_keys($where) as $col) {
            $w[] = "`{$col}` = :where_{$col}";
        }
        $sql = "DELETE FROM `{$table}` WHERE " . implode(' AND ', $w);
        try {
            $stmt = $this->link->prepare($sql);
            foreach ($where as $col => $value) {
                $stmt->bindValue(':where_' . $col, $value, $this->paramType($value));
            }
            $ok = $stmt->execute();
            return $ok && $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    public function lastid(): string
    {
        return (string) $this->link->lastInsertId();
    }

    private function paramType($value): int
    {
        if ($value === null) {
            return PDO::PARAM_NULL;
        }
        if (is_int($value)) {
            return PDO::PARAM_INT;
        }
        if (is_bool($value)) {
            return PDO::PARAM_BOOL;
        }
        return PDO::PARAM_STR;
    }
}
