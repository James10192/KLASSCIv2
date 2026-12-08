<?php

namespace App\Services\LMD;

use App\Helpers\SettingsHelper;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPLMDJury;
use App\Models\ESBTPLMDJuryDecision;
use App\Models\ESBTPLMDResultatUE;
use App\Services\JuryDeliberationService;
use App\Services\LMDBulletinService;
use Illuminate\Support\Collection;

/**
 * Le procès-verbal de délibération détaillé d'un semestre : une ligne par
 * étudiant, et pour chaque UE la note de chaque ECUE, la moyenne de l'UE,
 * l'année d'obtention et la session.
 *
 * C'est le document que les universités tiennent à la main sous Excel (modèle
 * USAT, novembre 2026). Il n'invente aucune note : tout vient des bulletins
 * LMD que KLASSCI a calculés avec les règles de l'établissement (pondération,
 * compensation). Un tableur recalcule souvent autrement, et un PV qui
 * contredirait les bulletins serait pire que pas de PV.
 *
 * Deux usages : le PV d'un jury, et le tableau de préparation d'une classe,
 * tiré avant tout jury. Le second est un document de travail : il montre la
 * note retenue après rattrapage et une proposition de décision, et n'écrit rien.
 */
class PvSemestreDetailleAssembler
{
    public const SESSION_NORMALE = 'SN';
    public const SESSION_RATTRAPAGE = 'SR';

    public function __construct(private LMDBulletinService $bulletins, private JuryDeliberationService $deliberation) {}

    public function forJury(ESBTPLMDJury $jury): array
    {
        $jury->loadMissing(['anneeUniversitaire', 'parcours', 'classe.filiere', 'classe.niveau']);
        $decisions = ESBTPLMDJuryDecision::query()->where('jury_id', $jury->id)->pluck('decision', 'etudiant_id');

        return $this->assembler(
            $this->charger(ESBTPLMDBulletin::query()->forJury($jury)),
            $jury->anneeUniversitaire,
            fn (ESBTPLMDBulletin $b) => [$code = $decisions[$b->etudiant_id] ?? $b->decision_deliberation, ESBTPLMDJuryDecision::libelleDecision($code)],
        ) + $this->cadre($jury->classe, $jury->parcours?->name, (int) $jury->semestre) + [
            'travail' => false,
            'date_jury' => optional($jury->date_jury)->format('d/m/Y'),
        ];
    }

    /**
     * Le tableau de préparation d'une classe pour un semestre. Les inscrits
     * sans bulletin calculé y figurent aussi : le jury doit voir qui manque.
     */
    public function pourPreparation(ESBTPClasse $classe, ESBTPAnneeUniversitaire $annee, int $semestre): array
    {
        $classe->loadMissing(['filiere', 'niveau', 'parcours']);
        $bulletins = $this->charger(ESBTPLMDBulletin::query()
            ->where('classe_id', $classe->id)
            ->where('annee_universitaire_id', $annee->id)
            ->where('semestre', $semestre));
        $sansBulletin = ESBTPEtudiant::query()
            ->whereHas('inscriptions', fn ($q) => $q->where('classe_id', $classe->id)->where('annee_universitaire_id', $annee->id)->where('status', 'active'))
            ->whereNotIn('id', $bulletins->pluck('etudiant_id'))
            ->get()
            ->map(fn (ESBTPEtudiant $e) => (new ESBTPLMDBulletin(['etudiant_id' => $e->id]))
                ->setRelation('etudiant', $e)->setRelation('resultatsUEs', collect()));

        return $this->assembler(
            $this->trier($bulletins->concat($sansBulletin)),
            $annee,
            fn (ESBTPLMDBulletin $b) => $this->decisionDePreparation($b),
            retenues: true,
        ) + $this->cadre($classe, $classe->parcours?->name, $semestre) + ['travail' => true, 'date_jury' => null];
    }

