<?php
/**
 * @copyright  Copyright (C) 2005 - 2021 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE
 */

namespace Joomla\Database\Tests\Mysqli;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\Mysqli\MysqliDriver;
use Joomla\Database\Mysqli\MysqliExporter;
use Joomla\Database\Mysqli\MysqliImporter;
use Joomla\Database\Mysqli\MysqliQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Test class for Joomla\Database\Mysqli\MysqliExporter.
 */
class MysqliExporterTest extends TestCase
{
    /**
     * Mock database driver
     *
     * @var  Stub|MysqliDriver
     */
    private $db;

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

        $this->db = $this->createStub(MysqliDriver::class);

        $this->db->method('getPrefix')
            ->willReturn('jos_');

        $this->db->method('createQuery')
            ->willReturnCallback(function () {
                return new MysqliQuery($this->db);
            });

        $this->db->method('getTableColumns')
            ->willReturn(
                [
                    'id' => (object) [
                        'Field'      => 'id',
                        'Type'       => 'int(11) unsigned',
                        'Collation'  => null,
                        'Null'       => 'NO',
                        'Key'        => 'PRI',
                        'Default'    => '',
                        'Extra'      => 'auto_increment',
                        'Privileges' => 'select,insert,update,references',
                        'Comment'    => '',
                    ],
                    'title' => (object) [
                        'Field'      => 'title',
                        'Type'       => 'varchar(255)',
                        'Collation'  => 'utf8_general_ci',
                        'Null'       => 'NO',
                        'Key'        => '',
                        'Default'    => '',
                        'Extra'      => '',
                        'Privileges' => 'select,insert,update,references',
                        'Comment'    => '',
                    ],
                ]
            );

        $this->db->method('getTableKeys')
            ->willReturn(
                [
                    (object) [
                        'Table'        => 'jos_test',
                        'Non_unique'   => '0',
                        'Key_name'     => 'PRIMARY',
                        'Seq_in_index' => '1',
                        'Column_name'  => 'id',
                        'Collation'    => 'A',
                        'Cardinality'  => '2695',
                        'Sub_part'     => '',
                        'Packed'       => '',
                        'Null'         => '',
                        'Index_type'   => 'BTREE',
                        'Comment'      => '',
                    ],
                ]
            );

