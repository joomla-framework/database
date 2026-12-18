<?php

/**
 * @copyright  Copyright (C) 2005 - 2021 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE
 */

namespace Joomla\Database\Tests;

use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use Joomla\Database\Tests\Stubs\TestDatabaseExporter;
use Joomla\Test\TestHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Test class for Joomla\Database\DatabaseExporter
 */
class DatabaseExporterTest extends TestCase
{
    /**
     * Importer object
     *
     * @var  DatabaseExporter
     */
    private $exporter;

    /**
     * Sets up the fixture.
     *
     * This method is called before a test is executed.
     *
     * @return  void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->exporter = new TestDatabaseExporter();
    }

    #[TestDox('The exporter is correctly configured when instantiated')]
    public function testInstantiation()
    {
        $expected = (object) [
            'withStructure' => true,
            'withData'      => false,
        ];

        $this->assertEquals($expected, TestHelper::getValue($this->exporter, 'options'));
        $this->assertSame('xml', TestHelper::getValue($this->exporter, 'asFormat'));
    }

    #[TestDox('The exporter can be set to XML format')]
    public function testAsXml()
    {
        $this->assertSame($this->exporter, $this->exporter->asXml(), 'The exporter supports method chaining');

        $this->assertSame('xml', TestHelper::getValue($this->exporter, 'asFormat'));
    }

    /**
     * Data provider for from test cases
     *
     * @return  array
     */
    public static function dataFrom(): array
    {
        return [
            'single table' => [
                '#__dbtest',
                false,
            ],

            'multiple tables' => [
                ['#__content', '#__dbtest'],
                false,
            ],

            'incorrect table data type' => [
                new \stdClass(),
                true,
            ],
        ];
    }

    /**
     * @param   string[]|string  $from                  The name of a single table, or an array of the table names to export.
     * @param   boolean          $shouldRaiseException  Flag indicating the exporter should raise an exception for an unsupported data type
     */
    #[DataProvider('dataFrom')]
    #[TestDox('The tables to be exported can be configured')]
    public function testFrom($from, bool $shouldRaiseException)
    {
        if ($shouldRaiseException) {
            $this->expectException(\InvalidArgumentException::class);
        }

        $this->assertSame($this->exporter, $this->exporter->from($from), 'The exporter supports method chaining');

        $this->assertSame((array) $from, TestHelper::getValue($this->exporter, 'from'));
    }

    #[TestDox('A database driver can be set to the exporter')]
    public function testSetDbo()
    {
        $db = $this->createStub(DatabaseInterface::class);

        $this->assertSame($this->exporter, $this->exporter->setDbo($db), 'The exporter supports method chaining');
    }

    #[TestDox('The exporter can be configured to export with structure')]
    public function testWithStructure()
    {
        $this->assertSame($this->exporter, $this->exporter->withStructure(false), 'The exporter supports method chaining');

        $options = TestHelper::getValue($this->exporter, 'options');

        $this->assertFalse($options->withStructure);
    }

    #[TestDox('The exporter can be configured to export with data')]
    public function testWithData()
    {
        $this->assertSame($this->exporter, $this->exporter->withData(true), 'The exporter supports method chaining');

        $options = TestHelper::getValue($this->exporter, 'options');

        $this->assertTrue($options->withData);
    }

    #[TestDox('An exporter which does not name its root element writes the document it builds to the stream')]
    public function testWriteToWithoutRootElement()
    {
        $exporter = new class () extends TestDatabaseExporter {
            protected function buildXml()
            {
                return '<custom><database /></custom>';
            }
        };

        $stream = fopen('php://memory', 'w+b');

        $exporter->writeTo($stream);

        rewind($stream);

        $this->assertSame('<custom><database /></custom>', stream_get_contents($stream));

        fclose($stream);
    }

    #[TestDox('Rows are written to the stream in several chunks and without loading all rows first')]
    public function testWriteToManyRows()
    {
        $query = $this->createStub(QueryInterface::class);

        $query->method('select')
            ->willReturnSelf();
        $query->method('from')
            ->willReturnSelf();

        $db = $this->createMock(DatabaseDriver::class);

        $db->method('getPrefix')
            ->willReturn('jos_');
        $db->method('quoteName')
            ->willReturnArgument(0);
        $db->method('createQuery')
            ->willReturn($query);
        $db->method('getTableColumns')
            ->willReturn(['id' => (object) ['Field' => 'id', 'Type' => 'int(11)'], 'title' => (object) ['Field' => 'title', 'Type' => 'text']]);
        $db->expects($this->once())
            ->method('getIterator')
            ->willReturnCallback(
                static function (): \Generator {
                    for ($i = 1; $i <= 5000; $i++) {
                        yield (object) ['id' => $i, 'title' => 'Row <' . $i . '>'];
                    }
                }
            );
        $db->expects($this->never())
            ->method('loadObjectList');

        $exporter = new class () extends TestDatabaseExporter {
            protected $xmlRootElement = 'testdump';

            protected function buildXmlStructure()
            {
                return [];
            }
        };

        $exporter->setDbo($db)
            ->from('jos_test')
            ->withStructure(false)
            ->withData(true);

        // Count how often the stream is written to
        $filter = new class () extends \php_user_filter {
            public static $calls = 0;

            public function filter($in, $out, &$consumed, bool $closing): int
            {
                while ($bucket = stream_bucket_make_writeable($in)) {
                    self::$calls++;
                    $consumed += $bucket->datalen;
                    stream_bucket_append($out, $bucket);
                }

                return \PSFS_PASS_ON;
            }
        };

        stream_filter_register('joomla.test.count', \get_class($filter));

        $stream = fopen('php://memory', 'w+b');
        $handle = stream_filter_append($stream, 'joomla.test.count', \STREAM_FILTER_WRITE);

        $exporter->writeTo($stream);

        stream_filter_remove($handle);
        rewind($stream);
        $written = stream_get_contents($stream);
        fclose($stream);

        $xml = simplexml_load_string($written);

        $this->assertNotFalse($xml, 'The export must be well-formed XML');
        $this->assertSame('testdump', $xml->getName());
        $this->assertSame('#__test', (string) $xml->database->table_data['name']);
        $this->assertCount(5000, $xml->database->table_data->row);
        $this->assertSame('Row <5000>', (string) $xml->database->table_data->row[4999]->field[1]);
        $this->assertGreaterThan(1, $filter::$calls, 'The document is written in more than one chunk');
    }

    #[TestDox('Writing to something which is not a stream is rejected')]
    public function testWriteToRejectsOtherValues()
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->exporter->writeTo('export.xml');
    }

    #[TestDox('An error of the exporter is not swallowed when writing to a stream')]
    public function testWriteToReportsErrors()
    {
        $exporter = new class () extends TestDatabaseExporter {
            public function check()
            {
                throw new \RuntimeException('Database connector not specified.');
            }
        };

        $stream = fopen('php://memory', 'w+b');

        try {
            $exporter->writeTo($stream);

            $this->fail('The exception of check() was swallowed');
        } catch (\RuntimeException $e) {
            $this->assertSame('Database connector not specified.', $e->getMessage());
        } finally {
            fclose($stream);
        }
    }
}
