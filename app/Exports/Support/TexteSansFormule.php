<?php

namespace App\Exports\Support;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Un nom qui commence par « = » reste un nom, et un matricule « 0012 » garde
 * ses zéros. Les notes, même lues en base comme des chaînes, restent des nombres.
 *
 * À associer à WithStrictNullComparison : sans lui, une note 0 sort vide.
 */
class TexteSansFormule extends DefaultValueBinder
{
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value) && $value !== '' && ! preg_match('/^-?(0|[1-9]\d{0,9})(\.\d+)?$/', $value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
