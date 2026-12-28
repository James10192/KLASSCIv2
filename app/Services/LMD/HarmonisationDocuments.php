<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Domain\Exports\Reports\HarmonisationJuryReport;
use App\Models\ESBTPLMDJury;
use App\Services\ExportRenderer;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

final class HarmonisationDocuments
{
    private const COLONNES = [
        'Dossier', 'Identité', 'Semestre', 'UE', 'Matière', 'TD', 'CM', 'TP', 'Moyenne matière', 'Éligible',
        'Référence', 'Retenu (oui/non)', 'Cible (TD/CM/TP)', 'Points /20', 'Objectif', 'Motif', 'Dérogation (oui/non)', 'Vote',
    ];

    private const FIXES = 11;

    private const MAX_LIGNES = 10000;

    private const MAX_OCTETS = 10485760;

    private const MARQUE = 'KLASSCI • Harmonisations v1';

    public function __construct(private readonly ExportRenderer $renderer) {}

    public function exporter(ESBTPLMDJury $jury, array $dossiers, array $lignes, array $regles, string $format, bool $nominatif): Response
    {
        abort_unless(in_array($format, ['excel', 'pdf', 'annexe'], true), 404);
        $annexe = $format === 'annexe';
        $libelle = $jury->libelle;
        if ($annexe) {
            abort_unless($nominatif, 403);
            $rows = $this->annexe($dossiers, $lignes);
            $libelle .= ' · '.($jury->pv_numero ?: 'PV en préparation');
        } else {
            $rows = array_column($this->sources($jury, $dossiers, $regles, $nominatif), 'valeurs');
        }
        if ($rows === []) {
            $this->erreur('Aucune ligne à exporter pour cette sélection.');
        }
        if ($format === 'excel') {
            $refs = array_column($rows, 10);
            $enTete = [self::MARQUE, $nominatif ? 'Nominatif' : 'Anonyme', $this->sceau($refs),
                'Document de travail. Remplir les colonnes bleues. Objectif : matiere, ue, semestre ou annee. Vote : unanime, majorite ou partage_voix_president.'];
            array_unshift($rows, $enTete, self::COLONNES);
        } elseif (count($rows) > 1000) {
            $this->erreur('Limite de 1 000 lignes PDF. Affinez la sélection.');
        }
        $rapport = new HarmonisationJuryReport($rows, $libelle, $annexe, $nominatif, self::FIXES);
        if ($format === 'excel') {
            $binder = Cell::getValueBinder();
            try {
                $response = $this->renderer->excelDownload($rapport);
            } finally {
                Cell::setValueBinder($binder);
            }
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        }

        return $this->renderer->pdfPreview($rapport);
    }

    /** L’anonymat s’applique aussi aux métadonnées. Les identifiants internes restent sur le serveur. */
    private function sources(ESBTPLMDJury $jury, array $dossiers, array $regles, bool $nominatif): array
    {
        $rows = [];
        $contexte = [$jury->id, $jury->annee_universitaire_id, $jury->classe_id, $jury->semestre, $nominatif, $regles];
        foreach ($dossiers as $d) {
            $empreinte = hash('sha256', json_encode([$contexte, $d], JSON_THROW_ON_ERROR));
            foreach ($d['matieres'] as $m) {
                if (count($rows) >= self::MAX_LIGNES) {
                    $this->erreur('Limite de 10 000 lignes de matières. Affinez la sélection.');
                }
                $ref = $this->signer([$empreinte, $m['semestre'], $m['matiere_id']]);
                if (isset($rows[$ref])) {
                    $this->erreur('Matière en double dans le dossier. Vérifiez la maquette.');
                }
                $rows[$ref] = [
                    'etudiant_id' => (int) $d['etudiant_id'], 'matiere_id' => (int) $m['matiere_id'],
                    'semestre' => (int) $m['semestre'],
                    'valeurs' => [
                        $d['code'], $nominatif ? trim($d['matricule'].' '.$d['nom']) : null,
                        $m['semestre'], $m['ue'], $m['matiere'], $m['td'], $m['cm'], $m['tp'], $m['moyenne'],
                        $d['eligible'] ? 'Oui' : 'Non', $ref,
                    ],
                ];
            }
        }

        return $rows;
    }

