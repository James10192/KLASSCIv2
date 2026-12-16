<?php

namespace App\Services;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPInscription;
use App\Models\ESBTPNote;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Concerns\ToArray;

/**
 * Service de parsing & application des imports Excel de notes.
 *
 * Pipeline en 3 phases :
 *  1. parseFile()  → lit la feuille, extrait métadonnées + lignes brutes
 *  2. dryRun()     → calcule un diff Avant/Après + erreurs (lecture seule)
 *  3. apply()      → exécute les changements en transaction (création/mise à jour)
 *
 * Validation par cellule : note ∈ [0, bareme], etudiant dans la classe,
 * évaluation existe, format numérique français accepté (',' → '.').
 */
class NotesImportService
{
    public const ACTION_CREATE = 'create';
    public const ACTION_UPDATE = 'update';
    public const ACTION_UNCHANGED = 'unchanged';

    /**
     * Lit le fichier et retourne les lignes brutes.
     *
     * @return array{rows: array, meta: array|null}
     */
    public function parseFile(UploadedFile $file): array
    {
        $reader = new class implements ToArray {
            public array $data = [];

            public function array(array $array): void
            {
                $this->data = $array;
            }
        };

        Excel::import($reader, $file);

        $rows = $reader->data ?? [];

        // Meta (ligne 1 : marker + JSON)
        $meta = null;
        if (isset($rows[0][0]) && $rows[0][0] === '__KLASSCI_NOTES_EXPORT__') {
            $rawJson = $rows[0][1] ?? null;
            if (is_string($rawJson)) {
                try {
                    $decoded = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
                    $meta = $decoded;
                } catch (\Throwable) {
                    $meta = null;
                }
            }
            // Retirer la ligne meta des données
            array_shift($rows);
        }

        return ['rows' => $rows, 'meta' => $meta];
    }

