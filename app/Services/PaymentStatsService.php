<?php

namespace App\Services;

use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Services\Finances\MontantsNetsParInscription;
use App\Services\Finances\SoldeAnnuel;
use App\Services\Frais\MontantsParFrais;
use App\Services\Frais\SoldesParSouscription;
use Illuminate\Support\Collection;

class PaymentStatsService
{
    private const TOTAUX = [
        'montant_total_attendu' => 0.0,
        'montant_total_recu' => 0.0,
        'net_valide' => 0.0,
        'reste_annuel' => 0.0,
        'credit' => 0.0,
        'a_ventiler' => 0.0,
        'prises_en_charge' => [],
    ];

    /** Même périmètre pour les cartes, la liste AJAX et les exports par statut. */
    public function inscriptionsSuivi($anneeId, $filiereId, $niveauId, bool $avecDetails): Collection
    {
        $query = ESBTPInscription::query()
            ->whereIn('status', ESBTPInscription::STATUTS_ACTIFS_COMPTABLES)
            ->when($anneeId, fn ($q) => $q->where('annee_universitaire_id', $anneeId))
            ->when($filiereId, fn ($q) => $q->where('filiere_id', $filiereId))
            ->when($niveauId, fn ($q) => $q->where('niveau_id', $niveauId))
            ->orderBy('id');

        return $avecDetails
            ? $query->with(['etudiant.user', 'filiere', 'niveauEtude', 'anneeUniversitaire', 'classe'])->get()
            : $query->get(['id']);
    }

    /** Le catalogue ne crée pas de dette. Un versement sans souscription reste visible en crédit. */
    public function suivi(Collection $inscriptions, ?Collection $categories = null, ?int $categorieId = null): array
    {
        $ids = $inscriptions->pluck('id')->all();
        $du = SoldesParSouscription::montantsActifs($ids);
        $parFrais = app(MontantsParFrais::class);
        $paye = $parFrais->netParInscriptionEtFrais($ids);
        // Un frais archivé peut encore être souscrit ou avoir reçu un règlement
        // sur l'année sélectionnée. Conserver alors sa carte et son détail.
        if ($categories === null) {
            $references = [];
            foreach ([$du, $paye] as $parInscription) {
                foreach ($parInscription as $postes) {
                    $references += $postes;
                }
            }
            $categories = ESBTPFraisCategory::query()
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', array_keys($references)))
                ->get();
        }

        $nets = $categorieId ? [] : MontantsNetsParInscription::pour($ids);
        $financeurs = $parFrais->prisesEnChargePour($ids);

        return $this->rapprocher($inscriptions, $categories, $du, $paye, $nets, $categorieId, $financeurs);
    }

    /** Chaque poste est plafonné sur son propre dossier, avant toute somme. */
    public function rapprocher(
        Collection $inscriptions, Collection $categories, array $du, array $paye, array $nets,
        ?int $categorieId = null, array $financeurs = []
    ): array {
        $stats = [];
        foreach ($categories as $category) {
            $stats[$category->id] = self::TOTAUX + [
                'category' => $category,
                'total_etudiants' => $inscriptions->count(),
                'etudiants_concernes' => 0,
                'etudiants_a_jour' => 0,
                'etudiants_en_retard' => 0,
                'etudiants_non_payes' => 0,
            ];
        }
        $groupes = ['etudiants_a_jour' => collect(), 'etudiants_en_retard' => collect(), 'etudiants_non_payes' => collect()];
        $vue = self::TOTAUX + ['etudiants_en_regle' => 0, 'etudiants_en_retard' => 0, 'etudiants_non_payes' => 0];
        $aVerifier = collect();
        foreach ($inscriptions as $inscription) {
            $id = $inscription->id;
            $charges = $du[$id] ?? [];
            $netsFrais = $paye[$id] ?? [];
            $net = (float) ($categorieId ? ($netsFrais[$categorieId] ?? 0) : ($nets[$id] ?? 0));
            $attendu = $regle = 0.0;
            foreach (array_unique(array_merge(array_keys($charges), array_keys($netsFrais))) as $cat) {
                if ($categorieId && $cat != $categorieId) {
                    continue;
                }
                $montant = (float) ($charges[$cat] ?? 0);
                $verse = (float) ($netsFrais[$cat] ?? 0);
                $impute = min($montant, $verse);
                $attendu += $montant;
                $regle += $impute;

                if (! isset($stats[$cat])) {
                    continue;
                }
                $this->cumulerPoste(
                    $stats[$cat], $inscription, $montant, $verse, $impute,
                    $financeurs[$id][$cat] ?? [], $categorieId ? $groupes : null,
                );
            }

            // Un versement non ventilé réduit le solde annuel sans solder un poste.
            $solde = SoldeAnnuel::calculer($attendu, $net, $regle);
            $reste = $solde['reste_annuel'];
            $credit = $solde['credit'];
            $aVentiler = $solde['a_ventiler'];
            $vue['montant_total_attendu'] += $attendu;
            $vue['montant_total_recu'] += $regle;
            $vue['net_valide'] += $net;
            $vue['reste_annuel'] += $reste;
            $vue['credit'] += $credit;
            $vue['a_ventiler'] += $aVentiler;
            $vue['prises_en_charge'] = MontantsParFrais::cumuler($vue['prises_en_charge'],
                MontantsParFrais::totalParFinanceur($financeurs[$id] ?? [], $categorieId ?? 0));
            if ($aVentiler > 0) {
                $aVerifier->push(['inscription' => $inscription, 'montant' => $aVentiler, 'credit' => $credit]);
            }
            if ($attendu > 0) {
                $vue[$reste <= 0 ? 'etudiants_en_regle' : ($net > 0 ? 'etudiants_en_retard' : 'etudiants_non_payes')]++;
            }
        }

        foreach ($stats as &$s) {
            $s['taux_recouvrement'] = self::taux($s);
        }
        unset($s);
        $vue['taux_recouvrement_global'] = self::taux($vue);

        return [
            'categories' => $categories,
            'vueEnsemble' => $vue,
            'statistiquesCategories' => collect($stats)->values(),
            'detailsCategorie' => isset($stats[$categorieId]) ? array_merge($stats[$categorieId], $groupes) : null,
            'aVerifier' => $aVerifier,
        ];
    }

