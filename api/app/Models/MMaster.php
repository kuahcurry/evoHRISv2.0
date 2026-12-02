<?php

namespace App\Models;

use CodeIgniter\Model;

class MMaster extends Model
{
    /**
     * Get all active records for a table (filters out soft-deleted if column exists)
     */
    public function getData(array $tableConf): array
    {
        $table = $tableConf['table'];
        $builder = $this->db->table($table);

        if (!empty($tableConf['join'])) {
            if (!empty($tableConf['join']['select'])) {
                $builder->select($tableConf['join']['select']);
            }
            $builder->join($tableConf['join']['table'], $tableConf['join']['on'], 'left');
        }

        // Check for soft delete flags
        $query = $this->db->query("SHOW COLUMNS FROM `{$table}` WHERE `Field` IN ('status', 'status_hapus', 'is_deleted')");
        $cols = $query->getResultArray();
        if (!empty($cols)) {
            $fieldNames = array_column($cols, 'Field');
            if (in_array('status_hapus', $fieldNames)) {
                $builder->where("{$table}.status_hapus", 0);
            }
            if (in_array('status', $fieldNames)) {
                $builder->where("{$table}.status", 1);
            }
            if (in_array('is_deleted', $fieldNames)) {
                $builder->where("{$table}.is_deleted", 0);
            }
        }

        $builder->orderBy("{$table}.{$tableConf['primary_key']}", 'ASC');
        return $builder->get()->getResultArray();
    }

    /**
     * Get single record by primary key
     */
    public function getById(array $tableConf, $id): ?array
    {
        $builder = $this->db->table($tableConf['table']);
        $builder->where($tableConf['primary_key'], $id);
        $result = $builder->get()->getRowArray();
        return $result ?: null;
    }

    /**
     * Determine if a column is AUTO_INCREMENT
     */
    protected function isAutoIncrement(string $table, string $pkCol): bool
    {
        $query = $this->db->query("SHOW COLUMNS FROM `{$table}` WHERE `Field` = ?", [$pkCol]);
        $row = $query->getRowArray();
        return $row && strpos($row['Extra'], 'auto_increment') !== false;
    }

    /**
     * Generate next numeric ID for non-auto_increment legacy tables
     */
    public function getNextId(string $table, string $pkCol): int
    {
        $builder = $this->db->table($table);
        $builder->selectMax($pkCol, 'max_id');
        $row = $builder->get()->getRowArray();
        $max = isset($row['max_id']) ? (int) $row['max_id'] : 0;
        return $max + 1;
    }

    /**
     * Insert or update record
     */
    public function saveData(array $tableConf, array $data, $id = null): bool
    {
        $table = $tableConf['table'];
        $pk = $tableConf['primary_key'];
        $allowedFields = $tableConf['fields'] ?? [];

        // Auto-widen legacy narrow VARCHAR columns (e.g. jenjang_pendidikan VARCHAR(10)) if value exceeds limit
        foreach ($data as $col => $val) {
            if ($col === $pk || !in_array($col, $allowedFields, true) || !is_string($val)) {
                continue;
            }
            $valLen = mb_strlen($val, 'UTF-8');
            if ($valLen <= 0) {
                continue;
            }
            $colInfo = $this->db->query("SHOW COLUMNS FROM `{$table}` WHERE `Field` = ?", [$col])->getRowArray();
            if ($colInfo && preg_match('/^varchar\((\d+)\)$/i', (string)($colInfo['Type'] ?? ''), $m)) {
                $maxLen = (int)$m[1];
                if ($valLen > $maxLen) {
                    $newLen = max(100, $valLen);
                    $nullSql = (strtoupper((string)($colInfo['Null'] ?? 'YES')) === 'NO') ? 'NOT NULL' : 'NULL';
                    $defaultSql = ($colInfo['Default'] !== null) ? ' DEFAULT ' . $this->db->escape((string)$colInfo['Default']) : '';
                    $this->db->query("ALTER TABLE `{$table}` MODIFY COLUMN `{$col}` VARCHAR({$newLen}) {$nullSql}{$defaultSql}");
                }
            }
        }

        $builder = $this->db->table($table);

        if (!empty($id)) {
            // Update
            $builder->where($pk, $id);
            return $builder->update($data);
        } else {
            // Insert: Check if manual ID generation is needed
            if (!$this->isAutoIncrement($table, $pk) && !isset($data[$pk])) {
                $data[$pk] = $this->getNextId($table, $pk);
            }
            return $builder->insert($data);
        }
    }

    /**
     * Delete record by primary key (soft delete if status/status_hapus/is_deleted column exists)
     */
    public function deleteData(array $tableConf, $id): bool
    {
        $table = $tableConf['table'];
        $pk = $tableConf['primary_key'];

        // Soft-delete if table has status or status_hapus or is_deleted column
        $query = $this->db->query("SHOW COLUMNS FROM `{$table}` WHERE `Field` IN ('status', 'status_hapus', 'is_deleted')");
        $cols = $query->getResultArray();
        if (!empty($cols)) {
            $fieldNames = array_column($cols, 'Field');
            if (in_array('status_hapus', $fieldNames)) {
                $builder = $this->db->table($table);
                $builder->where($pk, $id);
                return $builder->update(['status_hapus' => 1]);
            }
            if (in_array('status', $fieldNames)) {
                $builder = $this->db->table($table);
                $builder->where($pk, $id);
                return $builder->update(['status' => 0]);
            }
            if (in_array('is_deleted', $fieldNames)) {
                $builder = $this->db->table($table);
                $builder->where($pk, $id);
                return $builder->update(['is_deleted' => 1]);
            }
        }

        // Fallback to permanent delete, or add soft-delete column if blocked by foreign keys
        try {
            $builder = $this->db->table($table);
            $builder->where($pk, $id);
            return $builder->delete();
        } catch (\Throwable $e) {
            $msg = strtolower($e->getMessage());
            if (strpos($msg, 'foreign key') !== false || (int)$e->getCode() === 1451) {
                $this->db->query("ALTER TABLE `{$table}` ADD COLUMN `status_hapus` TINYINT(1) NOT NULL DEFAULT 0");
                $builder = $this->db->table($table);
                $builder->where($pk, $id);
                return $builder->update(['status_hapus' => 1]);
            }
            throw $e;
        }
    }
}
