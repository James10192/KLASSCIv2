<?php

namespace App\Domain\Comptabilite\SuiviClasses;

use App\Models\ESBTPClasse;
use App\Models\ESBTPInscription;
use App\Services\Finances\BilanAnnuelInscription;
use App\Services\Frais\MontantsParFrais;
use App\Services\RelanceCalculationService;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Lecture seule, par inscription et par année. La classe n'appartient pas à
 * l'année : ce sont les inscriptions qui portent cette information.
 *
 * Réutilise l'échéancier canonique (dates des tranches,
 * options effectivement souscrites, exonérations et paiements ventilés).
 * Ne déplace pas les reliquats d'une année à une autre.
 */
final class SituationClassesService
{
    private const POSTES = ['attendu', 'regle', 'restant', 'echu', 'pris_en_charge'];
    private const ANNUELS = ['encaisse', 'ajustements', 'net_valide', 'solde_annuel', 'reste_annuel', 'credit', 'a_ventiler'];

    public const PAGE_SIZE = 20;
    public const PDF_MAX_ROWS = 1000;
    public const EXCEL_MAX_ROWS = 50000;

    public function __construct(
        private readonly RelanceCalculationService $calculs,
        private readonly MontantsParFrais $montantsParFrais,
        private readonly SituationClasseMontants $calculateur,
    )
    {
    }

    /** @param array<string, mixed> $filters */
    public function build(array $filters, bool $avecEtudiants = false, bool $pagination = true): array
    {
        // Le détail et les exports relisent la dette du même lot. Une souscription
        // modifiée ne doit pas laisser un total de classe périmé pendant 90 s.
        $calcul = $this->calculer($filters, $avecEtudiants);

        $parCategorie = (int) ($filters['categorie'] ?? 0) > 0;
        $liste = self::trier($calcul['liste'], (string) ($filters['tri'] ?? self::TRI_DEFAUT), $parCategorie);
        $page = max(1, (int) ($filters['page'] ?? 1));
        return [
            'classes' => $pagination
                ? new LengthAwarePaginator(array_slice($liste, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE), count($liste), self::PAGE_SIZE, $page, [
                    'path' => request()->url(), 'query' => request()->except('page'),
                ])
                : collect($liste),
            'totaux' => $calcul['totaux'],
            'a_surveiller' => self::aSurveiller($calcul['liste']),
            'filtered_category' => $parCategorie,
        ];
    }

    /** Tris proposés à l'écran : clé => libellé. */
    public const TRIS = [
        'reste' => 'Reste à payer, du plus élevé',
        'echu' => 'Échu impayé, du plus élevé',
        'taux' => 'Recouvrement, du plus faible',
        'classe' => 'Nom de classe',
    ];

    public const TRI_DEFAUT = 'classe';

    /**
     * @param array<int, array<string, mixed>> $liste
     * @return array<int, array<string, mixed>>
     */
    public static function trier(array $liste, string $tri, bool $parCategorie = false): array
    {
        $solde = $parCategorie ? 'restant' : 'reste_annuel';
        $cle = match ($tri) {
            'reste' => fn (array $a, array $b) => ($b[$solde] ?? $b['restant']) <=> ($a[$solde] ?? $a['restant']),
            'echu' => fn (array $a, array $b) => $b['echu'] <=> $a['echu'],
            // Une classe sans montant attendu n'a pas de taux : elle passe en dernier.
            'taux' => fn (array $a, array $b) => ($a['taux'] ?? INF) <=> ($b['taux'] ?? INF),
            default => fn (array $a, array $b) => strnatcasecmp($a['classe'], $b['classe']),
        };
        usort($liste, $cle);

        return $liste;
    }

