<?php

namespace App\Services\Frais;

use App\Models\ESBTPPaiement;
use App\Models\ESBTPPaiementAllocation;
use App\Services\Finances\NomsDesFinanceurs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ou est alle l'argent d'un versement.
 *
 * UNE SEULE regle, et elle vit ici : un versement qui porte des allocations est
 * lu PAR ses allocations ; un versement qui n'en porte pas est lu par sa propre
 * `frais_category_id`. Les deux ensembles sont disjoints, donc rien n'est
 * jamais compte deux fois.
 *
 * Cette regle s'etait retrouvee recopiee en cinq endroits — le total par
 * categorie, le filtre de la liste, la part d'un versement, les indicateurs,
 * l'etat financier — chacun accompagne d'un commentaire affirmant qu'il fallait
 * qu'ils restent identiques. Un commentaire n'est pas un mecanisme, et il
 * s'agit de dire a une ecole qui lui doit combien : si l'un des cinq derivait,
 * quatre ecrans se mettraient a repondre quatre choses differentes sans que
 * rien ne le signale. Il n'y a donc plus qu'une implementation, et les
 * anciennes portes d'entree ne font que la reexposer.
 */
class MontantsParFrais
{
    public function __construct(private readonly NomsDesFinanceurs $financeurs = new NomsDesFinanceurs())
    {
    }

    /**
     * Restreint une requete de versements a ceux qui concernent CE frais.
     *
     * Filtrer naivement sur `frais_category_id` ne montrerait que les
     * versements etiquetes ainsi au guichet, en cachant tous ceux qui ont paye
     * ce frais en passant.
     */
    public function filtrer(Builder $query, int $categoryId): Builder
    {
        return $query->where(function ($q) use ($categoryId) {
            $q->whereHas(
                'allocations',
                fn ($allocation) => $allocation->where('frais_category_id', $categoryId)
            )->orWhere(
                fn ($sansAllocation) => $sansAllocation
                    ->where('frais_category_id', $categoryId)
                    ->whereDoesntHave('allocations')
            );
        });
    }

    /**
     * Ce que chaque frais a recu, sur un ensemble de versements deja borne.
     *
     * @return Collection<int, float> [frais_id => montant]
     */
    public function parFrais(Builder $query): Collection
    {
        return collect($this->agreger($query, false));
    }

    /** Deux agrégats communs au plafond de caisse et au net validé de la fiche. */
    public function parStatutEtFrais(Builder $query): array
    {
        return $this->agreger($query, false, true);
    }

    /**
     * Idem, ventile aussi par inscription — pour traiter toute une promotion
     * sans repartir en base une fois par etudiant.
     *
     * @return array<int, array<int, float>> [inscription_id][frais_id] => montant
     */
    public function parInscriptionEtFrais(Builder $query): array
    {
        return $this->agreger($query, true);
    }

    /**
     * Ce que chaque frais a NET encaisse, pour un lot d'inscriptions.
     *
     * Net veut dire : les encaissements moins les avoirs. Un remboursement a
     * quitte la caisse ; l'oublier fait apparaitre un etudiant rembourse comme
     * ayant paye plus qu'il n'a verse, le fait basculer de « en retard » a
     * « a jour », et surevalue le taux de recouvrement.
     *
     * Cette regle-la vivait dehors, recopiee par chaque appelant — et elle a
     * aussitot diverge : une copie soustrayait les avoirs, l'autre non. Elle
     * est ici, avec la regle des allocations dont elle depend.
     *
     * Un avoir ne compte que valide, meme quand on inclut les encaissements en
     * attente : un remboursement pas encore valide n'a pas quitte la caisse.
     *
     * @param  array<int, int>  $inscriptionIds
     * @return array<int, array<int, float>> [inscription_id][frais_id] => montant net
     */
    public function netParInscriptionEtFrais(array $inscriptionIds, bool $inclurePending = false): array
    {
        if ($inscriptionIds === []) {
            return [];
        }

        $perimetre = fn (string $nature, array $statuts) => ESBTPPaiement::query()
            ->whereIn('inscription_id', $inscriptionIds)
            ->whereIn('status', $statuts)
            ->{$nature}()
            ->horsReliquat();

        $net = $this->parInscriptionEtFrais($perimetre(
            'encaissements',
            $inclurePending ? ['validé', 'en_attente'] : ['validé']
        ));

        foreach ($this->parInscriptionEtFrais($perimetre('avoires', ['validé'])) as $inscription => $parFrais) {
            foreach ($parFrais as $frais => $montant) {
                $net[$inscription][$frais] = max(
                    0.0,
                    (float) ($net[$inscription][$frais] ?? 0) - (float) $montant
                );
            }
        }

        return $net;
    }

