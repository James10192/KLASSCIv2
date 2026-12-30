<?php

namespace App\Services;

use App\Exports\PaiementDetailleExport;
use App\Domain\Exploitation\TracesLentes\EnregistreurDeTraces;
use App\Models\ESBTPPaiement;
use App\Models\User;
use App\Services\Exports\PdfParLots;
use App\Services\PaymentFilterService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PaiementExportService — Lot 15.
 *
 * Génère les états financiers détaillés au format PDF ou Excel/CSV
 * avec des filtres avancés (étudiant, classe, filière, niveau, période, mode).
 *
 * Respecte la permission ownership : un utilisateur avec uniquement
 * paiements.view_own ne voit que les paiements qu'il a créés (created_by).
 */
class PaiementExportService
{
    /**
     * Nombre maximum de lignes pour un export PDF.
     * Au-delà, l'utilisateur doit choisir Excel.
     */
    public const PDF_MAX_ROWS = 400;

    /**
     * Plafond Excel (sécurité contre les exports massifs).
     */
    public const EXCEL_MAX_ROWS = 50000;

    /**
     * Eager-load nominal pour le rendu PDF/Excel.
     */
    private const EAGER_LOAD = [
        'etudiant:id,matricule,nom,prenoms',
        'inscription:id,etudiant_id,classe_id,filiere_id,niveau_id,annee_universitaire_id',
        'inscription.anneeUniversitaire:id,name',
        'inscription.classe:id,name,filiere_id,niveau_etude_id',
        'inscription.filiere:id,name',
        'inscription.niveau:id,name',
        'createdBy:id,name',
    ];

    /**
     * Construit la query Builder filtrée selon les critères et les permissions.
     *
     * @param array $filters Filtres normalisés (etudiant_id, classe_ids[], filiere_id, niveau_id, date_debut, date_fin, modes[])
     * @param User|null $user Utilisateur courant (pour le filter ownership)
     */
    public function buildQuery(array $filters, ?User $user = null): Builder
    {
        $query = ESBTPPaiement::query()->with(self::EAGER_LOAD);

        $this->applyFilters($query, $filters, $user);

        // Tri par défaut : du plus récent au plus ancien
        $query->orderByDesc('date_paiement')->orderByDesc('id');

        return $query;
    }

    /**
     * Compte le nombre de lignes correspondant aux filtres.
     */
    public function count(array $filters, ?User $user = null): int
    {
        $countQuery = ESBTPPaiement::query();
        $this->applyFilters($countQuery, $filters, $user);

        return $countQuery->count();
    }

    /**
     * Applique l'ensemble des filtres + ownership sur le builder fourni.
     * Centralisé pour garantir buildQuery() et count() restent synchrones.
     */
    private function applyFilters(Builder $query, array $filters, ?User $user): void
    {
        // Ownership : si l'user n'a PAS paiements.view mais a paiements.view_own
        // → restreindre aux paiements qu'il a créés (created_by)
        if ($user instanceof User
            && ! $user->can('paiements.view')
            && $user->can('paiements.view_own')) {
            $query->where('created_by', $user->id);
        }

        // Même périmètre que /paiements : inscription d'origine ≠ jour d'encaissement.
        PaymentFilterService::appliquerPortee($query, (string) ($filters['portee'] ?? 'tous'));

        if (($filters['statut'] ?? 'tous') !== 'tous') {
            $query->where('status', $filters['statut']);
        }

        // Étudiant spécifique
        if (! empty($filters['etudiant_id'])) {
            $query->where('etudiant_id', $filters['etudiant_id']);
        }

        // Classes (multi-select via inscription)
        $classeIds = array_values(array_filter($filters['classe_ids'] ?? []));
        if (! empty($classeIds)) {
            $query->whereHas('inscription', fn ($q) => $q->whereIn('classe_id', $classeIds));
        }

        // Filière (via inscription)
        if (! empty($filters['filiere_id'])) {
            $filiereId = $filters['filiere_id'];
            $query->whereHas('inscription', fn ($q) => $q->where('filiere_id', $filiereId));
        }

        // Niveau d'études (via inscription)
        if (! empty($filters['niveau_id'])) {
            $niveauId = $filters['niveau_id'];
            $query->whereHas('inscription', fn ($q) => $q->where('niveau_id', $niveauId));
        }

        // Période — date début / fin
        PaymentFilterService::appliquerDates($query, $filters['date_debut'] ?? null, $filters['date_fin'] ?? null);

        // Modes de paiement (multi)
        // Chaque mode choisi couvre toutes ses formes stockees (code et libelle).
        $modes = array_values(array_filter($filters['modes'] ?? []));
        if (! empty($modes)) {
            // Une seule lecture des valeurs stockees, regroupees en memoire.
            $query->whereIn('mode_paiement', PaymentFilterService::variantesDesModes($modes));
        }
    }

