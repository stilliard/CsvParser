<?php

namespace CsvParser;

class Csv
{
    protected $data;

    public function __construct($array)
    {
        $this->data = $array ?? [];
    }

    public function getData()
    {
        return $this->data;
    }

    public function getRowCount()
    {
        return count($this->data);
    }

    public function first()
    {
        return current($this->data);
    }

    public function getKeys()
    {
        return array_keys($this->first() ?: []);
    }

    /**
     * ->reKey allows you to reorganise the keys if they may be out of order as when we write to csv we do it in the order given
     * e.g. if you build up an array, adding new columns/keys as you go down the multi levels, so long as you push them into the keys passed here or leave blank and use the first row
     */
    public function reKey($keys = null)
    {
        if (! $keys) {
            $keys = $this->getKeys();
        }
        if (empty($keys) || empty($this->data)) {
            return;
        }
        $template = array_map(function () { return ''; }, array_flip($keys));
        $this->mapRows(function ($row) use ($template) {
            return array_replace($template, $row);
        });
    }

    /**
     * Add a row to the end
     */
    public function appendRow($row)
    {
        $this->data[] = $row;
    }

    /**
     * Add a row to the start
     */
    public function prependRow($row)
    {
        array_unshift($this->data, $row);
    }

    public function columnExists($column)
    {
        $first = $this->first();
        return is_array($first) && array_key_exists($column, $first);
    }

    public function mapColumn($column, $callback)
    {
        if ( ! $this->columnExists($column)) {
            throw new Exception('Column does not exist');
        }
        foreach ($this->data as $i => $row) {
            $this->data[$i][$column] = $callback($row[$column]);
        }
    }

    public function mapRows($callback)
    {
        $this->data = array_map($callback, $this->data);
    }

    /**
     * Keep only rows the callback returns true for (rows are re-indexed from 0)
     */
    public function filterRows($callback)
    {
        $this->data = array_values(array_filter($this->data, $callback));
    }

    /**
     * Add a column to the end of every row that doesn't already have it
     */
    public function addColumn($column, $default = '')
    {
        foreach ($this->data as $i => $row) {
            if (! array_key_exists($column, $row)) {
                $this->data[$i][$column] = $default;
            }
        }
    }

    public function removeColumn($column)
    {
        foreach ($this->data as $i => $row) {
            unset($this->data[$i][$column]);
        }
    }

    /**
     * Remove the row at the given position (0 = first row)
     */
    public function removeRowByIndex($index)
    {
        array_splice($this->data, $index, 1);
    }

    /**
     * Remove every row where $column equals $value (compared as strings, so 22 matches "22")
     */
    public function removeRow($column, $value)
    {
        $this->removeRows([$column => $value]);
    }

    /**
     * Remove every row matching all of the given column => value criteria
     */
    public function removeRows(array $criteria)
    {
        $this->filterRows(function ($row) use ($criteria) {
            foreach ($criteria as $column => $value) {
                if (! array_key_exists($column, $row) || (string) $row[$column] !== (string) $value) {
                    return true;
                }
            }
            return false;
        });
    }

    /**
     * Move a column to the given position (0 = first column)
     */
    public function reorderColumn($column, $index)
    {
        $this->reorderColumns([$column => $index]);
    }

    /**
     * Move several columns, e.g. ['colname1' => 0, 'colname2' => 4]; other columns keep their relative order
     */
    public function reorderColumns(array $columns)
    {
        $order = array_values(array_diff($this->getKeys(), array_keys($columns)));
        asort($columns);
        foreach ($columns as $column => $index) {
            array_splice($order, $index, 0, [$column]);
        }

        $this->mapRows(function ($row) use ($order) {
            $sorted = [];
            foreach ($order as $column) {
                if (array_key_exists($column, $row)) {
                    $sorted[$column] = $row[$column];
                }
            }
            // keep any columns not in the first row at the end
            return $sorted + $row;
        });
    }

    /**
     * Sort rows by a column, 'asc' or 'desc'
     */
    public function reorderRowsByColumn($column, $type = 'asc')
    {
        $this->reorderRowsByColumns([$column => $type]);
    }

    /**
     * Sort rows by several columns, e.g. ['name', 'id' => 'desc'] (sorts by name asc, then id desc).
     * Numeric values compare as numbers, everything else as strings. The sort is stable.
     */
    public function reorderRowsByColumns(array $columns)
    {
        $sorts = [];
        foreach ($columns as $column => $type) {
            if (is_int($column)) {
                $column = $type;
                $type = 'asc';
            }
            $type = is_string($type) ? strtolower($type) : $type;
            if ($type !== 'asc' && $type !== 'desc') {
                throw new Exception('Invalid sort direction ' . var_export($type, true) . ", must be 'asc' or 'desc'");
            }
            $sorts[$column] = $type === 'desc' ? -1 : 1;
        }

        // tag rows with their position so ties keep their order (usort is not stable before PHP 8)
        $rows = [];
        foreach (array_values($this->data) as $i => $row) {
            $rows[] = [$i, $row];
        }
        usort($rows, function ($a, $b) use ($sorts) {
            foreach ($sorts as $column => $direction) {
                $x = $a[1][$column] ?? '';
                $y = $b[1][$column] ?? '';
                $cmp = is_numeric($x) && is_numeric($y) ? $x <=> $y : strcmp((string) $x, (string) $y);
                if ($cmp !== 0) {
                    return $cmp * $direction;
                }
            }
            return $a[0] <=> $b[0];
        });
        $this->data = array_column($rows, 1);
    }

    public function removeDuplicates($column)
    {
        // keyed lookup: strict string comparison (so '1' and '01' differ) and O(1) per row
        $seen = array();
        $this->filterRows(function ($row) use ($column, &$seen) {
            $key = (string) $row[$column];
            if (isset($seen[$key])) {
                return false;
            }
            $seen[$key] = true;
            return true;
        });
    }

    public function removeBlanks($column)
    {
        $this->filterRows(function ($row) use ($column) {
            if ( ! isset($row[$column]) || trim($row[$column])==='') {
                return false;
            }
            return true;
        });
    }
}
