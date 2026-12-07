<?php

class CsvTest extends PHPUnit_Framework_TestCase
{
    public function setUp() : void
    {
        $this->string = "id,name\n1,Bob\n2,Bill";
        $this->parser = new \CsvParser\Parser();
        $this->csv = $this->parser->fromString($this->string);
    }

    public function testAppendRow()
    {
        $actual = $this->parser->toArray($this->csv);
        $expected = array(array('id'=>1, 'name'=>'Bob'),array('id'=>2, 'name'=>'Bill'));
        $this->assertEquals($expected, $actual);

        $this->csv->appendRow(array('id'=>3, 'name'=>'Ben'));
        $actual = $this->parser->toArray($this->csv);
        $expected = array(array('id'=>1, 'name'=>'Bob'),array('id'=>2, 'name'=>'Bill'),array('id'=>3, 'name'=>'Ben'));
        $this->assertEquals($expected, $actual);
    }

    public function testPrependRow()
    {
        $this->string = "id,name\n1,Bob\n2,Bill";
        $this->parser = new \CsvParser\Parser();
        $this->csv = $this->parser->fromString($this->string);

        $this->csv->prependRow(array('id'=>3, 'name'=>'Ben'));
        $actual = $this->parser->toArray($this->csv);
        $expected = array(array('id'=>3, 'name'=>'Ben'),array('id'=>1, 'name'=>'Bob'),array('id'=>2, 'name'=>'Bill'));
        $this->assertEquals($expected, $actual);
    }

    public function testGetRowCount()
    {
        $this->string = "id,name\n1,Bob\n2,Bill";
        $this->parser = new \CsvParser\Parser();
        $this->csv = $this->parser->fromString($this->string);

        $this->assertEquals(2, $this->csv->getRowCount());

        $this->csv->appendRow(array('id'=>3, 'name'=>'Ben'));
        $this->assertEquals(3, $this->csv->getRowCount());

        $this->csv->prependRow(array('id'=>77, 'name'=>'Benji'));
        $this->assertEquals(4, $this->csv->getRowCount());
    }

    public function testColumnExists()
    {
        $this->string = "id,name\n1,Bob\n2,Bill";
        $this->parser = new \CsvParser\Parser();
        $this->csv = $this->parser->fromString($this->string);

        $this->assertTrue($this->csv->columnExists('name'));
        $this->assertFalse($this->csv->columnExists('somethingelse'));
    }

    public function testMapColumn()
    {
        $this->csv->mapColumn('name', function ($val) {
            return 'Sir ' . $val;
        });
        $actual = $this->parser->toArray($this->csv);
        $expected = array(array('id'=>1, 'name'=>'Sir Bob'),array('id'=>2, 'name'=>'Sir Bill'));
        $this->assertEquals($expected, $actual);
    }

    public function testMapRows()
    {
        $this->csv->mapRows(function ($row) {
            $row['codename'] = base64_encode($row['id']);
            return $row;
        });
        $actual = $this->parser->toArray($this->csv);
        $expected = array(array('id'=>1, 'name'=>'Bob','codename'=>'MQ=='),array('id'=>2, 'name'=>'Bill','codename'=>'Mg=='));
        $this->assertEquals($expected, $actual);
    }

    public function testFilterRows()
    {
        $this->csv->filterRows(function ($row) {
            return $row['id'] != 2;
        });
        $actual = $this->parser->toArray($this->csv);
        $expected = array(array('id'=>1, 'name'=>'Bob'));
        $this->assertEquals($expected, $actual);
    }

    public function testRemoveDuplicates()
    {
        $string = "id,name\n1,Bob\n2,Bill\n3,Bob\n4,James";
        $parser = new \CsvParser\Parser();
        $csv = $parser->fromString($string);

        $csv->removeDuplicates('name');

        $actual = $parser->toArray($csv);
        $expected = array(0=>array('id'=>1, 'name'=>'Bob'), 1=>array('id'=>2, 'name'=>'Bill'), 3=>array('id'=>4, 'name'=>'James'));
        $this->assertEquals($expected, $actual);
    }

    public function testRemoveBlanks()
    {
        $string = "id,name\n1,Bob\n2,Bill\n3,\n4,James";
        $parser = new \CsvParser\Parser();
        $csv = $parser->fromString($string);

        $csv->removeBlanks('name');

        $actual = $parser->toArray($csv);
        $expected = array(0=>array('id'=>1, 'name'=>'Bob'), 1=>array('id'=>2, 'name'=>'Bill'), 3=>array('id'=>4, 'name'=>'James'));
        $this->assertEquals($expected, $actual);
    }

