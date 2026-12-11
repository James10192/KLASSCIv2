<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\LMD\LmdGenerationSourceFreshness;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LmdGenerationSourceFreshnessTest extends TestCase
{
    private static function trace(array $notes): array
    {
        return ['schema' => 2, 'unites' => [['historique_conserve' => false, 'ecues' => [[
            'matiere_id' => 7, 'session_normale' => ['notes' => $notes],
        ]]]]];
    }

    public function test_roundtrip_json_et_ordre_des_cles_ne_changent_pas_la_preuve(): void
    {
        $note = LmdGenerationSourceFreshness::projection(1, 2, 'examen', 0, true, 20, 1);
        $figee = array_reverse(json_decode(json_encode($note, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR), true);
        self::assertSame(['status' => 'current_sources_match', 'ecue_count' => 1],
            LmdGenerationSourceFreshness::verifier(self::trace([$figee]), [7 => [$note]]));
    }

    #[DataProvider('divergences')]
    public function test_une_modification_meme_sans_effet_sur_la_moyenne_est_refusee(string $champ, mixed $valeur): void
    {
        $actuelle = LmdGenerationSourceFreshness::projection(1, 2, 'examen', 0, true, 20, 1);
        $figee = $actuelle;
        $figee[$champ] = $valeur;
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Les notes sources normales LMD ont changé');
        LmdGenerationSourceFreshness::verifier(self::trace([$figee]), [7 => [$actuelle]]);
    }

    public static function divergences(): array
    {
        return [
            'zero contre null avec absence maintenue' => ['valeur', null],
            'zero contre chaine' => ['valeur', '0'],
            'booleen contre entier' => ['absent', 1],
            'identifiant contre chaine' => ['note_id', '1'],
            'coefficient modifie' => ['coefficient_effectif', 2],
            'bareme modifie' => ['bareme_effectif', 10],
            'inclusion modifiee' => ['comptee', false],
        ];
    }
}
