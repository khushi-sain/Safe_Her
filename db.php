<?php
/*
 * Lightweight local database adapter.
 * It keeps the PHP project usable without MySQL/XAMPP and stores data in JSON.
 */

class SafeHerResult
{
    public int $num_rows = 0;
    private array $rows;
    private int $position = 0;

    public function __construct(array $rows)
    {
        $this->rows = array_values($rows);
        $this->num_rows = count($this->rows);
    }

    public function fetch_assoc()
    {
        if (!isset($this->rows[$this->position])) {
            return null;
        }
        return $this->rows[$this->position++];
    }
}

class SafeHerStatement
{
    private SafeHerConnection $conn;
    private string $sql;
    private array $params = [];

    public function __construct(SafeHerConnection $conn, string $sql)
    {
        $this->conn = $conn;
        $this->sql = $sql;
    }

    public function bind_param(string $types, &...$values)
    {
        $this->params = $values;
    }

    public function execute()
    {
        $sql = $this->sql;
        foreach ($this->params as $value) {
            $replacement = "'" . $this->conn->real_escape_string((string)$value) . "'";
            $sql = preg_replace('/\?/', $replacement, $sql, 1);
        }
        return $this->conn->query($sql) !== false;
    }
}

class SafeHerConnection
{
    private string $file;
    private array $data;
    public bool $connect_error = false;

    public function __construct()
    {
        $this->file = __DIR__ . DIRECTORY_SEPARATOR . 'safeher_local.json';
        if (file_exists($this->file)) {
            $decoded = json_decode(file_get_contents($this->file), true);
            $this->data = is_array($decoded) ? $decoded : [];
        } else {
            $this->data = [];
        }

        foreach (['users', 'places', 'reviews', 'legal_applications', 'alerts'] as $table) {
            if (!isset($this->data[$table])) {
                $this->data[$table] = [];
            }
        }

        if (empty($this->data['places'])) {
            $this->data['places'] = [
                ['id' => 1, 'city' => 'Delhi', 'area' => 'Connaught Place', 'place_name' => 'Central Park', 'latitude' => 28.6291, 'longitude' => 77.2185],
                ['id' => 2, 'city' => 'Mumbai', 'area' => 'Marine Lines', 'place_name' => 'Marine Drive', 'latitude' => 18.9440, 'longitude' => 72.8238],
                ['id' => 3, 'city' => 'Bangalore', 'area' => 'Indiranagar', 'place_name' => 'Metro Station', 'latitude' => 12.9719, 'longitude' => 77.6412],
            ];
        }

        if (empty($this->data['reviews'])) {
            $this->data['reviews'] = [
                ['id' => 1, 'user_id' => null, 'place_id' => 1, 'night_safety' => 4, 'lighting' => 4, 'crowd_behavior' => 4, 'security_presence' => 3, 'transport_safety' => 4, 'hygiene' => 4, 'comment' => 'Well-lit and generally busy area.', 'created_at' => date('Y-m-d H:i:s')],
                ['id' => 2, 'user_id' => null, 'place_id' => 2, 'night_safety' => 5, 'lighting' => 5, 'crowd_behavior' => 4, 'security_presence' => 4, 'transport_safety' => 5, 'hygiene' => 4, 'comment' => 'Popular waterfront with good visibility.', 'created_at' => date('Y-m-d H:i:s')],
            ];
        }
        $this->save();
    }

    public function real_escape_string(string $value): string
    {
        return str_replace(["\\", "'", "\0"], ["\\\\", "''", ""], $value);
    }

