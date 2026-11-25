<?php

namespace App\Imports\Exceptions;

use RuntimeException;

/**
 * The spreadsheet header does not match the layout expected by the importer, so nothing is imported.
 */
class InvalidImportLayoutException extends RuntimeException
{
    /**
     * Build the exception listing the columns the spreadsheet is missing.
     *
     * @param  list<string>  $missingColumns
     */
    public static function missingColumns(array $missingColumns): self
    {
        return new self('Cabeçalho da planilha inválido: colunas ausentes: '.implode(', ', $missingColumns).'.');
    }

    /**
     * Build the exception for a spreadsheet without any header row.
     */
    public static function emptySpreadsheet(): self
    {
        return new self('Cabeçalho da planilha inválido: a planilha está vazia.');
    }
}