    /**
     * Lecture bornée : le précomptage du contrôleur peut devenir obsolète.
     * Même filtre, même ordre et mêmes attributs nécessaires au total net.
     */
    public function lirePourExport(array $filters, ?User $user, int $maximum): Collection
    {
        $relations = [
            'etudiant:id,matricule,nom,prenoms',
            'inscription:id,classe_id,annee_universitaire_id',
            'inscription.anneeUniversitaire:id,name',
            'inscription.classe' => fn ($query) => $query->without(['filiere', 'niveau', 'annee'])->select(['id', 'name']),
        ];
        if ($this->shouldShowCreatorColumn($user)) {
            $relations[] = 'createdBy:id,name';
        }

        $query = $this->buildQuery($filters, $user)->setEagerLoads([])->with($relations);
        $columns = [
            'id', 'etudiant_id', 'inscription_id', 'created_by', 'date_paiement',
            'numero_recu', 'numero_avoir', 'mode_paiement', 'organisme_financeur_libelle', 'montant', 'status', 'nature', 'avoir_kind',
        ];
        // Le statut historique est facultatif selon le schéma de l'instance.
        $model = $query->getModel();
        if ($model->getConnection()->getSchemaBuilder()->hasColumn($model->getTable(), 'statut')) {
            $columns[] = 'statut';
        }

        $paiements = $query->limit($maximum + 1)->get($columns);

        if ($paiements->count() > $maximum) {
            throw new \RuntimeException("Volume trop important pour un export. Affinez les filtres (maximum : {$maximum}).");
        }

        return $paiements;
    }

    /**
     * Génère un export PDF (DomPDF) — paysage si > 8 colonnes (avec colonne Encaissé par).
     */
    public function exportPdf(array $filters, ?User $user = null): Response
    {
        $filename = 'etat-paiements-detaille_' . now()->format('Y-m-d_His') . '.pdf';

        return $this->rendreDetaille($filters, $user, $filename, inline: false);
    }

    /**
     * Aperçu PDF inline (Content-Disposition: inline) — ouvre dans un nouvel
     * onglet du navigateur sans télécharger.
     */
    public function previewPdf(array $filters, ?User $user = null): Response
    {
        $filename = 'apercu-paiements-detaille_' . now()->format('Y-m-d_His') . '.pdf';

        return $this->rendreDetaille($filters, $user, $filename, inline: true);
    }

    /**
     * Le detail des paiements, rendu en une passe : le volume est borne a
     * PDF_MAX_ROWS par le controleur, donc PdfParLots ne decoupe pas (et ne
     * repete pas le bandeau). La limite memoire et le temps sont relevés pour
     * ce rendu ; le pic reel n'est pas mesure, a verifier sur presentation.
     */
    private function rendreDetaille(array $filters, ?User $user, string $filename, bool $inline): Response
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        [$lignes, $donnees] = $this->donneesPdf($filters, $user);