    private function save(): void
    {
        file_put_contents($this->file, json_encode($this->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function splitValues(string $text): array
    {
        $values = [];
        foreach (str_getcsv($text, ',', "'") as $value) {
            $value = trim($value);
            if (strlen($value) >= 2 && $value[0] === "'" && substr($value, -1) === "'") {
                $value = substr($value, 1, -1);
                $value = str_replace("''", "'", $value);
            }
            $values[] = $value;
        }
        return $values;
    }

    private function getTableFromSql(string $sql): string
    {
        if (preg_match('/\b(?:FROM|INTO|UPDATE)\s+([a-zA-Z_]+)/i', $sql, $match)) {
            return strtolower($match[1]);
        }
        return '';
    }

    private function nextId(string $table): int
    {
        $ids = array_map(fn($row) => (int)($row['id'] ?? 0), $this->data[$table]);
        return empty($ids) ? 1 : max($ids) + 1;
    }

    private function insert(string $sql)
    {
        if (!preg_match('/INSERT\s+INTO\s+([a-zA-Z_]+)\s*\(([^)]+)\)\s*VALUES\s*\((.*)\)/is', $sql, $match)) {
            return false;
        }
        $table = strtolower($match[1]);
        $columns = array_map('trim', explode(',', $match[2]));
        $values = $this->splitValues($match[3]);
        $row = [];
        foreach ($columns as $index => $column) {
            $value = $values[$index] ?? '';
            $row[$column] = $value === 'NULL' ? null : $value;
        }
        if (!isset($row['id'])) {
            $row['id'] = $this->nextId($table);
        }
        if ($table === 'legal_applications') {
            $row['status'] = $row['status'] ?? 'Pending';
            $row['submitted_at'] = $row['submitted_at'] ?? date('Y-m-d H:i:s');
        }
        if ($table === 'alerts') {
            $row['created_at'] = date('Y-m-d H:i:s');
        }
        if ($table === 'reviews' && !isset($row['created_at'])) {
            $row['created_at'] = date('Y-m-d H:i:s');
        }
        $this->data[$table][] = $row;
        $this->save();
        return true;
    }

    private function update(string $sql)
    {
        if (!preg_match('/UPDATE\s+([a-zA-Z_]+)\s+SET\s+(.*?)(?:\s+WHERE\s+(.*))?$/is', $sql, $match)) {
            return false;
        }
        $table = strtolower($match[1]);
        $sets = $match[2];
        $where = $match[3] ?? '';
        foreach (explode(',', $sets) as $set) {
            if (preg_match('/([a-zA-Z_]+)\s*=\s*(.*)/', trim($set), $setMatch)) {
                $column = $setMatch[1];
                $value = trim($setMatch[2]);
                if ($value[0] === "'" && substr($value, -1) === "'") {
                    $value = substr($value, 1, -1);
                }
                foreach ($this->data[$table] as &$row) {
                    if ($this->whereMatches($row, $where)) {
                        $row[$column] = $value;
                    }
                }
                unset($row);
            }
        }
        $this->save();
        return true;
    }

    private function delete(string $sql)
    {
        if (!preg_match('/DELETE\s+FROM\s+([a-zA-Z_]+)(?:\s+WHERE\s+(.*))?/is', $sql, $match)) {
            return false;
        }
        $table = strtolower($match[1]);
        $where = $match[2] ?? '';
        $this->data[$table] = array_values(array_filter(
            $this->data[$table],
            fn($row) => !$this->whereMatches($row, $where)
        ));
        $this->save();
        return true;
    }

    private function whereMatches(array $row, string $where): bool
    {
        if (trim($where) === '') {
            return true;
        }
        $where = preg_replace('/\b[a-zA-Z_]+\./', '', $where);
        if (preg_match('/^([a-zA-Z_]+)\s*=\s*(.+)$/', trim($where), $exactMatch)) {
            $column = $exactMatch[1];
            $value = trim($exactMatch[2]);
            if (strlen($value) >= 2 && $value[0] === "'" && substr($value, -1) === "'") {
                $value = substr($value, 1, -1);
                $value = str_replace("''", "'", $value);
            }
            return (string)($row[$column] ?? '') === (string)$value;
        }
        if (preg_match('/([a-zA-Z_]+)\s*=\s*(?:\'([^\']*)\'|([0-9.]+))/', $where, $match)) {
            $column = $match[1];
            $value = $match[2] !== '' ? $match[2] : ($match[3] ?? '');
            return (string)($row[$column] ?? '') === (string)$value;
        }
        if (preg_match('/([a-zA-Z_]+)\s+IS\s+NOT\s+NULL/i', $where, $match)) {
            return isset($row[$match[1]]) && $row[$match[1]] !== null;
        }
        return true;
    }

    private function resolveField(array $row, string $field, string $primaryTable): string
    {
        $field = trim($field);
        $field = preg_replace('/\s+as\s+\w+/i', '', $field);
        if (strpos($field, '.') !== false) {
            [$alias, $name] = explode('.', $field, 2);
            $map = ['r' => 'reviews', 'p' => 'places', 'u' => 'users'];
            if (($map[$alias] ?? '') === $primaryTable) {
                return (string)($row[$name] ?? '');
            }
        }
        return (string)($row[$field] ?? '');
    }

    private function select(string $sql)
    {
        $table = $this->getTableFromSql($sql);
        $rows = $this->data[$table] ?? [];

        if ($table === 'users' && preg_match('/WHERE\s+email\s*=\s*\'([^\']*)\'/i', $sql, $emailMatch)) {
            $email = str_replace("''", "'", $emailMatch[1]);
            $rows = array_values(array_filter(
                $rows,
                fn($row) => strcasecmp((string)($row['email'] ?? ''), $email) === 0
            ));
            return new SafeHerResult($rows);
        }

        if (preg_match('/\bCOUNT\s*\(\s*DISTINCT\s+([a-zA-Z_.]+)\s*\)/i', $sql, $match)) {
            $field = str_replace('r.', '', $match[1]);
            $values = array_unique(array_map(fn($row) => $row[$field] ?? null, $rows));
            return new SafeHerResult([['count' => count(array_filter($values, fn($value) => $value !== null))]]);
        }
        if (preg_match('/\bCOUNT\s*\(\s*\*\s*\)/i', $sql)) {
            $count = count($rows);
            if (preg_match('/\bWHERE\s+(.*?)(?:\bORDER\b|\bLIMIT\b|$)/is', $sql, $whereMatch)) {
                $count = count(array_filter($rows, fn($row) => $this->whereMatches($row, $whereMatch[1])));
            }
            return new SafeHerResult([['count' => $count]]);
        }

        if (preg_match('/\bWHERE\s+(.*?)(?:\bORDER\b|\bLIMIT\b|$)/is', $sql, $whereMatch)) {
            $rows = array_values(array_filter($rows, fn($row) => $this->whereMatches($row, $whereMatch[1])));
        }

        if (stripos($sql, ' JOIN ') !== false) {
            $joined = [];
            foreach ($rows as $row) {
                $place = null;
                $user = null;
                foreach ($this->data['places'] as $placeRow) {
                    if ((string)$placeRow['id'] === (string)($row['place_id'] ?? '')) {
                        $place = $placeRow;
                        break;
                    }
                }
                foreach ($this->data['users'] as $userRow) {
                    if ((string)$userRow['id'] === (string)($row['user_id'] ?? '')) {
                        $user = $userRow;
                        break;
                    }
                }
                $merged = $row;
                if ($place) {
                    foreach ($place as $key => $value) {
                        $merged['place_' . $key] = $value;
                        $merged[$key] = $merged[$key] ?? $value;
                    }
                }
                if ($user) {
                    foreach ($user as $key => $value) {
                        $merged['user_' . $key] = $value;
                    }
                    $merged['user_name'] = $user['name'] ?? '';
                    $merged['email'] = $user['email'] ?? '';
                }
                $joined[] = $merged;
            }
            $rows = $joined;
        }

        if (preg_match('/ORDER\s+BY\s+(.*?)(?:\s+LIMIT\s+\d+)?$/is', $sql, $orderMatch)) {
            $order = trim($orderMatch[1]);
            $orderFields = array_map('trim', explode(',', $order));
            usort($rows, function ($a, $b) use ($orderFields) {
                foreach ($orderFields as $field) {
                    $descending = stripos($field, ' DESC') !== false;
                    $field = preg_replace('/\s+(ASC|DESC)$/i', '', $field);
                    $field = preg_replace('/^[a-z]+\./', '', $field);
                    $left = (string)($a[$field] ?? '');
                    $right = (string)($b[$field] ?? '');
                    $cmp = strcmp($left, $right);
                    if ($cmp !== 0) {
                        return $descending ? -$cmp : $cmp;
                    }
                }
                return 0;
            });
        }

        if (preg_match('/LIMIT\s+(\d+)/i', $sql, $limitMatch)) {
            $rows = array_slice($rows, 0, (int)$limitMatch[1]);
        }

        if (preg_match('/SELECT\s+(.*?)\s+FROM/is', $sql, $selectMatch)) {
            $projection = $selectMatch[1];
            if (trim($projection) !== '*' && stripos($projection, 'JOIN') === false) {
                $fields = array_map('trim', explode(',', $projection));
                $projected = [];
                foreach ($rows as $row) {
                    $newRow = [];
                    foreach ($fields as $field) {
                        if (preg_match('/(.+?)\s+as\s+([a-zA-Z_]+)/i', $field, $aliasMatch)) {
                            $source = trim($aliasMatch[1]);
                            $alias = $aliasMatch[2];
                            $source = preg_replace('/^[a-z]+\./', '', $source);
                            $newRow[$alias] = $row[$source] ?? '';
                        } else {
                            $source = preg_replace('/^[a-z]+\./', '', $field);
                            $newRow[$source] = $row[$source] ?? '';
                        }
                    }
                    $projected[] = $newRow;
                }
                $rows = $projected;
            }
        }

        return new SafeHerResult($rows);
    }

    public function query(string $sql)
    {
        $sql = trim(preg_replace('/\s+/', ' ', $sql));
        if (stripos($sql, 'INSERT INTO') === 0) {
            return $this->insert($sql) ? new SafeHerResult([]) : false;
        }
        if (stripos($sql, 'UPDATE') === 0) {
            return $this->update($sql) ? new SafeHerResult([]) : false;
        }
        if (stripos($sql, 'DELETE') === 0) {
            return $this->delete($sql) ? new SafeHerResult([]) : false;
        }
        if (stripos($sql, 'SELECT') === 0) {
            return $this->select($sql);
        }
        return false;
    }

    public function prepare(string $sql)
    {
        return new SafeHerStatement($this, $sql);
    }
}

$conn = new SafeHerConnection();
