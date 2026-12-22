<?php

namespace Tests\Unit\OfficialDocuments;

use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ReleveDecisionAnnuelleTest extends TestCase
{
    public function test_les_deux_modeles_respectent_le_libelle_du_jury_et_la_mention_absente(): void
    {
        config(['cache.default' => 'array']);
        Cache::put('setting_school_logo', '', 60);
        Cache::put('setting_ui.mobile_shell.enabled', false, 60);

        foreach (['pdf.lmd-releve-notes', 'pdf.lmd-releve-notes-mesrs'] as $modele) {
            $rendre = static fn (array $totaux) => view($modele, [
                'snapshot' => ['student' => ['birth_date' => '2001-03-12'], 'totals' => $totaux, 'document' => ['reference' => 'REL-TEST', 'version' => 1]],
                'verificationCode' => 'TEST',
            ])->render();

            $html = $rendre(['average' => 7, 'mention' => null, 'decision' => 'Admis au rattrapage']);
            $this->assertStringContainsString('Décision annuelle', $html);
            $this->assertStringContainsString('Admis au rattrapage', $html);
            $this->assertStringNotContainsString('Insuffisant', $html);
            $this->assertStringNotContainsString('Décision annuelle', $rendre([]));
        }
    }
}
