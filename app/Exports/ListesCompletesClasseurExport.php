<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class ListesCompletesClasseurExport implements WithMultipleSheets
{
    public function __construct(private array $exports) {}

    public function sheets(): array
    {
        return $this->exports;
    }
}
