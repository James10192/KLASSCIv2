<?php

namespace App\Exports;

use App\Exports\Support\NomsDeFeuilles;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Une feuille par classe et par semestre. */
class LmdPreparationJuryExport implements FromCollection, WithMultipleSheets
{
    public function __construct(private array $payloads) {}

    public function sheets(): array
    {
        $noms = new NomsDeFeuilles;

        return array_map(
            fn (array $p) => new LmdPvSemestreDetailleExport($p, $noms->nom((string) $p['classe'], ' - S'.$p['semestre'])),
            $this->payloads,
        );
    }

    public function collection(): Collection
    {
        return collect();
    }
}