    /**
     * Dry-run : calcule le diff sans persister.
     *
     * @return array{summary: array, changes: array, errors: array, evaluations: array}
     */
    public function dryRun(array $parsed, int $classeId, int $matiereId, string $periode, ?int $anneeUniversitaireId = null, ?array $dossiersVerrouilles = null, ?array &$notesCourantes = null): array
    {
        $rows = $parsed['rows'] ?? [];
        $meta = $parsed['meta'] ?? null;

        $errors = [];
        $changes = [];
        $summary = [
            'will_create' => 0,
            'will_update' => 0,
            'unchanged' => 0,
            'errors' => 0,
        ];

        if (empty($rows)) {
            return [
                'summary' => $summary,
                'changes' => [],
                'errors' => [['row' => 0, 'col' => '-', 'reason' => 'Le fichier est vide.']],
                'evaluations' => [],
            ];
        }

        // Un fichier exporté pour une autre classe, matière ou période se
        // relirait par matricule sur les évaluations de l'écran ouvert : refusé.
        if ($meta && $this->fichierPourUnAutreContexte($meta, $classeId, $matiereId, $periode)) {
            return [
                'summary' => array_merge($summary, ['errors' => 1]),
                'changes' => [],
                'errors' => [['row' => 1, 'col' => '-', 'reason' => 'Ce fichier a été exporté pour une autre classe, matière ou période que celle ouverte à l\'écran. Choisissez la bonne matière et le bon semestre, ou réexportez le fichier.']],
                'evaluations' => [],
            ];
        }

        // L'année courante si non fournie
        if ($anneeUniversitaireId === null) {
            $current = ESBTPAnneeUniversitaire::where('is_current', 1)->first();
            $anneeUniversitaireId = $current?->id;
        }

        // L'en-tête est la ligne « Matricule » : un bandeau d'établissement peut
        // la précéder. Un fichier sans bandeau la porte en première ligne.
        $indexEntete = 0;
        foreach (array_slice($rows, 0, 15, true) as $i => $row) {
            if (Str::lower(trim((string) ($row[0] ?? ''))) === 'matricule') {
                $indexEntete = $i;
                break;
            }
        }
        $headerRow = $rows[$indexEntete];
        $dataRows = array_slice($rows, $indexEntete + 1);
        $ligneEntete = ($meta ? 1 : 0) + $indexEntete + 1; // ligne Excel réelle

        // Mapper les évaluations à partir du meta (priorité) ou du header
        $evalColumns = $this->resolveEvaluations($headerRow, $meta, $classeId, $matiereId, $periode, $anneeUniversitaireId);

        if (isset($meta['annee_universitaire_id']) && (int) $meta['annee_universitaire_id'] !== $anneeUniversitaireId) {
            return $this->refus('Année universitaire différente du fichier.');
        }
        $ancienne = ($meta['evaluations'] ?? null) === [] && count($headerRow) === 3
            && trim((string) $headerRow[2]) === 'Moyenne /20'
            && trim((string) $headerRow[0]) === 'Matricule'
            && isset($meta['classe_id'], $meta['matiere_id'], $meta['periode'], $meta['annee_universitaire_id']);
        if ($ancienne) {
            $titre = 'Moyenne transmise';
            $cibles = ESBTPEvaluation::where('classe_id', $classeId)->where('matiere_id', $matiereId)
                ->where('annee_universitaire_id', $anneeUniversitaireId)->where('periode', $periode)
                ->where('status', '!=', ESBTPEvaluation::STATUS_CANCELLED)->limit(2)->get();
            $unique = $cibles->first();
            if ($cibles->count() > 1 || ($unique && ($unique->titre !== $titre || ! $unique->is_published
                || (float) $unique->bareme !== 20.0 || (float) $unique->coefficient !== 1.0))) {
                return $this->refus('Évaluations incompatibles. Réexportez la fiche détaillée pour éviter un double comptage.');
            }
            $evalColumns = [2 => ['id' => $unique?->id ?? -2, 'titre' => $titre, 'bareme' => 20,
                'coefficient' => 1, 'nouvelle' => ! $unique]];
        }

        if (empty($evalColumns)) {
            $summary['errors'] = 1;
            return [
                'summary' => $summary,
                'changes' => [],
                'errors' => [['row' => 1, 'col' => '-', 'reason' => 'Aucune évaluation reconnue. Réexportez le modèle Excel. Saisissez les notes dans les colonnes Évaluation, pas dans Moyenne /20.']],
                'evaluations' => [],
            ];
        }

        // Une colonne porteuse de notes que nulle évaluation ne réclame était
        // jusqu'ici perdue en silence — voir `erreursDesColonnesIgnorees()`.
        foreach ($this->erreursDesColonnesIgnorees($headerRow, $dataRows, $evalColumns, $ligneEntete) as $erreur) {
            $errors[] = $erreur;
            $summary['errors']++;
        }

        // Deux colonnes à créer du même titre deviendraient une seule évaluation.
        $titresNouveaux = collect($evalColumns)->filter(fn ($e) => ! empty($e['nouvelle']))->groupBy(fn ($e) => Str::lower($e['titre']));
        foreach ($titresNouveaux->filter(fn ($g) => $g->count() > 1) as $groupe) {
            $errors[] = ['row' => $ligneEntete, 'col' => '-', 'evaluation' => $groupe->first()['titre'],
                'reason' => sprintf('Plusieurs colonnes à créer portent le titre « %s » : donnez-leur des titres différents.', $groupe->first()['titre'])];
            $summary['errors']++;
        }

        // Charger les inscriptions actives de la classe pour mapping matricule → etudiant
        $inscriptions = ESBTPInscription::query()
            ->with(['etudiant:id,matricule,nom,prenoms'])
            ->where('classe_id', $classeId)
            ->where('status', 'active')
            ->where('workflow_step', 'etudiant_cree')
            ->when($anneeUniversitaireId, fn ($q) => $q->where('annee_universitaire_id', $anneeUniversitaireId))
            ->get();

        $matriculeMap = [];
        foreach ($inscriptions as $i) {
            $etu = $i->etudiant;
            if ($etu && $etu->matricule) {
                $matriculeMap[trim($etu->matricule)] = $etu;
            }
        }

        // Charger les notes existantes
        $evalIds = collect($evalColumns)->pluck('id')->filter(fn ($id) => $id > 0)->all();
        $etuIds = collect($matriculeMap)->pluck('id')->all();
        $existingNotes = [];
        $notesCourantes = [];
        if ($dossiersVerrouilles !== null) {
            $etuIds = array_values(array_intersect($etuIds, $dossiersVerrouilles));
        }
        if ($evalIds && $etuIds) {
            $requeteNotes = ESBTPNote::whereIn('evaluation_id', $evalIds)->whereIn('etudiant_id', $etuIds);
            if ($dossiersVerrouilles !== null) {
                $requeteNotes->orderBy('id')->lockForUpdate();
            }
            foreach ($requeteNotes->get() as $n) {
                $cle = $n->etudiant_id . '_' . $n->evaluation_id;
                if (isset($existingNotes[$cle])) {
                    $errors[] = ['row' => 0, 'col' => '-', 'reason' => 'Plusieurs notes actives pour un étudiant et une évaluation. Corrigez le doublon avant import.'];
                    $summary['errors']++;
                }
                $existingNotes[$cle] = $n;
            }
            $notesCourantes = $existingNotes;
        }

        $vues = [];
        $rowOffset = $ligneEntete + 1; // ligne Excel réelle de la première donnée
        foreach ($dataRows as $rowIdx => $row) {
            $excelRow = $rowOffset + $rowIdx;

            $matricule = trim((string) ($row[0] ?? ''));
            if ($matricule === '') {
                continue; // ignore lignes vides
            }

            $etudiant = $matriculeMap[$matricule] ?? null;
            // Les lignes d'information du bas de la feuille (établissement,
            // consignes) ne portent aucune note : ce ne sont pas des élèves.
            $sansNote = collect(array_keys($evalColumns))->every(fn ($c) => $this->parseCellValue($row[$c] ?? null) === null);
            if (! $etudiant && $sansNote) {
                continue;
            }
            if (! $etudiant) {
                $errors[] = [
                    'row' => $excelRow,
                    'col' => 'A',
                    'matricule' => $matricule,
                    'reason' => "Aucun étudiant actif trouvé avec ce matricule dans la classe sélectionnée.",
                ];
                $summary['errors']++;
                continue;
            }

            if ($dossiersVerrouilles !== null && ! $sansNote && ! in_array((int) $etudiant->id, $dossiersVerrouilles, true)) {
                $errors[] = ['row' => $excelRow, 'col' => 'A', 'reason' => 'Le dossier étudiant a changé. Relancez la prévisualisation.'];
                $summary['errors']++;
                continue;
            }

            // Pour chaque colonne d'évaluation
            foreach ($evalColumns as $colIndex => $evalCol) {
                $cellValue = $row[$colIndex] ?? null;
                $evalId = $evalCol['id'];
                $bareme = (float) ($evalCol['bareme'] ?? 20);
                $titre = $evalCol['titre'] ?? ('Eval #' . $evalId);

                $parsed = $this->parseCellValue($cellValue);
                if ($parsed === null) {
                    // Cellule vide : pas de modification
                    continue;
                }

                $colLetter = $this->columnLetter($colIndex + 1);

                if ($parsed === 'invalid') {
                    $errors[] = [
                        'row' => $excelRow,
                        'col' => $colLetter,
                        'matricule' => $matricule,
                        'evaluation' => $titre,
                        'reason' => "Valeur '" . (string) $cellValue . "' non reconnue. Utilisez un nombre, ABS ou laissez vide.",
                    ];
                    $summary['errors']++;
                    continue;
                }

                $isAbsent = ($parsed === 'absent');
                $noteValue = $isAbsent ? 0.0 : (float) $parsed;

                // Validation barème
                if (! $isAbsent && ($noteValue < 0 || $noteValue > $bareme)) {
                    $errors[] = [
                        'row' => $excelRow,
                        'col' => $colLetter,
                        'matricule' => $matricule,
                        'evaluation' => $titre,
                        'reason' => sprintf("Note %s hors barème [0 — %s].", $noteValue, $bareme),
                    ];
                    $summary['errors']++;
                    continue;
                }

                $key = $etudiant->id . '_' . $evalId;
                if (isset($vues[$key])) {
                    $errors[] = ['row' => $excelRow, 'col' => $colLetter,
                        'reason' => 'Note en double aux lignes '.$vues[$key].' et '.$excelRow.'.'];
                    $summary['errors']++;
                    continue;
                }
                $vues[$key] = $excelRow;
                if ($ancienne && ! $isAbsent && $noteValue < 2) {
                    $summary['alertes'][] = "Ligne $excelRow · $matricule · $noteValue/20 à vérifier";
                }
                $existing = $existingNotes[$key] ?? null;

                if (! $existing) {
                    $changes[] = [
                        'etudiant_id' => $etudiant->id,
                        'matricule' => $matricule,
                        'etudiant_nom' => trim(($etudiant->nom ?? '') . ' ' . ($etudiant->prenoms ?? '')),
                        'evaluation_id' => $evalId,
                        'evaluation' => $titre,
                        'before' => null,
                        'after' => $isAbsent ? 'ABS' : $noteValue,
                        'is_absent' => $isAbsent,
                        'action' => self::ACTION_CREATE,
                        'row' => $excelRow,
                        'col' => $colLetter,
                    ];
                    $summary['will_create']++;
                } else {
                    $beforeIsAbsent = (bool) $existing->is_absent;
                    $beforeValue = $beforeIsAbsent ? 'ABS' : (float) $existing->note;
                    $afterValue = $isAbsent ? 'ABS' : $noteValue;

                    $changed = ($beforeIsAbsent !== $isAbsent) || ($beforeValue !== $afterValue);
                    if (! $changed) {
                        $summary['unchanged']++;
                        continue;
                    }

                    $changes[] = [
                        'etudiant_id' => $etudiant->id,
                        'matricule' => $matricule,
                        'etudiant_nom' => trim(($etudiant->nom ?? '') . ' ' . ($etudiant->prenoms ?? '')),
                        'evaluation_id' => $evalId,
                        'evaluation' => $titre,
                        'before' => $beforeValue,
                        'after' => $afterValue,
                        'is_absent' => $isAbsent,
                        'action' => self::ACTION_UPDATE,
                        'row' => $excelRow,
                        'col' => $colLetter,
                    ];
                    $summary['will_update']++;
                }
            }
        }

        if ($summary['will_update']) {
            $summary['confirmation'] = hash_hmac('sha256', serialize([
                Auth::id(), $classeId, $matiereId, $periode, $anneeUniversitaireId, $changes,
            ]), config('app.key'));
        }

        return [
            'summary' => $summary,
            'changes' => $changes,
            'errors' => $errors,
            'evaluations' => array_values($evalColumns),
        ];
    }