    /** @return array{0: ?string, 1: string} code et libellé */
    private function decisionDePreparation(ESBTPLMDBulletin $bulletin): array
    {
        if (! $bulletin->exists) {
            return [null, 'Bulletin non calculé'];
        }
        // Reportée sur le bulletin à la publication du jury : c'est la seule décision validée.
        if ($code = $bulletin->decision_deliberation) {
            return [$code, ESBTPLMDJuryDecision::libelleDecision($code).' (jury)'];
        }
        $calcul = $this->deliberation->proposerPour(collect([$bulletin]));
        // Même règle que la délibération : une donnée manquante n'est pas une décision.
        if ($this->deliberation->raisonDIncompletude($calcul) !== null) {
            return [null, 'Dossier incomplet'];
        }

        return [$calcul['decision_auto'], 'Proposition : '.ESBTPLMDJuryDecision::libelleDecision($calcul['decision_auto'])];
    }

    private function charger($requete): Collection
    {
        return $this->trier($requete->with(['etudiant', 'resultatsUEs.uniteEnseignement', 'resultatsUEs.resultatsECUEs.matiere'])->get());
    }

    private function trier(Collection $bulletins): Collection
    {
        return $bulletins
            ->sortBy(fn ($b) => mb_strtoupper(($b->etudiant?->nom ?? '').' '.($b->etudiant?->prenoms ?? ''), 'UTF-8'))
            ->values();
    }

    private function cadre(?ESBTPClasse $classe, ?string $parcours, int $semestre): array
    {
        return [
            'ecole' => SettingsHelper::getSchoolInfo(),
            'departement' => $classe?->filiere?->name,
            'parcours' => $parcours,
            'niveau' => $classe?->niveau?->name,
            'classe' => $classe?->name,
            'semestre' => $semestre,
        ];
    }

    /** @param callable(ESBTPLMDBulletin): array{0: ?string, 1: ?string} $decision code et libellé */
    private function assembler(Collection $bulletins, $anneeUniversitaire, callable $decision, bool $retenues = false): array
    {
        $annee = $this->anneeCivile($anneeUniversitaire);
        $acquises = $this->anneesDAcquisitionAnterieures((int) $anneeUniversitaire?->id, $bulletins, $annee);
        $ues = $this->colonnes($bulletins);

        $rows = [];
        foreach ($bulletins as $i => $bulletin) {
            $rows[] = $this->ligne($i + 1, $bulletin, $ues, $decision($bulletin), $annee, $acquises, $retenues);
        }

        return [
            'annee' => $anneeUniversitaire?->name ?? $anneeUniversitaire?->libelle,
            'ues' => $ues,
            'rows' => $rows,
            'statistiques' => $this->statistiques($rows),
        ];
    }

    /**
     * Les UE du semestre et, pour chacune, ses ECUE : l'union de ce que portent
     * les bulletins, dans l'ordre du code. Un étudiant dispensé d'un élément a
     * une case vide, pas une colonne en moins.
     */
    private function colonnes(Collection $bulletins): array
    {
        $ues = [];
        foreach ($bulletins as $bulletin) {
            foreach ($bulletin->resultatsUEs as $ue) {
                $id = $ue->unite_enseignement_id;
                $ues[$id] ??= [
                    'id' => $id,
                    'code' => $ue->uniteEnseignement?->code_affiche,
                    'name' => $ue->uniteEnseignement?->name,
                    'credit' => $ue->credit,
                    'ecues' => [],
                ];
                foreach ($ue->resultatsECUEs as $ecue) {
                    $ues[$id]['ecues'][$ecue->matiere_id] ??= [
                        'id' => $ecue->matiere_id,
                        'code' => $ecue->matiere?->code_affiche,
                        'name' => $ecue->matiere?->name ?? 'Élément',
                    ];
                }
            }
        }

        $ues = array_values($ues);
        usort($ues, fn ($a, $b) => strcmp((string) $a['code'], (string) $b['code']));
        foreach ($ues as &$ue) {
            $ue['ecues'] = array_values($ue['ecues']);
            usort($ue['ecues'], fn ($a, $b) => strcmp((string) $a['code'], (string) $b['code']));
        }

        return $ues;
    }