    /**
     * Total d'une inscription par organisme financeur, tous frais ou un seul.
     *
     * @param  array<int, array<string, float>>  $parFrais  [frais_id][organisme] => montant net
     * @return array<string, float>
     */
    public static function totalParFinanceur(array $parFrais, int $categoryId = 0): array
    {
        $totaux = [];
        foreach ($parFrais as $fraisId => $montants) {
            if ($categoryId === 0 || (int) $fraisId === $categoryId) {
                $totaux = self::cumuler($totaux, $montants);
            }
        }

        return $totaux;
    }

    /**
     * @param  array<string, float>  $totaux
     * @param  array<string, float>  $montants
     * @return array<string, float>
     */
    public static function cumuler(array $totaux, array $montants): array
    {
        foreach ($montants as $organisme => $montant) {
            $totaux[$organisme] = round(($totaux[$organisme] ?? 0.0) + $montant, 2);
        }

        return $totaux;
    }

    /**
     * Net par organisme sur chaque dette reportée. Un versement en attente ne
     * porte pas d'avoir : le demander à part, jamais l'ajouter au net validé.
     *
     * @return array<int, array<string, float>> [reliquat_id][organisme] => montant
     */
    public function prisesEnChargeReliquats(array $reliquatIds, string $statut = 'validé'): array
    {
        if ($reliquatIds === []) {
            return [];
        }

        // L'avoir de crédit n'a ni le mode ni le reliquat_detail_id du parent.
        // Le lien parent est la preuve d'imputation à la dette d'origine.
        $parents = ESBTPPaiement::query()->whereIn('reliquat_detail_id', $reliquatIds)
            ->where('type_paiement', 'reliquat')->where('status', $statut)->encaissements()
            ->get(['id', 'reliquat_detail_id', 'mode_paiement', 'organisme_financeur_id', 'montant'])
            ->filter(fn ($p) => \App\Enums\ModePaiement::fromLegacy($p->mode_paiement)?->estPriseEnCharge());
        if ($parents->isEmpty()) {
            return [];
        }

        $avoirs = ESBTPPaiement::query()->whereIn('parent_paiement_id', $parents->pluck('id'))
            ->valides()->avoires()
            ->selectRaw('parent_paiement_id, SUM(montant) AS total')
            ->groupBy('parent_paiement_id')->pluck('total', 'parent_paiement_id');
        $totaux = [];
        foreach ($parents as $parent) {
            $organisme = $this->financeurs->nomPour($parent);
            $id = (int) $parent->reliquat_detail_id;
            $net = round((float) $parent->montant - (float) ($avoirs[$parent->id] ?? 0), 2);
            $totaux[$id] = self::cumuler($totaux[$id] ?? [], [$organisme => $net]);
        }

        return $totaux;
    }

