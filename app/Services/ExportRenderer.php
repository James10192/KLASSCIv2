<?php

namespace App\Services;

use App\Domain\Exploitation\TracesLentes\EnregistreurDeTraces;
use App\Domain\Exports\ExportableReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Mpdf\Mpdf;
use Mpdf\HTMLParserMode;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Renderer unifié pour exports PDF + Excel. Centralise la création DomPDF +
 * Maatwebsite Excel et applique le pattern preview-inline / download-attachment.
 *
 * Cache PDF (Phase 6) : pdfDownload mémorise le résultat pour 5 min,
 * par contenu HTML, contexte et cacheKey() du rapport. Désactivable via setting analytics.exports.cache_enabled.
 */
class ExportRenderer
{
    private const LIGNES_PAR_TABLEAU = 100;

    public const CACHE_TTL_SECONDS = 300;

    private const CACHE_LOCK_LEASE_SECONDS = 600;

    /**
     * Le tableau est libéré à chaque fermeture de table. Une seule instance
     * conserve les fontes, le pied de page et le numéro de feuillet du journal.
     * La sélection dépend des droits et des mouvements au moment de la demande.
     */
    public function journalCaissePdf(
        Collection $paiements,
        array $donnees,
        string $filename,
        bool $inline,
    ): Response {
        $pdf = new Mpdf([
            'format' => 'A4-L',
            'tempDir' => storage_path('framework/cache/journal-pdf'),
            'default_font' => 'dejavusans',
            'shrink_tables_to_fit' => 1,
            'margin_footer' => 7,
        ]);
        $pdf->WriteHTML(view('esbtp.comptabilite.journal-caisse.pdf', ['mpdf' => $pdf] + $donnees)->render());

        foreach ($paiements->chunk(self::LIGNES_PAR_TABLEAU) as $lot) {
            $html = view('esbtp.comptabilite.journal-caisse.lignes', ['paiements' => $lot])->render();
            $pdf->WriteHTML($html, HTMLParserMode::HTML_BODY);
        }

        $mode = $inline ? 'inline' : 'attachment';

        return new Response($pdf->OutputBinaryData(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $mode.'; filename="'.\App\Support\NomDeFichier::sur($filename).'"',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Stream PDF inline — ouvre dans une nouvelle tab du navigateur (preview).
     * Content-Disposition: inline.
     */
    public function pdfPreview(ExportableReport $report): Response
    {
        $binary = $this->pdfBinaire($report);
        return new Response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $report->filename() . '.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Force le download PDF (Content-Disposition: attachment).
     */
    public function pdfDownload(ExportableReport $report): Response
    {
        // Le PDF part en cache encodé en base64 : le pilote `database` range la
        // valeur dans une colonne texte, que MySQL strict refuse de remplir avec
        // des octets binaires (« Incorrect string value »). Tous les
        // téléchargements PDF répondaient alors 500, l'aperçu non : lui ne
        // passe pas par le cache. La clé change avec le format, pour qu'aucune
        // ancienne entrée binaire ne soit relue comme du base64.
        $binary = $this->cacheEnabled()
            ? $this->pdfDepuisLeCache($report)
            : $this->pdfBinaire($report);

        return new Response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $report->filename() . '.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Force le download Excel (xlsx) via Maatwebsite.
     */
    public function excelDownload(ExportableReport $report): BinaryFileResponse
    {
        return app(EnregistreurDeTraces::class)->mesurer(
            EnregistreurDeTraces::TRAVAIL,
            'export.excel:' . class_basename($report),
            fn () => Excel::download($report->excelExport(), \App\Support\NomDeFichier::sur($report->filename() . '.xlsx')),
        );
    }

    /**
     * Invalide le cache PDF d'un report donné (utile post-recompute analytics).
     */
    public function forgetCache(ExportableReport $report): void
    {
        $html = $this->htmlDuRapport($report);
        Cache::forget($this->clePdf($report, $html));
    }

    /**
     * Envoie le report PDF en pièce jointe par email. Queueable si un worker
     * tourne (`QUEUE_CONNECTION != sync`), sinon fallback envoi synchrone pour
     * garantir la délivrance.
     */
    public function emailPdf(ExportableReport $report, string $toEmail, ?string $senderName = null): void
    {
        // Le mailer `mailpulse` refuse toute pièce jointe. Le dire ici, avant de
        // construire le PDF : mis en file, le refus ne tomberait que dans un job
        // échoué, après que l'écran a annoncé « en cours d'envoi ».
        if (\App\Mail\Transport\MailPulseTransport::actif()) {
            throw new \DomainException("L'envoi d'un PDF par e-mail n'est pas disponible : la messagerie de l'établissement ne transporte pas les pièces jointes. Téléchargez le PDF.");
        }

        $binary = $this->pdfBinaire($report);
        $mailable = new \App\Mail\ExportableReportMail(
            reportTitle: $report->title(),
            reportSubtitle: $report->subtitle() ?? '',
            filename: $report->filename(),
            pdfBinary: $binary,
            senderName: $senderName,
        );

        $pendingMail = \Illuminate\Support\Facades\Mail::to($toEmail);
        if (config('queue.default') === 'sync') {
            $pendingMail->send($mailable);
        } else {
            $pendingMail->queue($mailable);
        }
    }

    /**
     * Le cache accélère, il ne doit jamais faire échouer ni vider un
     * téléchargement : une entrée illisible est oubliée et le PDF recalculé, une
     * panne du magasin est journalisée et le PDF servi sans cache.
     */
    private function pdfDepuisLeCache(ExportableReport $report): string
    {
        // Recalculer le HTML autorisé par le contrôleur avant toute lecture
        // du cache. Les mêmes filtres ne garantissent ni les mêmes lignes,
        // ni la même visibilité, ni les mêmes paramètres de document.
        $html = $this->htmlDuRapport($report);
        $cacheKey = $this->clePdf($report, $html);
        $attente = max(0, min(5, (int) config('performance.pdf_cache_lock_wait_seconds', 0)));
        if ($attente === 0) {
            return $this->lireOuRendrePdf($report, $html, $cacheKey);
        }

        return $this->pdfAvecVerrou($report, $html, $cacheKey, $attente);
    }

    /**
     * Coordination facultative des requêtes d'un même document autorisé.
     * Ne jamais attendre indéfiniment ni transformer une panne de cache
     * en panne de téléchargement.
     */
    private function pdfAvecVerrou(ExportableReport $report, string $html, string $cacheKey, int $attente): string
    {
        try {
            // Le chemin hit ne prend aucun verrou.
            $binary = $this->decoderPdfCache(Cache::get($cacheKey));
            if ($binary !== null) {
                return $binary;
            }

            $lock = Cache::lock($cacheKey.':lock', self::CACHE_LOCK_LEASE_SECONDS);
            $lock->block($attente);
        } catch (\Throwable $e) {
            // En cas de délai dépassé ou de magasin indisponible, préserver
            // le comportement historique. Une duplication reste possible.
            \Illuminate\Support\Facades\Log::warning('exports.pdf.verrou_indisponible', [
                'key' => $cacheKey, 'erreur' => class_basename($e),
            ]);

            return $this->lireOuRendrePdf($report, $html, $cacheKey);
        }

        try {
            // Relecture sous verrou : le premier producteur peut avoir fini
            // pendant notre attente. Ne jamais rejouer une erreur DomPDF.
            return $this->lireOuRendrePdf($report, $html, $cacheKey);
        } finally {
            try {
                $lock->release();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('exports.pdf.verrou_indisponible', [
                    'key' => $cacheKey, 'erreur' => class_basename($e),
                ]);
            }
        }
    }

    private function lireOuRendrePdf(ExportableReport $report, string $html, string $cacheKey): string
    {
        $rendu = null;
        $erreurRendu = null;
        try {
            $binary = $this->decoderPdfCache(Cache::remember(
                $cacheKey,
                self::CACHE_TTL_SECONDS,
                function () use ($report, $html, &$rendu, &$erreurRendu) {
                    try {
                        $rendu = $this->pdfBinaire($report, $html);

                        return base64_encode($rendu);
                    } catch (\Throwable $e) {
                        $erreurRendu = $e;
                        throw $e;
                    }
                },
            ));
        } catch (\Throwable $e) {
            // Une erreur DomPDF n'est pas une panne de cache : ne pas relancer
            // le même rendu coûteux. Si seule l'écriture cache échoue après
            // le rendu, le document déjà produit suffit.
            if ($erreurRendu !== null) {
                throw $erreurRendu;
            }
            \Illuminate\Support\Facades\Log::warning('exports.pdf.cache_indisponible', ['key' => $cacheKey, 'erreur' => class_basename($e)]);

            return $rendu ?? $this->pdfBinaire($report, $html);
        }

        if ($binary === null) {
            \Illuminate\Support\Facades\Log::warning('exports.pdf.cache_illisible', ['key' => $cacheKey]);
            try {
                Cache::forget($cacheKey);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('exports.pdf.cache_indisponible', ['key' => $cacheKey, 'erreur' => class_basename($e)]);
            }

            return $rendu ?? $this->pdfBinaire($report, $html);
        }

        return $binary;
    }

    /** Un Base64 valide ne garantit pas que son contenu est un document PDF. */
    private function decoderPdfCache(mixed $valeur): ?string
    {
        $binary = is_string($valeur) ? base64_decode($valeur, true) : false;

        return $binary !== false && str_starts_with($binary, '%PDF-') ? $binary : null;
    }

    private function htmlDuRapport(ExportableReport $report): string
    {
        return view($report->pdfView(), $this->donneesDuRapport($report))->render();
    }

    private function clePdf(ExportableReport $report, string $html): string
    {
        // Le nom de la base seul ne distingue pas deux serveurs, sockets ou
        // préfixes. Inclure aussi l'URL de connexion (si configurée) dans
        // l'empreinte, jamais en clair. Aucune requête SQL supplémentaire.
        $connexion = config('database.default');
        $base = 'database.connections.'.$connexion.'.';

        return 'exports:pdf:v3:'.hash('sha256', serialize([
            config('app.tenant_code'),
            config('app.url'),
            $connexion,
            config($base.'driver'),
            config($base.'host'),
            config($base.'port'),
            config($base.'unix_socket'),
            config($base.'database'),
            config($base.'prefix'),
            config($base.'url'),
            config('app.key'),
            auth()->id(),
            get_class($report),
            $report->cacheKey(),
            $report->paper(),
            $report->orientation(),
            hash('sha256', $html),
        ]));
    }

    /** Le rendu DomPDF, mesuré : c'est lui qui coûte, pas la réponse qui l'emporte. */
    private function pdfBinaire(ExportableReport $report, ?string $html = null): string
    {
        return app(EnregistreurDeTraces::class)->mesurer(
            EnregistreurDeTraces::TRAVAIL,
            'export.pdf:' . class_basename($report),
            fn () => ($html === null
                ? $this->buildPdf($report)
                : Pdf::loadHTML($html)->setPaper($report->paper(), $report->orientation()))->output(),
        );
    }

    private function buildPdf(ExportableReport $report)
    {
        return Pdf::loadView($report->pdfView(), $this->donneesDuRapport($report))
            ->setPaper($report->paper(), $report->orientation());
    }

    private function donneesDuRapport(ExportableReport $report): array
    {
        return array_merge($report->viewData(), [
            'reportTitle' => $report->title(),
            'reportSubtitle' => $report->subtitle(),
            'reportFilters' => $report->filters(),
        ]);
    }

    private function cacheEnabled(): bool
    {
        return \App\Helpers\SettingsHelper::drapeau('analytics.exports.cache_enabled', true);
    }
}
