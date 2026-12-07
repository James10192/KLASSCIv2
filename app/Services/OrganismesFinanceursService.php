<?php

namespace App\Services;

use App\Models\ESBTPOrganismeFinanceur;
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

    /** Les options sont bornées : recherche serveur pour les grands catalogues. */
    public function optionsActives(?string $recherche = null, int $limite = 30): Collection
    {
        $terme = trim($recherche ?? '');

        return ESBTPOrganismeFinanceur::query()->actifs()
            ->when($terme !== '', fn (Builder $q) => $q->where(function (Builder $s) use ($terme) {
                $motif = '%'.$terme.'%';
                $s->where('nom', 'like', $motif)->orWhere('code', 'like', $motif);
            }))
            ->orderBy('nom')->orderBy('id')
            ->limit(max(1, min($limite, 100)))
            ->pluck('nom', 'id');
    }

    /** Inclut les organismes archivés pour conserver les historiques. */
    public function nomsPour(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return ESBTPOrganismeFinanceur::query()->whereIn('id', array_unique($ids))->pluck('nom', 'id');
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
