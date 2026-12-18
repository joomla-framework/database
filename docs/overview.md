## Overview

The Database package provides an abstraction layer for cross-database compatibility in PHP applications.


## Exporting tables

The exporter of a driver (`$db->getExporter()`, available for MySQL and PostgreSQL) creates an XML document with the
structure and, with `withData(true)`, the rows of one or more tables. There are two ways to get the document:

```php
$exporter = $db->getExporter()
    ->from('#__content')
    ->withStructure()
    ->withData(true);

// 1. As a string. The whole document is built in memory.
$xml = (string) $exporter;

// 2. Written to a stream. The rows are read and written one by one.
$stream = fopen('/path/to/content.xml', 'wb');
$exporter->writeTo($stream);
fclose($stream);
```

Both produce the same document. Use `writeTo()` for tables with data: casting to a string needs several times the
size of the table as memory, because all rows are loaded into an array and the document is put together from an array
of lines. With `writeTo()` the memory needed by PHP does not grow with the number of rows. What remains is the result
set that the database client library buffers for the running query.

The two also differ in how errors are reported. Casting to a string returns an empty string if the exporter is not
set up or a query fails. `writeTo()` throws the exception.

The `database:export` console command writes each table with `writeTo()`. With the `--zip` option the files are
still read into memory together when the archive is created.

An exporter of your own, which extends `DatabaseExporter`, works with `writeTo()` as it is: the method then writes
the result of `buildXml()`. To have its rows written one by one, set the protected property `$xmlRootElement` to the
name of the root element of its document. The document then has the layout of the exporters in this package: the
root element, one `database` element, the lines returned by `buildXmlStructure()` and the data.
