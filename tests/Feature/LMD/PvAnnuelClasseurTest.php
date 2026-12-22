<?php

namespace Tests\Feature\LMD;

use App\Exports\LmdPvAnnuelExport;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

final class PvAnnuelClasseurTest extends TestCase
{
    public function test_les_blocs_du_modele_sont_alignes_sur_les_identifiants_et_non_sur_la_position(): void
    {
        $p = ['semestres' => ['premier' => 3, 'second' => 4], 'classe' => 'L2',
            'annee' => '2025-2026', 'departement' => 'Droit', 'ecole' => ['name' => 'École fictive']];
        foreach ([3, 4] as $s) {
            foreach (range(1, 7) as $ue) {
                $p['details'][$s][$ue] = ['code' => "U$ue", 'name' => 'Droit', 'credit' => 4, 'ecues' => [15 => 'Civil', 18 => 'Pénal']];
            }
        }
        $p['rows'] = [[
            'ordre' => 1, 'matricule' => '0003', 'nom' => '=1+2',
            'details' => [
                3 => ['ues' => [2 => ['ecues' => [18 => ['cc' => 0, 'cm' => 12, 'moyenne' => 9]]]],
                    'moyenne' => 12, 'credits' => 24, 'mention' => 'Assez bien', 'session' => 'SR'],
                4 => ['ues' => [2 => ['ecues' => [15 => ['moyenne' => 14]]]], 'moyenne' => 14],
            ],
            'moy_annuelle' => 13, 'credits_annuels' => 52, 'decision' => 'Admis', 'mention_annuelle' => 'Assez bien',
        ], ['ordre' => 2, 'moy_annuelle' => 7, 'decision' => 'Admis au rattrapage', 'mention_annuelle' => null,
            'details' => [4 => ['credits' => 0]]]];

        $path = tempnam(sys_get_temp_dir(), 'jury');
        try {
            file_put_contents($path, Excel::raw(new LmdPvAnnuelExport($p), 'Xlsx'));
            $doc = IOFactory::load($path);
            self::assertSame(['PV annuel', 'Semestre 3', 'Semestre 4'], $doc->getSheetNames());
            $annual = $doc->getSheet(0);
            foreach (['I10:BD10', 'BE10:CZ10', 'DA10:DD11', 'I11:N11'] as $range) {
                self::assertContains($range, $annual->getMergeCells());
            }
            self::assertSame(DataType::TYPE_STRING, $annual->getCell('C13')->getDataType());
            foreach (['B13' => '0003', 'D5' => 'Droit', 'I10' => 'SEMESTRE 3', 'BE10' => 'SEMESTRE 4',
                'I13' => null, 'O13' => null, 'P13' => 9, 'AY13' => 12, 'BD13' => 'SR', 'BK13' => 14,
                'CU13' => 14, 'CV14' => 0, 'DA13' => 13, 'DB13' => 52, 'DC13' => 'Admis',
                'DD13' => 'Assez bien', 'DA14' => 7, 'DC14' => 'Admis au rattrapage', 'DD14' => null] as $cell => $value) {
                self::assertSame($value, $annual->getCell($cell)->getValue(), $cell);
            }
            $first = $doc->getSheet(1);
            foreach (['I11' => 'Civil', 'I12' => 'CC', 'J12' => 'CM', 'R13' => null, 'U13' => 0, 'V13' => 12,
                'W13' => 9, 'H16' => 'CECT', 'H17' => 4] as $cell => $value) {
                self::assertSame($value, $first->getCell($cell)->getValue(), $cell);
            }
        } finally {
            unlink($path);
        }
    }
}
