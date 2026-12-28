<?php

namespace App\Services\Personnel;

use App\Enums\TeacherRegime;
use App\Enums\TeacherStatus;
use App\Helpers\SettingsHelper;
use App\Http\Controllers\ESBTPPersonnelUnifiedController;
use App\Models\ESBTPTeacher;
use App\Models\User;
use App\Services\Master\AbonnementDeLInstance;
use App\Services\PermissionRegistry;
use App\Services\SchoolOnboarding;
use App\Services\TenantScolariteSettings;
use App\Services\UserManagementService;
use App\Services\UserService;
use App\Support\PorteDeRoute;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/** Mêmes contrôles pour le formulaire et la proposition confirmée de Nanan. */
final class CreationPersonnel
{
    public const FONCTIONS = [
        'secretaire', 'enseignant', 'coordinateur', 'comptable', 'caissier',
        'directeurEtudes', 'responsableScolarite', 'serviceScolarite', 'agentInscription',
    ];
    public const CHAMPS = ['fonction', 'nom', 'email', 'telephone', 'specialite', 'regime'];

    public function __construct(
        private SchoolOnboarding $onboarding,
        private TenantScolariteSettings $scolarite,
        private UserManagementService $gestion,
        private PermissionRegistry $registre,
        private UserService $utilisateurs,
        private AbonnementDeLInstance $abonnement,
        private InvitationsPersonnel $invitations,
    ) {}

    public function ouvert(User $acteur): bool
    {
        return $acteur->is_active && ! $acteur->must_change_password && $acteur->can('personnel.manage') && $acteur->can('personnel.view')
            && $this->onboarding->pending($acteur);
    }

    private function cleBrouillon(User $acteur): string
    {
        return 'onboarding:personnel:'.hash('sha256', implode('|', [config('app.tenant_code'), $acteur->id, session()->getId()]));
    }

    public function memoriser(User $acteur, array $champs): void
    {
        if (array_diff(array_keys($champs), self::CHAMPS)) {
            return;
        }
        $fiche = array_filter($champs, fn ($v) => is_string($v) && mb_strlen($v) <= 255);
        Cache::put($this->cleBrouillon($acteur), $fiche, now()->addMinutes(30));
    }

    public function brouillon(User $acteur): array
    {
        return Cache::get($this->cleBrouillon($acteur), []);
    }

    public function ecole(): string
    {
        return (string) SettingsHelper::get('school_name', config('app.name'));
    }

    /** Une seule lecture des rôles disponibles, même pour le sélecteur complet. */
    public function fonctions(User $acteur, ?string $cible = null): array
    {
        if (! $acteur->is_active || ! $acteur->can('personnel.manage') || ! $acteur->can('personnel.view')) {
            return [];
        }
        $noms = $cible === null ? self::FONCTIONS : array_intersect(self::FONCTIONS, [$cible]);
        $roles = Role::where('guard_name', 'web')->whereIn('name', $noms)->pluck('name')->all();
        $fonctions = [];
        foreach (ESBTPPersonnelUnifiedController::TAB_PERMISSIONS as $tab) {
            $role = $tab['role'];
            if (! in_array($role, $roles, true) || ! $this->gestion->canAssignRole($acteur, $role)
                || ! $acteur->can($tab['create']) || ! PorteDeRoute::ouverte($tab['routes']['create'], $acteur)) {
                continue;
            }
            if (in_array($role, ['responsableScolarite', 'serviceScolarite'], true) && ! $this->scolarite->splitRolesEnabled()) {
                continue;
            }
            if ($role === 'agentInscription' && ! $this->scolarite->agentInscriptionRoleEnabled()) {
                continue;
            }
            $meta = $this->registre->roleMeta($role);
            if ($meta && ! $meta['is_custom']) {
                $fonctions[$role] = $meta['label'];
            }
        }

        return $fonctions;
    }

