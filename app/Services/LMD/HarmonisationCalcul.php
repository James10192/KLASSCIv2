<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Models\ESBTPEtudiant;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPInscription;
use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPLMDJury;
use App\Models\ESBTPLMDResultatECUE;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPUniteEnseignement;
use App\Services\LMDBulletinService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Projection à partir des notes et coefficients figés lors de la génération.
 * Les traces privées restent côté serveur, hors des tableaux destinés à l'écran.
 */
final class HarmonisationCalcul
{
    private array $traces = [];

    private array $titres = [];

    private const MAPPING = ['td' => [], 'cm' => [], 'tp' => []];

    public function __construct(
        private readonly LmdAcademicRuleProfile $profil,
        private readonly LMDBulletinService $bulletins,
    ) {}

    private static function refuser(string $raison): never
    {
        throw ValidationException::withMessages(['harmonisation' => $raison]);
    }

    public function dossiers(ESBTPLMDJury $jury, array $regles = []): array
    {
        if (! $jury->classe_id) {
            self::refuser('Sélectionnez un jury de classe pour harmoniser les résultats.');
        }
        $attendus = $jury->semestre ? [(int) $jury->semestre] : $jury->classe->getSemestresLMD();
        $bulletins = ESBTPLMDBulletin::query()->forJury($jury)->whereIn('semestre', $attendus)
            ->orderBy('semestre')->get(['id', 'etudiant_id', 'semestre', 'moyenne_generale', 'credits_capitalises', 'credits_totaux', 'is_published', 'generation_proof']);
        $inscrits = ESBTPInscription::query()->where('classe_id', $jury->classe_id)
            ->where('annee_universitaire_id', $jury->annee_universitaire_id)->where('status', 'active')
            ->pluck('etudiant_id')->merge($bulletins->pluck('etudiant_id'))->unique();
        $etudiants = ESBTPEtudiant::whereIn('id', $inscrits)->orderBy('id')->get(['id', 'nom', 'prenoms', 'matricule']);
        $ues = $matieres = $evaluations = [];
        $this->traces = [];
        foreach ($bulletins as $b) {
            $trace = $b->generation_proof;
            if (($trace['schema'] ?? null) !== 2) {
                continue;
            }
            $this->traces[$jury->id][$b->etudiant_id][$b->semestre] = $trace;
            foreach ($trace['unites'] as $ue) {
                $ues[$ue['ue_id']] = true;
                foreach ($ue['ecues'] as $ecue) {
                    $matieres[$ecue['matiere_id']] = true;
                    foreach ($ecue['session_normale']['notes'] ?? [] as $n) {
                        $evaluations[$n['evaluation_id']] = true;
                    }
                }
            }
        }
        $this->titres = ESBTPEvaluation::whereIn('id', array_keys($evaluations))->pluck('titre', 'id')->all();
        $libUe = ESBTPUniteEnseignement::whereIn('id', array_keys($ues))->pluck('name', 'id');
        $libMat = ESBTPMatiere::whereIn('id', array_keys($matieres))->pluck('name', 'id');
        $groupes = $bulletins->groupBy('etudiant_id');
        $elimination = $this->profil->eliminatoryGrade();
        $liste = [];
        foreach ($etudiants as $etudiant) {
            $id = (int) $etudiant->id;
            $periode = $groupes->get($id, collect());
            $traces = $this->traces[$jury->id][$id] ?? [];
            $complet = count($traces) === count($attendus) && $periode->count() === count($attendus);
            $details = [];
            $manquantes = 0;
            $eliminatoire = false;
            foreach ($traces as $s => $trace) {
                $politique = LmdUeAcquisitionPolicy::depuisReference($trace['acquisition']);
                foreach ($trace['unites'] as $ue) {
                    if (! $ue['ecues'] || $ue['historique_conserve']) {
                        $complet = false;
                    }
                    if ($ue['moyenne'] === null || $politique->statut((float) $ue['moyenne'], $trace['moyenne']) === 'NAQ') {
                        $manquantes++;
                    }
                    foreach ($ue['ecues'] as $ecue) {
                        $m = $ecue['matiere_id'];
                        $session = $ecue['session_normale'] ?? [];
                        $note = $ecue['note_effective'];
                        $complet = $complet && $note !== null;
                        $eliminatoire = $eliminatoire || ($note !== null && $note < $elimination);
                        $item = ['matiere_id' => $m, 'semestre' => $s, 'ue' => $libUe[$ue['ue_id']] ?? 'UE '.$ue['ue_id'],
                            'matiere' => $libMat[$m] ?? 'Matière '.$m, 'moyenne' => $note, 'evaluations' => []];
                        foreach (['td', 'cm', 'tp'] as $c) {
                            $item[$c] = self::cible($session, ['composante' => $c], $regles, $this->titres)['valeur'] ?? null;
                        }
                        foreach ($session['notes'] ?? [] as $n) {
                            $eid = $n['evaluation_id'];
                            $item['evaluations'][] = ['id' => $eid, 'titre' => $this->titres[$eid] ?? 'Évaluation '.$eid,
                                'note' => self::cible($session, ['composante' => 'evaluation', 'evaluation_id' => $eid], $regles, $this->titres)['valeur'] ?? null];
                        }
                        $details[] = $item;
                    }
                }
            }
            $liste[] = ['etudiant_id' => $id, 'nom' => trim($etudiant->nom.' '.$etudiant->prenoms),
                'matricule' => (string) $etudiant->matricule, 'moyenne' => $complet ? AgregatDeLaPeriode::moyenne($periode) : null,
                'credits' => AgregatDeLaPeriode::creditsObtenus($periode), 'attendus' => AgregatDeLaPeriode::creditsAttendus($periode),
                'ue_manquantes' => $manquantes, 'eliminatoire' => $eliminatoire,
                'semestres_publies' => $periode->where('is_published', true)->pluck('semestre')->all(),
                'semestres' => $periode->mapWithKeys(fn ($b) => [$b->semestre => $b->moyenne_generale === null ? null : (float) $b->moyenne_generale])->all(),
                'matieres' => $details];
        }

        return $liste;
    }