    private function signer(array $valeurs): string
    {
        return hash_hmac('sha256', json_encode($valeurs, JSON_THROW_ON_ERROR), app('encrypter')->getKey());
    }

    private function sceau(array $refs): string
    {
        sort($refs, SORT_STRING);

        return $this->signer($refs);
    }

    private function annexe(array $dossiers, array $lignes): array
    {
        $index = array_column($dossiers, null, 'etudiant_id');
        $rows = [];
        foreach ($lignes as $ligne) {
            $d = $index[$ligne['etudiant_id']] ?? null;
            if (! $d || $ligne['statut'] !== 'valide') {
                continue;
            }
            $r = $ligne['resultat'];
            $rows[] = [
                'id' => $ligne['id'], 'identite' => trim($d['matricule'].' '.$d['nom']), 'code' => $d['code'],
                'semestre' => $ligne['semestre'], 'matiere' => $r['matiere'],
                'cible' => mb_strtoupper($ligne['composante']).' '.($ligne['evaluation_id'] ?? ''),
                'avant' => $r['avant'], 'points' => $ligne['points'], 'apres' => $r['apres'],
                'motif' => $ligne['motif'], 'vote' => str_replace('_', ' ', $ligne['vote'] ?? ''),
                'auteur' => $ligne['auteur_id'], 'date' => $ligne['created_at'], 'validateur' => $ligne['validateur_id'],
            ];
        }

        return $rows;
    }

    /** L’appelant vérifie les habilitations, simule les lignes et les enregistre ensemble après confirmation. */
    public function importer(ESBTPLMDJury $jury, UploadedFile $fichier, array $dossiers, bool $nominatif, array $regles = []): array
    {
        $rows = $this->lire($fichier);
        $entete = array_shift($rows);
        if (($entete[0] ?? '') !== self::MARQUE || array_shift($rows) !== self::COLONNES) {
            $this->erreur('Utilisez le modèle de délibération KLASSCI sans déplacer les colonnes.');
        }
        $avecNoms = $entete[1] === 'Nominatif';
        abort_if($avecNoms && ! $nominatif, 403);
        $sources = $this->sources($jury, $dossiers, $regles, $avecNoms);
        $erreurs = $resultats = $vus = [];
        foreach ($rows as $i => $row) {
            $ref = (string) $row[10];
            $source = $sources[$ref] ?? null;
            $prefixe = 'Harmonisations · ligne '.($i + 3);
            if (! $source) {
                $erreurs[] = $prefixe.' · référence inconnue ou périmée. Réexportez le dossier.';

                continue;
            }
            $v = $source['valeurs'];
            $prefixe .= ' · '.$v[0].' · '.$v[4].' · ';
            if (isset($vus[$ref])) {
                $erreurs[] = $prefixe.'ligne en double.';

                continue;
            }
            $vus[$ref] = true;
            if (array_map('strval', array_slice($row, 0, self::FIXES)) !== array_map('strval', $v)) {
                $erreurs[] = $prefixe.'les données d’origine ont changé.';

                continue;
            }
            [$choix, $cible, $points, $objectif, $motif, $derogation, $vote] = array_map(
                static fn ($s) => trim((string) $s), array_slice($row, self::FIXES)
            );
            $choix = mb_strtolower($choix);
            if (in_array($choix, ['', 'non'], true) && implode('', array_slice($row, 12)) === '') {
                continue;
            }
            $cible = mb_strtolower($cible);
            $points = str_replace(',', '.', $points);
            $objectif = mb_strtolower($objectif ?: 'matiere');
            $exception = mb_strtolower($derogation) === 'oui';
            $vote = mb_strtolower($vote);
            $index = ['td' => 5, 'cm' => 6, 'tp' => 7][$cible] ?? null;
            $raison = match (true) {
                $choix !== 'oui' => 'indiquez « oui » pour retenir cette proposition.',
                $index === null => 'choisissez TD, CM ou TP.',
                $v[$index] === null => 'la composante est absente.',
                ! preg_match('/^\d{1,2}(?:\.\d{1,2})?$/D', $points) || (float) $points <= 0 => 'points positifs attendus, deux décimales maximum.',
                (float) $points + (float) $v[$index] > 20 => 'la note dépasserait 20.',
                ! in_array($objectif, ['matiere', 'ue', 'semestre', 'annee'], true) => 'objectif invalide.',
                mb_strlen($motif) < 5 || mb_strlen($motif) > 1000 => 'motif requis, de 5 à 1 000 caractères.',
                ! in_array(mb_strtolower($derogation), ['', 'oui', 'non'], true) => 'dérogation invalide.',
                ! $exception && $v[9] === 'Non' => 'une dérogation est nécessaire.',
                ($exception || $vote !== '') && ! in_array($vote, ['unanime', 'majorite', 'partage_voix_president'], true) => 'vote manquant ou invalide.',
                default => null,
            };
            if ($raison) {
                $erreurs[] = $prefixe.$raison;

                continue;
            }
            unset($source['valeurs']);
            $resultats[] = $source + ['composante' => $cible, 'evaluation_id' => null, 'points' => (float) $points,
                'objectif' => $objectif, 'motif' => $motif, 'derogation' => $exception, 'vote' => $vote ?: null];
        }
        if ($erreurs) {
            throw ValidationException::withMessages(['fichier' => $erreurs]);
        }
        if (! hash_equals($this->sceau(array_keys($vus)), (string) $entete[2])) {
            $this->erreur('Ce classeur est incomplet. Réexportez la sélection.');
        }
        if (! $resultats) {
            $this->erreur('Aucune proposition à importer. Saisissez « oui » dans la colonne Retenu.');
        }

        return $resultats;
    }