    public function testFirst()
    {
        $string = "id,name\n1,Bob\n2,Bill\n3,\n4,James";
        $parser = new \CsvParser\Parser();
        $csv = $parser->fromString($string);
        $expected = ['id' => 1, 'name' => 'Bob'];
        $this->assertEquals($expected, $csv->first());
    }

    public function testGetKeys()
    {
        $string = "id,name\n1,Bob\n2,Bill\n3,\n4,James";
        $parser = new \CsvParser\Parser();
        $csv = $parser->fromString($string);
        $expected = ['id', 'name'];
        $this->assertEquals($expected, $csv->getKeys());
    }

    public function testReKey()
    {
        $string = "id,name\n1,Bob\n2,Bill\n3,\n4,James";
        $parser = new \CsvParser\Parser();
        $csv = $parser->fromString($string);
        $csv->reKey(['name', 'id']);
        $this->assertEquals("\"name\",\"id\"\n\"Bob\",\"1\"\n\"Bill\",\"2\"\n\"\",\"3\"\n\"James\",\"4\"", $parser->toString($csv));
    }

    public function testNoDataReKey()
    {
        $string = "";
        $parser = new \CsvParser\Parser();
        $csv = $parser->fromString($string);
        $csv->reKey(['name', 'id']);
        $this->assertEquals("", $parser->toString($csv));

        // from array
        $array = [];
        $csv = $parser->fromArray($array);
        $csv->reKey(['name', 'id']);
        $this->assertEquals("", $parser->toString($csv));

        // rekey with null
        $array = [];
        $csv = $parser->fromArray($array);
        $csv->reKey(null);
        $this->assertEquals("", $parser->toString($csv));

        // and passing null instead of array
        $array = null;
        $csv = $parser->fromArray($array);
        $csv->reKey(['name', 'id']);
        $this->assertEquals("", $parser->toString($csv));
    }

    public function testMapColumnAfterFirstRowFilteredOut()
    {
        $this->csv->filterRows(function ($row) {
            return $row['id'] != 1;
        });
        $this->csv->mapColumn('name', 'strtoupper');
        $this->assertEquals([['id' => 2, 'name' => 'BILL']], array_values($this->parser->toArray($this->csv)));
    }

    public function testRemoveDuplicatesComparesValuesStrictly()
    {
        $csv = $this->parser->fromString("code\n1\n01\n1e0\n1\n01");
        $csv->removeDuplicates('code');
        $this->assertEquals(['1', '01', '1e0'], array_values(array_column($csv->getData(), 'code')));
    }

    public function testFromNullArrayIsEmpty()
    {
        $csv = $this->parser->fromArray(null);
        $this->assertSame(0, $csv->getRowCount());
        $this->assertSame([], $csv->getData());
    }

    public function testAddColumn()
    {
        $this->csv->appendRow(['id' => 3, 'name' => 'Ben', 'email' => 'ben@example.com']);
        $this->csv->addColumn('email', 'n/a');
        $this->assertEquals([
            ['id' => 1, 'name' => 'Bob', 'email' => 'n/a'],
            ['id' => 2, 'name' => 'Bill', 'email' => 'n/a'],
            ['id' => 3, 'name' => 'Ben', 'email' => 'ben@example.com'],
        ], $this->csv->getData());
    }

    public function testRemoveColumn()
    {
        $this->csv->removeColumn('name');
        $this->assertEquals([['id' => 1], ['id' => 2]], $this->csv->getData());
        $this->csv->removeColumn('missing'); // no-op
        $this->assertEquals([['id' => 1], ['id' => 2]], $this->csv->getData());
    }

    public function testRemoveRowByIndex()
    {
        $csv = $this->parser->fromString("id\n1\n2\n3");
        $csv->removeRowByIndex(1);
        $this->assertEquals([0 => ['id' => 1], 2 => ['id' => 3]], $csv->getData());
    }

    public function testRemoveRowMatchesAsStrings()
    {
        $csv = $this->parser->fromString("id,name\n22,Bob\n5,Bill\n22,Ben\n022,Barry");
        $csv->removeRow('id', 22);
        $this->assertEquals([['id' => '5', 'name' => 'Bill'], ['id' => '022', 'name' => 'Barry']], array_values($csv->getData()));
    }

