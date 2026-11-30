<?php

namespace Tests\Unit\Exports;

use App\Domain\Exports\Reports\LmdReleveConsultationReport;
use App\Domain\Releves\LmdReleveConsultation;
use App\Services\LMDBulletinService;
use Mockery;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

final class LmdReleveConsultationTest extends TestCase
{
    public function test_periode_absente_et_note_zero_restent_distinctes_dans_excel(): void
    {
        $service = new LmdReleveConsultation(Mockery::mock(LMDBulletinService::class), Mockery::mock(\App\Services\DocumentPrintGuard::class));
        $missing = $service->periode(4, null);
        $published = array_replace($service->periode(3, null), ['etat'=>'Publié','moyenne'=>0.0,'credits_acquis'=>0,'credits_totaux'=>30,
            'ues'=>[['code'=>'UE1','nom'=>'Mathématiques','credits'=>5,'moyenne'=>0.0,'statut'=>'NAQ',
                'ecues'=>[['code'=>'EC1','nom'=>'Analyse','credits'=>5,'normale'=>0.0,'rattrapage'=>null,'effective'=>0.0]]]]]);
        $payload = ['classe'=>'L2','classe_id'=>1,'annee'=>'2026-2027','annee_id'=>2,'semestres'=>[3,4],
            'etudiants'=>[['id'=>1,'matricule'=>'00012','nom'=>'=Texte','periodes'=>[$published,$missing]]]];
        $report = new LmdReleveConsultationReport($payload);
        $this->assertSame($payload, $report->viewData()['payload']);
        $export = $report->excelExport();
        $rows = $export->collection()->all();
        $this->assertCount(4, $rows);
        $this->assertSame(0.0, $rows[2][11]);
        $this->assertNull($rows[2][10]);
        $this->assertSame('Non généré', $rows[3][3]);
        $this->assertNull($rows[3][11]);
        $sheet = (new Spreadsheet())->getActiveSheet();
        $export->bindValue($sheet->getCell('A1'), '00012');
        $export->bindValue($sheet->getCell('B1'), '=Texte');
        $this->assertSame('00012', $sheet->getCell('A1')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B1')->getDataType());
    }
}
