<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Mobile\MobileProfileResolver;
use App\Services\PermissionRegistry;
use App\Services\UserManagementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Lot 8 — Création de rôles custom via UI.
 *
 * Permet au superAdmin (ou tout utilisateur avec personnel.manage) de créer des rôles
 * personnalisés depuis /esbtp/personnel/unified avec :
 * - nom interne (slug) + label FR + icône + description
 * - sélection des permissions (par groupe, labels FR)
 * - assignation d'utilisateurs au rôle
 *
 * Sécurité :
 * - Un acteur non-superAdmin ne peut donner que les permissions QU'IL POSSÈDE
 *   (Gate::before couvre superAdmin pour l'octroi total)
 * - Un acteur ne peut assigner un rôle qu'à des utilisateurs qu'il peut gérer
 *   (matrice role_management — Lot 5)
 * - Modification/suppression interdite sur les rôles système (is_custom = false)
 */
class ESBTPCustomRoleController extends Controller
{
    /**
     * Rôles système éditables depuis /esbtp/personnel/unified par les users avec
     * `personnel.manage` (Lot 17). superAdmin et serviceTechnique restent gérés
     * exclusivement via /esbtp/roles-permissions (Service Technique).
     *
     * Pour ces rôles, seuls label_fr / icon / description / permissions sont modifiables.
     * Le `name` interne reste immuable (sinon casse les @can() et le code applicatif).
     */
    public const EDITABLE_STANDARD_ROLES = [
        'secretaire',
        'responsableScolarite',
        'serviceScolarite',
        'agentInscription',
        'chargeCommunication',
        'comptable',
        'caissier',
        'coordinateur',
        'directeurEtudes',
        'enseignant',
        'etudiant',
    ];

    /**
     * Whitelist des icônes Font Awesome autorisées pour les rôles custom.
     *
     * Empêche un acteur de saisir une classe arbitraire (ex: `fa-skull` ou `' onclick=...`)
     * qui pourrait casser l'UI ou permettre une injection. Toute valeur hors liste est
     * remplacée par le défaut `fa-user-tag`.
     *
     * Pour ajouter une icône : la déclarer ici ET dans `_icon-suggestions.blade.php`
     * pour qu'elle soit suggérée à l'utilisateur.
     */
    private const ALLOWED_ICONS = [
        // Personnel & rôles
        'fa-user-tag', 'fa-user-shield', 'fa-user-tie', 'fa-user-cog', 'fa-user-check',
        'fa-user-plus', 'fa-user-graduate', 'fa-user-md', 'fa-user-secret', 'fa-user-clock',
        'fa-users', 'fa-users-cog', 'fa-id-badge', 'fa-id-card', 'fa-address-card',
        // Métiers
        'fa-cash-register', 'fa-calculator', 'fa-pen-fancy', 'fa-hands-helping',
        'fa-headset', 'fa-magnifying-glass', 'fa-clipboard-list', 'fa-clipboard-check',
        'fa-graduation-cap', 'fa-chalkboard-teacher', 'fa-school', 'fa-book-open',
        'fa-briefcase', 'fa-laptop', 'fa-tools', 'fa-handshake', 'fa-microscope',
        // Sécurité & administration
        'fa-shield-alt', 'fa-shield-halved', 'fa-key', 'fa-lock', 'fa-cog', 'fa-cogs',
        'fa-tasks', 'fa-bullhorn', 'fa-flag', 'fa-star',
    ];

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            if (! Auth::user()?->is_active || ! Auth::user()->can('personnel.manage')) {
                abort(403, 'Vous devez avoir la permission personnel.manage pour gérer les rôles personnalisés.');
            }
            return $next($request);
        });
    }

    /**
     * Normalise une icône utilisateur : si absente de la whitelist → fallback `fa-user-tag`.
     */
    private function normalizeIcon(?string $icon): string
    {
        $icon = trim((string) $icon);
        if ($icon === '' || ! in_array($icon, self::ALLOWED_ICONS, true)) {
            return 'fa-user-tag';
        }
        return $icon;
    }

    /**
     * Profil mobile d'un rôle : l'une des valeurs connues, sinon null (pas de shell).
     * Le formulaire envoie '' pour « Aucun » — c'est null en base.
     */
    private function normalizeMobileProfile(?string $profile): ?string
    {
        $profile = trim((string) $profile);

        return MobileProfileResolver::estDeclarable($profile) ? $profile : null;
    }

    /**
     * Retourne la whitelist d'icônes (utilisable depuis les vues pour la cohérence).
     *
     * @return string[]
     */
    public static function allowedIcons(): array
    {
        return self::ALLOWED_ICONS;
    }

    /**
     * Liste des rôles custom, en JSON : la page Personnel la rafraîchit en AJAX.
     * Toute autre demande est renvoyée vers cette page.
     */
    public function index(Request $request, PermissionRegistry $registry)
    {
        // Cette adresse n'a qu'un consommateur : le rafraichissement AJAX de la
        // page Personnel, qui demande du JSON. Un humain qui la tape recevait
        // un fragment de cartes sans mise en page.
        if (! $request->expectsJson()) {
            return redirect()->route('esbtp.personnel.unified.index');
        }

        $customRoles = $this->customRolesQuery()
            ->withCount('users')
            ->with('permissions:id,name')
            ->get()
            ->map(function (Role $role) use ($registry) {
                $meta = $registry->roleMeta($role->name) ?? [];
                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'label' => $meta['label'] ?? $role->name,
                    'icon' => $meta['icon'] ?? 'fa-user-tag',
                    'description' => $meta['description'] ?? '',
                    'users_count' => $role->users_count,
                    'permissions_count' => $role->permissions->count(),
                    'permissions' => $role->permissions->pluck('name')->all(),
                ];
            });

        return response()->json([
            'success' => true,
            'roles' => $customRoles,
        ]);
    }

    /**
     * Retourne le HTML du modal de création (chargé en AJAX).
     */
    public function create(PermissionRegistry $registry)
    {
        $grantablePermissions = $this->grantablePermissionsForActor($registry);

        return view('esbtp.custom-roles._create-modal', [
            'grantablePermissions' => $grantablePermissions,
        ]);
    }

    /**
     * Crée un rôle custom + sync permissions.
     */
    public function store(Request $request, PermissionRegistry $registry)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-z][a-z0-9_]*$/',  // snake_case ASCII, commence par lettre
                Rule::unique('roles', 'name'),
            ],
            'label_fr' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:64', Rule::in(self::ALLOWED_ICONS)],
            'description' => ['nullable', 'string', 'max:1000'],
            'mobile_profile' => ['nullable', 'string', Rule::in(array_merge(MobileProfileResolver::PROFILS_DECLARABLES, ['']))],
            'permissions' => ['array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ], [
            'name.regex' => 'Le nom interne doit être en snake_case (ex: agent_inscriptions).',
            'name.unique' => 'Un rôle avec ce nom existe déjà.',
            'label_fr.required' => 'Le label affiché à l\'utilisateur est obligatoire.',
            'icon.in' => 'Cette icône n\'est pas autorisée. Choisissez parmi les suggestions.',
            'mobile_profile.in' => 'Ce profil mobile n\'existe pas.',
        ]);

        // Garde-fou : empêcher la création d'un rôle réservé
        $reservedNames = array_keys(config('permissions.roles', []));
        if (in_array($validated['name'], $reservedNames, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Ce nom est réservé à un rôle système.',
            ], 422);
        }

        $requestedPerms = $this->normalizePermissionsList($validated['permissions'] ?? []);
        $requestedPerms = $this->applyPermissionDependencies($requestedPerms);
        if ($denial = $this->denyIfPermissionsNotGrantable($requestedPerms, $registry)) {
            return $denial;
        }

        return $this->runMutation($registry, 'la création', function () use ($validated, $requestedPerms) {
            $role = new Role();
            $role->name = $validated['name'];
            $role->guard_name = config('auth.defaults.guard', 'web');
            $role->label_fr = $validated['label_fr'];
            $role->icon = $this->normalizeIcon($validated['icon'] ?? null);
            $role->description = $validated['description'] ?? null;
            $role->mobile_profile = $this->normalizeMobileProfile($validated['mobile_profile'] ?? null);
            $role->is_custom = true;
            $role->created_by_user_id = Auth::id();
            $role->save();

            if (! empty($requestedPerms)) {
                $role->syncPermissions($requestedPerms);
            }

            return [
                'success' => true,
                'message' => "Rôle « {$validated['label_fr']} » créé avec succès.",
                'role' => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'label' => $role->label_fr,
                    'icon' => $role->icon,
                    'description' => $role->description,
                    'mobile_profile' => $role->mobile_profile,
                ],
            ];
        });
    }

    /**
     * Retourne le HTML du modal d'édition (chargé en AJAX).
     */
    public function edit(string $role, PermissionRegistry $registry)
    {
        $roleModel = $this->roleByName($role);

        if (! ($roleModel->is_custom ?? false)) {
            abort(403, 'Les rôles système ne peuvent pas être modifiés ici.');
        }

        $grantablePermissions = $this->grantablePermissionsForActor($registry);
        $assignedPermissions = $grantablePermissions->flatten(1)->pluck('name')
            ->intersect($roleModel->permissions->pluck('name'))->values()->all();

        return view('esbtp.custom-roles._edit-modal', [
            'role' => $roleModel,
            'grantablePermissions' => $grantablePermissions,
            'assignedPermissions' => $assignedPermissions,
        ]);
    }

    /**
     * Met à jour un rôle custom.
     */
    public function update(Request $request, string $role, PermissionRegistry $registry)
    {
        $roleModel = $this->roleByName($role);

        if (! ($roleModel->is_custom ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Les rôles système ne peuvent pas être modifiés ici.',
            ], 403);
        }

        $validated = $request->validate([
            'label_fr' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:64', Rule::in(self::ALLOWED_ICONS)],
            'description' => ['nullable', 'string', 'max:1000'],
            'mobile_profile' => ['nullable', 'string', Rule::in(array_merge(MobileProfileResolver::PROFILS_DECLARABLES, ['']))],
            'permissions' => ['array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ], [
            'label_fr.required' => 'Le label affiché à l\'utilisateur est obligatoire.',
            'icon.in' => 'Cette icône n\'est pas autorisée. Choisissez parmi les suggestions.',
            'mobile_profile.in' => 'Ce profil mobile n\'existe pas.',
        ]);

        return $this->updateEditableRole($roleModel, $validated, $registry);
    }

    /**
     * Modal d'édition d'un rôle standard (système éditable).
     *
     * Ne permet pas de changer le `name` interne. Permet d'override :
     * - label_fr, icon, description (DB metadata, fallback registry config)
     * - permissions assignées (sync, avec garde-fou grantable)
     */
    public function editStandard(string $role, PermissionRegistry $registry)
    {
        if (! in_array($role, self::EDITABLE_STANDARD_ROLES, true)) {
            abort(403, 'Ce rôle système n\'est pas éditable depuis cette page. Contactez le Service Technique.');
        }

        $roleModel = $this->roleByName($role);
        $configMeta = config('permissions.roles', [])[$role] ?? [];

        $grantablePermissions = $this->grantablePermissionsForActor($registry);
        $assignedPermissions = $grantablePermissions->flatten(1)->pluck('name')
            ->intersect($roleModel->permissions->pluck('name'))->values()->all();

        return view('esbtp.custom-roles._edit-standard-modal', [
            'role' => $roleModel,
            'configMeta' => $configMeta,
            'grantablePermissions' => $grantablePermissions,
            'assignedPermissions' => $assignedPermissions,
        ]);
    }

    /**
     * Met à jour un rôle standard (label_fr/icon/description en DB + permissions).
     */
    public function updateStandard(Request $request, string $role, PermissionRegistry $registry)
    {
        if (! in_array($role, self::EDITABLE_STANDARD_ROLES, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Ce rôle système n\'est pas éditable depuis cette page. Contactez le Service Technique.',
            ], 403);
        }

        $roleModel = $this->roleByName($role);

        $validated = $request->validate([
            'label_fr' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:64', Rule::in(self::ALLOWED_ICONS)],
            'description' => ['nullable', 'string', 'max:1000'],
            'permissions' => ['array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ], [
            'label_fr.required' => 'Le label affiché à l\'utilisateur est obligatoire.',
            'icon.in' => 'Cette icône n\'est pas autorisée. Choisissez parmi les suggestions.',
        ]);

        return $this->updateEditableRole($roleModel, $validated, $registry);
    }

    /** Une case absente ne vaut retrait que si le gestionnaire pouvait la cocher. */
    private function updateEditableRole(Role $role, array $validated, PermissionRegistry $registry)
    {
        return $this->runMutation($registry, 'la mise à jour', function () use ($role, $validated, $registry) {
            $role = Role::whereKey($role->id)->lockForUpdate()->firstOrFail();
            $editable = $this->grantablePermissionsForActor($registry)->flatten(1)->pluck('id', 'name')->all();
            $existing = $role->permissions()->pluck('permissions.id', 'permissions.name')->all();
            $submitted = $validated['permissions'] ?? [];
            $requested = $this->applyPermissionDependencies($submitted);
            // Une dépendance déjà présente peut être conservée, jamais ajoutée hors périmètre.
            $check = array_merge($submitted, array_diff($requested, array_keys($existing)));
            if ($denial = $this->denyForbiddenPermissions(array_diff($check, array_keys($editable)))) {
                return $denial;
            }

            $role->label_fr = $validated['label_fr'];
            $role->icon = $this->normalizeIcon($validated['icon'] ?? null);
            $role->description = $validated['description'] ?? null;
            if ($role->is_custom) {
                $role->mobile_profile = $this->normalizeMobileProfile($validated['mobile_profile'] ?? null);
            }
            $role->save();

            $hidden = array_keys(array_diff_key($existing, $editable));
            $required = array_intersect(array_keys($existing), $this->applyPermissionDependencies($hidden));
            $requested = array_merge($requested, $required);
            $wanted = array_values(array_intersect_key($editable, array_flip($requested)));
            $remove = array_diff(array_intersect($existing, $editable), $wanted);
            $add = array_diff($wanted, $existing);
            if ($remove) {
                $role->permissions()->detach($remove);
            }
            if ($add) {
                $role->permissions()->attach($add);
            }

            return [
                'success' => true,
                'message' => "Rôle « {$validated['label_fr']} » mis à jour.",
            ];
        });
    }

    /**
     * Supprime un rôle custom (refusé si des utilisateurs y sont attachés).
     */
    public function destroy(string $role, PermissionRegistry $registry)
    {
        $roleModel = $this->roleByName($role);

        if (! ($roleModel->is_custom ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Les rôles système ne peuvent pas être supprimés.',
            ], 403);
        }

        $usersCount = $roleModel->users()->count();
        if ($usersCount > 0) {
            return response()->json([
                'success' => false,
                'message' => "Ce rôle est attribué à {$usersCount} utilisateur(s). Détachez-les d'abord avant de supprimer.",
                'users_count' => $usersCount,
            ], 422);
        }

        return $this->runMutation($registry, 'la suppression', function () use ($roleModel) {
            $label = $roleModel->label_fr ?? $roleModel->name;
            $roleModel->syncPermissions([]);
            $roleModel->delete();

            return [
                'success' => true,
                'message' => "Rôle « {$label} » supprimé.",
            ];
        });
    }

    /**
     * Retourne le HTML du modal d'assignation users (chargé en AJAX).
     */
    public function assignUsersForm(string $role, PermissionRegistry $registry)
    {
        $roleModel = $this->roleByName($role);

        if (! ($roleModel->is_custom ?? false)) {
            abort(403, 'L\'assignation se fait via les outils dédiés pour les rôles système.');
        }

        $assignableUsers = $this->assignableUsersQuery($roleModel, $registry)
            ->with(['roles:id,name,label_fr'])
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $currentUserIds = $assignableUsers->filter(fn (User $user) => $user->roles->contains($roleModel))
            ->modelKeys();

        return view('esbtp.custom-roles._assign-users-modal', [
            'role' => $roleModel,
            'assignableUsers' => $assignableUsers,
            'currentUserIds' => $currentUserIds,
        ]);
    }

    /**
     * Synchronise les utilisateurs assignés à un rôle custom.
     */
    public function assignUsers(Request $request, string $role, PermissionRegistry $registry)
    {
        $roleModel = $this->roleByName($role);

        if (! ($roleModel->is_custom ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Action non autorisée pour les rôles système.',
            ], 403);
        }

        $validated = $request->validate([
            'user_ids' => ['array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $requestedUserIds = collect($validated['user_ids'] ?? [])->unique()->values()->all();

        return $this->runMutation($registry, "l'affectation", function () use ($roleModel, $requestedUserIds, $registry) {
            $roleModel = Role::whereKey($roleModel->id)->where('is_custom', true)->lockForUpdate()->firstOrFail();
            $currentIds = $roleModel->users()->pluck('users.id')->all();
            $editableIds = $this->assignableUsersQuery($roleModel, $registry)
                ->whereIn('users.id', array_merge($requestedUserIds, $currentIds))
                ->orderBy('users.id')->lockForUpdate()->pluck('users.id')->all();
            if (array_diff($requestedUserIds, $editableIds)) {
                return $this->membershipDenied();
            }

            // Une omission ne retire que les comptes présents dans le sélecteur.
            $toAttach = array_diff($requestedUserIds, $currentIds);
            $toDetach = array_diff(array_intersect($currentIds, $editableIds), $requestedUserIds);
            if (($toAttach || $toDetach) && ! $this->canChangeMembership($roleModel)) {
                return $this->membershipDenied();
            }
            if ($toAttach) {
                $roleModel->users()->attach($toAttach);
            }
            if (! empty($toDetach)) {
                $roleModel->users()->detach($toDetach);
            }

            return [
                'success' => true,
                'message' => 'Affectations mises à jour.',
                'attached' => count($toAttach),
                'detached' => count($toDetach),
            ];
        });
    }

    /**
     * Détache un seul user d'un rôle custom (action ligne).
     */
    public function detachUser(string $role, int $user, PermissionRegistry $registry)
    {
        $roleModel = $this->roleByName($role);

        if (! ($roleModel->is_custom ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Action non autorisée pour les rôles système.',
            ], 403);
        }

        return $this->runMutation($registry, 'le détachement', function () use ($user, $roleModel, $registry) {
            $roleModel = Role::whereKey($roleModel->id)->where('is_custom', true)->lockForUpdate()->firstOrFail();
            $userModel = $this->assignableUsersQuery($roleModel, $registry)
                ->whereKey($user)->whereHas('roles', fn ($query) => $query->whereKey($roleModel->id))
                ->lockForUpdate()->first();
            if (! $userModel || ! $this->canChangeMembership($roleModel)) {
                return $this->membershipDenied();
            }
            $userModel->removeRole($roleModel);

            return [
                'success' => true,
                'message' => "{$userModel->name} détaché du rôle.",
            ];
        });
    }

    // ─────────────── Helpers privés ───────────────

    private function roleByName(string $name): Role
    {
        return Role::where('guard_name', config('auth.defaults.guard', 'web'))->where('name', $name)->firstOrFail();
    }

    /**
     * Query builder pour les rôles custom uniquement (is_custom = true).
     */
    private function customRolesQuery()
    {
        return Role::where('guard_name', config('auth.defaults.guard', 'web'))->where('is_custom', true)->orderBy('label_fr')->orderBy('name');
    }

    /**
     * Normalise un tableau brut de noms de permission : déduplique + valeurs réindexées.
     *
     * @param  array<int, string>  $perms
     * @return array<int, string>
     */
    private function normalizePermissionsList(array $perms): array
    {
        return collect($perms)->unique()->values()->all();
    }

    /**
     * Garde les permissions dependantes coherentes dans les roles editables.
     *
     * @param  array<int, string>  $perms
     * @return array<int, string>
     */
    private function applyPermissionDependencies(array $perms): array
    {
        $set = collect($perms);

        if ($set->contains('personnel.manage') && ! $set->contains('personnel.view')) {
            $set->push('personnel.view');
        }

        foreach (['teachers', 'coordinateurs', 'secretaires', 'comptables', 'caissiers'] as $scope) {
            $view = $scope.'.view';
            foreach (['create', 'edit', 'delete'] as $action) {
                if ($set->contains($scope.'.'.$action) && ! $set->contains($view)) {
                    $set->push($view);
                }
            }
        }

        return $set->unique()->values()->all();
    }

    /**
     * Vérifie que toutes les permissions demandées sont accordables par l'acteur courant.
     * Retourne une JsonResponse 403 listant les refusées si KO, ou null si OK.
     *
     * @param  array<int, string>  $requestedPerms
     */
    private function denyIfPermissionsNotGrantable(array $requestedPerms, PermissionRegistry $registry): ?\Illuminate\Http\JsonResponse
    {
        $allowedPerms = $this->grantablePermissionsForActor($registry)
            ->flatten(1)
            ->pluck('name')
            ->all();

        return $this->denyForbiddenPermissions(array_diff($requestedPerms, $allowedPerms));
    }

    private function denyForbiddenPermissions(array $forbidden): ?\Illuminate\Http\JsonResponse
    {
        if (empty($forbidden)) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Vous ne pouvez accorder que des permissions que vous possédez. Refusées : ' . implode(', ', $forbidden),
            'forbidden' => array_values($forbidden),
        ], 403);
    }

    /**
     * Exécute une mutation DB dans une transaction + invalide les caches Spatie + registry.
     * Retourne la JsonResponse construite à partir du payload renvoyé par le callback,
     * ou une JsonResponse 500 en cas d'exception (rollback automatique).
     *
     * @param  string  $action  Nom de l'action en français (ex: "la création"), utilisé dans le message d'erreur.
     * @param  callable  $callback  Closure qui retourne un refus JSON ou un array<string, mixed> à JSONifier.
     */
    private function runMutation(PermissionRegistry $registry, string $action, callable $callback): \Illuminate\Http\JsonResponse
    {
        DB::beginTransaction();
        try {
            $payload = $callback();
            if ($payload instanceof \Illuminate\Http\JsonResponse) {
                DB::rollBack();

                return $payload;
            }
            DB::commit();

            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $registry->clearCache();

            return response()->json($payload);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => "Erreur lors de {$action} : " . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Permissions que l'acteur peut accorder à un nouveau rôle.
     * - superAdmin → toutes les permissions du catalogue, y compris les habilitations explicites
     * - autre → uniquement celles qu'il possède
     *
     * Retourne un Collection groupée par "group" du registry.
     */
    private function grantablePermissionsForActor(PermissionRegistry $registry)
    {
        $actor = Auth::user();
        $registryPerms = $registry->all();

        // Toutes les permissions DB (pour avoir id + name)
        $dbPerms = Permission::query()->where('guard_name', config('auth.defaults.guard', 'web'))->orderBy('name')->get(['id', 'name']);

        $grantable = $dbPerms->filter(fn (Permission $p) => $registryPerms->has($p->name)
            && $this->peutDeleguer($actor, $p->name));

        // Grouper par "group" du registry et trier
        $grouped = $grantable
            ->map(function (Permission $p) use ($registryPerms) {
                $meta = $registryPerms[$p->name] ?? [];
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'label' => $meta['label'] ?? $p->name,
                    'group' => $meta['group'] ?? 'Autres',
                    'icon' => $meta['icon'] ?? 'fa-key',
                ];
            })
            ->groupBy('group');

        $groupOrder = [
            'Tableau de bord', 'Administration', 'Étudiants', 'Inscriptions',
            'Académique', 'Notes & Évaluations', 'Bulletins', 'Présences',
            'Planning', 'Paiements', 'Frais', 'Comptabilité', 'Personnel',
            'Communication', 'Rapports', 'Résultats', 'Identité',
            'Modules', 'Sécurité', 'Système', 'Autres',
        ];

        $sorted = collect();
        foreach ($groupOrder as $group) {
            if ($grouped->has($group)) {
                $sorted->put($group, $grouped[$group]->sortBy('label')->values());
            }
        }
        foreach ($grouped as $group => $items) {
            if (! $sorted->has($group)) {
                $sorted->put($group, $items->sortBy('label')->values());
            }
        }

        return $sorted;
    }

    /** Le rôle édité ne suffit pas à lui seul à rendre un compte administrable. */
    private function assignableUsersQuery(Role $role, PermissionRegistry $registry): Builder
    {
        $actor = Auth::user();
        $manageable = app(UserManagementService::class)->manageableRolesFor($actor);
        $allowedIds = Role::where('guard_name', $role->guard_name)->pluck('name', 'id')
            ->filter(fn ($name) => in_array($registry->canonicalizeRole($name), $manageable, true))
            ->keys()->all();

        return User::query()->where('is_active', true)->where('users.id', '!=', $actor->id)
            ->whereHas('roles', fn ($query) => $query->whereIn('roles.id', $allowedIds))
            ->whereDoesntHave('roles', fn ($query) => $query->whereNotIn('roles.id', [...$allowedIds, $role->id]));
    }

    // Administrer les trois cases de caisse ne donne pas le droit de les utiliser.
    private function peutDeleguer(User $actor, string $permission): bool
    {
        return (in_array($permission, PermissionRegistry::CAISSE_EXPLICITE, true) && $actor->hasRole('superAdmin'))
            || $actor->can($permission);
    }

    private function canChangeMembership(Role $role): bool
    {
        $actor = Auth::user();

        return $role->permissions()->pluck('permissions.name')->every(fn ($name) => $this->peutDeleguer($actor, $name));
    }

    private function membershipDenied(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Vous ne pouvez pas modifier ces affectations. Vérifiez les comptes et les droits du rôle.',
        ], 403);
    }
}