        return app(PdfParLots::class)->reponse(
            'esbtp.paiements.exports.pdf-detaille', $lignes, $donnees, 'paiements', $filename,
            inline: $inline, orientation: 'landscape', seuil: self::PDF_MAX_ROWS
        );
    }

    /**
     * Les lignes et les donnees de la vue.
     *
     * @return array{0: \Illuminate\Database\Eloquent\Collection, 1: array<string, mixed>}
     */
    private function donneesPdf(array $filters, ?User $user): array
    {
        $paiements = $this->lirePourExport($filters, $user, self::PDF_MAX_ROWS);
        $count = $paiements->count();
        $totalMontant = \App\Models\ESBTPPaiement::netCashFrom($paiements->where('status', 'validé'));
        $showCreator = $this->shouldShowCreatorColumn($user);

        Log::info('PDF détaillé paiements rendu', [
            'user_id' => $user?->id,
            'count' => $count,
        ]);

        return [$paiements, [
            'count' => $count,
            'totalMontant' => $totalMontant,
            'showCreator' => $showCreator,
            'context' => $this->buildContext($filters, $user, $showCreator),
            'filtersSummary' => $this->buildFiltersSummary($filters, $user),
            'dateGeneration' => now(),
        ]];
    }

    /**
     * Génère un export Excel — utilise maatwebsite/excel pour produire un .xlsx natif.
     *
     * Lot 17e : maatwebsite/excel est désormais utilisé en chemin nominal.
     * En cas d'erreur (paquet manquant, exception PhpSpreadsheet…), on retombe
     * automatiquement sur un CSV UTF-8 BOM compatible Excel.
     */
    public function exportExcel(array $filters, ?User $user = null): Response
    {
        $paiements = $this->lirePourExport($filters, $user, self::EXCEL_MAX_ROWS);
        $count = $paiements->count();
        $showCreator = $this->shouldShowCreatorColumn($user);
        $totalMontant = \App\Models\ESBTPPaiement::netCashFrom($paiements->where('status', 'validé'));
        $filtersSummary = $this->buildFiltersSummary($filters, $user);
        $context = $this->buildContext($filters, $user, $showCreator);
        // Les mêmes lignes alimentent le total et les deux formats ; aucun
        // second accès SQL pendant le rendu ou le repli CSV.
        $lignes = PaiementDetailleExport::instantane($paiements, $showCreator);
        unset($paiements);

        Log::info('Export Excel détaillé paiements demandé', [
            'user_id' => $user?->id,
            'count' => $count,
        ]);

        // Chemin nominal : .xlsx via maatwebsite/excel
        try {
            $filename = 'etat-paiements-detaille_' . now()->format('Y-m-d_His') . '.xlsx';
            $export = new PaiementDetailleExport(
                $lignes,
                $showCreator,
                $count,
                $totalMontant,
                $filtersSummary,
                $context
            );

            return app(EnregistreurDeTraces::class)->mesurer(
                EnregistreurDeTraces::TRAVAIL,
                'export.excel:PaiementDetailleExport',
                fn () => Excel::download($export, \App\Support\NomDeFichier::sur($filename)),
                ['lignes' => $count],
            );
        } catch (\Throwable $e) {
            Log::warning('Excel xlsx indisponible — fallback CSV', [
                'error' => $e->getMessage(),
            ]);

            return $this->exportCsvFallback(
                $lignes,
                $showCreator,
                $count,
                $totalMontant,
                $filtersSummary
            );
        }
    }

    /**
     * Fallback CSV UTF-8 BOM (ouvrable Excel) — utilisé si maatwebsite/excel échoue.
     */
    protected function exportCsvFallback(
        $paiements,
        bool $showCreator,
        int $count,
        float $totalMontant,
        array $filtersSummary
    ): Response {
        $filename = 'etat-paiements-detaille_' . now()->format('Y-m-d_His') . '.csv';

        return new StreamedResponse(function () use ($paiements, $showCreator, $count, $totalMontant, $filtersSummary) {
            $out = fopen('php://output', 'w');
            // BOM UTF-8 pour Excel
            fwrite($out, "\xEF\xBB\xBF");

            // Titre + sous-titres
            fputcsv($out, ['Tableau détaillé des paiements'], ';');
            fputcsv($out, ['Généré le', now()->format('d/m/Y H:i')], ';');
            fputcsv($out, ['Nombre de paiements', $count], ';');
            fputcsv($out, ['Total montant (FCFA)', number_format($totalMontant, 0, ',', ' ')], ';');

            foreach ($filtersSummary as $row) {
                fputcsv($out, [$row['label'], $row['value']], ';');
            }
            fputcsv($out, [], ';'); // ligne vide

            // En-têtes
            $headers = ['Date', 'N° Reçu', 'Matricule', 'Nom étudiant', 'Classe', 'Année d’inscription', 'Mode', 'Montant (FCFA)', 'Statut'];
            if ($showCreator) {
                $headers[] = 'Encaissé par';
            }
            fputcsv($out, $headers, ';');

            foreach ($paiements as $p) {
                $row = [
                    $p['date'] ?? '',
                    $p['recu'] ?? '',
                    $p['matricule'] ?? '',
                    $p['nom'] ?? '',
                    $p['classe'] ?? '',
                    $p['annee'] ?? '',
                    $p['mode'] ?? '',
                    number_format($p['montant'], 0, ',', ' '),
                    $this->statusLabel($p['statut']),
                ];
                if ($showCreator) {
                    $row[] = $p['encaisseur'] ?? '';
                }
                fputcsv($out, $row, ';');
            }

            // Footer
            fputcsv($out, [], ';');
            $totalRow = ['TOTAL', '', '', '', '', '', '', number_format($totalMontant, 0, ',', ' '), ''];
            if ($showCreator) {
                $totalRow[] = '';
            }
            fputcsv($out, $totalRow, ';');
            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Vrai si l'user voit TOUS les paiements (paiements.view).
     * Si user voit uniquement view_own → masquer la colonne (c'est lui-même).
     */
    public function shouldShowCreatorColumn(?User $user): bool
    {
        if (! $user instanceof User) {
            return true;
        }
        return $user->can('paiements.view');
    }

    /**
     * Construit le contexte pour le rendu du document
     * (titre, sous-titre "Encaissé par : X" si applicable, etc.).
     */
    public function buildContext(array $filters, ?User $user, bool $showCreator): array
    {
        $context = [
            'title' => 'Tableau détaillé des paiements',
            'subtitle_creator' => null,
        ];

        // Si l'utilisateur n'a que view_own, on ajoute son nom comme sous-titre
        if (! $showCreator && $user instanceof User) {
            $context['subtitle_creator'] = 'Encaissé par : ' . $user->name;
        }

        return $context;
    }

    /**
     * Construit la liste des filtres appliqués pour affichage (PDF + CSV).
     *
     * @return array<int, array{label: string, value: string}>
     */
    public function buildFiltersSummary(array $filters, ?User $user = null): array
    {
        $summary = [[
            'label' => 'Années des inscriptions',
            'value' => match ((string) ($filters['portee'] ?? 'tous')) {
                'annee' => 'Frais de l’année courante, sans reliquats',
                'arrieres' => 'Anciennes dettes, reportées ou non',
                default => 'Toutes les années d’inscription',
            },
        ]];

        if (isset($filters['statut'])) {
            $summary[] = ['label' => 'Statut', 'value' => ucfirst(str_replace('_', ' ', $filters['statut']))];
        }
        if (empty($filters['date_debut']) && empty($filters['date_fin'])) {
            $summary[] = ['label' => 'Dates de versement', 'value' => 'Toutes les dates'];
        }

        if (! empty($filters['date_debut']) || ! empty($filters['date_fin'])) {
            $debut = ! empty($filters['date_debut'])
                ? Carbon::parse($filters['date_debut'])->format('d/m/Y')
                : '—';
            $fin = ! empty($filters['date_fin'])
                ? Carbon::parse($filters['date_fin'])->format('d/m/Y')
                : '—';
            $summary[] = ['label' => 'Dates de versement', 'value' => $debut . ' → ' . $fin];
        }

        if (! empty($filters['etudiant_id'])) {
            $etudiant = \App\Models\ESBTPEtudiant::find($filters['etudiant_id']);
            if ($etudiant) {
                $summary[] = [
                    'label' => 'Étudiant',
                    'value' => $etudiant->matricule . ' - ' . $etudiant->nom . ' ' . $etudiant->prenoms,
                ];
            }
        }

        if (! empty($filters['classe_ids']) && is_array($filters['classe_ids'])) {
            $names = \App\Models\ESBTPClasse::whereIn('id', $filters['classe_ids'])
                ->pluck('name')->toArray();
            if (! empty($names)) {
                $summary[] = ['label' => 'Classe(s)', 'value' => implode(', ', $names)];
            }
        }

        if (! empty($filters['filiere_id'])) {
            $name = \App\Models\ESBTPFiliere::where('id', $filters['filiere_id'])->value('name');
            if ($name) {
                $summary[] = ['label' => 'Filière', 'value' => $name];
            }
        }

        if (! empty($filters['niveau_id'])) {
            $name = \App\Models\ESBTPNiveauEtude::where('id', $filters['niveau_id'])->value('name');
            if ($name) {
                $summary[] = ['label' => 'Niveau', 'value' => $name];
            }
        }

        if (! empty($filters['modes']) && is_array($filters['modes'])) {
            $modes = array_values(array_filter($filters['modes']));
            if (! empty($modes)) {
                $summary[] = ['label' => 'Mode(s) de paiement', 'value' => implode(', ', array_map(
                    fn ($mode) => PaymentFilterService::libelleDuMode(PaymentFilterService::cleDuMode((string) $mode)),
                    $modes
                ))];
            }
        }

        return $summary;
    }

    /**
     * Label humain pour un statut.
     * Le fallback `default` utilise mb_strtoupper/mb_substr (UTF-8 safe) pour
     * préserver les accents : sinon `validé` rendrait `validé` au lieu de
     * `Validé` sur DomPDF (rule exports-pdf-excel.md anti-pattern #9).
     */
    public function statusLabel(string $status): string
    {
        $normalized = Str::lower(trim($status));
        return match ($normalized) {
            'validé', 'valide' => 'Validé',
            'en_attente', 'en attente' => 'En attente',
            'rejeté', 'rejete' => 'Rejeté',
            'annulé', 'annule' => 'Annulé',
            '' => '—',
            default => mb_strtoupper(mb_substr($status, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($status, 1, null, 'UTF-8'),
        };
    }
}
