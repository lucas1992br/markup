<?php

namespace App\Imports\Exceptions;

use InvalidArgumentException;

/**
 * A spreadsheet row (or the order built from it) holds data that cannot be imported; the import
 * logs it in `import_errors` and goes on with the next rows.
 */
class InvalidImportedDataException extends InvalidArgumentException {}
