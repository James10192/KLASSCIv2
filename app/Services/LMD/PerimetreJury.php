<?php

namespace App\Services\LMD;

use App\Models\ESBTPLMDSession;
use Illuminate\Validation\ValidationException;

final class PerimetreJury
{
    public static function peutPreparer($user): bool
    {
        return $user?->is_active
            && $user->canAny(['admin.access', 'identity.direct_studies', 'identity.registrar', 'identity.registrar_clerk'])
            && $user->can('module.lmd.access') && $user->can('lmd.jury.view') && $user->can('lmd.jury.preside');
    }

    /** Le droit de voir un département est distinct de celui de sélectionner une classe LMD. */
    public static function catalogue($user, array $annees, ?array $classeIds = null): array
    {
        $service = app(Departements::class);
        $ids = $service->idsAutorises($user);
        $classes = $service->classes($annees, $classeIds);
        $definitions = $ids ? $service->definitions($annees) : [];
        $carte = $service->affectationsAnnuelles($classes, $definitions);
        $departements = collect($definitions)
            ->filter(fn ($d) => in_array($d['id'], $ids, true))
            ->map(fn ($d) => (object) array_intersect_key($d, array_flip(['id', 'annee', 'nom'])))->values();
        foreach ($classes as $classe) {
            $id = $carte[$classe->annee_universitaire_id][$classe->id]['id'] ?? null;
            $classe->departement_id = in_array($id, $ids, true) ? $id : null;
            $classe->unsetRelations();
        }

        return [$classes, $departements];
    }

    public static function verifier(array $data, $user): array
    {
        $annee = (int) $data['annee_universitaire_id'];
        $departement = $data['departement_id'] ?? null;
        unset($data['departement_id']);
        if ($data['classe_id'] ?? null) {
            $ids = [(int) $data['classe_id']];
            $classes = $departement ? self::catalogue($user, [$annee], $ids)[0] : ClassesAnnuelles::catalogue([$annee], $ids);
            $classe = $classes->first();
            if (! $classe) {
                throw ValidationException::withMessages(['classe_id' => 'Choisissez une classe LMD de l’année sélectionnée.']);
            }
            if ($departement && (int) $classe->departement_id !== (int) $departement) {
                throw ValidationException::withMessages(['departement_id' => 'Cette classe ne relève pas du département sélectionné dans votre périmètre.']);
            }
            if (($data['parcours_id'] ?? null) && (int) $data['parcours_id'] !== (int) $classe->parcours_id) {
                throw ValidationException::withMessages(['parcours_id' => 'Le parcours ne correspond pas à la classe sélectionnée.']);
            }
        }
        if ($data['session_id'] ?? null) {
            $session = ESBTPLMDSession::where('annee_universitaire_id', $annee)->find($data['session_id']);
            $parcours = $data['parcours_id'] ?? $classe->parcours_id ?? null;
            if (! $session || ($session->parcours_id && $parcours && (int) $session->parcours_id !== (int) $parcours)
                || ($session->semestre && ! empty($data['semestre']) && (int) $session->semestre !== (int) $data['semestre'])) {
                throw ValidationException::withMessages(['session_id' => 'Choisissez une session compatible avec l’année, le parcours et le semestre.']);
            }
        }

        return $data;
    }
}
