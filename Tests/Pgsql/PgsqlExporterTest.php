<?php
/**
 * @copyright  Copyright (C) 2005 - 2021 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE
 */

namespace Joomla\Database\Tests\Pgsql;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\Pgsql\PgsqlDriver;
use Joomla\Database\Pgsql\PgsqlExporter;
use Joomla\Database\Pgsql\PgsqlQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Test class for Joomla\Database\Pgsql\PgsqlExporter.
 */
class PgsqlExporterTest extends TestCase
{
    /**
     * Mock database driver
     *
     * @var  Stub|PgsqlDriver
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

        $this->db = $this->createStub(PgsqlDriver::class);

        $this->db->method('getPrefix')
            ->willReturn('jos_');

        $this->db->method('createQuery')
            ->willReturnCallback(function () {
                return new PgsqlQuery($this->db);
            });

        $this->db->method('getTableColumns')
            ->willReturn(
                [
                    'id' => (object) [
                        'column_name' => 'id',
                        'type'        => 'integer',
                        'Type'        => 'integer',
                        'null'        => 'NO',
                        'Default'     => 'nextval(\'jos_dbtest_id_seq\'::regclass)',
                        'comments'    => '',
                    ],
                    'title' => (object) [
                        'column_name' => 'title',
                        'type'        => 'character varying(50)',
                        'Type'        => 'character varying(50)',
                        'null'        => 'NO',
                        'Default'     => 'NULL',
                        'comments'    => '',
                    ],
                    'start_date' => (object) [
                        'column_name' => 'start_date',
                        'type'        => 'timestamp without time zone',
                        'Type'        => 'timestamp without time zone',
                        'null'        => 'NO',
                        'Default'     => 'NULL',
                        'comments'    => '',
                    ],
                    'description' => (object) [
                        'column_name' => 'description',
                        'type'        => 'text',
                        'Type'        => 'text',
                        'null'        => 'NO',
                        'Default'     => 'NULL',
                        'comments'    => '',
                    ],
                ]
            );

        $this->db->method('getTableKeys')
            ->willReturn(
                [
                    (object) [
                        'idxName'   => 'jos_dbtest_pkey',
                        'isPrimary' => 'TRUE',
                        'isUnique'  => 'TRUE',
                        'indKey'    => '1',
                        'Query'     => 'ALTER TABLE "jos_dbtest" ADD PRIMARY KEY (id)',
                    ],
                ]
            );

        $this->db->method('getTableSequences')
            ->willReturn(
                [
                    (object) [
                        'sequence'      => 'jos_dbtest_id_seq',
                        'schema'        => 'public',
                        'table'         => 'jos_dbtest',
                        'column'        => 'id',
                        'data_type'     => 'bigint',
                        'start_value'   => '1',
                        'minimum_value' => '1',
                        'maximum_value' => '9223372036854775807',
                        'increment'     => '1',
                        'cycle_option'  => 'NO',
                    ],
                ]
            );

        $this->db->method('quoteName')
            ->willReturnCallback(
                function ($name, $as = null) {
                    if (is_string($name)) {
                        return '"' . $name . '"';
                    }

                    $fields = [];

                    foreach ($name as $value) {
                        $fields[] = '"' . $value . '"';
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
<postgresqldump xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
 <database name="">
 </database>
</postgresqldump>
XML
            ,
        ],

        'with only structure' => [
            true,
            false,
            <<<XML
<postgresqldump xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <database name="">
    <table_structure name="#__dbtest">
     <sequence Column="id" Cycle_option="NO" Increment="1" Is_called="" Last_Value="" Max_Value="9223372036854775807" Min_Value="1" Name="#__dbtest_id_seq" Schema="public" Start_Value="1" Table="#__dbtest" Type="bigint"/>
     <field Comments="" Default="nextval('jos_dbtest_id_seq'::regclass)" Field="id" Null="NO" Type="integer"/>
     <field Comments="" Default="NULL" Field="title" Null="NO" Type="character varying(50)"/>
     <field Comments="" Default="NULL" Field="start_date" Null="NO" Type="timestamp without time zone"/>
     <field Comments="" Default="NULL" Field="description" Null="NO" Type="text"/>
     <key Index="#__dbtest_pkey" Key_name="" Query="ALTER TABLE &quot;jos_dbtest&quot; ADD PRIMARY KEY (id)" is_primary="TRUE" is_unique="TRUE"/>
    </table_structure>
  </database>
</postgresqldump>
XML
            ,
        ],

        'with only data' => [
            false,
            true,
            <<<XML
<postgresqldump xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <database name="">
    <table_data name="#__dbtest">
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
</postgresqldump>
XML
            ,
        ],

        'with structure and data' => [
            true,
            true,
            <<<XML
<postgresqldump xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <database name="">
    <table_structure name="#__dbtest">
      <sequence Column="id" Cycle_option="NO" Increment="1" Is_called="" Last_Value="" Max_Value="9223372036854775807" Min_Value="1" Name="#__dbtest_id_seq" Schema="public" Start_Value="1" Table="#__dbtest" Type="bigint"/>
      <field Comments="" Default="nextval('jos_dbtest_id_seq'::regclass)" Field="id" Null="NO" Type="integer"/>
      <field Comments="" Default="NULL" Field="title" Null="NO" Type="character varying(50)"/>
      <field Comments="" Default="NULL" Field="start_date" Null="NO" Type="timestamp without time zone"/>
      <field Comments="" Default="NULL" Field="description" Null="NO" Type="text"/>
      <key Index="#__dbtest_pkey" Key_name="" Query="ALTER TABLE &quot;jos_dbtest&quot; ADD PRIMARY KEY (id)" is_primary="TRUE" is_unique="TRUE"/>
    </table_structure>
    <table_data name="#__dbtest">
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
</postgresqldump>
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
        $exporter = new PgsqlExporter();

        $exporter->setDbo($this->db)
            ->from('jos_dbtest')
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

    #[TestDox('NULL values and bytea columns are exported as well-formed XML')]
    public function testNullAndByteaValues()
    {
        $binary = "\x00\xFF<&>";
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $binary);
        rewind($stream);

        $db = $this->createStub(PgsqlDriver::class);
        $db->method('getPrefix')->willReturn('jos_');
        $db->method('createQuery')->willReturnCallback(fn () => new PgsqlQuery($db));
        $db->method('getTableColumns')->willReturn(
            [
                'title' => (object) ['Field' => 'title', 'Type' => 'character varying'],
                'data'  => (object) ['Field' => 'data', 'Type' => 'bytea'],
            ]
        );
        $db->method('decodeBinary')->willReturnCallback(fn ($data) => \is_resource($data) ? stream_get_contents($data) : $data);
        $db->method('loadObjectList')->willReturn([(object) ['title' => null, 'data' => $stream]]);

        $exporter = new PgsqlExporter();
        $exporter->setDbo($db)->from('jos_dbtest')->withStructure(false)->withData(true);

        $xml = simplexml_load_string((string) $exporter);

        $this->assertNotFalse($xml, 'The export must be well-formed XML');

        $fields = $xml->database->table_data->row->field;

        $this->assertTrue(isset($fields[0]['value_is_null']), 'NULL must be marked as NULL');
        $this->assertSame('base64', (string) $fields[1]['encoding']);
        $this->assertSame($binary, base64_decode((string) $fields[1]));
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

        $exporter = new PgsqlExporter();

        $exporter->setDbo($this->db)
            ->from('jos_dbtest')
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

        $exporter = new PgsqlExporter();

        $exporter->setDbo($this->db)
            ->from('jos_dbtest')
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
                PgsqlDriver::class,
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
                PgsqlDriver::class,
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

        $exporter = new PgsqlExporter();

        if ($db) {
            $exporter->setDbo($this->createStub($db));
        }

        if ($from) {
            $exporter->from($from);
        }

        $this->assertSame($exporter, $exporter->check(), 'The exporter supports method chaining');
    }
}
