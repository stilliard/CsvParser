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

    private function readAll(string $contents): array
    {
        return iterator_to_array(Parser::stream($this->tmpFile($contents)), false);
    }

    public function testReadsCrOnlyLineEndings()
    {
        $this->assertEquals([
            ['a' => '1', 'b' => '2'],
            ['a' => '3', 'b' => '4'],
        ], $this->readAll("a,b\r1,2\r3,4\r"));
    }

    public function testReadsCrOnlyLineEndingsAfterBom()
    {
        $this->assertEquals([
            ['a' => '1', 'b' => '2'],
        ], $this->readAll(Parser::BOM . "\"a\",\"b\"\r\"1\",\"2\"\r"));
    }

    public function testCrlfLineEndingsKeepQuotedCarriageReturns()
    {
        $this->assertEquals([
            ['a' => "x\ry", 'b' => '2'],
        ], $this->readAll("a,b\r\n\"x\ry\",2\r\n"));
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
        $file = $this->tmpFile("1,Bob\n2,Bill\n");
        $this->assertEquals([
            ['id' => '1', 'name' => 'Bob'],
            ['id' => '2', 'name' => 'Bill'],
        ], iterator_to_array(Parser::stream($file, ['headings' => ['id', 'name']]), false));
    }

    public function testSuppliedHeadingsWithBom()
    {
        $file = $this->tmpFile(Parser::BOM . "1,Bob\n");
        $this->assertEquals([
            ['id' => '1', 'name' => 'Bob'],
        ], iterator_to_array(Parser::stream($file, ['headings' => ['id', 'name']]), false));
    }

    public function testCrOnlyKeepsQuotedCarriageReturns()
    {
        $this->assertEquals([
            ['a' => "x\ry", 'b' => '2'],
            ['a' => 'say "hi"', 'b' => "p\rq"],
        ], $this->readAll("a,b\r\"x\ry\",2\r\"say \"\"hi\"\"\",\"p\rq\"\r"));
    }

    public function testCrOnlyWithFirstLineLongerThanReadChunk()
    {
        $long = str_repeat('x', 20000);
        $this->assertEquals([
            [$long => '1', 'b' => '2'],
            [$long => '3', 'b' => '4'],
        ], $this->readAll("$long,b\r1,2\r3,4\r"));
    }

    public function testLfFileWithQuotedCrInLongFirstLineIsNotTreatedAsCrOnly()
    {
        $long = str_repeat('x', 20000);
        $this->assertEquals([
            ["a\r$long" => "x\ry", 'b' => '2'],
        ], $this->readAll("\"a\r$long\",b\n\"x\ry\",2\n"));
    }

    public function testCrOnlyWithQuotedFieldSpanningReadChunks()
    {
        $long = str_repeat('x', 9000) . "\r" . str_repeat('z', 9000);
        $this->assertEquals([
            ['a' => $long, 'b' => '1'],
            ['a' => 'y', 'b' => '2'],
        ], $this->readAll("a,b\r\"$long\",1\ry,2\r"));
    }

    public function testSuppliedHeadingsStripBomOnNonSeekableStream()
    {
        // php://stdin isn't seekable, so run the read in a subprocess with the CSV piped in
        $script = 'require ' . var_export(__DIR__ . '/../../vendor/autoload.php', true) . ';'
            . 'echo json_encode(iterator_to_array(\CsvParser\Parser::stream("php://stdin", ["headings" => ["id", "name"]]), false));';
        $process = proc_open([PHP_BINARY, '-r', $script], [['pipe', 'r'], ['pipe', 'w']], $pipes);
        fwrite($pipes[0], Parser::BOM . "1,Bob\n2,Bill\n");
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);

        $this->assertEquals([
            ['id' => '1', 'name' => 'Bob'],
            ['id' => '2', 'name' => 'Bill'],
        ], json_decode($output, true));
    }
}