    /** Le supplément porte sur la moyenne du groupe ou une évaluation précise. */
    private static function cible(array $session, array $ligne, array $regles, array $titres): ?array
    {
        $c = $ligne['composante'];
        $mapping = $regles['mapping'] ?? self::MAPPING;
        $ids = [];
        $somme = $poids = 0.0;
        foreach ($session['notes'] ?? [] as $n) {
            if ($c === 'evaluation' ? (int) ($ligne['evaluation_id'] ?? 0) !== $n['evaluation_id']
                : ! in_array($n['type'], $mapping[$c] ?? [], true)) {
                continue;
            }
            if (! $n['comptee'] || $n['absent'] || $n['valeur'] === null
                || ($titres[$n['evaluation_id']] ?? null) === 'Moyenne transmise') {
                return null;
            }
            if ($c !== 'evaluation' && count(array_filter($mapping, fn ($types) => in_array($n['type'], $types, true))) !== 1) {
                return null;
            }
            $ids[] = $n['note_id'];
            $v = $n['valeur'] * 20 / $n['bareme_effectif'];
            foreach ($session['harmonisations'] ?? [] as $h) {
                if (in_array($n['note_id'], $h['notes'], true)) {
                    $v += $h['points'];
                }
            }
            $somme += $v * $n['coefficient_effectif'];
            $poids += $n['coefficient_effectif'];
        }

        return $poids > 0 ? ['valeur' => $somme / $poids, 'notes' => $ids] : null;
    }

    /** Stable après un aller-retour JSON MySQL, indépendant de l’ordre des clés. */
    public static function empreinteSources(array $session): string
    {
        $notes = $session['notes'];
        foreach ($notes as &$note) {
            ksort($note);
        }

        return hash('sha256', json_encode($notes, JSON_THROW_ON_ERROR));
    }

    public static function ajouter(array &$session, array $ligne, array $regles, array $titres): float
    {
        $cible = self::cible($session, $ligne, $regles, $titres);
        if (! $cible) {
            self::refuser('Cible absente ou ambiguë. Vérifiez le détail des évaluations et leur correspondance TD, CM ou TP.');
        }
        $points = (float) $ligne['points'];
        if (! is_finite($points) || $points < 0 || round($points, 2) !== $points || $cible['valeur'] + $points > 20.0000001) {
            self::refuser('La proposition doit respecter le centième et la limite de 20/20.');
        }
        if ($points > 0) {
            $session['harmonisations'][] = ['notes' => $cible['notes'], 'points' => $points];
        }

        return $cible['valeur'];
    }

