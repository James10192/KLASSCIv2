<?php

namespace App\Domain\Academique;

use App\Models\ESBTPAnneeUniversitaire as Annee;
use App\Models\ESBTPInscription as Inscription;
use Illuminate\Support\Collection;

/** Un parcours préchargé par étudiant. Ne décide ni du solde ni du droit d'imprimer. */
final class ResolveurInscriptions
{
    private Collection $lignes;
    private Collection $groupes;

    public function __construct(Collection $inscriptions)
    {
        $this->lignes = $inscriptions->reject(fn ($i) => $i->trashed())
            ->sortBy(fn ($i) => self::debut($i) ?? '')->values();
        $this->groupes = $this->vivantes()->groupBy(fn ($i) => self::debut($i) ?? '');
    }

    public static function debut(Inscription $i): ?string
    {
        $annee = $i->anneeUniversitaire;
        if (! $annee) {
            return null;
        }
        $dates = [];
        foreach (['start_date', 'end_date'] as $champ) {
            $date = substr((string) ($annee->getAttributes()[$champ] ?? ''), 0, 10);
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)
                || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return null;
            }
            $dates[] = $date;
        }

        return $dates[0] <= $dates[1] ? $dates[0] : null;
    }

    public function parcours(): Collection
    {
        return $this->lignes;
    }

    public function vivantes(): Collection
    {
        return $this->lignes->reject(fn ($i) => in_array($i->status, Inscription::STATUTS_ANNULES, true))->values();
    }

    public function conflit(Inscription $i): bool
    {
        return ($this->groupes->get(self::debut($i) ?? '')?->count() ?? 0) > 1;
    }

    public function pourAnnee(Annee $annee): Collection
    {
        return $this->vivantes()->where('annee_universitaire_id', $annee->getKey())->values();
    }

    public function futures(string $jour): Collection
    {
        return $this->vivantes()->filter(fn ($i) => self::debut($i) > $jour)->values();
    }

    /** Toutes les lignes du dernier rang, y compris en cas de conflit. */
    public function avant(string $borneExclusive): Collection
    {
        return $this->groupes->filter(fn ($g, $date) => $date !== '' && $date < $borneExclusive)
            ->last() ?? collect();
    }

    public function dernierePertinente(): ?Inscription
    {
        $rang = $this->avant(today()->addDay()->toDateString());

        return $rang->count() === 1 ? $rang->first() : null;
    }
}
