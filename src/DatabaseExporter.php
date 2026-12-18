<?php

/**
 * Part of the Joomla Framework Database Package
 *
 * @copyright  Copyright (C) 2005 - 2021 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE
 */

namespace Joomla\Database;

/**
 * Joomla Framework Database Exporter Class
 *
 * @since  1.0
 */
abstract class DatabaseExporter
{
    /**
     * The type of output format.
     *
     * @var    string
     * @since  1.0
     */
    protected $asFormat = 'xml';

    /**
     * An array of cached data.
     *
     * @var    array
     * @since  1.0
     */
    protected $cache = ['columns' => [], 'keys' => []];

    /**
     * The database connector to use for exporting structure and/or data.
     *
     * @var    DatabaseInterface
     * @since  1.0
     */
    protected $db;

    /**
     * An array input sources (table names).
     *
     * @var    string[]
     * @since  1.0
     */
    protected $from = [];

    /**
     * An array of options for the exporter.
     *
     * @var    \stdClass
     * @since  1.0
     */
    protected $options;

    /**
     * The name of the root element of the XML document.
     *
     * An exporter which sets it can write the export row by row with writeTo(). The document then has to have the
     * layout the exporters of this package use: the root element, one database element, the lines of
     * buildXmlStructure() and the lines of the data. Without it writeTo() writes the result of buildXml().
     *
     * @var    string|null
     * @since  __DEPLOY_VERSION__
     */
    protected $xmlRootElement;

    /**
     * Constructor.
     *
     * Sets up the default options for the exporter.
     *
     * @since   1.0
     */
    public function __construct()
    {
        $this->options = new \stdClass();

        // Set up the class defaults:

        // Export not only structure
        $this->withStructure();
        $this->withData();

        // Export as xml.
        $this->asXml();

        // Default destination is a string using $output = (string) $exporter;
    }

    /**
     * Magic function to exports the data to a string.
     *
     * @return  string
     *
     * @since   1.0
     */
    public function __toString()
    {
        $buffer = '';

        try {
            // Check everything is ok to run first.
            $this->check();

            // Get the format.
            switch ($this->asFormat) {
                case 'xml':
                default:
                    $buffer = $this->buildXml();

                    break;
            }
        } catch (\Exception $e) {
            // Do nothing
        }

        return $buffer;
    }

    /**
     * Set the output option for the exporter to XML format.
     *
     * @return  $this
     *
     * @since   1.0
     */
    public function asXml()
    {
        $this->asFormat = 'xml';

        return $this;
    }

    /**
     * Builds the XML data for the tables to export.
     *
     * @return  string  An XML string
     *
     * @since   1.0
     * @throws  \Exception if an error occurs.
     */
    abstract protected function buildXml();

    /**
     * Builds the XML structure to export.
     *
     * @return  array  An array of XML lines (strings).
     *
     * @since   1.0
     * @throws  \Exception if an error occurs.
     */
    abstract protected function buildXmlStructure();

    /**
     * Checks if all data and options are in order prior to exporting.
     *
     * @return  $this
     *
     * @since   1.0
     * @throws  \Exception if an error is encountered.
     */
    abstract public function check();

    /**
     * Specifies a list of table names to export.
     *
     * @param   string[]|string  $from  The name of a single table, or an array of the table names to export.
     *
     * @return  $this
     *
     * @since   1.0
     * @throws  \InvalidArgumentException
     */
    public function from($from)
    {
        if (\is_string($from)) {
            $this->from = [$from];
        } elseif (\is_array($from)) {
            $this->from = $from;
        } else {
            throw new \InvalidArgumentException('The exporter requires either a single table name or array of table names');
        }

        return $this;
    }

    /**
     * Get the generic name of the table, converting the database prefix to the wildcard string.
     *
     * @param   string  $table  The name of the table.
     *
     * @return  string  The name of the table with the database prefix replaced with #__.
     *
     * @since   1.0
     */
    protected function getGenericTableName($table)
    {
        $prefix = $this->db->getPrefix();

        // Replace the magic prefix if found.
        return preg_replace("|^$prefix|", '#__', $table);
    }

    /**
     * Escape a value for use in an XML attribute or element.
     *
     * @param   mixed  $value  The value to escape.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function escapeXml($value): string
    {
        return htmlspecialchars((string) $value, \ENT_QUOTES | \ENT_XML1, 'UTF-8');
    }

    /**
     * Sets the database connector to use for importing structure and/or data.
     *
     * @param   DatabaseInterface  $db  The database connector.
     *
     * @return  $this
     *
     * @since   1.0
     */
    public function setDbo(DatabaseInterface $db)
    {
        $this->db = $db;

        return $this;
    }

    /**
     * Sets an internal option to export the structure of the input table(s).
     *
     * @param   boolean  $setting  True to export the structure, false to not.
     *
     * @return  $this
     *
     * @since   1.0
     */
    public function withStructure($setting = true)
    {
        $this->options->withStructure = (bool) $setting;

        return $this;
    }

    /**
     * Sets an internal option to export the data of the input table(s).
     *
     * @param   boolean  $setting  True to export the data, false to not.
     *
     * @return  $this
     *
     * @since   2.0.0
     */
    public function withData($setting = false)
    {
        $this->options->withData = (bool) $setting;

        return $this;
    }