    public function testRemoveRowsMatchesAllCriteria()
    {
        $csv = $this->parser->fromString("id,name\n22,Bob\n22,some name\n5,some name");
        $csv->removeRows(['id' => 22, 'name' => 'some name']);
        $this->assertEquals([['id' => '22', 'name' => 'Bob'], ['id' => '5', 'name' => 'some name']], array_values($csv->getData()));
    }

    public function testReorderColumn()
    {
        $csv = $this->parser->fromString("a,b,c\n1,2,3");
        $csv->reorderColumn('c', 0);
        $this->assertSame(['c', 'a', 'b'], $csv->getKeys());
        $csv->reorderColumn('c', 99); // past the end moves to the end
        $this->assertSame("\"a\",\"b\",\"c\"\n\"1\",\"2\",\"3\"", $this->parser->toString($csv));
    }

    public function testReorderColumns()
    {
        $csv = $this->parser->fromString("a,b,c,d,e\n1,2,3,4,5");
        $csv->reorderColumns(['e' => 0, 'a' => 3]);
        $this->assertEquals(['e' => 5, 'b' => 2, 'c' => 3, 'a' => 1, 'd' => 4], $csv->first());
        $this->assertSame(['e', 'b', 'c', 'a', 'd'], $csv->getKeys());
    }

    public function testReorderRowsByColumnNumericAndDesc()
    {
        $csv = $this->parser->fromString("id\n10\n9\n100");
        $csv->reorderRowsByColumn('id');
        $this->assertSame(['9', '10', '100'], array_column($csv->getData(), 'id'));
        $csv->reorderRowsByColumn('id', 'DESC');
        $this->assertSame(['100', '10', '9'], array_column($csv->getData(), 'id'));
    }

    public function testReorderRowsByColumnStrings()
    {
        $csv = $this->parser->fromString("name\nbob\nAnn\nalice\n10");
        $csv->reorderRowsByColumn('name');
        $this->assertSame(['10', 'Ann', 'alice', 'bob'], array_column($csv->getData(), 'name'));
    }

    public function testReorderRowsByColumnsMultiKeyAndStable()
    {
        $csv = $this->parser->fromString("id,name\n1,b\n2,a\n3,b\n4,a\n5,b");
        $csv->reorderRowsByColumns(['name', 'id' => 'desc']);
        $this->assertSame(['4', '2', '5', '3', '1'], array_column($csv->getData(), 'id'));

        // ties keep their original order (enough rows that PHP 7.4's unstable sort would shuffle them)
        $string = "id,name";
        for ($i = 1; $i <= 18; $i++) {
            $string .= "\n$i," . ($i % 2 ? 'b' : 'a');
        }
        $csv = $this->parser->fromString($string);
        $csv->reorderRowsByColumn('name');
        $this->assertSame(['2', '4', '6', '8', '10', '12', '14', '16', '18', '1', '3', '5', '7', '9', '11', '13', '15', '17'], array_column($csv->getData(), 'id'));
    }

    public function testReorderRowsByColumnRejectsBadDirection()
    {
        foreach (['sideways', null, ['asc'], 1] as $direction) {
            try {
                $this->csv->reorderRowsByColumn('id', $direction);
                $this->fail('Expected exception for ' . var_export($direction, true));
            } catch (\CsvParser\Exception $e) {
                $this->assertStringContainsString('Invalid sort direction', $e->getMessage());
            }
        }
    }

    public function testReorderColumnsRejectsUnknownColumn()
    {
        $this->expectException(\CsvParser\Exception::class);
        $this->csv->reorderColumn('typo', 0);
    }

    public function testReorderRowsByNumericColumnName()
    {
        $csv = $this->parser->fromString("name,2024\na,1\nb,3\nc,2");
        $csv->reorderRowsByColumn('2024', 'desc');
        $this->assertSame(['b', 'c', 'a'], array_column($csv->getData(), 'name'));
        $csv->reorderRowsByColumns(['2024']);
        $this->assertSame(['a', 'c', 'b'], array_column($csv->getData(), 'name'));
        $csv->reorderRowsByColumns([2024 => 'desc']);
        $this->assertSame(['b', 'c', 'a'], array_column($csv->getData(), 'name'));
    }

    public function testReorderRowsByMixedNumericAndTextColumn()
    {
        // numbers first (numerically), then text, whatever the input order
        foreach (["10\n1a\n2", "1a\n2\n10", "2\n10\n1a"] as $values) {
            $csv = $this->parser->fromString("code\n$values");
            $csv->reorderRowsByColumn('code');
            $this->assertSame(['2', '10', '1a'], array_column($csv->getData(), 'code'));
        }
    }
}