    /**
     * Lecture dédiée aux documents qui n'ont pas déjà chargé les versements.
     * Projette uniquement les prises en charge et leurs avoirs, en quatre
     * lectures au maximum pour le lot, sans hydrater les autres paiements.
     *
     * @return array<int, array<int, array<string, float>>>
     */
    public function prisesEnChargePour(array $inscriptionIds): array
    {
        if ($inscriptionIds === []) {
            return [];
        }
        $perimetre = ESBTPPaiement::query()->whereIn('inscription_id', $inscriptionIds)
            ->where('status', 'validé')->horsReliquat();
        $modes = (clone $perimetre)->distinct()->pluck('mode_paiement')
            ->filter(fn ($mode) => \App\Enums\ModePaiement::fromLegacy($mode)?->estPriseEnCharge())
            ->values()->all();
        if ($modes === []) {
            return [];
        }
        $parents = (clone $perimetre)->encaissements()->whereIn('mode_paiement', $modes)
            ->select('id');
        $versements = $perimetre->where(function ($q) use ($modes, $parents) {
            $q->whereIn('mode_paiement', $modes)
                ->orWhereIn('parent_paiement_id', $parents);
        })->with('allocations:id,paiement_id,frais_category_id,montant')
            ->get(['id', 'inscription_id', 'frais_category_id', 'mode_paiement', 'organisme_financeur_id', 'montant', 'nature', 'status', 'type_paiement', 'parent_paiement_id']);

        return $this->prisesEnChargeParInscriptionEtFrais($versements);
    }

    /**
     * Sous-total net par organisme, sur les versements validés déjà chargés
     * (hors reliquats). Les avoirs crédit portent le mode « avoir » : leur
     * organisme est celui du versement parent, pas le mode de remboursement.
     * Aucune relation lazy : les allocations doivent être préchargées.
     *
     * @return array<int, array<int, array<string, float>>> [inscription_id][frais_id][organisme] => montant
     */
    public function prisesEnChargeParInscriptionEtFrais(Collection $versements): array
    {
        $parents = $versements->keyBy('id');
        $totaux = [];
        foreach ($versements as $versement) {
            if ($versement->status !== 'validé' || $versement->type_paiement === 'reliquat') {
                continue;
            }
            $avoir = $versement->isAvoir();
            if (! $avoir && $versement->nature !== null && $versement->nature !== 'encaissement') {
                continue;
            }
            $parent = $avoir ? $parents->get($versement->parent_paiement_id) : null;
            $source = $parent ?? $versement;
            if (! \App\Enums\ModePaiement::fromLegacy($source->mode_paiement)?->estPriseEnCharge()) {
                continue;
            }
            $organisme = $this->financeurs->nomPour($source);

            $allocations = $versement->allocations;
            $parts = $allocations->isNotEmpty() ? $allocations : collect([$versement]);
            foreach ($parts as $part) {
                if (! $part->frais_category_id) {
                    continue;
                }
                $inscription = (int) $versement->inscription_id;
                $frais = (int) $part->frais_category_id;
                $totaux[$inscription][$frais] = self::cumuler(
                    $totaux[$inscription][$frais] ?? [],
                    [$organisme => ($avoir ? -1 : 1) * (float) $part->montant],
                );
            }
        }

        return $totaux;
    }

    /**
     * Ce qu'UN versement a porte sur CE frais.
     *
     * Le montant du versement n'est pas ce que le frais a recu des lors qu'il a
     * ete reparti : afficher 255 000 F sur une ligne filtree « Tenue » ferait
     * croire que la tenue a encaisse 255 000 F.
     */
    public function part(ESBTPPaiement $paiement, int $categoryId): float
    {
        $lignes = $this->ventilation($paiement);

        return (float) $lignes->where('frais_id', $categoryId)->sum('montant');
    }