    private function cumulerPoste(
        array &$stats, object $inscription, float $montant, float $verse, float $impute,
        array $prisesEnCharge, ?array $groupes
    ): void {
        $stats['montant_total_attendu'] += $montant;
        $stats['montant_total_recu'] += $impute;
        $stats['net_valide'] += $verse;
        $stats['credit'] += $verse - $impute;
        $stats['prises_en_charge'] = MontantsParFrais::cumuler($stats['prises_en_charge'], $prisesEnCharge);
        if ($montant > 0) {
            $stats['etudiants_concernes']++;
            $statut = $impute >= $montant ? 'etudiants_a_jour' : ($impute > 0 ? 'etudiants_en_retard' : 'etudiants_non_payes');
            $stats[$statut]++;
            if ($groupes !== null) {
                $groupes[$statut]->push([
                    'inscription' => $inscription,
                    'montant_attendu' => $montant,
                    'montant_paye' => $impute,
                    'net_valide' => $verse,
                    'credit' => $verse - $impute,
                    'solde' => $montant - $impute,
                    'pourcentage' => round(100 * $impute / $montant, 1),
                    'derniers_paiements' => collect(),
                ]);
            }
        }
    }

    private static function taux(array $stats): float
    {
        return $stats['montant_total_attendu'] > 0
            ? round(100 * $stats['montant_total_recu'] / $stats['montant_total_attendu'], 1)
            : 0.0;
    }

    /** Les reçus servent uniquement au détail, jamais aux agrégats. */
    public function derniersVersements(array $ids, int $categorieId): array
    {
        $parInscription = [];
        $versements = ESBTPPaiement::query()->whereIn('inscription_id', $ids)
            ->valides()->horsReliquat()->pourCategorie($categorieId)
            ->with(['allocations.fraisCategory:id,name,category_type', 'fraisCategory:id,name,category_type', 'categorie'])
            ->orderByDesc('date_paiement')->orderByDesc('id')->get();
        foreach ($versements as $v) {
            $lot = $parInscription[$v->inscription_id] ??= collect();
            if ($lot->count() < 3) {
                $lot->push($v);
            }
        }

        return $parInscription;
    }

    public function calculateFraisForInscription($inscription)
    {
        $stats = [
            'academic' => ['expected' => 0, 'paid' => 0],
            'service' => ['expected' => 0, 'paid' => 0],
            'administrative' => ['expected' => 0, 'paid' => 0],
        ];
        $id = (int) $inscription->id;
        $du = SoldesParSouscription::montantsActifs([$id])[$id] ?? [];
        $paye = app(MontantsParFrais::class)->netParInscriptionEtFrais([$id])[$id] ?? [];
        foreach (ESBTPFraisCategory::whereIn('id', array_keys($du))->get() as $cat) {
            $type = $cat->category_type ?? 'academic';
            $stats[$type] ??= ['expected' => 0, 'paid' => 0];
            $stats[$type]['expected'] += $du[$cat->id];
            $stats[$type]['paid'] += min($du[$cat->id], $paye[$cat->id] ?? 0);
        }

        return $stats;
    }

    /**
     * Calcule les statistiques des reliquats pour les inscriptions données.
     */
    public function calculateReliquatsStats($inscriptions)
    {
        $reliquatsStats = [
            'academic_pending' => 0,
            'service_pending' => 0,
            'administrative_pending' => 0,
            'academic_total' => 0,
            'service_total' => 0,
            'administrative_total' => 0,
        ];

        // Récupérer tous les reliquats entrants pour les inscriptions données
        $inscriptionIds = $inscriptions->pluck('id');

        $reliquats = \App\Services\Finances\SituationFinanciereEtudiant::reportsActifsParDestination($inscriptionIds->all())
            ->with('fraisSubscription.fraisCategory')
            ->get();

        foreach ($reliquats as $reliquat) {
            if ($reliquat->fraisSubscription && $reliquat->fraisSubscription->fraisCategory) {
                $category = $reliquat->fraisSubscription->fraisCategory;
                $categoryType = $category->category_type ?? 'academic';
                $montantRestant = $reliquat->solde_restant;

                if ($montantRestant > 0 && isset($reliquatsStats[$categoryType.'_pending'])) {
                    $reliquatsStats[$categoryType.'_pending'] += $montantRestant;
                    $reliquatsStats[$categoryType.'_total'] += $montantRestant;
                }
            }
        }

        return $reliquatsStats;
    }
}