    public function preparer(User $acteur, array $champs): array
    {
        if (! $this->ouvert($acteur)) {
            throw new AuthorizationException;
        }
        $role = is_string($champs['fonction'] ?? null) ? $champs['fonction'] : '';
        $fonctions = $this->fonctions($acteur, $role);
        if ($role !== '' && ! isset($fonctions[$role])) {
            throw new AuthorizationException;
        }
        if (is_string($champs['email'] ?? null)) {
            $champs['email'] = mb_strtolower(trim($champs['email']));
        }
        $prof = $role === 'enseignant';
        $donnees = Validator::make($champs, [
            'fonction' => ['required', 'string', Rule::in(self::FONCTIONS)],
            'nom' => ['required', 'string', 'max:150', 'not_regex:/[<>\r\n]/u'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'telephone' => [$prof ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{6,20}$/D'],
            'specialite' => ['exclude_unless:fonction,enseignant', 'required', 'string', 'max:255', 'not_regex:/[<>\r\n]/u'],
            'regime' => ['exclude_unless:fonction,enseignant', 'required', Rule::in(TeacherRegime::values())],
        ], [
            'fonction.required' => 'Quelle fonction cette personne occupera-t-elle ?',
            'nom.required' => 'Quel est son nom complet ?',
            'email.required' => 'Quelle adresse e-mail personnelle utilisera-t-elle pour recevoir l’invitation ?',
            'email.unique' => 'Cette adresse est déjà utilisée. Vérifiez le compte ou renvoyez son invitation.',
            'email.email' => 'Vérifiez l’adresse e-mail.',
            'telephone.required' => 'Quel est le numéro de téléphone de cet enseignant ?',
            'telephone.regex' => 'Vérifiez le numéro de téléphone.',
            'specialite.required' => 'Quelle est sa spécialité ?',
            'regime.required' => 'Quel est son régime (permanent, vacataire ou consultant) ?',
        ])->validate();

        return ['champs' => $donnees, 'libelle' => $fonctions[$role], 'ecole' => $this->ecole()];
    }

    /** Rapproche le dernier relevé du Master et les comptes déjà créés, même en attente d'activation. */
    private function verifierCapacite(array $etat): void
    {
        if (($etat['master_configure'] && ! $etat['master_joignable']) || $etat['abonnement']['expire']
            || ($etat['paywall_actif'] && $etat['statut']['is_blocked'])
            || in_array($etat['statut_tenant'], ['suspended', 'archived'], true)) {
            throw ValidationException::withMessages(['fonction' => 'Impossible de confirmer les droits de l’abonnement. Vérifiez-les avant de réessayer.']);
        }
        $limites = collect($etat['usages'])->only(['users', 'staff'])
            ->filter(fn ($usage) => $usage['max'] !== null && ! $usage['illimite']);
        if ($limites->isEmpty()) {
            return;
        }
        // Les relevés peuvent dater de la dernière exécution horaire. Un même
        // compte doté de deux fonctions ne réserve qu'une place.
        $local = User::whereHas('roles', fn ($q) => $q->whereIn('name', self::FONCTIONS))->count();
        foreach ($limites as $usage) {
            if (max($local, (int) $usage['actuel']) >= $usage['max']) {
                throw ValidationException::withMessages(['fonction' => 'La limite de comptes du personnel est atteinte. Vérifiez votre abonnement.']);
            }
        }
    }

    public function creer(User $acteur, array $champs): array
    {
        if (! $this->ouvert($acteur)) {
            throw new AuthorizationException;
        }
        // Pas d'appel réseau pendant que la ligne de l'établissement est verrouillée.
        $etat = $this->abonnement->etat();
        $invitation = DB::transaction(function () use ($acteur, $champs, $etat) {
            $ouvert = DB::table('school_onboarding')->where('id', 1)->where('user_id', $acteur->id)
                ->whereNull('completed_at')->lockForUpdate()->first();
            if (! $ouvert) {
                throw new AuthorizationException;
            }
            $donnees = $this->preparer($acteur, $champs)['champs'];
            $this->verifierCapacite($etat);
            $role = $donnees['fonction'];
            $user = User::create([
                'name' => $donnees['nom'],
                'email' => $donnees['email'],
                'phone' => $donnees['telephone'] ?? null,
                'username' => $this->utilisateurs->identifiantDisponible($donnees['nom'], $role),
                'password' => Str::random(64),
                'is_active' => false,
                'must_change_password' => true,
                'created_by' => $acteur->id,
            ]);
            $user->assignRole($role);
            if ($role === 'enseignant') {
                ESBTPTeacher::create([
                    'user_id' => $user->id,
                    'matricule' => ESBTPTeacher::generateMatricule(),
                    'specialization' => $donnees['specialite'],
                    'status' => TeacherStatus::Inactive->value,
                    'regime' => $donnees['regime'],
                    'teaching_hours_due' => $donnees['regime'] === TeacherRegime::Permanent->value ? 18 : 0,
                    'date_debut_activite' => now()->toDateString(),
                    'created_by' => $acteur->id,
                ]);
            }

            return $this->invitations->ouvrir($user, $role);
        });

        Cache::forget($this->cleBrouillon($acteur));

        return ['id' => $invitation, 'envoyee' => $this->invitations->envoyer($invitation, $acteur, $this->ecole())];
    }
}
