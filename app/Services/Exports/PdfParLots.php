<?php

namespace App\Services\Exports;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use setasign\Fpdi\Fpdi;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sert un long document PDF, en le decoupant si besoin.
 *
 * DomPDF construit tout le document en memoire avant d'ecrire quoi que ce
 * soit : au-dela de quelques centaines de lignes il epuise la limite PHP et le
 * processus meurt sans rien laisser — ni message, ni journal. La parade
 * existait deja dans l'export du suivi par categorie, ecrite a la main dans le
 * controleur ; elle vit ici pour que les autres exports en beneficient au lieu
 * de la recopier.
 *
 * L'appelant ne choisit PAS entre les deux modes : il demande une reponse et
 * la recoit. Faire remonter le mode — « voici un PDF, ou un chemin de fichier,
 * debrouille-toi » — obligeait chaque appelant a brancher, pour une decision
 * qui ne le regarde pas.
 *
 * Les trois reperes de decoupage (`isFirstChunk`, `isLastChunk`, `rowOffset`)
 * sont TOUJOURS passes a la vue, y compris en rendu direct. Les vues n'ont donc
 * aucun defaut a se donner : un defaut declare apres sa premiere lecture est
 * precisement le defaut qui a casse l'export des petits volumes.
 */
class PdfParLots
{
    /**
     * Au-dela de ce nombre de lignes, on decoupe.
     *
     * En dessous, le rendu direct est plus rapide et produit un fichier plus
     * propre : FPDI reimporte chaque page, ce qui n'est pas gratuit.
     */
    public const SEUIL_DECOUPAGE = 400;

    /**
     * Nombre de lignes par morceau.
     */
    public const LIGNES_PAR_LOT = 200;

    /**
     * Rendu d'un seul tenant, sans decoupage. Les trois reperes sont toujours
     * passes : la vue ne doit pas porter de valeur par defaut pour eux.
     */
    public function enUnePasse(
        string $vue,
        Collection $lignes,
        array $donnees,
        string $cleLignes,
        string $orientation = 'portrait'
    ): \Barryvdh\DomPDF\PDF {
        return Pdf::loadView($vue, $donnees + [
            $cleLignes => $lignes,
            'isFirstChunk' => true,
            'isLastChunk' => true,
            'rowOffset' => 0,
        ])->setPaper('a4', $orientation);
    }

    /**
     * @param  Collection<int, mixed>  $lignes  Ce qui doit etre reparti entre les lots.
     * @param  array<string, mixed>  $donnees  Passe tel quel a la vue, a chaque lot.
     * @param  string  $cleLignes  Nom sous lequel la vue attend le lot courant.
     */
    public function reponse(
        string $vue,
        Collection $lignes,
        array $donnees,
        string $cleLignes,
        string $filename,
        bool $inline = false,
        string $orientation = 'portrait',
        ?int $seuil = null
    ): Response {
        // Un appelant qui borne lui-meme son volume (le detail des paiements) passe
        // son plafond : au-dessous, le rendu reste en une passe, sans decoupage.
        if ($lignes->count() <= ($seuil ?? self::SEUIL_DECOUPAGE)) {
            $pdf = $this->enUnePasse($vue, $lignes, $donnees, $cleLignes, $orientation);

            if (! $inline) {
                return $pdf->download($filename);
            }

            return new \Illuminate\Http\Response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
                'X-Robots-Tag' => 'noindex, nofollow',
            ]);
        }

        // Le decoupage echange de la memoire contre du temps : sans ces deux
        // relevements, on troquerait un mode de panne contre un autre.
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $chemin = $this->fusionner($vue, $lignes, $donnees, $cleLignes, $orientation);

        // Un gros document passe par un fichier temporaire : le relire d'un
        // bloc en memoire annulerait le benefice du decoupage, on le diffuse.
        try {
            if ($inline) {
                return response()->file($chemin, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="'.$filename.'"',
                    'X-Robots-Tag' => 'noindex, nofollow',
                ])->deleteFileAfterSend(true);
            }

            return response()->download($chemin, \App\Support\NomDeFichier::sur($filename))->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            // La réponse n'a pas pris en charge le fichier final.
            @unlink($chemin);
            throw $e;
        }
    }

    /**
     * @param  Collection<int, mixed>  $lignes
     * @param  array<string, mixed>  $donnees
     * @return string Chemin du fichier fusionne.
     */
    private function fusionner(
        string $vue,
        Collection $lignes,
        array $donnees,
        string $cleLignes,
        string $orientation
    ): string {
        $dossier = storage_path('app/temp');
        if (! is_dir($dossier) && ! @mkdir($dossier, 0755, true) && ! is_dir($dossier)) {
            throw new \RuntimeException('Impossible de préparer le dossier temporaire PDF.');
        }

        $lots = $lignes->chunk(self::LIGNES_PAR_LOT)->values();
        $dernier = $lots->count() - 1;
        $fichiers = [];

        $final = null;

        try {
            foreach ($lots as $index => $lot) {
                $pdf = Pdf::loadView($vue, $donnees + [
                    $cleLignes => $lot,
                    'isFirstChunk' => $index === 0,
                    'isLastChunk' => $index === $dernier,
                    'rowOffset' => $index * self::LIGNES_PAR_LOT,
                ])->setPaper('a4', $orientation);

                $chemin = $dossier.'/lot_'.uniqid('', true).'_'.$index.'.pdf';
                // Enregistrer le chemin AVANT l'écriture, même en cas de fichier partiel.
                $fichiers[] = $chemin;
                $contenu = $pdf->output();
                if (file_put_contents($chemin, $contenu) !== strlen($contenu)) {
                    throw new \RuntimeException('Impossible d’écrire un lot PDF complet.');
                }

                unset($pdf, $contenu);
            }

            $fusion = new Fpdi();
            foreach ($fichiers as $fichier) {
                $pages = $fusion->setSourceFile($fichier);
                for ($page = 1; $page <= $pages; $page++) {
                    $modele = $fusion->importPage($page);
                    $taille = $fusion->getTemplateSize($modele);
                    $fusion->AddPage($taille['orientation'], [$taille['width'], $taille['height']]);
                    $fusion->useTemplate($modele);
                }
            }

            $final = $dossier.'/fusion_'.uniqid('', true).'.pdf';
            $fusion->Output('F', $final);

            return $final;
        } catch (\Throwable $e) {
            if ($final !== null) {
                @unlink($final);
            }
            throw $e;
        } finally {
            // Libérer les lecteurs FPDI avant de supprimer leurs sources, y
            // compris si le rendu d'un lot ou l'import d'une page a échoué.
            unset($fusion, $pdf, $contenu);
            foreach ($fichiers as $fichier) {
                @unlink($fichier);
            }
        }
    }
}
