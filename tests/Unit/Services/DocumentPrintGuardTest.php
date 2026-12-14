<?php

namespace Tests\Unit\Services;

use App\Exceptions\ImpressionBloquee;
use App\Models\User;
use App\Services\DocumentPrintGuard;
use App\Services\PrintDecision;
use App\Services\SoldeEtudiant;
use App\Services\TenantScolariteSettings;
use Mockery;
use Tests\TestCase;

class DocumentPrintGuardTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_solde_blocks_before_approval(): void
    {
        $decision = $this->guard(solde: 25000)->decide($this->printer(), 'certificat', 1);

        $this->assertSame(PrintDecision::SOLDE, $decision->reason);
        $this->assertFalse($decision->allowed);
    }

    public function test_setting_off_skips_both_gates(): void
    {
        $decision = $this->guard(solde: 40000, settingOn: false)->decide($this->printer(), 'certificat', 1);

        $this->assertTrue($decision->allowed);
        $this->assertFalse($decision->gated);
    }

    public function test_assert_printable_throws_impression_bloquee(): void
    {
        $this->expectException(ImpressionBloquee::class);

        $this->guard(solde: 1000)->assertPrintable($this->printer(), 'certificat', 1);
    }

    public function test_export_passes_through_when_setting_off(): void
    {
        $filtre = $this->guard(solde: 40000, settingOn: false)->filtrerExport($this->printer(), 'bulletin', [
            (object) ['id' => 1, 'etudiant_id' => 10],
        ]);

        $this->assertSame([1], $filtre['allowed_ids']);
        $this->assertSame(0, $filtre['bloques_solde']);
        $this->assertSame(0, $filtre['bloques_approbation']);
    }

    public function test_export_does_not_count_permission_as_approval(): void
    {
        $user = Mockery::mock(User::class);
        $user->shouldReceive('can')->andReturn(false);

        $filtre = $this->guard(solde: 0)->filtrerExport($user, 'bulletin', [
            (object) ['id' => 1, 'etudiant_id' => 10],
        ]);

        $this->assertSame([], $filtre['allowed_ids']);
        $this->assertSame(0, $filtre['bloques_solde']);
        $this->assertSame(0, $filtre['bloques_approbation']);
    }

    public function test_droit_export_lmd_permet_impression_quand_la_validation_est_desactivee(): void
    {
        $user = Mockery::mock(User::class);
        $user->shouldReceive('can')->andReturnUsing(fn (string $permission) => $permission === 'lmd.bulletins.export.bulk');

        $documents = [(object) ['id' => 17, 'etudiant_id' => 99]];
        $filtre = $this->guard(solde: 12000, settingOn: false)->filtrerExport($user, 'bulletin', $documents, true);

        $this->assertSame([17], $filtre['allowed_ids']);
        $this->assertSame(0, $filtre['bloques_approbation']);
    }

    public function test_export_lmd_refuse_un_utilisateur_sans_droit_d_impression_meme_sans_validation(): void
    {
        $user = Mockery::mock(User::class);
        $user->shouldReceive('can')->andReturn(false);

        $documents = [(object) ['id' => 18, 'etudiant_id' => 99]];
        $filtre = $this->guard(solde: 0, settingOn: false)->filtrerExport($user, 'bulletin', $documents, true);

        $this->assertSame([], $filtre['allowed_ids']);
        $this->assertSame(1, $filtre['bloques_approbation']);
    }

    public function test_export_bts_refuses_revoked_print_permission_even_when_setting_is_off(): void
    {
        $user = Mockery::mock(User::class);
        $user->shouldReceive('can')->andReturn(false);

        $filtre = $this->guard(solde: 0, settingOn: false)->filtrerExport($user, 'bulletin', [
            (object) ['id' => 19, 'etudiant_id' => 99],
        ]);

        $this->assertSame([], $filtre['allowed_ids']);
    }

    public function test_individual_lmd_document_accepts_its_dedicated_print_permission(): void
    {
        $user = Mockery::mock(User::class);
        $user->shouldReceive('can')->andReturnUsing(
            fn (string $permission) => $permission === 'lmd.bulletins.export.bulk'
        );

        $withLmd = $this->guard(solde: 0, settingOn: false)->decide($user, 'bulletin', 99, 19, true);
        $withoutLmd = $this->guard(solde: 0, settingOn: false)->decide($user, 'bulletin', 99, 19);

        $this->assertTrue($withLmd->allowed);
        $this->assertFalse($withoutLmd->allowed);
        $this->assertSame(PrintDecision::PERMISSION, $withoutLmd->reason);
    }

    public function test_lecture_etudiant_ou_bulletin_ne_permet_pas_impression_scolarite(): void
    {
        foreach (['students.view', 'bulletins.view', 'documents.view'] as $droit) {
            $user = Mockery::mock(User::class);
            $user->shouldReceive('canAny')->andReturnUsing(fn (array $permissions) => in_array($droit, $permissions, true));
            foreach (['certificat', 'attestation'] as $type) {
                $decision = $this->guard(solde: 0, settingOn: false)->decide($user, $type, 1);
                $this->assertFalse($decision->allowed);
                $this->assertSame(PrintDecision::PERMISSION, $decision->reason);
            }
        }
    }

    public function test_les_permissions_specifiques_ne_s_etendent_pas_a_l_autre_document(): void
    {
        foreach (['certificates.print' => 'certificat', 'attestations.print' => 'attestation'] as $permission => $autorise) {
            $user = Mockery::mock(User::class);
            $user->shouldReceive('canAny')->andReturnUsing(fn (array $droits) => in_array($permission, $droits, true));
            foreach (['certificat', 'attestation'] as $type) {
                $decision = $this->guard(solde: 0, settingOn: false)->decide($user, $type, 1);
                $this->assertSame($type === $autorise, $decision->allowed);
            }
        }
    }

    private function printer(): User
    {
        $user = Mockery::mock(User::class);
        $user->shouldReceive('can')->andReturn(true);
        $user->shouldReceive('canAny')->andReturnUsing(fn (array $permissions) => in_array('documents.print', $permissions, true));

        return $user;
    }

    private function settings(bool $on): TenantScolariteSettings
    {
        $settings = Mockery::mock(TenantScolariteSettings::class);
        $settings->shouldReceive('printRequiresApproval')->andReturn($on);

        return $settings;
    }

    private function guard(float $solde, bool $settingOn = true): DocumentPrintGuard
    {
        $soldes = Mockery::mock(SoldeEtudiant::class);
        $soldes->shouldReceive('impaye')->andReturn($solde);
        $soldes->shouldReceive('impayes')->andReturnUsing(
            fn (array $ids) => array_fill_keys($ids, $solde)
        );

        return new DocumentPrintGuard($this->settings($settingOn), $soldes);
    }
}
