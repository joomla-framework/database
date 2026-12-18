<?php

/**
 * @copyright  Copyright (C) 2005 - 2021 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE
 */

namespace Joomla\Database\Tests\Command;

use Joomla\Console\Application;
use Joomla\Database\Command\ExportCommand;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseExporter;
use Joomla\Database\Exception\UnsupportedAdapterException;
use Joomla\Filesystem\Folder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Test class for Joomla\Database\Command\ExportCommand
 */
class ExportCommandTest extends TestCase
{
    /**
     * Path to the test space
     *
     * @var  null|string
     */
    private $testPath = null;

    /**
     * Storage for the system's umask
     *
     * @var  integer
     */
    private $umask;

    /**
     * This method is called before the first test of this test class is run.
     *
     * @return  void
     */
    public static function setUpBeforeClass(): void
    {
        if (!\defined('JPATH_ROOT')) {
            self::markTestSkipped('Constant `JPATH_ROOT` is not defined.');
        }

        parent::setUpBeforeClass();
    }

    /**
     * Sets up the fixture, for example, opens a network connection.
     * This method is called before a test is executed.
     *
     * @return  void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->umask    = umask(0);
        $this->testPath = sys_get_temp_dir() . '/' . microtime(true) . '.' . mt_rand();

        mkdir($this->testPath, 0777, true);

        $this->testPath = realpath($this->testPath);
    }

    /**
     * Tears down the fixture, for example, close a network connection.
     * This method is called after a test is executed.
     *
     * @return  void
     */
    protected function tearDown(): void
    {
        Folder::delete($this->testPath);

        umask($this->umask);

        parent::tearDown();
    }

    public function testTheDatabaseIsExportedWithAllTables()
    {
        $db       = $this->createMock(DatabaseDriver::class);
        $exporter = $this->createMock(DatabaseExporter::class);

        $exporter->expects($this->once())
            ->method('withStructure')
            ->with(true)
            ->willReturnSelf();
        $exporter->expects($this->exactly(2))
            ->method('withData')
            ->with(true)
            ->willReturnSelf();
        $exporter->expects($this->exactly(2))
            ->method('from')
            ->willReturnSelf();

        $db->expects($this->once())
            ->method('getExporter')
            ->willReturn($exporter);
        $db->expects($this->once())
            ->method('getTableList')
            ->willReturn(['dbtest', 'dbtest2']);
        $db->expects($this->once())
            ->method('getPrefix')
            ->willReturn('');

        $input  = new ArrayInput(
            [
                'command'  => 'database:export',
                '--folder' => $this->testPath,
            ]
        );
        $output = new BufferedOutput();

        $application = new Application($input, $output);

        $command = new ExportCommand($db);
        $command->setApplication($application);

        $this->assertSame(0, $command->execute($input, $output));
        $this->assertTrue(is_file($this->testPath . '/dbtest.xml'));
        $this->assertTrue(is_file($this->testPath . '/dbtest2.xml'));

        $screenOutput = $output->fetch();
        $this->assertStringContainsString('Processing the dbtest table', $screenOutput);
        $this->assertStringContainsString('Exported data for dbtest in', $screenOutput);
        $this->assertStringContainsString('Processing the dbtest2 table', $screenOutput);
        $this->assertStringContainsString('Exported data for dbtest2 in', $screenOutput);
        $this->assertStringContainsString('Export completed in', $screenOutput);
    }

    public function testTheExportIsWrittenThroughAStream()
    {
        $db       = $this->createStub(DatabaseDriver::class);
        $exporter = $this->createMock(DatabaseExporter::class);

        $exporter->method('withStructure')
            ->willReturnSelf();
        $exporter->method('withData')
            ->willReturnSelf();
        $exporter->method('from')
            ->willReturnSelf();
        $exporter->expects($this->once())
            ->method('writeTo')
            ->willReturnCallback(
                static function ($stream): void {
                    fwrite($stream, '<mysqldump />');
                }
            );
        $exporter->expects($this->never())
            ->method('__toString');

        $db->method('getExporter')
            ->willReturn($exporter);
        $db->method('getTableList')
            ->willReturn(['dbtest']);
        $db->method('getPrefix')
            ->willReturn('');

        $input  = new ArrayInput(
            [
                'command'  => 'database:export',
                '--folder' => $this->testPath,
            ]
        );
        $output = new BufferedOutput();

        $command = new ExportCommand($db);
        $command->setApplication(new Application($input, $output));

        $this->assertSame(0, $command->execute($input, $output));
        $this->assertSame('<mysqldump />', file_get_contents($this->testPath . '/dbtest.xml'));
    }

    public function testTheCommandFailsIfATableCannotBeExported()
    {
        $db       = $this->createStub(DatabaseDriver::class);
        $exporter = $this->createStub(DatabaseExporter::class);

        $exporter->method('withStructure')
            ->willReturnSelf();
        $exporter->method('withData')
            ->willReturnSelf();
        $exporter->method('from')
            ->willReturnSelf();
        $exporter->method('writeTo')
            ->willThrowException(new \RuntimeException('The query failed'));

        $db->method('getExporter')
            ->willReturn($exporter);
        $db->method('getTableList')
            ->willReturn(['dbtest']);
        $db->method('getPrefix')
            ->willReturn('');

        $input  = new ArrayInput(
            [
                'command'  => 'database:export',
                '--folder' => $this->testPath,
            ]
        );
        $output = new BufferedOutput();

        $command = new ExportCommand($db);
        $command->setApplication(new Application($input, $output));

        $this->assertSame(1, $command->execute($input, $output));
        $this->assertFileDoesNotExist($this->testPath . '/dbtest.xml', 'No incomplete file is left behind');

        $screenOutput = $output->fetch();
        $this->assertStringContainsString('The dbtest table could not be exported: The query failed', $screenOutput);
    }

