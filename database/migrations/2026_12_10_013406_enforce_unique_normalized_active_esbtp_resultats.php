<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Expression V1 figée : ne pas modifier lors d'une évolution des alias.
    private const PERIODE = <<<'SQL'
        CASE CAST(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(TRIM(periode)), ' ', ''), '-', ''), '_', ''), 'é', 'e') AS BINARY)
            WHEN 'annual' THEN 'annuel'
            WHEN 'annee' THEN 'annuel'
            WHEN 'annuel' THEN 'annuel'
            WHEN '1' THEN 'semestre1'
            WHEN '01' THEN 'semestre1'
            WHEN 's1' THEN 'semestre1'
            WHEN 's01' THEN 'semestre1'
            WHEN 'semester1' THEN 'semestre1'
            WHEN 'semester01' THEN 'semestre1'
            WHEN 'semestre1' THEN 'semestre1'
            WHEN 'semestre01' THEN 'semestre1'
            WHEN '2' THEN 'semestre2'
            WHEN '02' THEN 'semestre2'
            WHEN 's2' THEN 'semestre2'
            WHEN 's02' THEN 'semestre2'
            WHEN 'semester2' THEN 'semestre2'
            WHEN 'semester02' THEN 'semestre2'
            WHEN 'semestre2' THEN 'semestre2'
            WHEN 'semestre02' THEN 'semestre2'
            WHEN '3' THEN 'semestre3'
            WHEN '03' THEN 'semestre3'
            WHEN 's3' THEN 'semestre3'
            WHEN 's03' THEN 'semestre3'
            WHEN 'semester3' THEN 'semestre3'
            WHEN 'semester03' THEN 'semestre3'
            WHEN 'semestre3' THEN 'semestre3'
            WHEN 'semestre03' THEN 'semestre3'
            WHEN '4' THEN 'semestre4'
            WHEN '04' THEN 'semestre4'
            WHEN 's4' THEN 'semestre4'
            WHEN 's04' THEN 'semestre4'
            WHEN 'semester4' THEN 'semestre4'
            WHEN 'semester04' THEN 'semestre4'
            WHEN 'semestre4' THEN 'semestre4'
            WHEN 'semestre04' THEN 'semestre4'
            WHEN '5' THEN 'semestre5'
            WHEN '05' THEN 'semestre5'
            WHEN 's5' THEN 'semestre5'
            WHEN 's05' THEN 'semestre5'
            WHEN 'semester5' THEN 'semestre5'
            WHEN 'semester05' THEN 'semestre5'
            WHEN 'semestre5' THEN 'semestre5'
            WHEN 'semestre05' THEN 'semestre5'
            WHEN '6' THEN 'semestre6'
            WHEN '06' THEN 'semestre6'
            WHEN 's6' THEN 'semestre6'
            WHEN 's06' THEN 'semestre6'
            WHEN 'semester6' THEN 'semestre6'
            WHEN 'semester06' THEN 'semestre6'
            WHEN 'semestre6' THEN 'semestre6'
            WHEN 'semestre06' THEN 'semestre6'
            WHEN '7' THEN 'semestre7'
            WHEN '07' THEN 'semestre7'
            WHEN 's7' THEN 'semestre7'
            WHEN 's07' THEN 'semestre7'
            WHEN 'semester7' THEN 'semestre7'
            WHEN 'semester07' THEN 'semestre7'
            WHEN 'semestre7' THEN 'semestre7'
            WHEN 'semestre07' THEN 'semestre7'
            WHEN '8' THEN 'semestre8'
            WHEN '08' THEN 'semestre8'
            WHEN 's8' THEN 'semestre8'
            WHEN 's08' THEN 'semestre8'
            WHEN 'semester8' THEN 'semestre8'
            WHEN 'semester08' THEN 'semestre8'
            WHEN 'semestre8' THEN 'semestre8'
            WHEN 'semestre08' THEN 'semestre8'
            WHEN '9' THEN 'semestre9'
            WHEN '09' THEN 'semestre9'
            WHEN 's9' THEN 'semestre9'
            WHEN 's09' THEN 'semestre9'
            WHEN 'semester9' THEN 'semestre9'
            WHEN 'semester09' THEN 'semestre9'
            WHEN 'semestre9' THEN 'semestre9'
            WHEN 'semestre09' THEN 'semestre9'
            WHEN '10' THEN 'semestre10'
            WHEN 's10' THEN 'semestre10'
            WHEN 'semester10' THEN 'semestre10'
            WHEN 'semestre10' THEN 'semestre10'
            WHEN '11' THEN 'semestre11'
            WHEN 's11' THEN 'semestre11'
            WHEN 'semester11' THEN 'semestre11'
            WHEN 'semestre11' THEN 'semestre11'
            WHEN '12' THEN 'semestre12'
            WHEN 's12' THEN 'semestre12'
            WHEN 'semester12' THEN 'semestre12'
            WHEN 'semestre12' THEN 'semestre12'
            WHEN '13' THEN 'semestre13'
            WHEN 's13' THEN 'semestre13'
            WHEN 'semester13' THEN 'semestre13'
            WHEN 'semestre13' THEN 'semestre13'
            WHEN '14' THEN 'semestre14'
            WHEN 's14' THEN 'semestre14'
            WHEN 'semester14' THEN 'semestre14'
            WHEN 'semestre14' THEN 'semestre14'
            ELSE NULL END
        SQL;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $lignes = DB::table('esbtp_resultats')
            ->whereNull('deleted_at')->whereNull('archived_at')
            ->select('etudiant_id', 'classe_id', 'matiere_id', 'annee_universitaire_id')
            ->selectRaw(self::PERIODE.' AS canonique');
        $conflits = DB::query()->fromSub($lignes, 'lignes')
            ->whereNotNull('canonique')
            ->groupBy('etudiant_id', 'classe_id', 'matiere_id', 'annee_universitaire_id', 'canonique')
            ->havingRaw('COUNT(*) > 1')->exists();
        if ($conflits) {
            throw new \RuntimeException('Périodes actives en conflit : exécuter resultats:audit-unicite --periodes par année avant migration. Aucune donnée modifiée.');
        }

        $prefix = $this->colonnePreparee()
            ? '' : $this->definitionColonne().', ';
        DB::statement('ALTER TABLE esbtp_resultats '.$prefix.'
            ADD UNIQUE INDEX esbtp_resultats_unique_periode (etudiant_id, classe_id, matiere_id, annee_universitaire_id, periode_metier_active)');
    }

    private function colonnePreparee(): bool
    {
        $column = DB::selectOne("SHOW COLUMNS FROM esbtp_resultats WHERE Field = 'periode_metier_active'", [], false);
        if ($column && ! str_contains(strtoupper($column->Extra), 'VIRTUAL')) {
            throw new \RuntimeException('Colonne de période existante incompatible.');
        }

        return $column !== null;
    }

    /** Préparation explicite hors migrateur. La migration reste en attente. */
    public function preparerLecture(): void
    {
        if (! $this->colonnePreparee()) {
            DB::statement('ALTER TABLE esbtp_resultats '.$this->definitionColonne());
        }
    }

    private function definitionColonne(): string
    {
        return 'ADD COLUMN periode_metier_active VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin
                GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL AND archived_at IS NULL THEN ('.self::PERIODE.') ELSE NULL END) VIRTUAL';
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE esbtp_resultats
            DROP INDEX esbtp_resultats_unique_periode,
            DROP COLUMN periode_metier_active');
    }
};
