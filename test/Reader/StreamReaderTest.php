<?php

use CsvParser\Parser;
use CsvParser\Writer\FileWriter;
use CsvParser\Reader\StreamReader;

class StreamReaderTest extends \PHPUnit_Framework_TestCase
{
    public function testRead()
    {
        $stream = Parser::stream(__DIR__ . '/data/products.csv');

        foreach ($stream as $i => $row) {
            if ($i === 0) {
                $this->assertEquals([
                    'id' => '1',
                    'product name' => 'Hot Sauces',
                    'description' => '<p>Spicy new hot sauce for sale in this multi pack!</p>',
                    'price' => '12.99',
                ], $row);
            } elseif ($i === 1) {
                $this->assertEquals([
                    'id' => '2',
                    'product name' => 'Vegan Mayo',
                    'description' => 'New garlic infused vegan mayo, great on:
- sandwiches
- salads
- fries',
                    'price' => '3.99',
                ], $row);
            }
        }
    }

    private array $tmpFiles = [];

    private function tmpFile(string $contents): string
    {
        $file = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, $contents);
        $this->tmpFiles[] = $file;
        return $file;
    }

    public function tearDown(): void
    {
        foreach ($this->tmpFiles as $file) {
            @unlink($file);
        }
    }

    private function readAll(string $contents, ?array $options = null): array
    {
        return iterator_to_array(Parser::stream($this->tmpFile($contents), $options), false);
    }

    public function testSkipsBlankLines()
    {
        $this->assertEquals([
            ['a' => '1', 'b' => '2'],
            ['a' => '3', 'b' => '4'],
        ], $this->readAll("a,b\n1,2\n\n3,4\n\n"));
    }

    public function testPadsShortRowsAndDropsExtraFields()
    {
        $this->assertEquals([
            ['a' => '1', 'b' => ''],
            ['a' => '3', 'b' => '4'],
        ], $this->readAll("a,b\n1\n3,4,5\n"));
    }

    public function testEmptyFileYieldsNoRows()
    {
        $this->assertEquals([], $this->readAll(''));
    }

    public function testSuppliedHeadingsReadFirstLineAsData()
    {
        $this->assertEquals([
            ['id' => '1', 'name' => 'Bob'],
            ['id' => '2', 'name' => 'Bill'],
        ], $this->readAll("1,Bob\n2,Bill\n", ['headings' => ['id', 'name']]));
    }

    public function testSuppliedHeadingsWithBomAndQuotedFirstField()
    {
        $this->assertEquals([
            ['name' => 'ACME, Inc.', 'n' => '42'],
        ], $this->readAll(Parser::BOM . "\"ACME, Inc.\",42\n", ['headings' => ['name', 'n']]));
    }

    public function testCrOnlyLineEndings()
    {
        $this->assertEquals([
            ['a,b' => '1', 'c' => '2'],
            ['a,b' => '3', 'c' => '4'],
        ], $this->readAll(Parser::BOM . "\"a,b\",c\r1,2\r3,4\r"));
    }

    public function testCrInsideQuotedFieldKeptForCrlfFiles()
    {
        $this->assertEquals([
            ['a' => "1\r2", 'b' => '3'],
        ], $this->readAll("a,b\r\n\"1\r2\",3\r\n"));
    }
}