    private function lire(UploadedFile $fichier): array
    {
        if (! $fichier->isValid() || $fichier->getSize() > self::MAX_OCTETS || strtolower($fichier->getClientOriginalExtension()) !== 'xlsx') {
            $this->erreur('Un fichier .xlsx de 10 Mo maximum est requis.');
        }
        $path = $fichier->getRealPath();
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->erreur('Classeur illisible.');
        }
        try {
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $total += $zip->statIndex($i)['size'];
                if ($total > 33554432) {
                    $this->erreur('Classeur trop volumineux après décompression.');
                }
            }
        } finally {
            $zip->close();
        }
        try {
            $reader = new Xlsx;
            $infos = $reader->listWorksheetInfo($path);
            if (count($infos) !== 1 || $infos[0]['worksheetName'] !== 'Harmonisations'
                || $infos[0]['totalRows'] > self::MAX_LIGNES + 2 || $infos[0]['totalColumns'] !== count(self::COLONNES)) {
                $this->erreur('Une seule feuille « Harmonisations » au format d’origine est attendue.');
            }
            $book = $reader->setReadDataOnly(true)->setReadEmptyCells(false)->load($path);
            $sheet = $book->getSheet(0);
            foreach ($sheet->getCellCollection()->getCoordinates() as $coord) {
                if ($sheet->getCell($coord)->getDataType() === DataType::TYPE_FORMULA) {
                    $this->erreur('Harmonisations · cellule '.$coord.' · les formules ne sont pas acceptées.');
                }
            }

            return $sheet->rangeToArray('A1:R'.$sheet->getHighestDataRow(), null, false, false);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            $this->erreur('Lecture impossible. Vérifiez le modèle et le format du fichier.');
        } finally {
            if (isset($book)) {
                $book->disconnectWorksheets();
            }
        }
    }

    public function justificatif(ESBTPLMDJury $jury, UploadedFile $fichier): string
    {
        if (! $fichier->isValid() || $fichier->getSize() > self::MAX_OCTETS || $fichier->getMimeType() !== 'application/pdf'
            || file_get_contents($fichier->getRealPath(), false, null, 0, 5) !== '%PDF-') {
            $this->erreur('Le PV signé doit être un PDF de 10 Mo maximum.');
        }
        $path = $fichier->store('jurys/harmonisations/'.$jury->id, ['disk' => 'local', 'visibility' => 'private']);
        if (! $path) {
            $this->erreur('Le justificatif n’a pas pu être enregistré.');
        }

        return $path;
    }

    private function erreur(string $message): never
    {
        throw ValidationException::withMessages(['fichier' => $message]);
    }
}
