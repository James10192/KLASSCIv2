<?php

namespace App\Http\Controllers\API\CLI;

use App\Domain\AcademicPilotage\Models\GradeSheet;
use App\Domain\OfficialDocuments\Models\OfficialDocument;
use App\Http\Controllers\API\BaseApiController;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPLMDJury;
use App\Models\ESBTPLMDJuryMembre;
use App\Services\JuryDeliberationService;
use App\Services\LMDBulletinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CLILMDJuryE2EController extends BaseApiController
{
    public function prepare(Request $request, JuryDeliberationService $deliberation): JsonResponse
    {
        if (! $request->user()->tokenCan('cli:admin')) {
            return $this->errorResponse('Token missing cli:admin ability', [], 403);
        }

        if ($guard = $this->rejectUnsafeWriteTarget($request)) {
            return $guard;
        }

        $data = $request->validate([
            'confirm' => ['required', 'in:presentation-lmd-jury-e2e,presentation-jury-fictif,presentation-jury-annuel-fictif'],
            'classe_id' => ['nullable', 'integer', 'exists:esbtp_classes,id'],
            'semestre' => ['nullable', 'integer', 'between:1,10'],
            'avec_evaluations' => ['sometimes', 'boolean', 'prohibited_unless:confirm,presentation-jury-annuel-fictif'],
            'students_limit' => ['nullable', 'integer', 'between:1,12'],
            'force_new' => ['nullable', 'boolean'],
            'apply_decisions' => ['nullable', 'boolean'],
        ]);

        try {
            $result = DB::transaction(function () use ($request, $data, $deliberation) {
                $actorId = $request->user()->id;
                $classe = $this->resolveClasse($data['classe_id'] ?? null);
                $annee = $this->resolveAnnee($classe);
                $annuel = $data['confirm'] === 'presentation-jury-annuel-fictif';
                $isole = $annuel || $data['confirm'] === 'presentation-jury-fictif';
                if ($isole) {
                    $classe = $this->promotionFictive($classe, $annee);
                }
                $semestre = (int) ($data['semestre'] ?? ($classe->getSemestresLMD()[0] ?? 1));
                $students = $this->studentsForClasse($classe, $annee, $annuel ? 3 : (int) ($data['students_limit'] ?? 3));

                if ($students->isEmpty()) {
                    throw new \RuntimeException('Aucun étudiant actif disponible pour préparer le jury LMD E2E.');
                }

                $periodes = $annuel ? array_values(array_unique($classe->getSemestresLMD())) : [$semestre];
                if ($annuel && (count($periodes) !== 2 || $students->count() !== 3)) {
                    throw new \RuntimeException('La recette annuelle exige deux semestres et trois inscriptions fictives.');
                }
                $jurysSemestriels = [];
                foreach ($periodes as $index => $periode) {
                    $this->ensureValidatedGradeSheet($classe, $annee, $periode, $actorId);
                    if ($annuel && ($data['avec_evaluations'] ?? false)) {
                        $this->evaluerPromotionFictive($students, $classe, $annee, $periode, $actorId);
                    } else {
                        $this->ensureBulletins($students, $classe, $annee, $periode, $actorId, $index);
                    }
                    if ($annuel) {
                        $jurysSemestriels[$periode] = $this->ensureJury($classe, $annee, $periode, $actorId, true)->id;
                    }
                }
                $jury = $this->ensureJury($classe, $annee, $annuel ? null : $semestre, $actorId, $annuel || (bool) ($data['force_new'] ?? false));
                // Les deux comptes de recette doivent signer eux-mêmes dans KLASSCI.
                if (! $isole) {
                    $this->ensureSignedMembers($jury, $actorId);
                }
                $created = (bool) ($data['apply_decisions'] ?? false)
                    ? $deliberation->appliquerDecisionsAuto($jury->fresh())
                    : 0;
                $readiness = $deliberation->verifierReadiness($jury->fresh());

                return [
                    'jury' => $jury->fresh(),
                    'created_decisions' => $created,
                    'readiness' => $readiness,
                    'students_count' => $students->count(),
                    'jurys_semestriels' => $jurysSemestriels,
                ];
            });
        } catch (\Throwable $exception) {
            report($exception);

            return $this->errorResponse('Préparation du jury LMD E2E impossible : '.$exception->getMessage(), [], 422);
        }

        return $this->successResponse($this->formatStatusPayload($result['jury'], $deliberation, [
            'created_decisions' => $result['created_decisions'],
            'students_count' => $result['students_count'],
            'jurys_semestriels' => $result['jurys_semestriels'],
            'readiness' => $result['readiness'],
        ]), 'Jury LMD E2E préparé.');
    }

    public function status(Request $request, ESBTPLMDJury $jury, JuryDeliberationService $deliberation): JsonResponse
    {
        if (! $request->user()->tokenCan('cli:read') && ! $request->user()->tokenCan('cli:admin')) {
            return $this->errorResponse('Token missing cli:read ability', [], 403);
        }

        return $this->successResponse($this->formatStatusPayload($jury, $deliberation), 'Statut du jury LMD E2E récupéré.');
    }

    private function rejectUnsafeWriteTarget(Request $request): ?JsonResponse
    {
        if (app()->runningUnitTests()) {
            return null;
        }

        $host = $request->getHost();
        $appUrl = (string) config('app.url');
        if ($host === 'presentation.klassci.com' && parse_url($appUrl, PHP_URL_HOST) === $host) {
            return null;
        }

        return $this->errorResponse('Préparation E2E autorisée uniquement sur presentation.klassci.com.', [], 403);
    }

    /** Copie uniquement la structure pédagogique, sans compte étudiant ni notification. */
    private function promotionFictive(ESBTPClasse $modele, ESBTPAnneeUniversitaire $annee): ESBTPClasse
    {
        $code = 'TEST-'.Str::upper(Str::random(8));
        $classe = ESBTPClasse::create([
            'name' => 'PROMOTION FICTIVE '.$code,
            'code' => $code,
            'filiere_id' => $modele->filiere_id,
            'niveau_etude_id' => $modele->niveau_etude_id,
            'parcours_id' => $modele->parcours_id,
            'systeme_academique' => 'LMD',
            'annee_universitaire_id' => $annee->id,
            'places_totales' => 3,
            'is_active' => true,
        ]);

        foreach (range(1, 3) as $i) {
            $id = DB::table('esbtp_etudiants')->insertGetId([
                'matricule' => $code.'-'.$i,
                'nom' => 'TEST FICTIF',
                'prenoms' => 'Élève '.$i,
                'sexe' => $i === 2 ? 'F' : 'M',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('esbtp_inscriptions')->insert([
                'etudiant_id' => $id,
                'classe_id' => $classe->id,
                'annee_universitaire_id' => $annee->id,
                'filiere_id' => $classe->filiere_id,
                'niveau_id' => $classe->niveau_etude_id,
                'date_inscription' => today(),
                'montant_scolarite' => 0,
                'frais_inscription' => 0,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $classe;
    }

    private function resolveClasse(?int $classeId): ESBTPClasse
    {
        if ($classeId) {
            return ESBTPClasse::query()->lmd()->whereKey($classeId)->firstOrFail();
        }

        $classIds = DB::table('esbtp_inscriptions')
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->whereNotNull('classe_id')
            ->distinct()
            ->pluck('classe_id');

        return ESBTPClasse::query()
            ->lmd()
            ->whereNotNull('parcours_id')
            ->whereIn('id', $classIds)
            ->orderBy('id')
            ->firstOrFail();
    }

    private function resolveAnnee(ESBTPClasse $classe): ESBTPAnneeUniversitaire
    {
        if ($classe->annee_universitaire_id) {
            return ESBTPAnneeUniversitaire::query()->findOrFail($classe->annee_universitaire_id);
        }

        return ESBTPAnneeUniversitaire::query()->where('is_current', true)->firstOrFail();
    }

    private function studentsForClasse(ESBTPClasse $classe, ESBTPAnneeUniversitaire $annee, int $limit)
    {
        $ids = DB::table('esbtp_inscriptions')
            ->whereNull('deleted_at')
            ->where('classe_id', $classe->id)
            ->where('annee_universitaire_id', $annee->id)
            ->where('status', 'active')
            ->orderBy('etudiant_id')
            ->limit($limit)
            ->pluck('etudiant_id');

        return ESBTPEtudiant::query()->whereIn('id', $ids)->orderBy('id')->get();
    }

    private function ensureValidatedGradeSheet(ESBTPClasse $classe, ESBTPAnneeUniversitaire $annee, int $semestre, int $actorId): void
    {
        $matiereId = DB::table('esbtp_matieres')->whereNull('deleted_at')->orderBy('id')->value('id');
        if (! $matiereId) {
            throw new \RuntimeException('Aucune matière disponible pour préparer la feuille LMD E2E.');
        }

        $key = "lmd-e2e-jury-{$classe->id}-{$annee->id}-s{$semestre}";
        GradeSheet::query()->updateOrCreate(
            ['obligation_key' => $key],
            [
                'code' => Str::upper(Str::limit($key, 40, '')),
                'classe_id' => $classe->id,
                'matiere_id' => $matiereId,
                'annee_universitaire_id' => $annee->id,
                'academic_system' => 'LMD',
                'semester' => (string) $semestre,
                'evaluation_type' => 'e2e_lmd_jury',
                'entry_mode' => 'direct',
                'expected_at' => now(),
                'source' => 'cli',
                'observations' => 'Feuille validée pour test E2E LMD 360 sur présentation.',
                'metadata' => ['e2e' => 'lmd-360', 'prepared_at' => now()->toIso8601String()],
            ]
        )->forceFill([
            'status' => 'validated',
            'validated_at' => now(),
            'validated_by' => $actorId,
            'updated_by' => $actorId,
        ])->save();
    }

    /** Seulement dans la transaction de création d'une nouvelle classe fictive sur Présentation. */
    private function evaluerPromotionFictive($students, ESBTPClasse $classe, ESBTPAnneeUniversitaire $annee, int $semestre, int $acteur): void
    {
        if (! $classe->wasRecentlyCreated || ! str_starts_with($classe->code, 'TEST-') || $students->count() !== 3) {
            throw new \LogicException('Une nouvelle promotion fictive est requise.');
        }
        $service = app(LMDBulletinService::class);
        $unites = $service->getUEsForSemestre($classe, $semestre);
        $matieres = $unites->flatMap(fn ($ue) => $ue->getEcuesEffectifs($classe->parcours_id)->values()->all())->unique('id');
        if ($matieres->isEmpty() || $matieres->count() > 80) {
            throw new \LogicException('Choisissez une maquette de démonstration avec 1 à 80 matières par semestre.');
        }
        $notes = [];
        foreach ($matieres as $matiere) {
            foreach (['devoir' => [14, 12, 10], 'examen' => [15, 13, 9.5]] as $type => $valeurs) {
                $evaluation = DB::table('esbtp_evaluations')->insertGetId([
                    'titre' => 'TEST FICTIF '.$type, 'classe_id' => $classe->id, 'matiere_id' => $matiere->id,
                    'annee_universitaire_id' => $annee->id, 'periode' => 'semestre'.$semestre,
                    'type' => $type, 'coefficient' => 1, 'bareme' => 20, 'date_evaluation' => $annee->start_date,
                    'status' => ESBTPEvaluation::STATUS_COMPLETED, 'created_by' => $acteur,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach ($students->values() as $index => $etudiant) {
                    $notes[] = ['evaluation_id' => $evaluation, 'etudiant_id' => $etudiant->id,
                        'matiere_id' => $matiere->id, 'classe_id' => $classe->id, 'semestre' => $semestre,
                        'note' => $valeurs[$index], 'is_absent' => false, 'created_by' => $acteur,
                        'created_at' => now(), 'updated_at' => now()];
                }
            }
        }
        foreach (array_chunk($notes, 100) as $lot) {
            DB::table('esbtp_notes')->insert($lot);
        }
        foreach ($students as $etudiant) {
            $service->genererBulletinLMD($etudiant->id, $classe->id, $annee->id, $semestre, true);
        }
    }

    private function ensureBulletins($students, ESBTPClasse $classe, ESBTPAnneeUniversitaire $annee, int $semestre, int $actorId, int $periodeIndex = 0): void
    {
        foreach ($students->values() as $index => $student) {
            ESBTPLMDBulletin::query()->updateOrCreate(
                [
                    'etudiant_id' => $student->id,
                    'classe_id' => $classe->id,
                    'annee_universitaire_id' => $annee->id,
                    'semestre' => $semestre,
                ],
                [
                    'parcours_id' => $classe->parcours_id,
                    'niveau' => optional($classe->niveau)->name,
                    'parcours_label' => optional($classe->parcours)->name,
                    'moyenne_generale' => $periodeIndex === 1 ? [15.5, 10.7, 8.9][$index] : 14.5 - ($index * 1.2),
                    'credits_capitalises' => $periodeIndex === 1 ? [30, 30, 12][$index] : ($index === 2 ? 24 : 30),
                    'credits_totaux' => 30,
                    'rang' => $index + 1,
                    'effectif' => $students->count(),
                    'appreciation' => 'Bulletin préparé pour test E2E LMD 360.',
                    'is_published' => false,
                    'created_by' => $actorId,
                    'updated_by' => $actorId,
                ]
            );
        }
    }

    private function ensureJury(ESBTPClasse $classe, ESBTPAnneeUniversitaire $annee, ?int $semestre, int $actorId, bool $forceNew): ESBTPLMDJury
    {
        $baseLabel = "E2E LMD 360 {$classe->name} ".($semestre === null ? 'ANNUEL' : "S{$semestre}");
        $jury = $forceNew ? null : ESBTPLMDJury::query()
            ->where('libelle', $baseLabel)
            ->whereNotIn('status', ['publie', 'archive'])
            ->first();

        $jury ??= new ESBTPLMDJury(['libelle' => $forceNew ? $baseLabel.' '.now()->format('YmdHis') : $baseLabel]);
        $jury->fill([
            'annee_universitaire_id' => $annee->id,
            'parcours_id' => $classe->parcours_id,
            'classe_id' => $classe->id,
            'semestre' => $semestre,
            'date_jury' => now()->toDateString(),
            'status' => 'en_cours',
            'observations' => 'Jury préparé par le harnais E2E LMD 360.',
            'created_by' => $actorId,
            'updated_by' => $actorId,
        ])->save();

        return $jury;
    }

    private function ensureSignedMembers(ESBTPLMDJury $jury, int $actorId): void
    {
        $userIds = DB::table('users')->orderBy('id')->limit(2)->pluck('id');
        if ($userIds->count() < 2) {
            throw new \RuntimeException('Deux utilisateurs sont requis pour le quorum E2E.');
        }

        foreach ([['president', $actorId], ['assesseur', (int) $userIds->first(fn ($id) => (int) $id !== $actorId)]] as [$role, $userId]) {
            ESBTPLMDJuryMembre::query()->updateOrCreate(
                ['jury_id' => $jury->id, 'user_id' => $userId],
                [
                    'role' => $role,
                    'present' => true,
                    'signature_data' => json_encode(['checked' => true, 'source' => 'cli-e2e']),
                    'signature_at' => now(),
                    'signature_ip' => request()->ip(),
                    'signature_user_agent' => 'klassci-cli-e2e',
                ]
            );
        }
    }

    private function formatStatusPayload(ESBTPLMDJury $jury, JuryDeliberationService $deliberation, array $extra = []): array
    {
        $fresh = $jury->fresh(['classe', 'decisions', 'membres']);
        $documents = OfficialDocument::query()
            ->forSource(ESBTPLMDJury::class, $fresh->id)
            ->where('document_type', OfficialDocument::TYPE_LMD_JURY_PV)
            ->orderBy('version')
            ->get(['id', 'reference', 'version', 'status', 'checksum_sha256', 'issued_at']);

        return array_merge([
            'jury' => [
                'id' => $fresh->id,
                'libelle' => $fresh->libelle,
                'status' => $fresh->status,
                'classe' => $fresh->classe?->name,
                'semestre' => $fresh->semestre,
                'pv_numero' => $fresh->pv_numero,
                'pv_genere_at' => $fresh->pv_genere_at?->toIso8601String(),
                'publie_at' => $fresh->publie_at?->toIso8601String(),
            ],
            'counts' => [
                'members' => $fresh->membres->count(),
                'signed_members' => $fresh->membres->whereNotNull('signature_at')->count(),
                'decisions' => $fresh->decisions->count(),
            ],
            'readiness' => $deliberation->verifierReadiness($fresh),
            'documents' => $documents,
            'routes' => [
                'show' => url("/esbtp/lmd/jurys/{$fresh->id}"),
                'auto_decisions' => url("/esbtp/lmd/jurys/{$fresh->id}/decisions/auto"),
                'generate_pv' => url("/esbtp/lmd/jurys/{$fresh->id}/pv/generer"),
                'publish' => url("/esbtp/lmd/jurys/{$fresh->id}/publier"),
                'rectify' => url("/esbtp/lmd/jurys/{$fresh->id}/pv/rectifier"),
                'reconcile' => url("/esbtp/lmd/jurys/{$fresh->id}/pv/reconcilier"),
            ],
        ], $extra);
    }
}