    public function simuler(ESBTPLMDJury $jury, array $dossier, array $ligne, array $autres, array $regles): array
    {
        $id = (int) $dossier['etudiant_id'];
        if (! isset($this->traces[$jury->id][$id])) {
            $this->dossiers($jury, $regles);
        }
        $traces = $this->traces[$jury->id][$id] ?? [];
        if (! $traces || $dossier['moyenne'] === null || $id !== (int) $ligne['etudiant_id']) {
            self::refuser('Dossier incomplet. Vérifiez la génération des bulletins et leurs notes détaillées.');
        }
        $objectif = $ligne['objectif'] ?? 'matiere';
        if ($objectif === 'annee' && $jury->semestre) {
            self::refuser('Un objectif annuel exige les deux semestres du jury annuel.');
        }
        $matiere = collect($dossier['matieres'])->first(fn ($m) => $m['matiere_id'] == $ligne['matiere_id']
            && $m['semestre'] == $ligne['semestre']);
        if (! $matiere) {
            self::refuser('La matière ne figure pas dans ce semestre.');
        }
        $source = null;
        foreach ($traces[$ligne['semestre']]['unites'] as $ue) {
            foreach ($ue['ecues'] as $ecue) {
                if ($ecue['matiere_id'] == $ligne['matiere_id'] && isset($ecue['session_normale']['notes'])) {
                    $source = self::empreinteSources($ecue['session_normale']);
                }
            }
        }
        if (! $source) {
            self::refuser('La note de première session est absente de la trace.');
        }
        $seuil = $this->profil->validationThreshold();
        $elimination = $this->profil->eliminatoryGrade();
        $empreinte = hash('sha256', json_encode([$traces, $seuil, $elimination], JSON_THROW_ON_ERROR));
        foreach ($autres as $autre) {
            if ((int) $autre['etudiant_id'] !== $id) {
                self::refuser('Une proposition concerne un autre étudiant.');
            }
            $this->ajuster($traces, $autre, $regles);
        }
        $evaluer = function (float $points) use ($traces, $ligne, $regles, $elimination, $seuil) {
            $copie = $traces;
            $avant = $this->ajuster($copie, ['points' => $points] + $ligne, $regles);

            return ['avant' => round($avant, 2), 'apres' => round($avant + $points, 2), 'points' => $points]
                + self::projeter($copie, $ligne, $elimination, $seuil);
        };
        $cle = match ($objectif) {
            'matiere' => 'moyenne_matiere', 'ue' => 'moyenne_ue',
            'semestre' => 'moyenne_semestre', 'annee' => 'moyenne',
            default => self::refuser('Objectif de délibération inconnu.'),
        };
        try {
            $initial = $evaluer(0);
            $points = $ligne['points'] ?? null;
            if ($points === null) {
                if ($initial[$cle] >= $seuil) {
                    self::refuser('Le seuil est déjà atteint pour cet objectif.');
                }
                $temp = $traces;
                $avant = $this->ajuster($temp, ['points' => 0] + $ligne, $regles);
                // Recherche monotone au centième, sur le calcul réellement arrondi à chaque étage.
                $min = 1;
                $max = (int) floor((20 - $avant) * 100 + 0.000001);
                if ($max < $min || $evaluer($max / 100)[$cle] < $seuil) {
                    self::refuser('Objectif inaccessible sur cette cible, même à 20/20. Vérifiez le rattrapage et les coefficients.');
                }
                while ($min < $max) {
                    $milieu = intdiv($min + $max, 2);
                    if ($evaluer($milieu / 100)[$cle] >= $seuil) {
                        $max = $milieu;
                    } else {
                        $min = $milieu + 1;
                    }
                }
                $points = $min / 100;
            }
            if (! is_numeric($points) || $points <= 0) {
                self::refuser('Les points à ajouter doivent être positifs.');
            }
            $resultat = $evaluer((float) $points);
        } catch (LogicException $e) {
            self::refuser($e->getMessage());
        }
        $alertes = [];
        if ($resultat[$cle] < $seuil) {
            $alertes[] = 'Le seuil demandé reste hors d’atteinte avec ces points.';
        }
        if ($resultat['moyenne_matiere'] === $initial['moyenne_matiere']) {
            $alertes[] = 'La note retenue ne change pas. Vérifiez les arrondis et le rattrapage.';
        }
        if ($resultat['eliminatoire']) {
            $alertes[] = 'Une note éliminatoire subsiste.';
        }

        return $resultat + ['avant_matiere' => $initial['moyenne_matiere'], 'avant_ue' => $initial['moyenne_ue'], 'matiere' => $matiere['matiere'], 'ue' => $matiere['ue'],
            'alerte' => $alertes ? implode(' ', $alertes) : null, 'empreinte' => $empreinte, 'source' => $source];
    }

