<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use App\Exceptions\ReinscriptionRefuseeException;
use App\Helpers\SettingsHelper;
use App\Models\ESBTPInscription;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/** Politique d'école, appliquée au service d'écriture commun à tous les canaux. */
final class GardeDossierAcademique
{
    public const CLE = 'reinscriptions.academic_policy';
    public const AVERTISSEMENT = 'avertissement';
    public const JUSTIFICATION = 'justification';
    public const BLOCAGE = 'blocage';
    public const DEROGATION = 'reinscriptions.academic.override';

    public const MODES = [
        self::AVERTISSEMENT => 'Avertissement (comportement actuel)',
        self::JUSTIFICATION => 'Justification obligatoire si dossier à vérifier',
        self::BLOCAGE => 'Blocage sauf dérogation motivée',
    ];

    public function __construct(private readonly DiagnosticMaquetteReinscription $diagnostic) {}

    public static function mode(): string
    {
        $mode = (string) SettingsHelper::get(self::CLE, self::AVERTISSEMENT);

        return array_key_exists($mode, self::MODES) ? $mode : self::AVERTISSEMENT;
    }

    /**
     * Un retour non nul est une trace à enregistrer AVEC la réinscription.
     * Ne publie aucune note ni détail hors du périmètre du lecteur.
     */
    public function verifier(ESBTPInscription $source, ?User $acteur, string $decision, ?string $observations): ?string
    {
        $mode = self::mode();
        if ($mode === self::AVERTISSEMENT) {
            return null; // Aucun calcul de couverture imposé aux anciens tenants.
        }

        try {
            $semestres = $acteur ? $this->diagnostic->pour($source, $acteur, false) : null;
        } catch (\Throwable $e) {
            Log::warning('Réinscription : contrôle académique indisponible', ['inscription_id' => $source->id, 'erreur' => $e->getMessage()]);
            $semestres = null;
        }

        $aVerifier = empty($semestres);
        foreach ($semestres ?? [] as $semestre) {
            if (($semestre['etat'] ?? null) !== 'complet'
                || ($semestre['matieres_attendues'] ?? 0) === 0
                || ($semestre['matieres_a_verifier'] ?? 0) > 0
                || ($semestre['notes_manquantes'] ?? 0) > 0) {
                $aVerifier = true;
            }
        }

        if ($aVerifier) {
            if ($mode === self::BLOCAGE && ! $acteur?->can(self::DEROGATION)) {
                throw new ReinscriptionRefuseeException('Dossier académique à vérifier ou indisponible : permission de dérogation académique requise.');
            }
            if (trim((string) $observations) === '') {
                throw new ReinscriptionRefuseeException('Dossier académique à vérifier ou indisponible : renseignez une justification dans les observations.');
            }
        }

        // Trace synthétique : la justification elle-même figure déjà dans les
        // observations. Pas de note individuelle ni de détail hors périmètre.
        return sprintf(
            '[Contrôle académique : %s ; état=%s ; source=%d ; décision=%s ; auteur=%s]',
            $mode, $aVerifier ? 'derogation_motivee' : 'couverture_sans_alerte',
            $source->id, $decision, $acteur?->id ?? 'non_identifie'
        );
    }
}
