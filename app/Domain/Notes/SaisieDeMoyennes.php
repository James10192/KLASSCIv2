<?php

namespace App\Domain\Notes;

use App\Domain\Academique\CoherenceSystemeAcademique;
use App\Exceptions\CoefficientMissingException;
use App\Models\ESBTPBulletin;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPResultat;
use App\Services\AppreciationScaleService;
use App\Services\BulletinService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistrer ou retirer des moyennes de matiere pour UN eleve, sur UNE
 * classe et UN semestre : ce que fait l'ecran « Modifier les moyennes », sans
 * l'ecran. Sert aux reclamations traitees a distance.
 *
 * Meme ecriture que `ESBTPResultatController::updateMoyennes()` — coefficient
 * de la ligne existante, sinon celui de la combinaison (absence refusee) ;
 * appreciation tiree du bareme — pour qu'une moyenne posee ici ne se
 * distingue en rien d'une moyenne posee a l'ecran.
 *
 * Deux ecarts, voulus :
 *  - le retrait est une suppression DOUCE (l'ecran supprime en dur). Une
 *    reclamation se conteste ; la ligne d'avant doit pouvoir revenir, et
 *    l'audit garder qui l'a retiree ;
 *  - tout ou rien, dans une transaction : le garde d'`ESBTPResultat` (une ECUE
 *    dans une classe BTS) peut lever au milieu de la liste.
 *
 * Une moyenne enregistree l'emporte sur les notes au bulletin. La retirer
 * rend la main aux notes de la matiere, s'il y en a.
 */
final class SaisieDeMoyennes
{
    public function __construct(
        private BulletinService $bulletins,
        private AppreciationScaleService $appreciations,
    ) {
    }

    /**
     * @param  array<int, array{matiere_id:int, moyenne:float|int|string|null}>  $lignes
     * @return array{lignes: array<int, array<string,mixed>>, bulletins_a_regenerer: array<int,int>}
     */
    public function appliquer(
        int $etudiantId,
        ESBTPClasse $classe,
        int $anneeId,
        string $periode,
        array $lignes,
        bool $simuler,
        ?int $auteurId,
        ?array $lignesAttendues = null,
        ?string $canal = null,
        ?string $motif = null,
    ): array {
        $traiter = function () use ($etudiantId, $classe, $anneeId, $periode, $lignes, $simuler, $auteurId, $lignesAttendues, $canal, $motif): array {
            // Même verrou dossier que le recalcul, la génération et la saisie web.
            // La simulation reste en lecture seule, sans verrou d'écriture.
            if (! $simuler) {
                ESBTPEtudiant::withTrashed()->whereKey($etudiantId)->lockForUpdate()->firstOrFail(['id']);
            }

            // Les appelants historiques non raccordés ne reçoivent pas
            // artificiellement une preuve de saisie. Les deux canaux connus
            // fournissent un auteur et un motif explicites.
            if ($canal !== null && (! in_array($canal, ['cli', 'assistant'], true)
                || ($auteurId ?? 0) <= 0 || $motif === null || mb_strlen(trim($motif)) < 10)) {
                throw ValidationException::withMessages(['moyennes' => 'Contexte de saisie manuelle invalide.']);
            }
            $ids = array_map('intval', array_column($lignes, 'matiere_id'));
            if (count($ids) !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['moyennes' => 'Une matière ne peut être saisie deux fois.']);
            }

            $matieres = ESBTPMatiere::whereIn('id', $ids)->get()->keyBy('id');
            $perimetre = ['etudiant_id' => $etudiantId, 'classe_id' => $classe->id,
                'periode' => $periode, 'annee_universitaire_id' => $anneeId];
            $resultats = ESBTPResultat::where(\Illuminate\Support\Arr::except($perimetre, ['periode']))
                ->periodeMetier($periode)->whereIn('matiere_id', $ids)
                ->orderBy('id')->when(! $simuler, fn ($q) => $q->lockForUpdate())
                ->get()->groupBy('matiere_id');

            $rapport = [];
            $mutations = [];
            // Préparer toutes les lignes avant toute mutation, même en simulation.
            foreach ($lignes as $ligne) {
                $matiere = $matieres->get((int) $ligne['matiere_id']);
                if (! $matiere) {
                    throw ValidationException::withMessages(['moyennes' => 'Matière introuvable.']);
                }
                $this->refuserUneMatiereEtrangere($classe, $matiere);
                $vivantes = $resultats->get($matiere->id, collect());
                if ($vivantes->count() > 1) {
                    throw ValidationException::withMessages([
                        'moyennes' => "« {$matiere->name} » porte plusieurs moyennes enregistrées pour ce semestre : à dédoublonner avant toute saisie.",
                    ]);
                }
                $existante = $vivantes->first();
                if ($existante && $existante->periode !== $periode) {
                    throw ValidationException::withMessages(['moyennes' => 'Période historique non canonique : faites vérifier cette moyenne avant toute saisie.']);
                }
                $avant = $existante?->moyenne === null ? null : (float) $existante->moyenne;
                $cible = $ligne['moyenne'] === null ? null : round((float) $ligne['moyenne'], 2);
                $detail = ['matiere_id' => $matiere->id, 'matiere' => $matiere->name, 'avant' => $avant, 'apres' => $cible];

                if ($cible === null) {
                    $rapport[] = $detail + ['action' => $existante ? 'retiree' : 'absente'];
                    if ($existante && ! $simuler) {
                        $mutations[] = function () use ($existante, $detail): array {
                            if (! $existante->delete()) {
                                throw new \RuntimeException('Retrait de moyenne non enregistré.');
                            }

                            return [$existante, $detail, 'retiree'];
                        };
                    }
                    continue;
                }
                if ($existante && $avant === $cible) {
                    $rapport[] = $detail + ['action' => 'inchangee', 'coefficient' => $existante->coefficient];
                    continue;
                }

                $coefficient = $existante?->coefficient ?? $this->coefficient($matiere->id, $classe->id, $anneeId, $periode, $etudiantId);
                $rapport[] = $detail + ['action' => $existante ? 'modifiee' : 'creee', 'coefficient' => $coefficient];
                if (! $simuler) {
                    $valeurs = ['moyenne' => $cible, 'coefficient' => $coefficient,
                        'appreciation' => $this->appreciations->labelFor($cible, 'bts'), 'updated_by' => $auteurId];
                    $cle = $perimetre + ['matiere_id' => $matiere->id];
                    $mutations[] = function () use ($existante, $valeurs, $cle, $auteurId, $detail): array {
                        if ($existante) {
                            if (! $existante->update($valeurs)) {
                                throw new \RuntimeException('Modification de moyenne non enregistrée.');
                            }

                            return [$existante, $detail, 'modifiee'];
                        }
                        $resultat = ESBTPResultat::create($cle + $valeurs + ['created_by' => $auteurId]);

                        return [$resultat, $detail, 'creee'];
                    };
                }
            }

            // L'état validé par l'assistant est comparé sous le même verrou,
            // à partir des lignes qui seront effectivement écrites. JSON
            // neutralise uniquement la représentation 12.0/12 après transport.
            if ($lignesAttendues !== null && json_encode($rapport, JSON_THROW_ON_ERROR) !== json_encode($lignesAttendues, JSON_THROW_ON_ERROR)) {
                throw ValidationException::withMessages(['moyennes' => 'Ces moyennes ont changé depuis la proposition.']);
            }
            $traces = [];
            foreach ($mutations as $mutation) {
                [$resultat, $detail, $action] = $mutation();
                if ($canal !== null) {
                    $traces[] = $this->traceManuelle($resultat, $detail, $action, $auteurId, $canal, $motif);
                }
            }
            // Écriture synchrone dans la même transaction que les résultats.
            // Ne dépend ni des observers génériques ni de la queue d'audit.
            // Si l'insertion échoue, la mutation métier est annulée.
            foreach (array_chunk($traces, 40) as $lot) {
                DB::table('audits')->insert($lot);
            }

            return $rapport;
        };
        $rapport = $simuler ? $traiter() : DB::transaction($traiter);