    /**
     * Applique les changements (transaction). Repasse par dryRun() pour cohérence.
     *
     * @return array{created: int, updated: int, errors: int}
     */
    public function apply(array $parsed, int $classeId, int $matiereId, string $periode, ?int $anneeUniversitaireId = null): array
    {
        $dossiers = $this->dossiersDesFichiers([$parsed], $classeId);

        return DB::transaction(function () use ($parsed, $classeId, $matiereId, $periode, $anneeUniversitaireId, $dossiers) {
            \App\Models\ESBTPClasse::whereKey($classeId)->lockForUpdate()->firstOrFail();
            $this->verrouillerDossiers($dossiers);

            return $this->appliquerSousVerrou($parsed, $classeId, $matiereId, $periode, $anneeUniversitaireId, $dossiers);
        });
    }

    /** Résoudre les dossiers de la classe avant toute transaction d'import. */
    public function dossiersDesFichiers(array $fichiers, int $classeId): array
    {
        $matricules = [];
        foreach ($fichiers as $parsed) {
            foreach ($parsed['rows'] ?? [] as $row) {
                $matricule = trim((string) ($row[0] ?? ''));
                if ($matricule !== '' && collect(array_slice($row, 2))->contains(fn ($v) => $v !== null && $v !== '')) {
                    $matricules[] = $matricule;
                }
            }
        }
        $ids = [];
        foreach (array_chunk(array_values(array_unique($matricules)), 100) as $lot) {
            array_push($ids, ...ESBTPEtudiant::query()->whereIn('matricule', $lot)
                ->whereHas('inscriptions', fn ($q) => $q->where('classe_id', $classeId)->where('status', 'active')->where('workflow_step', 'etudiant_cree'))
                ->pluck('id')->all());
        }

        return collect($ids)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
    }