    /**
     * La ventilation d'un versement, sous une forme affichable.
     *
     * Rend TOUJOURS au moins une ligne : un versement non reparti vaut sa
     * propre categorie. Les surfaces qui l'affichent (ligne de liste, PDF,
     * Excel, recu) n'ont donc plus a redecouvrir le repli elles-memes — c'est
     * ce repli, recopie partout, qui pouvait diverger.
     *
     * @return Collection<int, array{frais_id: int|null, nom: string, montant: float, type: string}>
     */
    public function ventilation(ESBTPPaiement $paiement): Collection
    {
        $allocations = $paiement->relationLoaded('allocations')
            ? $paiement->allocations
            : $paiement->allocations()->with('fraisCategory:id,name,category_type')->get();

        if ($allocations->isNotEmpty()) {
            return $allocations->map(fn ($ligne) => [
                'frais_id' => (int) $ligne->frais_category_id,
                'nom' => $ligne->fraisCategory->name ?? 'Frais supprimé',
                'montant' => (float) $ligne->montant,
                'type' => $ligne->fraisCategory->category_type ?? 'academic',
            ])->values();
        }

        return collect([[
            'frais_id' => $paiement->frais_category_id ? (int) $paiement->frais_category_id : null,
            'nom' => $paiement->fraisCategory->name
                ?? $paiement->categorie->nom
                ?? ($paiement->motif ?: 'Paiement'),
            'montant' => (float) $paiement->montant,
            'type' => $paiement->fraisCategory->category_type ?? 'academic',
        ]]);
    }

    /**
     * Le coeur de la regle, ecrit une fois.
     *
     * @return array<int, mixed>
     */
    private function agreger(Builder $query, bool $parInscription, bool $parStatut = false): array
    {
        $totaux = [];

        // 1. Les versements repartis : leurs allocations disent ou l'argent est alle.
        $allocations = ESBTPPaiementAllocation::query()
            ->join('esbtp_paiements', 'esbtp_paiements.id', '=', 'esbtp_paiement_allocations.paiement_id')
            ->whereIn('esbtp_paiement_allocations.paiement_id', (clone $query)->select('esbtp_paiements.id'))
            ->when(
                $parInscription,
                fn ($q) => $q->groupBy('esbtp_paiements.inscription_id', 'esbtp_paiement_allocations.frais_category_id')
                    ->selectRaw('esbtp_paiements.inscription_id as inscription_id, esbtp_paiement_allocations.frais_category_id as frais_category_id, SUM(esbtp_paiement_allocations.montant) as total'),
                fn ($q) => $q->groupBy('esbtp_paiement_allocations.frais_category_id')
                    ->selectRaw('esbtp_paiement_allocations.frais_category_id as frais_category_id, SUM(esbtp_paiement_allocations.montant) as total')
            )
            ->when($parStatut, fn ($q) => $q->addSelect('esbtp_paiements.status')->groupBy('esbtp_paiements.status'))
            ->get();

        // 2. Les versements non repartis : leur propre categorie fait foi.
        $propres = (clone $query)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('esbtp_paiement_allocations')
                    ->whereColumn('esbtp_paiement_allocations.paiement_id', 'esbtp_paiements.id');
            })
            ->whereNotNull('frais_category_id')
            ->when(
                $parInscription,
                fn ($q) => $q->groupBy('inscription_id', 'frais_category_id')
                    ->selectRaw('inscription_id, frais_category_id, SUM(montant) as total'),
                fn ($q) => $q->groupBy('frais_category_id')
                    ->selectRaw('frais_category_id, SUM(montant) as total')
            )
            ->when($parStatut, fn ($q) => $q->addSelect('esbtp_paiements.status')->groupBy('esbtp_paiements.status'))
            ->get();

        foreach ([$allocations, $propres] as $lot) {
            foreach ($lot as $ligne) {
                $fraisId = (int) $ligne->frais_category_id;

                if ($parStatut) {
                    $totaux[$ligne->status][$fraisId] = ($totaux[$ligne->status][$fraisId] ?? 0.0) + (float) $ligne->total;
                    continue;
                }
                if ($parInscription) {
                    $inscriptionId = (int) $ligne->inscription_id;
                    $totaux[$inscriptionId][$fraisId] = (float) ($totaux[$inscriptionId][$fraisId] ?? 0)
                        + (float) $ligne->total;

                    continue;
                }

                $totaux[$fraisId] = (float) ($totaux[$fraisId] ?? 0) + (float) $ligne->total;
            }
        }

        return $totaux;
    }
}