    public function testTheDatabaseIsExportedWithAllTablesInZipFormat()
    {
        $db       = $this->createMock(DatabaseDriver::class);
        $exporter = $this->createMock(DatabaseExporter::class);

        $exporter->expects($this->once())
            ->method('withStructure')
            ->with(true)
            ->willReturnSelf();
        $exporter->expects($this->exactly(2))
            ->method('withData')
            ->with(true)
            ->willReturnSelf();
        $exporter->expects($this->exactly(2))
            ->method('from')
            ->willReturnSelf();

        $db->expects($this->once())
            ->method('getExporter')
            ->willReturn($exporter);
        $db->expects($this->once())
            ->method('getTableList')
            ->willReturn(['dbtest', 'dbtest2']);
        $db->expects($this->once())
            ->method('getPrefix')
            ->willReturn('');

        $input  = new ArrayInput(
            [
                'command'  => 'database:export',
                '--folder' => $this->testPath,
                '--zip'    => true,
            ]
        );
        $output = new BufferedOutput();

        $application = new Application($input, $output);

        $command = new ExportCommand($db);
        $command->setApplication($application);

        $this->assertSame(0, $command->execute($input, $output));
        $this->assertCount(1, glob($this->testPath . '/data_exported_*.zip'));

        $screenOutput = $output->fetch();
        $this->assertStringContainsString('Processing the dbtest table', $screenOutput);
        $this->assertStringContainsString('Exported data for dbtest in', $screenOutput);
        $this->assertStringContainsString('Processing the dbtest2 table', $screenOutput);
        $this->assertStringContainsString('Exported data for dbtest2 in', $screenOutput);
        $this->assertStringContainsString('Export completed in', $screenOutput);
    }

    public function testTheDatabaseIsExportedWithASingleTable()
    {
        $db       = $this->createMock(DatabaseDriver::class);
        $exporter = $this->createMock(DatabaseExporter::class);

        $exporter->expects($this->once())
            ->method('withStructure')
            ->with(true)
            ->willReturnSelf();
        $exporter->expects($this->once())
            ->method('withData')
            ->with(true)
            ->willReturnSelf();
        $exporter->expects($this->once())
            ->method('from')
            ->willReturnSelf();

        $db->expects($this->once())
            ->method('getExporter')
            ->willReturn($exporter);
        $db->expects($this->once())
            ->method('getTableList')
            ->willReturn(['dbtest', 'dbtest2']);
        $db->expects($this->once())
            ->method('getPrefix')
            ->willReturn('');

        $input  = new ArrayInput(
            [
                'command'  => 'database:export',
                '--table'  => 'dbtest',
                '--folder' => $this->testPath,
            ]
        );
        $output = new BufferedOutput();

        $application = new Application($input, $output);

        $command = new ExportCommand($db);
        $command->setApplication($application);

        $this->assertSame(0, $command->execute($input, $output));
        $this->assertTrue(is_file($this->testPath . '/dbtest.xml'));
        $this->assertFalse(is_file($this->testPath . '/dbtest2.xml'));

        $screenOutput = $output->fetch();
        $this->assertStringContainsString('Processing the dbtest table', $screenOutput);
        $this->assertStringContainsString('Exported data for dbtest in', $screenOutput);
        $this->assertStringContainsString('Export completed in', $screenOutput);
    }

    public function testTheCommandFailsIfTheDatabaseDriverDoesNotSupportExports()
    {
        $db = $this->createMock(DatabaseDriver::class);
        $db->expects($this->once())
            ->method('getExporter')
            ->willThrowException(new UnsupportedAdapterException('Testing'));

        $db->expects($this->once())
            ->method('getName')
            ->willReturn('test');

        $input  = new ArrayInput(
            [
                'command'  => 'database:export',
                '--folder' => $this->testPath,
            ]
        );
        $output = new BufferedOutput();

        $application = new Application($input, $output);

        $command = new ExportCommand($db);
        $command->setApplication($application);

        $this->assertSame(1, $command->execute($input, $output));

        $screenOutput = $output->fetch();
        $this->assertStringContainsString('The "test" database driver does not', $screenOutput);
    }

    public function testTheCommandFailsIfTheRequestedTableDoesNotExistInTheDatabase()
    {
        $db       = $this->createMock(DatabaseDriver::class);
        $exporter = $this->createMock(DatabaseExporter::class);

        $exporter->expects($this->once())
            ->method('withStructure')
            ->with(true)
            ->willReturnSelf();
        $exporter->expects($this->never())
            ->method('withData')
            ->willReturnSelf();
        $exporter->expects($this->never())
            ->method('from')
            ->willReturnSelf();

        $db->expects($this->once())
            ->method('getExporter')
            ->willReturn($exporter);
        $db->expects($this->once())
            ->method('getTableList')
            ->willReturn(['dbtest']);
        $db->expects($this->once())
            ->method('getPrefix')
            ->willReturn('');

        $input  = new ArrayInput(
            [
                'command'  => 'database:export',
                '--table'  => 'unexisting_table',
                '--folder' => $this->testPath,
            ]
        );
        $output = new BufferedOutput();

        $application = new Application($input, $output);

        $command = new ExportCommand($db);
        $command->setApplication($application);

        $this->assertSame(1, $command->execute($input, $output));

        $screenOutput = $output->fetch();
        $this->assertStringContainsString('The unexisting_table table does not exist', $screenOutput);
    }
}
