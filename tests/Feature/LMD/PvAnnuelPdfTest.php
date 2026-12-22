<?php

namespace Tests\Feature\LMD;

use Barryvdh\DomPDF\Facade\Pdf;
use Tests\TestCase;

class PvAnnuelPdfTest extends TestCase
{
    public function test_le_pdf_separe_les_blocs_sans_decaler_les_notes_manquantes(): void
    {
        $school = ['name' => 'École de démonstration'];
        $payload = [
            'semestres' => ['premier' => 3, 'second' => 4],
            'rows' => [[
                'ordre' => 1, 'matricule' => 'ESSAI', 'nom' => 'Exemple', 'prenoms' => 'Camille',
                'date_naissance' => null, 'lieu_naissance' => null, 'sexe' => null,
                'moy_s1' => 12, 'moy_s2' => null, 'moy_annuelle' => null,
                'details' => [3 => ['ues' => [87 => [
                    'ecues' => [11 => ['cc' => 0, 'cm' => null, 'moyenne' => 8.25]],
                ]]]],
            ]],
        ];
        $view = 'esbtp.lmd.jurys.pdf.pv-annuel';
        $summary = view($view, compact('school', 'payload'))->render();
        self::assertStringContainsString('Moy S3', $summary);
        self::assertStringNotContainsString('CECT', $summary);

        $payload['rows'][] = array_replace($payload['rows'][0], [
            'ordre' => 2, 'matricule' => 'ESSAI2', 'moy_s1' => 6, 'moy_s2' => 8, 'moy_annuelle' => 7,
            'credits_annuels' => 0, 'decision' => 'Admis au rattrapage', 'mention_annuelle' => null,
        ]);
        $payload['details'] = [3 => [87 => [
            'name' => 'Mathématiques', 'code' => 'MAT', 'credit' => 5,
            'ecues' => [5 => 'Analyse', 10 => 'Algèbre', 11 => 'Statistiques'],
        ]], 4 => []];
        $html = view($view, compact('school', 'payload'))->render();
        self::assertStringContainsString('7,00 0 Admis au rattrapage —', preg_replace('/\s+/u', ' ', strip_tags($html)));
        self::assertStringContainsString('Partie 2 / 2', $html);
        self::assertStringContainsString('Semestre 4', $html);
        self::assertStringContainsString('5 CECT', $html);
        self::assertStringContainsString('0,00 — 8,25', preg_replace('/\s+/u', ' ', strip_tags($html)));
        self::assertStringStartsWith('%PDF-', Pdf::loadHTML($html)->setPaper('a4', 'landscape')->output());
    }
}