    private function ligne(int $ordre, ESBTPLMDBulletin $bulletin, array $ues, array $decision, ?string $annee, array $acquises, bool $retenues): array
    {
        $etudiant = $bulletin->etudiant;
        $parUe = $bulletin->resultatsUEs->keyBy('unite_enseignement_id');
        $cellules = [];
        $rattrapage = false;
        $aDesNotes = false;

        foreach ($ues as $colonne) {
            /** @var ESBTPLMDResultatUE|null $ue */
            $ue = $parUe->get($colonne['id']);
            $parEcue = $ue?->resultatsECUEs->keyBy('matiere_id') ?? collect();
            $notes = $rattrapages = [];
            foreach ($colonne['ecues'] as $ecue) {
                $resultat = $parEcue->get($ecue['id']);
                // PV : la note que les bulletins LMD impriment (`moyenne`, session
                // normale), jamais `note_finale` : le PV et le bulletin d'un
                // étudiant passé au rattrapage ne doivent pas se contredire.
                // Préparation : la note retenue, celle qui fait la moyenne de
                // l'UE, avec les deux sessions à côté.
                $note = $retenues && $resultat ? $this->bulletins->noteEffectiveECUE($resultat) : $resultat?->moyenne;
                $notes[] = $note;
                $rattrapages[] = $retenues && $resultat?->note_rattrapage !== null
                    ? ['normale' => $resultat->moyenne, 'rattrapage' => $resultat->note_rattrapage] : null;
                $aDesNotes = $aDesNotes || $note !== null;
            }
            $session = $ue && $ue->resultatsECUEs->contains(fn ($e) => $e->note_rattrapage !== null)
                ? self::SESSION_RATTRAPAGE : self::SESSION_NORMALE;
            $rattrapage = $rattrapage || ($ue && $session === self::SESSION_RATTRAPAGE);
            $cellules[] = [
                'notes' => $notes,
                'rattrapages' => $rattrapages,
                'moyenne' => $ue?->moyenne,
                'validee' => (bool) $ue?->isValidee(),
                'annee' => $ue?->isValidee() ? ($acquises[$bulletin->etudiant_id.':'.$colonne['id']] ?? $annee) : null,
                'session' => $ue ? $session : null,
            ];
        }

        return [
            'ordre' => $ordre,
            'matricule' => $etudiant?->matricule,
            'nom' => $etudiant?->nom,
            'prenoms' => $etudiant?->prenoms,
            'date_naissance' => optional($etudiant?->date_naissance)->format('d/m/Y'),
            'lieu_naissance' => $etudiant?->lieu_naissance,
            'sexe' => $etudiant?->sexe,
            'nationalite' => $etudiant?->nationalite,
            'ues' => $cellules,
            'moyenne' => $bulletin->moyenne_generale,
            'credits' => $bulletin->exists ? (int) $bulletin->credits_capitalises : null,
            'credits_totaux' => (int) $bulletin->credits_totaux,
            'decision_code' => $decision[0],
            'decision' => $decision[1],
            // Présent : une note d'élément saisie, ou une moyenne de semestre
            // calculée. Les notes seules ne suffisent pas : un bulletin peut
            // porter sa moyenne sans le détail des UE, et l'étudiant délibéré
            // apparaissait alors « absent » à côté de sa propre décision.
            'present' => $aDesNotes || $bulletin->moyenne_generale !== null,
            'annee' => $bulletin->exists ? $annee : null,
            'session' => ! $bulletin->exists ? null : ($rattrapage ? self::SESSION_RATTRAPAGE : self::SESSION_NORMALE),
        ];
    }