        return [
            'lignes' => $rapport,
            'bulletins_a_regenerer' => ESBTPBulletin::where('etudiant_id', $etudiantId)
                ->where('classe_id', $classe->id)
                ->where('annee_universitaire_id', $anneeId)
                ->where('periode', $periode)
                ->pluck('id')->all(),
        ];
    }

    private function traceManuelle(ESBTPResultat $resultat, array $detail, string $action, int $auteurId, string $canal, string $motif): array
    {
        $coordonnees = [
            'etudiant_id' => (int) $resultat->etudiant_id, 'classe_id' => (int) $resultat->classe_id,
            'annee_universitaire_id' => (int) $resultat->annee_universitaire_id,
            'periode' => $resultat->periode, 'matiere_id' => (int) $resultat->matiere_id,
            'coefficient' => (float) $resultat->coefficient,
        ];
        $instant = now();

        return [
            'user_type' => \App\Models\User::class, 'user_id' => $auteurId,
            'auditable_type' => ESBTPResultat::class, 'auditable_id' => $resultat->id,
            'event' => 'bts_saisie_manuelle', 'tags' => 'bts_saisie_manuelle',
            'old_values' => json_encode($coordonnees + ['moyenne' => $detail['avant']], JSON_THROW_ON_ERROR),
            'new_values' => json_encode($coordonnees + ['moyenne' => $detail['apres'], 'action' => $action,
                'canal' => $canal, 'motif_sha256' => hash('sha256', trim($motif)), 'schema' => 1], JSON_THROW_ON_ERROR),
            'created_at' => $instant, 'updated_at' => $instant,
        ];
    }

    private function refuserUneMatiereEtrangere(ESBTPClasse $classe, ESBTPMatiere $matiere): void
    {
        if (! CoherenceSystemeAcademique::estCoherente($classe->systeme_academique, $matiere->unite_enseignement_id)) {
            throw ValidationException::withMessages([
                'moyennes' => CoherenceSystemeAcademique::messageDeRefus($classe->systeme_academique, $classe->name, $matiere->name),
            ]);
        }
    }

    /** Même contrat que la saisie web : aucun coefficient inventé. */
    private function coefficient(int $matiereId, int $classeId, int $anneeId, string $periode, int $etudiantId): float
    {
        try {
            return $this->bulletins->getCoefficientForCombination($matiereId, $classeId, $anneeId, $periode, $etudiantId);
        } catch (CoefficientMissingException $exception) {
            throw ValidationException::withMessages(['moyennes' => $exception->getMessage()]);
        }
    }
}