    /**
     * Builds the XML data to export.
     *
     * @return  array  An array of XML lines (strings).
     *
     * @since   2.0.0
     * @throws  \Exception if an error occurs.
     */
    protected function buildXmlData()
    {
        return iterator_to_array($this->generateXmlData(false), false);
    }

    /**
     * Generates the lines of the XML data to export, one table row at a time.
     *
     * @param   boolean  $iterate  True to fetch the rows one by one through the iterator of the database driver, if
     *                             it has one, instead of loading all rows of a table into an array first.
     *
     * @return  \Generator<int, string>  The XML lines
     *
     * @since   __DEPLOY_VERSION__
     * @throws  \Exception if an error occurs.
     */
    protected function generateXmlData(bool $iterate = true): \Generator
    {
        foreach ($this->from as $table) {
            // Replace the magic prefix if found.
            $table = $this->getGenericTableName($table);

            // Get the details columns information.
            $fields  = $this->db->getTableColumns($table, false);
            $colblob = [];

            foreach ($fields as $field) {
                // Catch binary columns, which are exported base64 encoded
                if (preg_match('/^((tiny|medium|long)?blob|(var)?binary\(.*)$/i', $field->Type)) {
                    $colblob[] = $field->Field;
                }
            }

            $this->db->setQuery(
                $this->db->createQuery()
                    ->select($this->db->quoteName(array_keys($fields)))
                    ->from($this->db->quoteName($table))
            );

            if ($iterate && $this->db instanceof DatabaseDriver) {
                $rows = $this->db->getIterator();
            } else {
                $rows = $this->db->loadObjectList();
            }

            $hasRows = false;

            foreach ($rows as $row) {
                // A table without rows gets no table_data element
                if (!$hasRows) {
                    $hasRows = true;

                    yield '  <table_data name="' . $table . '">';
                }

                yield '   <row>';

                foreach ($row as $key => $value) {
                    if (!in_array($key, $colblob)) {
                        if (is_null($value)) {
                            yield '    <field name="' . $key . '" value_is_null="1"></field>';
                        } else {
                            yield '    <field name="' . $key . '">' . htmlspecialchars($value, ENT_COMPAT, 'UTF-8') . '</field>';
                        }
                    } elseif (is_null($value)) {
                        yield '    <field name="' . $key . '" value_is_null="1"></field>';
                    } else {
                        yield '    <field name="' . $key . '" encoding="base64">' . base64_encode($value) . '</field>';
                    }
                }

                yield '   </row>';
            }

            // Release the result set of this table before the next one is read
            unset($rows);

            if ($hasRows) {
                yield '  </table_data>';
            }
        }
    }

    /**
     * Generates the lines of the XML document to export.
     *
     * @return  \Generator<int, string>  The XML lines
     *
     * @since   __DEPLOY_VERSION__
     * @throws  \Exception if an error occurs.
     */
    private function generateXml(): \Generator
    {
        yield '<?xml version="1.0"?>';
        yield '<' . $this->xmlRootElement . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">';
        yield ' <database name="">';

        if ($this->options->withStructure) {
            yield from $this->buildXmlStructure();
        }

        if ($this->options->withData) {
            yield from $this->generateXmlData();
        }

        yield ' </database>';
        yield '</' . $this->xmlRootElement . '>';
    }

    /**
     * Writes the export to a stream.
     *
     * In contrast to casting the exporter to a string, the document is not built in memory first. The data is read
     * and written row by row, so that the memory needed does not grow with the number of rows that are exported.
     *
     * @param   resource  $stream  A writable stream, for example from fopen()
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     * @throws  \InvalidArgumentException if no stream is given.
     * @throws  \Exception if the exporter is not set up or an error occurs. No exception is swallowed here.
     */
    public function writeTo($stream): void
    {
        if (!\is_resource($stream) || get_resource_type($stream) !== 'stream') {
            throw new \InvalidArgumentException('The exporter requires a stream resource to write to');
        }

        // Check everything is ok to run first.
        $this->check();

        // An exporter which does not name its root element builds the document itself, in memory
        if ($this->xmlRootElement === null) {
            $this->writeChunk($stream, $this->buildXml());

            return;
        }

        $chunk = '';
        $first = true;

        foreach ($this->generateXml() as $line) {
            $chunk .= ($first ? '' : "\n") . $line;
            $first = false;

            if (\strlen($chunk) >= 65536) {
                $this->writeChunk($stream, $chunk);

                $chunk = '';
            }
        }

        $this->writeChunk($stream, $chunk);
    }

    /**
     * Writes a string to a stream completely.
     *
     * @param   resource  $stream  The stream to write to
     * @param   string    $data    The string to write
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     * @throws  \RuntimeException if the stream does not accept the data.
     */
    private function writeChunk($stream, string $data): void
    {
        while ($data !== '') {
            $written = fwrite($stream, $data);

            if ($written === false || $written === 0) {
                throw new \RuntimeException('The export could not be written to the stream');
            }

            $data = substr($data, $written);
        }
    }
}
