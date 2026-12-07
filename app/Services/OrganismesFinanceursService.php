<?php

namespace App\Services;

use App\Models\ESBTPOrganismeFinanceur;
use App\Models\ESBTPPaiement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use App\Services\Finances\DonneesOrganismeFinanceur;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Catalogue canonique des partenaires de l'instance.
 * Ne pas appeler depuis une boucle de paiements : charger les noms par lot.
 * Le raccordement aux parcours de caisse attend la migration et leurs tests.
 */
final class OrganismesFinanceursService
{
    public function rechercher(?string $recherche = null, ?bool $actif = null, int $parPage = 30, ?string $categorie = null): LengthAwarePaginator
    {
        $terme = trim($recherche ?? '');

        return ESBTPOrganismeFinanceur::query()
            ->when($actif !== null, fn (Builder $q) => $q->where('is_active', $actif))
            ->when(trim($categorie ?? '') !== '', fn (Builder $q) => $q->where('categorie', trim($categorie)))
            ->when($terme !== '', fn (Builder $q) => $q->where(function (Builder $s) use ($terme) {
                $motif = '%'.$terme.'%';
                $s->where('nom', 'like', $motif)
                    ->orWhere('code', 'like', $motif)
                    ->orWhere('categorie', 'like', $motif);
            }))
            ->orderBy('nom')
            ->orderBy('id')
            ->paginate(max(1, min($parPage, 100)))
            ->withQueryString();
    }

    /**
     * Les options sont bornées : recherche serveur pour les grands catalogues.
     * L'organisme déjà choisi reste proposé hors de la recherche en cours, mais
     * jamais s'il est archivé.
     */
    public function optionsActives(?string $recherche = null, int $limite = 30, ?int $selection = null): Collection
    {
        $terme = trim($recherche ?? '');

        $options = ESBTPOrganismeFinanceur::query()->actifs()
            ->when($terme !== '', fn (Builder $q) => $q->where(function (Builder $s) use ($terme) {
                $motif = '%'.$terme.'%';
                $s->where('nom', 'like', $motif)->orWhere('code', 'like', $motif);
            }))
            ->orderBy('nom')->orderBy('id')
            ->limit(max(1, min($limite, 100)))
            ->pluck('nom', 'id');

        if ($selection !== null && ! $options->has($selection)) {
            $options = $options->union(ESBTPOrganismeFinanceur::query()->actifs()->whereKey($selection)->pluck('nom', 'id'));
        }

        return $options;
    }

    /** Inclut les organismes archivés pour conserver les historiques. */
    public function nomsPour(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return ESBTPOrganismeFinanceur::query()->whereIn('id', array_unique($ids))->pluck('nom', 'id');
    }


    /**
     * Ce que chaque organisme a versé, toutes années et reliquats compris : net
     * des avoirs pour le validé, en attente à part.
     *
     * @param  list<int>  $ids
     * @return array<int, array{net: float, en_attente: float}>
     */
    public function montantsVerses(array $ids): array
    {
        $versements = fn () => ESBTPPaiement::query()->encaissements()->whereIn('esbtp_paiements.organisme_financeur_id', $ids);
        $bruts = $versements()->whereIn('status', ['validé', 'en_attente'])->toBase()
            ->selectRaw('organisme_financeur_id, status, SUM(montant) AS total')
            ->groupBy('organisme_financeur_id', 'status')->get();
        $avoirs = ESBTPPaiement::query()->avoires()->valides()->toBase()
            ->joinSub($versements()->where('status', 'validé')->select(['id', 'organisme_financeur_id']), 'verse', 'verse.id', '=', 'esbtp_paiements.parent_paiement_id')
            ->selectRaw('verse.organisme_financeur_id, SUM(esbtp_paiements.montant) AS total')
            ->groupBy('verse.organisme_financeur_id')->pluck('total', 'organisme_financeur_id');

        $montants = array_fill_keys($ids, ['net' => 0.0, 'en_attente' => 0.0]);
        foreach ($bruts as $ligne) {
            $id = (int) $ligne->organisme_financeur_id;
            $ligne->status === 'validé'
                ? $montants[$id]['net'] = (float) $ligne->total - (float) ($avoirs[$id] ?? 0)
                : $montants[$id]['en_attente'] = (float) $ligne->total;
        }

        return $montants;
    }

    /** Les droits sont vérifiés par le futur point d'entrée HTTP avant cet appel. */
    public function creer(array $donnees): ESBTPOrganismeFinanceur
    {
        $attributs = DonneesOrganismeFinanceur::pourCreation($donnees);
        $modele = new ESBTPOrganismeFinanceur();

        try {
            return $modele->getConnection()->transaction(
                fn () => $modele->newQuery()->create($attributs)
            );
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages([
                'code' => 'Ce code organisme est déjà utilisé, même dans les archives.',
            ]);
        }
    }

    public function modifier(int $id, array $donnees): ESBTPOrganismeFinanceur
    {
        $attributs = DonneesOrganismeFinanceur::pourModification($donnees);
        $modele = new ESBTPOrganismeFinanceur();

        return $modele->getConnection()->transaction(function () use ($modele, $id, $attributs) {
            $organisme = $modele->newQuery()->lockForUpdate()->findOrFail($id);
            $organisme->fill($attributs);
            if ($organisme->isDirty()) {
                $organisme->save();
            }

            return $organisme;
        });
    }

    /** Même verrou que l'encaissement ; un rejeu identique ne crée pas d'audit inutile. */
    public function definirActif(int $id, bool $actif): ESBTPOrganismeFinanceur
    {
        $modele = new ESBTPOrganismeFinanceur();

        return $modele->getConnection()->transaction(function () use ($modele, $id, $actif) {
            $organisme = $modele->newQuery()->lockForUpdate()->findOrFail($id);
            if ($organisme->is_active !== $actif) {
                $organisme->is_active = $actif;
                $organisme->save();
            }

            return $organisme;
        });
    }

    /**
     * À appeler dans la transaction d'encaissement. L'archivage et la saisie
     * doivent partager le verrou de cette ligne ; pas de confiance au select.
     */
    public function organismeActifPourEcriture(int $id): ESBTPOrganismeFinanceur
    {
        $query = ESBTPOrganismeFinanceur::query();
        if ($query->getModel()->getConnection()->transactionLevel() === 0) {
            throw new \LogicException('La sélection du financeur exige une transaction active.');
        }

        $organisme = $query->actifs()->lockForUpdate()->find($id);
        if (! $organisme) {
            throw ValidationException::withMessages([
                'organisme_financeur_id' => 'Sélectionnez un organisme de prise en charge actif.',
            ]);
        }

        return $organisme;
    }
}