    private function ajuster(array &$traces, array $ligne, array $regles): float
    {
        $s = (int) $ligne['semestre'];
        if (isset($traces[$s])) {
            foreach ($traces[$s]['unites'] as &$ue) {
                foreach ($ue['ecues'] as &$ecue) {
                    if ($ecue['matiere_id'] === (int) $ligne['matiere_id'] && isset($ecue['session_normale'])) {
                        return self::ajouter($ecue['session_normale'], $ligne, $regles, $this->titres);
                    }
                }
            }
        }
        self::refuser('La cible de cette harmonisation est introuvable.');
    }

    private static function projeter(array $traces, array $ligne, float $elimination, float $seuil): array
    {
        $resultat = $periode = [];
        $credits = $attendus = 0;
        $eliminatoire = false;
        foreach ($traces as $s => $trace) {
            $politique = LmdUeAcquisitionPolicy::depuisReference($trace['acquisition']);
            $total = $poids = 0;
            $unites = [];
            foreach ($trace['unites'] as $ue) {
                $somme = $coeff = 0;
                $cible = false;
                foreach ($ue['ecues'] as $ecue) {
                    $note = LmdGenerationEvaluationReplay::session($ecue['session_normale']);
                    $r = $ecue['rattrapage'];
                    if ($r !== null) {
                        $note = $r['remplacement'] || $note === null ? $r['note'] : max($note, $r['note']);
                    }
                    if ($note === null || $note > 20 || $note < 0) {
                        self::refuser('Une note effective manque ou est hors barème.');
                    }
                    if ($s == $ligne['semestre'] && $ecue['matiere_id'] == $ligne['matiere_id']) {
                        $resultat['moyenne_matiere'] = $note;
                        $cible = true;
                    }
                    $eliminatoire = $eliminatoire || $note < $elimination;
                    $somme += $note * $ecue['coefficient'];
                    $coeff += $ecue['coefficient'];
                }
                if ($coeff <= 0) {
                    self::refuser('Une UE est sans coefficient exploitable.');
                }
                $moyenne = round($somme / $coeff, 2);
                if ($cible) {
                    $resultat['moyenne_ue'] = $moyenne;
                }
                $unites[] = [$moyenne, $ue['credit']];
                $total += $moyenne * $ue['credit'];
                $poids += $ue['credit'];
            }
            if ($poids <= 0) {
                self::refuser('Semestre sans crédits.');
            }
            $semestre = round($total / $poids, 2);
            $periode[] = (object) ['moyenne_generale' => $semestre, 'credits_totaux' => $poids];
            if ($s == $ligne['semestre']) {
                $resultat['moyenne_semestre'] = $semestre;
            }
            foreach ($unites as [$moyenne, $credit]) {
                if (in_array($politique->statut($moyenne, $semestre), ['AQ', 'APC'], true)) {
                    $credits += $credit;
                }
            }
            $attendus += $poids;
        }
        $moyenne = AgregatDeLaPeriode::moyenne($periode);
        [$decision] = LmdJuryDecisionPolicy::trancher($moyenne, true, $credits, $attendus, $eliminatoire, $seuil);

        return $resultat + compact('moyenne', 'credits', 'decision', 'eliminatoire');
    }