        $this->db->method('quoteName')
            ->willReturnCallback(
                function ($name, $as = null) {
                    if (is_string($name)) {
                        return "`$name`";
                    }

                    $fields = [];

                    foreach ($name as $value) {
                        $fields[] = "`$value`";
                    }

                    return $fields;
                }
            );
    }

    /**
     * Data provider for string casting test cases
     *
     * @return  array
     */
    public static function dataCastingToString(): array
    {
        return [
        'without structure or data' => [
            false,
            false,
            <<<XML
<mysqldump xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
 <database name="">
 </database>
</mysqldump>
XML
            ,
        ],

        'with only structure' => [
            true,
            false,
            <<<XML
<mysqldump xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <database name="">
    <table_structure name="#__test">
     <field Field="id" Type="int(11) unsigned" Null="NO" Key="PRI" Default="" Extra="auto_increment" />
     <field Field="title" Type="varchar(255)" Null="NO" Key="" Default="" Extra="" />
     <key Table="#__test" Non_unique="0" Key_name="PRIMARY" Seq_in_index="1" Column_name="id" Collation="A" Null="" Index_type="BTREE" Sub_part="" Comment="" />
    </table_structure>
  </database>
</mysqldump>
XML
            ,
        ],

        'with only data' => [
            false,
            true,
            <<<XML
<mysqldump xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <database name="">
    <table_data name="#__test">
      <row>
        <field name="id">1</field>
        <field name="title">Row 1</field>
      </row>
      <row>
        <field name="id">2</field>
        <field name="title">Row 2</field>
      </row>
    </table_data>
  </database>
</mysqldump>
XML
            ,
        ],

        'with structure and data' => [
            true,
            true,
            <<<XML
<mysqldump xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <database name="">
    <table_structure name="#__test">
      <field Field="id" Type="int(11) unsigned" Null="NO" Key="PRI" Default="" Extra="auto_increment" />
      <field Field="title" Type="varchar(255)" Null="NO" Key="" Default="" Extra="" />
      <key Table="#__test" Non_unique="0" Key_name="PRIMARY" Seq_in_index="1" Column_name="id" Collation="A" Null="" Index_type="BTREE" Sub_part="" Comment="" />
    </table_structure>
    <table_data name="#__test">
      <row>
        <field name="id">1</field>
        <field name="title">Row 1</field>
      </row>
      <row>
        <field name="id">2</field>
        <field name="title">Row 2</field>
      </row>
    </table_data>
  </database>
</mysqldump>
XML
            ,
        ],
        ];
    }

    /**
     * @param   boolean  $withStructure  True to export the structure, false to not.
     * @param   boolean  $withData       True to export the data, false to not.
     * @param   string   $expectedXml    Expected XML string.
     */
    #[DataProvider('dataCastingToString')]
    #[TestDox('The exporter can be cast to a string')]
    public function testCastingToString(bool $withStructure, bool $withData, string $expectedXml)
    {
        $exporter = new MysqliExporter();

        $exporter->setDbo($this->db)
            ->from('jos_test')
            ->withStructure($withStructure)
            ->withData($withData);

        if ($withData) {
            $this->db->method('loadObjectList')
                ->willReturn(
                    [
                        (object) [
                            'id'    => 1,
                            'title' => 'Row 1',
                        ],
                        (object) [
                            'id'    => 2,
                            'title' => 'Row 2',
                        ],
                    ]
                );
        }

        $this->assertXmlStringEqualsXmlString($expectedXml, (string) $exporter);
    }

    #[TestDox('Special characters and binary data survive an export and import round trip')]
    public function testRoundTripWithSpecialCharactersAndBinaryData()
    {
        $binary = "\x00\xFF'\"<&>";

        $db = $this->createStub(MysqliDriver::class);
        $db->method('getPrefix')->willReturn('jos_');
        $db->method('createQuery')->willReturnCallback(fn () => new MysqliQuery($db));
        $db->method('getTableKeys')->willReturn([]);
        $db->method('getTableColumns')->willReturn(
            [
                'title' => (object) [
                    'Field' => 'title', 'Type' => 'varchar(255)', 'Null' => 'NO', 'Key' => '', 'Default' => 'a"b&c<d', 'Extra' => '',
                ],
                'data' => (object) [
                    'Field' => 'data', 'Type' => 'blob', 'Null' => 'YES', 'Key' => '', 'Default' => null, 'Extra' => '',
                ],
            ]
        );
        $db->method('loadObjectList')->willReturn([(object) ['title' => 'x', 'data' => $binary]]);

        $exporter = new MysqliExporter();
        $exporter->setDbo($db)->from('jos_test')->withStructure(true)->withData(true);

        $xml = simplexml_load_string((string) $exporter);

        $this->assertNotFalse($xml, 'The export must be well-formed XML');
        $this->assertSame('a"b&c<d', (string) $xml->database->table_structure->field[0]['Default']);

        $imported = [];

        $target = $this->createStub(MysqliDriver::class);
        $target->method('getPrefix')->willReturn('jos_');
        $target->method('insertObject')->willReturnCallback(
            function ($table, $object) use (&$imported) {
                $imported[] = $object;

                return true;
            }
        );

        $importer = new MysqliImporter();
        $importer->setDbo($target)->from($xml)->asXml()->importData();

        $this->assertSame($binary, $imported[0]->data, 'Binary data must be decoded on import');
        $this->assertSame('x', $imported[0]->title);
    }

    #[TestDox('NULL values are exported as well-formed XML that the importer recognises')]
    public function testNullValuesAreExportedAsWellFormedXml()
    {
        $exporter = new MysqliExporter();

        $exporter->setDbo($this->db)
            ->from('jos_test')
            ->withStructure(false)
            ->withData(true);

        $this->db->method('loadObjectList')
            ->willReturn(
                [
                    (object) [
                        'id'    => 1,
                        'title' => null,
                    ],
                ]
            );

        $xml = simplexml_load_string((string) $exporter);

        $this->assertNotFalse($xml, 'The export must be well-formed XML');

        $fields = $xml->database->table_data->row->field;

        $this->assertFalse(isset($fields[0]['value_is_null']));
        $this->assertTrue(isset($fields[1]['value_is_null']));
    }

    /**
     * @param   boolean  $withStructure  True to export the structure, false to not.
     * @param   boolean  $withData       True to export the data, false to not.
     * @param   string   $expectedXml    Expected XML string.
     */
    #[DataProvider('dataCastingToString')]
    #[TestDox('The exporter writes the same document to a stream, reading the rows through the iterator')]
    public function testWritingToAStream(bool $withStructure, bool $withData, string $expectedXml)
    {
        $rows = [
            (object) [
                'id'    => 1,
                'title' => 'Row 1',
            ],
            (object) [
                'id'    => 2,
                'title' => 'Row 2',
            ],
        ];

        // The stream is filled from the iterator, the string from the list of all rows
        $this->db->method('getIterator')
            ->willReturnCallback(
                static function () use ($rows) {
                    return new \ArrayIterator($rows);
                }
            );
        $this->db->method('loadObjectList')
            ->willReturn($rows);

        $exporter = new MysqliExporter();

        $exporter->setDbo($this->db)
            ->from('jos_test')
            ->withStructure($withStructure)
            ->withData($withData);

        $stream = fopen('php://memory', 'w+b');

        $exporter->writeTo($stream);

        rewind($stream);
        $written = stream_get_contents($stream);
        fclose($stream);

        $this->assertXmlStringEqualsXmlString($expectedXml, $written);
        $this->assertSame((string) $exporter, $written, 'The stream holds the same document as the string');
    }

    #[TestDox('A table without rows gets no table_data element in the stream')]
    public function testWritingATableWithoutRowsToAStream()
    {
        $this->db->method('getIterator')
            ->willReturn(new \ArrayIterator([]));
        $this->db->method('loadObjectList')
            ->willReturn([]);

        $exporter = new MysqliExporter();

        $exporter->setDbo($this->db)
            ->from('jos_test')
            ->withStructure(false)
            ->withData(true);

        $stream = fopen('php://memory', 'w+b');

        $exporter->writeTo($stream);

        rewind($stream);
        $written = stream_get_contents($stream);
        fclose($stream);

        $this->assertStringNotContainsString('table_data', $written);
        $this->assertSame((string) $exporter, $written);
    }

    /**
     * Data provider for check test cases
     *
     * @return  array
     */
    public static function dataCheck(): array
    {
        return [
            'passes checks' => [
                MysqliDriver::class,
                '#__dbtest',
                null,
            ],

            'fails checks with incorrect database driver subclass' => [
                DatabaseInterface::class,
                '#__dbtest',
                'Database connection wrong type.',
            ],

            'fails checks with no database driver' => [
                null,
                '#__dbtest',
                'Database connection wrong type.',
            ],

            'fails checks with no tables' => [
                MysqliDriver::class,
                null,
                'ERROR: No Tables Specified',
            ],
        ];
    }

    /**
     * @param   string|null           $db                Database driver to set in the exporter.
     * @param   string[]|string|null  $from              Database tables to export from.
     * @param   string|null           $exceptionMessage  If an Exception should be thrown, the expected message
     */
    #[DataProvider('dataCheck')]
    #[TestDox('The exporter checks for errors')]
    public function testCheck(?string $db, $from, ?string $exceptionMessage)
    {
        if ($exceptionMessage) {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage($exceptionMessage);
        }

        $exporter = new MysqliExporter();

        if ($db) {
            $exporter->setDbo($this->createStub($db));
        }

        if ($from) {
            $exporter->from($from);
        }

        $this->assertSame($exporter, $exporter->check(), 'The exporter supports method chaining');
    }
}
