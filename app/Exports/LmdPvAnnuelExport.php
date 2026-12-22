<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Une vue annuelle et les deux feuilles de contrôle des notes du même jury. */
final class LmdPvAnnuelExport implements WithMultipleSheets
{
    public function __construct(private readonly array $payload) {}

    public function sheets(): array
    {
        $sheets = [new LmdPvAnnuelFeuille($this->payload)];
        foreach ($this->payload['semestres'] as $semestre) {
            $sheets[] = new LmdPvAnnuelFeuille($this->payload, (int) $semestre);
        }

        return $sheets;
    }
}