    /** Le contrôleur valide le lot dans la même transaction. Toute divergence
     * de source ou de période annule aussi le changement de statut des lignes.
     */
    public function appliquer(ESBTPLMDJury $jury, array $idsEtudiants): void
    {
        if (! DB::transactionLevel() || ! $jury->classe_id || $jury->isLocked()) {
            self::refuser('La validation requiert un jury de classe ouvert et une transaction.');
        }
        $lignes = DB::table('lmd_harmonisations')->where('jury_id', $jury->id)
            ->where('classe_id', $jury->classe_id)->where('annee_universitaire_id', $jury->annee_universitaire_id)
            ->whereIn('etudiant_id', $idsEtudiants)->where('statut', 'valide')->orderBy('id')->lockForUpdate()->get();
        $bulletins = ESBTPLMDBulletin::query()->forJury($jury)->whereIn('etudiant_id', $idsEtudiants)
            ->orderBy('id')->lockForUpdate()->get();
        $cibles = [];
        foreach ($bulletins as $b) {
            $trace = $b->generation_proof;
            if (($trace['schema'] ?? null) !== 2 || ! isset($this->traces[$jury->id][$b->etudiant_id][$b->semestre])
                || $this->traces[$jury->id][$b->etudiant_id][$b->semestre] != $trace) {
                self::refuser('Un bulletin a changé. Reprenez la simulation.');
            }
            $cibles[$b->etudiant_id][$b->semestre] = $b;
        }
        $recalcul = [];
        foreach ($lignes as $l) {
            $b = $cibles[$l->etudiant_id][$l->semestre] ?? null;
            if (! $b) {
                self::refuser('Le semestre de la proposition est absent.');
            }
            // N’engager que les semestres portant un nouvel ajustement.
            $dejaApplique = false;
            foreach ($b->generation_proof['unites'] as $ue) {
                foreach ($ue['ecues'] as $ecue) {
                    if (in_array((int) $l->id, array_column($ecue['session_normale']['harmonisations'] ?? [], 'id'), true)) {
                        $dejaApplique = true;
                    }
                }
            }
            if (! $dejaApplique) {
                $recalcul[$b->id] = $b;
            }
        }
        if (! $recalcul) {
            self::refuser('Aucun bulletin à harmoniser.');
        }

        if (ESBTPLMDBulletin::query()->where('classe_id', $jury->classe_id)
            ->where('annee_universitaire_id', $jury->annee_universitaire_id)
            ->whereIn('semestre', array_unique(array_column($recalcul, 'semestre')))
            ->where('is_published', true)->lockForUpdate()->first(['id'])) {
            self::refuser('Cohorte publiée. Conservez les originaux puis utilisez « Dépublier pour modifier » dans les bulletins de cette classe et du semestre concerné. Après validation, ouvrez le jury semestriel, onglet PV, pour émettre le rectificatif.');
        }
        $matieres = $bulletins->flatMap(fn ($b) => collect($b->generation_proof['unites'])
            ->pluck('ecues')->flatten(1)->pluck('matiere_id'))->unique()->all();
        $sources = LmdGenerationSourceFreshness::charger($bulletins, $matieres, $this->bulletins);
        $resultats = ESBTPLMDResultatECUE::whereIn('bulletin_id', $bulletins->modelKeys())
            ->orderBy('id')->lockForUpdate()->get()->groupBy('bulletin_id');
        try {
            foreach ($bulletins as $b) {
                $ecues = $resultats->get($b->id, collect());
                $controle = LmdGenerationTraceCheck::verifier($b, ApprovedJuryEvidence::ecues($ecues, $this->bulletins),
                    null, $sources[$b->id] ?? null, $ecues);
                if (($controle['status'] ?? '') !== 'effective_aggregates_match'
                    || $controle['normal_source_freshness']['status'] !== 'current_sources_match'
                    || $controle['retake_source_freshness']['status'] !== 'current_sources_match') {
                    self::refuser('Le dossier ne possède pas une trace complète des notes sources.');
                }
            }
        } catch (LogicException $e) {
            self::refuser($e->getMessage());
        }

        $semestres = [];
        foreach ($recalcul as $b) {
            $ref = $b->generation_proof['reference_generation'] ?? null;
            $args = [(int) $b->etudiant_id, (int) $b->classe_id, (int) $b->annee_universitaire_id, (int) $b->semestre];
            $nouveau = $ref
                ? $this->bulletins->genererSousReferenceApprouvee(...[...$args, $ref['reference_id'], $ref['approval_id'], $ref['empreinte']])
                : $this->bulletins->genererBulletinLMD(...[...$args, true]);
            $avant = $b->generation_proof;
            $apres = $nouveau->generation_proof;
            if (self::parametres($avant) != self::parametres($apres)) {
                self::refuser('La maquette, les notes ou les paramètres ont changé. Régénérez et revoyez les propositions.');
            }
            $semestres[$b->semestre] = true;
        }
        foreach (array_keys($semestres) as $s) {
            $this->bulletins->calculerRangsClasse((int) $jury->classe_id, (int) $jury->annee_universitaire_id, $s);
            $this->bulletins->calculerStatsPromo((int) $jury->classe_id, (int) $jury->annee_universitaire_id, $s);
        }
    }

    private static function parametres(array $trace): array
    {
        $param = ['acquisition' => $trace['acquisition']];
        foreach ($trace['unites'] as $ue) {
            foreach ($ue['ecues'] as $ecue) {
                $session = $ecue['session_normale'];
                unset($session['harmonisations']);
                $r = $ecue['rattrapage'];
                unset($r['note_finale']);
                $param[$ue['ue_id']][$ecue['matiere_id']] = [$ue['credit'], $ecue['coefficient'], $session, $r];
            }
        }

        return $param;
    }
}
