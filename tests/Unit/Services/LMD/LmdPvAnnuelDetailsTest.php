<?php

namespace Tests\Unit\Services\LMD;

use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPLMDJuryDecision;
use App\Models\ESBTPLMDResultatECUE;
use App\Models\ESBTPLMDResultatUE;
use App\Services\LMD\LmdPvAnnuelAssembler;
use ReflectionMethod;
use Tests\TestCase;

class LmdPvAnnuelDetailsTest extends TestCase
{
    public function test_le_bareme_ne_remplace_pas_une_mention_absente_du_jury(): void
    {
        $assembleur = new LmdPvAnnuelAssembler;
        $mention = new ReflectionMethod($assembleur, 'mention');
        $bareme = [['min' => 0, 'max' => 10, 'slug' => 'insuffisant', 'label' => 'Insuffisant']];
        self::assertSame('Insuffisant', $mention->invoke($assembleur, null, 7, $bareme));
        self::assertNull($mention->invoke($assembleur, null, null, $bareme));

        $decision = new ESBTPLMDJuryDecision;
        $decision->decision = 'rattrapage';
        foreach ([null, '', ' '] as $vide) {
            $decision->mention = $vide;
            self::assertNull($mention->invoke($assembleur, $decision, 7, $bareme));
        }
        $decision->decision = 'admis';
        $decision->mention = 'bien';
        self::assertSame('Bien', $mention->invoke($assembleur, $decision, 15, $bareme));
    }

    public function test_les_notes_figees_et_les_ecues_restent_alignees_par_identifiant(): void
    {
        $assembleur = new LmdPvAnnuelAssembler;
        $methode = new ReflectionMethod($assembleur, 'detailSemestre');
        $entetes = [];
        $notes = [
            ['comptee' => true, 'type' => 'devoir', 'bareme_effectif' => 10, 'valeur' => 8, 'absent' => false, 'coefficient_effectif' => 1],
            ['comptee' => true, 'type' => 'devoir', 'bareme_effectif' => 20, 'valeur' => 12, 'absent' => false, 'coefficient_effectif' => 3],
            ['comptee' => true, 'type' => 'examen', 'bareme_effectif' => 20, 'valeur' => null, 'absent' => true, 'coefficient_effectif' => 1],
            ['comptee' => false],
        ];
        foreach ([41, 52] as $mid) {
            $b = new ESBTPLMDBulletin;
            $b->id = $mid;
            $b->etudiant_id = 1;
            if ($mid === 41) {
                $b->generation_proof = ['schema' => 2, 'bulletin_id' => 41, 'unites' => [
                    ['ue_id' => 12, 'ecues' => [['matiere_id' => 41, 'session_normale' => ['notes' => $notes]]]],
                ]];
            }
            $e = new ESBTPLMDResultatECUE(['matiere_id' => $mid, 'moyenne' => 10, 'note_rattrapage' => $mid === 41 ? 0 : null]);
            $e->setRelation('matiere', null);
            $ue = new ESBTPLMDResultatUE(['unite_enseignement_id' => 12, 'statut' => 'AQ']);
            $ue->setRelation('uniteEnseignement', null);
            $ue->setRelation('resultatsECUEs', collect([$e]));
            $b->setRelation('resultatsUEs', collect([$ue]));
            $b->decision_deliberation = 'admis';
            $s2 = new ESBTPLMDJuryDecision;
            $s2->decision = 'ajourne';
            $avecDecision = $methode->invokeArgs($assembleur, [$b, &$entetes, '2026', [], [], $s2]);
            self::assertSame('Ajourné', $avecDecision['decision']);
            $ligne = $methode->invokeArgs($assembleur, [$b, &$entetes, '2026', ['1:12' => '2025'], [], null]);
            self::assertNull($ligne['decision']);
            self::assertSame('2025', $ligne['ues'][12]['annee']);
            self::assertSame($mid === 41 ? 'SR' : 'SN', $ligne['session']);
            $ecues = $ligne['ues'][12]['ecues'];
            self::assertSame([$mid], array_keys($ecues));
            self::assertSame($mid === 41 ? 13.0 : null, $ecues[$mid]['cc']);
            self::assertSame($mid === 41 ? 0.0 : null, $ecues[$mid]['cm']);
        }
        self::assertSame([41, 52], array_keys($entetes[12]['ecues']));
    }
}