    /** Effectifs du pied de PV : inscrits, présents, absents, puis une ligne par décision. */
    private function statistiques(array $rows): array
    {
        $inscrits = count($rows);
        $presents = count(array_filter($rows, fn ($r) => $r['present']));
        // Un inscrit sans bulletin n'est pas un absent : son résultat n'est pas calculé.
        $absents = count(array_filter($rows, fn ($r) => ! $r['present'] && $r['credits'] !== null));
        $pct = fn (int $n) => $inscrits > 0 ? round($n * 100 / $inscrits, 1) : 0.0;

        $lignes = [
            ['libelle' => 'Inscrits', 'nombre' => $inscrits, 'pourcentage' => $inscrits > 0 ? 100.0 : 0.0],
            ['libelle' => 'Présents', 'nombre' => $presents, 'pourcentage' => $pct($presents)],
            ['libelle' => 'Absents', 'nombre' => $absents, 'pourcentage' => $pct($absents)],
        ];
        $parDecision = [];
        foreach ($rows as $row) {
            if ($row['decision'] !== null) {
                $parDecision[$row['decision']] = ($parDecision[$row['decision']] ?? 0) + 1;
            }
        }
        foreach ($parDecision as $libelle => $nombre) {
            $lignes[] = ['libelle' => $libelle, 'nombre' => $nombre, 'pourcentage' => $pct($nombre)];
        }

        return $lignes;
    }

    /**
     * L'année où chaque UE a réellement été acquise, quand c'est avant l'année
     * du jury : un redoublant garde ses UE capitalisées, et le PV doit dire
     * l'année où il les a obtenues, pas l'année où on le délibère.
     *
     * La source est le bulletin de l'année d'acquisition (UE acquise ou
     * acquise par compensation). Le portefeuille de crédits ne suffit pas : il
     * n'enregistre qu'un total par bulletin, pas le détail par UE.
     *
     * @return array<string, string> « etudiant:ue » => année civile
     */
    private function anneesDAcquisitionAnterieures(int $anneeId, Collection $bulletins, ?string $anneeDuJury): array
    {
        $ueIds = $bulletins->flatMap(fn ($b) => $b->resultatsUEs->pluck('unite_enseignement_id'))->unique()->values();
        if ($ueIds->isEmpty()) {
            return [];
        }

        $anterieures = ESBTPLMDResultatUE::query()
            ->whereIn('etudiant_id', $bulletins->pluck('etudiant_id')->unique())
            ->whereIn('unite_enseignement_id', $ueIds)
            ->whereIn('statut', [ESBTPLMDResultatUE::STATUT_AQ, ESBTPLMDResultatUE::STATUT_APC])
            // Un bulletin publié seulement : un brouillon n'est pas une acquisition.
            ->whereHas('bulletin', fn ($q) => $q->where('is_published', true)
                ->where('annee_universitaire_id', '!=', $anneeId))
            ->with('bulletin.anneeUniversitaire')
            ->get();

        $annees = [];
        foreach ($anterieures as $resultat) {
            $annee = $this->anneeCivile($resultat->bulletin?->anneeUniversitaire);
            $cle = $resultat->etudiant_id.':'.$resultat->unite_enseignement_id;
            // Antérieure au jury seulement : une UE acquise APRÈS la session (PV
            // régénéré plus tard) n'est pas une UE capitalisée. Quatre chiffres
            // des deux côtés : l'ordre des chaînes est l'ordre des années.
            $anterieure = $annee !== null && ($anneeDuJury === null || $annee < $anneeDuJury);
            if ($anterieure && (! isset($annees[$cle]) || $annee < $annees[$cle])) {
                $annees[$cle] = $annee;
            }
        }

        return $annees;
    }

    /** L'année civile qui clôt une année universitaire : « 2025-2026 » donne 2026. */
    private function anneeCivile($anneeUniversitaire): ?string
    {
        $libelle = (string) ($anneeUniversitaire?->name ?? $anneeUniversitaire?->libelle ?? '');

        return preg_match_all('/\d{4}/', $libelle, $m) ? end($m[0]) : null;
    }
}