    /**
     * Les trois classes qui portent le plus d'échu impayé : ce que le comptable
     * doit regarder en premier.
     *
     * @param array<int, array<string, mixed>> $liste
     * @return array<int, array<string, mixed>>
     */
    public static function aSurveiller(array $liste): array
    {
        $liste = array_values(array_filter($liste, fn (array $l) => $l['echu'] > 0));
        usort($liste, fn (array $a, array $b) => $b['echu'] <=> $a['echu']);

        return array_slice($liste, 0, 3);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{liste: array<int, array<string, mixed>>, totaux: array<string, mixed>}
     */
    private function calculer(array $filters, bool $avecEtudiants): array
    {
        $anneeId = (int) ($filters['annee'] ?? 0);
        $classeId = (int) ($filters['classe'] ?? 0);
        $categoryId = (int) ($filters['categorie'] ?? 0);
        $classes = ESBTPClasse::query()
            ->with(['filiere', 'niveau'])
            ->when($classeId, fn ($q) => $q->whereKey($classeId))
            ->when($filters['filiere'] ?? null, fn ($q, $id) => $q->where('filiere_id', $id))
            ->when($filters['niveau'] ?? null, fn ($q, $id) => $q->where('niveau_etude_id', $id))
            ->when($filters['systeme'] ?? null, fn ($q, $s) => $q->where('systeme_academique', $s))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where('name', 'like', '%'.addcslashes($s, '%_\\').'%'))
            ->orderBy('name')
            ->get();

        $champs = $categoryId === 0 ? [...self::POSTES, ...self::ANNUELS] : self::POSTES;
        $vide = array_fill_keys([...self::POSTES, ...self::ANNUELS], 0.0);
        $rows = [];
        foreach ($classes as $classe) {
            $rows[(int) $classe->id] = [
                'classe_id' => (int) $classe->id,
                'classe' => (string) $classe->name,
                'filiere' => (string) ($classe->filiere?->name ?? '—'),
                'niveau' => (string) ($classe->niveau?->name ?? '—'),
                'effectif' => 0,
                ...$vide,
                'prises_en_charge' => [],
                'etudiants' => [],
                'taux' => null,
            ];
        }

        if ($anneeId > 0 && $rows !== []) {
            $uniques = [];
            // Un lot réduit la mémoire et pré-charge paiements + références.
            ESBTPInscription::query()
                ->with([
                    ...($avecEtudiants ? ['etudiant'] : []),
                    'paiements' => fn ($q) => $q->where('status', 'validé')->whereNull('deleted_at'),
                ])
                ->where('annee_universitaire_id', $anneeId)
                ->whereIn('classe_id', array_keys($rows))
                ->whereIn('status', ESBTPInscription::STATUTS_ACTIFS_COMPTABLES)
                ->chunkById(250, function ($lot) use (&$rows, &$uniques, $categoryId, $avecEtudiants, $champs) {
                    $ids = $lot->pluck('id')->map(fn ($id) => (int) $id)->all();
                    // Source canonique des allocations et des avoirs, hors reliquats.
                    // Agrégats par lot, indépendants du nombre de dossiers.
                    $parFrais = $this->montantsParFrais->netParInscriptionEtFrais($ids);
                    $prisesEnCharge = $this->montantsParFrais->prisesEnChargePour($ids);
                    // Les paiements sont déjà chargés pour la caisse et les échéances.
                    // Même formule que la fiche, sans seconde lecture par lot.
                    $nets = $lot->mapWithKeys(fn ($ins) => [
                        (int) $ins->id => BilanAnnuelInscription::netAnnuel($ins->paiements),
                    ])->all();

                    $this->calculs->prechargerAvecMontants($lot, $parFrais, $nets);
                    foreach ($lot as $inscription) {
                        $id = (int) $inscription->classe_id;
                        $state = $this->calculs->getFinancialState($inscription);
                        $montants = $this->calculateur->calculer(
                            $state,
                            $inscription,
                            $categoryId,
                            $parFrais[(int) $inscription->id] ?? [],
                            (float) ($nets[(int) $inscription->id] ?? 0),
                        );
                        $montants['prises_en_charge'] = MontantsParFrais::totalParFinanceur($prisesEnCharge[(int) $inscription->id] ?? [], $categoryId);
                        $montants['pris_en_charge'] = array_sum($montants['prises_en_charge']);
                        $row = &$rows[$id];

                        $studentId = (int) $inscription->etudiant_id;
                        if ($studentId > 0 && ! isset($uniques[$id][$studentId])) {
                            $uniques[$id][$studentId] = true;
                            $row['effectif']++;
                        }

                        foreach ($champs as $field) {
                            $row[$field] += $montants[$field];
                        }
                        $row['prises_en_charge'] = MontantsParFrais::cumuler($row['prises_en_charge'], $montants['prises_en_charge']);
                        if ($avecEtudiants) {
                            $row['etudiants'][] = [
                                'inscription_id' => (int) $inscription->id,
                                'etudiant_id' => (int) ($inscription->etudiant_id ?? 0),
                                'nom' => (string) ($inscription->etudiant?->nom_complet ?? 'Étudiant inconnu'),
                                'matricule' => (string) ($inscription->etudiant?->matricule ?? '—'),
                                ...$montants,
                            ];
                        }
                        unset($row);
                    }
                });
        }

        foreach ($rows as &$row) {
            foreach ($champs as $field) {
                $row[$field] = round($row[$field], 2);
            }
            $row['taux'] = $row['attendu'] > 0
                ? round(min(100, 100 * $row['regle'] / $row['attendu']), 1)
                : null;
        }
        unset($row);

        $totaux = [
            'classes' => count($rows), 'effectif' => 0,
            ...$vide, 'taux' => null, 'prises_en_charge' => [],
        ];
        foreach ($rows as $row) {
            $totaux['effectif'] += $row['effectif'];
            foreach ($champs as $k) {
                $totaux[$k] += $row[$k];
            }
            $totaux['prises_en_charge'] = MontantsParFrais::cumuler($totaux['prises_en_charge'], $row['prises_en_charge']);
        }
        $totaux['taux'] = $totaux['attendu'] > 0
            ? round(min(100, 100 * $totaux['regle'] / $totaux['attendu']), 1)
            : null;

        return ['liste' => array_values($rows), 'totaux' => $totaux];
    }

}
