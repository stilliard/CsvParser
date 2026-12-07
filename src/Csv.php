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

    public function appendRow($row)
    {
        $this->data[] = $row;
    }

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

    public function filterRows($callback)
    {
        $this->data = array_filter($this->data, $callback);
    }

    /**
     * Add a column to the end of every row that doesn't already have it
     */
    public function addColumn($column, $default='')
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
     * Remove a row by its key (as returned by getData()/toArray())
     */
    public function removeRowByIndex($index)
    {
        unset($this->data[$index]);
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
        foreach (array_keys($columns) as $column) {
            if (! $this->columnExists($column)) {
                throw new Exception('Column does not exist');
            }
        }
        $order = array_values(array_diff($this->getKeys(), array_keys($columns)));
        asort($columns);
        foreach ($columns as $column => $index) {
            array_splice($order, $index, 0, [$column]);
        }
        $this->reKey($order);
    }

    /**
     * Sort rows by a column, 'asc' or 'desc'
     */
    public function reorderRowsByColumn($column, $type='asc')
    {
        $this->sortRows([[$column, $type]]);
    }

    /**
     * Sort rows by several columns, e.g. ['name', 'id' => 'desc'] (name ascending, then id descending).
     * Numeric values sort before text, numbers compare as numbers and text as strings. Equal rows keep their order.
     */
    public function reorderRowsByColumns(array $columns)
    {
        $sorts = [];
        foreach ($columns as $column => $type) {
            // list shorthand ['name'] means ascending; numeric column names (e.g. 2024 => 'desc') become int keys, so check the value
            $isDirection = is_string($type) && in_array(strtolower($type), ['asc', 'desc'], true);
            $sorts[] = is_int($column) && ! $isDirection ? [$type, 'asc'] : [$column, $type];
        }
        $this->sortRows($sorts);
    }

    /**
     * @param array $sorts list of [column, 'asc'|'desc'] pairs
     */
    protected function sortRows(array $sorts)
    {
        foreach ($sorts as $i => list($column, $type)) {
            $type = is_string($type) ? strtolower($type) : $type;
            if ($type !== 'asc' && $type !== 'desc') {
                throw new Exception('Invalid sort direction ' . var_export($type, true) . ", must be 'asc' or 'desc'");
            }
            $sorts[$i][1] = $type === 'desc' ? -1 : 1;
        }

        // sort positions rather than rows, using position as the tie-break (usort isn't stable before PHP 8)
        $rows = array_values($this->data);
        $positions = array_keys($rows);
        usort($positions, function ($a, $b) use ($rows, $sorts) {
            foreach ($sorts as list($column, $direction)) {
                $x = $rows[$a][$column] ?? '';
                $y = $rows[$b][$column] ?? '';
                $xNumeric = is_numeric($x);
                $yNumeric = is_numeric($y);
                if ($xNumeric && $yNumeric) {
                    $cmp = $x <=> $y;
                } elseif ($xNumeric !== $yNumeric) {
                    $cmp = $xNumeric ? -1 : 1; // numbers before text, so mixed columns sort consistently
                } else {
                    $cmp = strcmp((string) $x, (string) $y);
                }
                if ($cmp !== 0) {
                    return $cmp * $direction;
                }
            }
            return $a <=> $b;
        });
        $this->data = array_map(function ($i) use ($rows) {
            return $rows[$i];
        }, $positions);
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