    /** Acquérir une seule fois tous les verrous dans l'ordre global du classeur. */
    public function verrouillerDossiers(array $dossiers): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Transaction d’import obligatoire.');
        }
        $dossiers = collect($dossiers)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        foreach (array_chunk($dossiers, 100) as $lot) {
            if (ESBTPEtudiant::withTrashed()->whereIn('id', $lot)->orderBy('id')->lockForUpdate()->get(['id'])->count() !== count($lot)) {
                throw new \InvalidArgumentException('Un dossier étudiant a changé. Relancez la prévisualisation.');
            }
        }
    }

    /** Usage interne : tous les dossiers du lot doivent déjà être verrouillés. */
    public function appliquerSousVerrou(array $parsed, int $classeId, int $matiereId, string $periode, ?int $anneeUniversitaireId, array $dossiers): array
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Transaction d’import obligatoire.');
        }
        $notesCourantes = [];
        $diff = $this->dryRun($parsed, $classeId, $matiereId, $periode, $anneeUniversitaireId, $dossiers, $notesCourantes);
        if (isset($diff['summary']['confirmation'])
            && ! in_array($diff['summary']['confirmation'], (array) request()->input('confirmations', []), true)) {
            $diff['errors'][] = ['row' => 0, 'col' => '-', 'reason' => 'Relancez la prévisualisation et confirmez les remplacements.'];
        }
        $coordonnees = collect($diff['changes'])->groupBy(fn ($c) => $c['etudiant_id'].'_'.$c['evaluation_id']);
        if ($coordonnees->contains(fn ($g) => $g->count() > 1)) {
            $diff['errors'][] = ['row' => 0, 'col' => '-', 'reason' => 'Une même note apparaît plusieurs fois dans le fichier.'];
        }

        if (! empty($diff['errors'])) {
            return [
                'created' => 0,
                'updated' => 0,
                'errors' => count($diff['errors']),
                'error_details' => $diff['errors'],
            ];
        }

        $created = 0;
        $updated = 0;
        $userId = Auth::id();

        // Précharger les évaluations pour les méta (classe_id, matiere_id, periode, annee)
        $evalIds = collect($diff['changes'])->pluck('evaluation_id')->unique()->all();
        $evaluations = ESBTPEvaluation::whereIn('id', $evalIds)->get()->keyBy('id');
        $nouvelles = collect($diff['evaluations'])->where('nouvelle', true)->keyBy('id');

        // Le verrou et le recalcul du diff appartiennent à la même transaction.
        // Chaque colonne ajoutée de la fiche qui porte au moins une note
        // devient une évaluation, créée une seule fois, terminée. Une
        // colonne restée vide ne crée rien.
        $annee = $anneeUniversitaireId ?: ESBTPAnneeUniversitaire::where('is_current', 1)->value('id');
        foreach (collect($diff['changes'])->pluck('evaluation_id')->unique()->filter(fn ($id) => $id < 0) as $cle) {
            $nouvelle = $nouvelles->get($cle);
            if (! $nouvelle) {
                continue;
            }
            $evaluations->put($cle, ESBTPEvaluation::create([
                'titre' => $nouvelle['titre'], 'classe_id' => $classeId, 'matiere_id' => $matiereId,
                'annee_universitaire_id' => $annee, 'periode' => $periode, 'type' => ESBTPEvaluation::TYPE_EXAMEN,
                'description' => 'Créée par l\'import d\'une fiche de notes Excel.',
                'date_evaluation' => now()->format('Y-m-d').' 08:00:00', 'duree_minutes' => 60,
                'coefficient' => $nouvelle['coefficient'], 'bareme' => $nouvelle['bareme'], 'status' => ESBTPEvaluation::STATUS_COMPLETED,
                'is_published' => true, 'notes_published' => false, 'created_by' => $userId,
            ]));
        }

        foreach ($diff['changes'] as $change) {
            $eval = $evaluations->get($change['evaluation_id']);
            if (! $eval) {
                throw new \InvalidArgumentException('Une évaluation a changé. Relancez la prévisualisation.');
            }
            if (! $change['is_absent'] && ((float) $eval->bareme <= 0 || (float) $change['after'] > (float) $eval->bareme)) {
                throw new \InvalidArgumentException('Le barème a changé. Relancez la prévisualisation.');
            }

            $note = $notesCourantes[$change['etudiant_id'].'_'.$change['evaluation_id']] ?? null;

            $isNew = ($note === null);
            if ($isNew) {
                $note = new ESBTPNote();
                $note->etudiant_id = $change['etudiant_id'];
                $note->evaluation_id = $eval->id;
                $note->classe_id = $eval->classe_id;
                $note->matiere_id = $eval->matiere_id;
                $note->semestre = $eval->periode;
                $note->annee_universitaire = optional($eval->anneeUniversitaire)->name ?? 'N/A';
                $note->type_evaluation = $eval->type;
                $note->created_by = $userId;
            }

            $note->is_absent = $change['is_absent'] ? 1 : 0;
            $note->note = $change['is_absent'] ? 0 : (float) $change['after'];
            $note->updated_by = $userId;
            if (! $note->save()) {
                throw new \RuntimeException('Note importée non enregistrée.');
            }

            if ($isNew) {
                $created++;
            } else {
                $updated++;
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'errors' => 0,
        ];
    }

    /**
     * Convertit une cellule en valeur :
     *  - null si vide
     *  - 'absent' si ABS / Absent
     *  - float si numérique
     *  - 'invalid' sinon
     */
    private function parseCellValue($value)
    {
        if ($value === null || $value === '' || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        $str = trim((string) $value);
        $upper = mb_strtoupper($str, 'UTF-8');

        if (in_array($upper, ['ABS', 'ABSENT', 'ABSENTE', 'A'], true)) {
            return 'absent';
        }

        // Format français : 12,5 → 12.5
        $normalized = str_replace([',', ' '], ['.', ''], $str);
        if (is_numeric($normalized)) {
            return (float) $normalized;
        }

        return 'invalid';
    }

    /**
     * Résout les colonnes d'évaluation : depuis le meta JSON (préféré)
     * sinon best-effort match par titre.
     *
     * @return array<int, array{id: int, titre: string, bareme: float, coefficient: float}>
     *         Indexé par index de colonne (0-based : 0=matricule, 1=nom, 2=eval1, ...)
     */
    private function resolveEvaluations(array $headerRow, ?array $meta, int $classeId, int $matiereId, string $periode, ?int $anneeUniversitaireId): array
    {
        $resolved = [];

        // Évaluations actives en BDD
        $dbEvals = ESBTPEvaluation::query()
            ->where('classe_id', $classeId)
            ->where('matiere_id', $matiereId)
            ->where('periode', $periode)
            ->when($anneeUniversitaireId, fn ($q) => $q->where('annee_universitaire_id', $anneeUniversitaireId))
            ->where('is_published', 1)
            ->get()
            ->keyBy('id');

        // Stratégie 1 : meta JSON
        if ($meta && isset($meta['evaluations']) && is_array($meta['evaluations'])) {
            $colIndex = 2; // skip matricule + nom
            foreach ($meta['evaluations'] as $metaEval) {
                $evalId = (int) ($metaEval['id'] ?? 0);
                // Colonne « à créer » d'une fiche vierge : une matière sans
                // évaluation. Rejouer l'import retrouve celle déjà créée.
                if (! $evalId && ! empty($metaEval['nouvelle'])) {
                    // L'en-tête a pu être renommé dans Excel : « Devoir 2 (/40 ×2) ».
                    [$titre, $bareme, $coef] = $this->enteteDeColonne((string) ($headerRow[$colIndex] ?? ''), (string) ($metaEval['titre'] ?? 'Examen'));
                    $dejaCreee = ESBTPEvaluation::query()->where('classe_id', $classeId)->where('matiere_id', $matiereId)
                        ->where('periode', $periode)->where('titre', $titre)
                        ->when($anneeUniversitaireId, fn ($q) => $q->where('annee_universitaire_id', $anneeUniversitaireId))
                        ->where('status', '!=', ESBTPEvaluation::STATUS_CANCELLED)->first();
                    $resolved[$colIndex] = $dejaCreee
                        ? ['id' => $dejaCreee->id, 'titre' => $dejaCreee->titre, 'bareme' => (float) $dejaCreee->bareme, 'coefficient' => (float) $dejaCreee->coefficient]
                        // Clé négative propre à la colonne : plusieurs colonnes à créer
                        // ne se confondent pas avant d'avoir leur identifiant.
                        : ['id' => -$colIndex, 'titre' => $titre, 'bareme' => $bareme, 'coefficient' => $coef, 'nouvelle' => true];
                    $colIndex++;
                    continue;
                }
                if ($evalId && $dbEvals->has($evalId)) {
                    $eval = $dbEvals->get($evalId);
                    $resolved[$colIndex] = [
                        'id' => $eval->id,
                        'titre' => $eval->titre,
                        'bareme' => (float) $eval->bareme,
                        'coefficient' => (float) $eval->coefficient,
                    ];
                }
                $colIndex++;
            }

            return $resolved;
        }

        // Stratégie 2 : match par titre (header)
        // Skip A (matricule) + B (nom) + dernière (moyenne)
        $headerCount = count($headerRow);
        for ($colIndex = 2; $colIndex < $headerCount - 1; $colIndex++) {
            $title = trim((string) ($headerRow[$colIndex] ?? ''));
            if ($title === '') {
                continue;
            }

            // Extraire le titre brut (avant " (/")
            $rawTitle = preg_replace('/\s*\(.*\)\s*$/', '', $title);

            $match = $dbEvals->first(fn ($e) => Str::lower(trim($e->titre)) === Str::lower($rawTitle));
            if ($match) {
                $resolved[$colIndex] = [
                    'id' => $match->id,
                    'titre' => $match->titre,
                    'bareme' => (float) $match->bareme,
                    'coefficient' => (float) $match->coefficient,
                ];
            }
        }

        return $resolved;
    }

    /**
     * Les colonnes qui portent des notes sans qu'aucune évaluation ne les réclame.
     *
     * Elles disparaissaient sans un mot : le tableau de prévisualisation
     * annonçait « 3 notes à créer », l'utilisateur validait, et une colonne
     * entière n'était jamais écrite.
     *
     * Le cas n'est pas théorique. L'export et l'import posent la MÊME requête —
     * même classe, même matière, même période, même année, `is_published = 1` —
     * donc un fichier fraîchement exporté se relit entièrement. Mais entre
     * l'export et l'import, l'évaluation a pu être dépubliée, supprimée, ou
     * changer de période : son identifiant reste dans les métadonnées du fichier,
     * la base ne le rend plus, et `resolveEvaluations()` laisse un trou à cet
     * index. Les autres colonnes ne se décalent pas — l'incrément de colonne y
     * est hors du `if` — mais celle-là est perdue.
     *
     * Le contrôle est posé ici, au niveau du fichier, et non dans
     * `resolveEvaluations()`, parce qu'il couvre ainsi les DEUX stratégies d'un
     * seul geste : celle par métadonnées, où un identifiant absent laisse un
     * trou, et celle par titre, explicitement « best-effort », qui ne peut pas
     * juger elle-même si un non-appariement est grave.
     *
     * C'est la présence de valeurs qui tranche, et c'est elle qui évite les
     * fausses alertes : une colonne vide — décorative, séparatrice — ne fait rien
     * perdre, donc on se tait. Une colonne qui porte ne serait-ce qu'une valeur
     * en fait perdre, donc on parle.
     *
     * Signalé comme erreur et non comme avertissement, parce qu'`apply()` est
     * tout-ou-rien : une erreur refuse le fichier entier. C'est la bonne conduite
     * ici — écrire deux colonnes sur trois en annonçant un succès laisserait une
     * matière à moitié saisie que personne n'irait rechercher.
     *
     * @param  array<int, mixed>  $headerRow
     * @param  array<int, array<int, mixed>>  $dataRows
     * @param  array<int, array{id: int, titre: string, bareme: float, coefficient: float}>  $evalColumns
     * @return list<array{row: int, col: string, evaluation: string, reason: string}>
     */
    private function erreursDesColonnesIgnorees(array $headerRow, array $dataRows, array $evalColumns, int $ligneEntete): array
    {
        $erreurs = [];
        // Borne droite alignée sur la stratégie par titre : la dernière colonne
        // du modèle est la moyenne calculée, jamais une évaluation.
        $derniereColonne = count($headerRow) - 1;

        for ($colIndex = 2; $colIndex < $derniereColonne; $colIndex++) {
            if (isset($evalColumns[$colIndex])) {
                continue;
            }

            $porteuse = false;
            foreach ($dataRows as $row) {
                if (trim((string) ($row[$colIndex] ?? '')) !== '') {
                    $porteuse = true;
                    break;
                }
            }

            if (! $porteuse) {
                continue;
            }

            // Le titre tel qu'il figure dans le fichier — « Devoir 1 (/20) » —
            // parce que c'est celui que l'utilisateur a sous les yeux.
            $titre = trim((string) ($headerRow[$colIndex] ?? ''));

            $erreurs[] = [
                'row' => $ligneEntete,
                'col' => $this->columnLetter($colIndex + 1),
                'evaluation' => $titre,
                'reason' => $titre === ''
                    ? 'Cette colonne porte des notes mais aucun en-tête : impossible de savoir à quelle évaluation les rattacher.'
                    : sprintf(
                        'L\'évaluation « %s » porte des notes dans le fichier mais n\'existe plus pour cette classe, cette matière et cette période — dépubliée, supprimée ou déplacée depuis l\'export. Republiez-la, ou réexportez le modèle.',
                        $titre
                    ),
            ];
        }

        return $erreurs;
    }

    private function fichierPourUnAutreContexte(array $meta, int $classeId, int $matiereId, string $periode): bool
    {
        return (isset($meta['classe_id']) && (int) $meta['classe_id'] !== $classeId)
            || (isset($meta['matiere_id']) && (int) $meta['matiere_id'] !== $matiereId)
            || (isset($meta['periode']) && (string) $meta['periode'] !== $periode);
    }

    /**
     * Titre, barème et coefficient lus dans l'en-tête d'une colonne à créer,
     * au format de l'export « Titre (/20 ×1) ». Ce qui manque prend 20 et 1.
     *
     * @return array{0: string, 1: float, 2: float}
     */
    private function enteteDeColonne(string $entete, string $titreParDefaut): array
    {
        $entete = trim($entete);
        $bareme = 20.0;
        $coef = 1.0;
        if (preg_match('/\(([^)]*)\)\s*$/u', $entete, $m)) {
            if (preg_match('/\/\s*(\d+(?:[.,]\d+)?)/u', $m[1], $b)) {
                $bareme = (float) str_replace(',', '.', $b[1]);
            }
            if (preg_match('/[×x*]\s*(\d+(?:[.,]\d+)?)/u', $m[1], $c)) {
                $coef = (float) str_replace(',', '.', $c[1]);
            }
            $entete = trim(mb_substr($entete, 0, mb_strlen($entete) - mb_strlen($m[0])));
        }
        $titre = mb_substr($entete !== '' ? $entete : $titreParDefaut, 0, 150);

        return [$titre, $bareme > 0 && $bareme <= 100 ? $bareme : 20.0, $coef > 0 && $coef <= 20 ? $coef : 1.0];
    }

    private function refus(string $raison): array
    {
        return [
            'summary' => ['will_create' => 0, 'will_update' => 0, 'unchanged' => 0, 'errors' => 1],
            'changes' => [], 'evaluations' => [],
            'errors' => [['row' => 1, 'col' => '-', 'reason' => $raison]],
        ];
    }

    private function columnLetter(int $index): string
    {
        return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index);
    }
}
