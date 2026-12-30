<?php

namespace App\Providers;

use App\Domain\AcademicPilotage\Models\AcademicActorAssignment;
use App\Domain\AcademicPilotage\Models\GradeSheet;
use App\Domain\AcademicPilotage\Models\GradeSheetDocument;
use App\Models\ESBTPAttendance;
use App\Models\ESBTPBulletin;
use App\Models\ESBTPInscription;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPNote;
use App\Models\ESBTPParent;
use App\Models\ESBTPPaiement;
use App\Models\ESBTPSeanceCours;
use App\Models\User;
use App\Policies\AbsenceJustificationPolicy;
use App\Policies\AcademicActorAssignmentPolicy;
use App\Policies\ESBTPBulletinPolicy;
use App\Policies\ESBTPInscriptionPolicy;
use App\Policies\ESBTPMatierePolicy;
use App\Policies\ESBTPNotePolicy;
use App\Policies\ESBTPParentPolicy;
use App\Policies\ESBTPPaiementPolicy;
use App\Policies\ESBTPSeanceCoursPolicy;
use App\Policies\GradeSheetDocumentPolicy;
use App\Policies\GradeSheetPolicy;
use App\Policies\UserManagementPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Les permissions qui ouvrent la situation financiere d'un etudiant.
     * Lues par la porte `finances.etudiants.voir`, et nulle part ailleurs.
     */
    public const PERMISSIONS_FINANCES_ETUDIANTS = [
        'paiements.view',
        'paiements.create',
        'paiements.create.non_cash',
        'paiements.create.mobile_money',
        'paiements.create.prise_en_charge',
        'paiements.validate',
        'comptabilite.access',
        'comptabilite.dashboard.view',
        'comptabilite.paiements.view',
    ];

    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        ESBTPSeanceCours::class => ESBTPSeanceCoursPolicy::class,
        ESBTPMatiere::class => ESBTPMatierePolicy::class,
        ESBTPPaiement::class => ESBTPPaiementPolicy::class,
        ESBTPNote::class => ESBTPNotePolicy::class,
        ESBTPParent::class => ESBTPParentPolicy::class,
        ESBTPInscription::class => ESBTPInscriptionPolicy::class,
        ESBTPBulletin::class => ESBTPBulletinPolicy::class,
        GradeSheet::class => GradeSheetPolicy::class,
        GradeSheetDocument::class => GradeSheetDocumentPolicy::class,
        AcademicActorAssignment::class => AcademicActorAssignmentPolicy::class,
        User::class => UserManagementPolicy::class,
    ];

    /**
     * La porte d'autorisation qui retient ses réponses le temps d'une lecture
     * (voir PorteMemorisee). Liée ici, avant toute résolution : Spatie y
     * accroche son contrôle au démarrage des fournisseurs.
     */
    public function register()
    {
        $this->app->singleton(\Illuminate\Contracts\Auth\Access\Gate::class, function ($app) {
            return new \App\Support\Autorisations\PorteMemorisee(
                $app,
                fn () => call_user_func($app['auth']->userResolver())
            );
        });
    }

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        Gate::before(function ($user, $ability) {
            // Les sorties de caisse et dérogations de date exigent une
            // habilitation explicite, comme pour un profil personnalisé.
            if (in_array($ability, \App\Services\PermissionRegistry::CAISSE_EXPLICITE, true)) {
                return null;
            }

            if (! config('permissions.superadmin_gate_before', true)) {
                return null;
            }

            // Une capacité qui décrit un ÉTAT et non un droit ne se contourne
            // pas. « Annuler ma saisie » veut dire : c'est moi qui l'ai saisi,
            // il est encore en attente, et il y a moins de N minutes. Le
            // passe-droit du superAdmin rendait ces trois faits vrais pour tout
            // paiement — validé, ancien, saisi par un autre — et la suppression
            // partait sans motif, par-dessus les verrous de période. Le DROIT
            // (`paiements.cancel_own`), lui, reste couvert : la politique
            // l'interroge par `can()`, qui repasse ici.
            if (in_array($ability, ESBTPPaiementPolicy::CAPACITES_D_ETAT, true)) {
                return null;
            }

            return $user && $user->hasRole('superAdmin') ? true : null;
        });

        Gate::after(function ($user, $ability, $result) {
            if ($result === true || ! $user) {
                return $result === true ? true : null;
            }

            if (app(\App\Services\ScolariteClerkCapabilities::class)->grants($user, $ability)) {
                return true;
            }

            // Une permission ouverte pour un temps limite (/esbtp/acces-temporaires).
            // Elle tombe d'elle-meme a son echeance : c'est la date qui le decide.
            return app(\App\Domain\Permissions\AccesTemporaires::class)->detient($user, $ability) ?: null;
        });

        // Peut-on montrer a cet utilisateur ce qu'un etudiant a paye, ce qu'il
        // doit, ou le detail de ses versements ?
        //
        // Une seule porte pour toute l'application : fiche etudiant, listes,
        // reinscription, exports. Avant elle, chaque ecran decidait seul, et la
        // plupart ne decidaient rien — un directeur des etudes, sans aucune
        // permission financiere, lisait les soldes de toute l'ecole sur la fiche
        // etudiant alors que /esbtp/paiements lui repondait 403.
        //
        // La liste reprend les permissions qu'une ecole coche pour un profil
        // financier. Encaisser (`paiements.create`, et sa variante mobile
        // money) et valider un paiement en font partie : on ne fait ni l'un ni
        // l'autre sans voir le montant et ce qui reste du. `frais.view` n'en
        // fait pas partie : il ouvre le bareme, pas la situation d'un etudiant.
        Gate::define(
            'finances.etudiants.voir',
            static fn ($utilisateur) => $utilisateur->hasAnyPermission(self::PERMISSIONS_FINANCES_ETUDIANTS)
                || app(\App\Domain\Permissions\AccesTemporaires::class)
                    ->detientUneDe($utilisateur, self::PERMISSIONS_FINANCES_ETUDIANTS)
        );

        // Peut-on EMMENER cet utilisateur au formulaire d'inscription, ou lui
        // en montrer le lien ?
        //
        // Un Gate, et non un helper appele des deux cotes, parce que la vue
        // demandait deja `@can('inscriptions.create')` : une permission seule,
        // alors que la route exige aussi l'une des permissions d'identite. Un
        // agent d'inscription taille sur mesure par une ecole — ce que le
        // produit encourage — voyait donc le bouton « Creer l'inscription » et
        // recevait un 403 en cliquant. Le contrôleur avait été corrigé, la vue
        // non : la moitié posée rassurait sans protéger.
        Gate::define(
            'inscriptions.ouvrir-formulaire',
            static fn ($utilisateur) => \App\Support\PorteDeRoute::ouverte('esbtp.inscriptions.create', $utilisateur)
        );

        // Mêmes portes, pour le menu latéral. Deux entrées y montraient un lien
        // qui répond 403, parce que la barre connaissait une autre permission que
        // la page.
        //
        // Ces deux routes tiennent leur garde d'endroits DIFFÉRENTS :
        // `seances-cours` n'en a aucune en propre et hérite de celle de son
        // groupe ; `planning-general` cumule celle de son groupe, la sienne, et
        // celle que son contrôleur pose dans son constructeur. Trois clauses, à
        // satisfaire toutes.
        //
        // Recopier l'une ou l'autre dans la vue ne marchait déjà pas le jour même
        // — la copie de « Planning Général » ne reprenait pas celle de son groupe.
        // (Compter ce qu'elle reprenait serait plus long qu'utile : la vue posait
        // aussi une permission que la route n'exige pas. Ce qui décide, c'est la
        // clause manquante.)
        // `gatherMiddleware()` les ramasse toutes, groupe, route et contrôleur, et
        // la conjonction est déjà traitée ici.
        foreach ([
            'esbtp.seances-cours.index',
            'esbtp.planning-general.index',
            // Encaisser : la route accepte trois permissions (tous modes, hors
            // espèces, mobile money). Le menu, le bouton flottant et les
            // tableaux de bord ne testaient que la première, et le comptable
            // « hors espèces » ne trouvait plus l'écran.
            'esbtp.paiements.create',
        ] as $porte) {
            Gate::define(
                "porte:{$porte}",
                static fn ($utilisateur) => \App\Support\PorteDeRoute::ouverte($porte, $utilisateur)
            );
        }

        // `users.manage` : exposé en Gate explicite pour éviter toute ambiguïté
        // entre les routes qui consomment Gate::* et le résolveur Spatie.
        Gate::define('users.manage', function ($user) {
            return $user && $user->hasPermissionTo('users.manage');
        });

        // W5 : workflow justification d'absence (3 abilities sur ESBTPAttendance).
        // ESBTPAttendance n'a pas de Policy dédiée (CRUD vit ailleurs), donc on
        // route ces abilities explicitement vers AbsenceJustificationPolicy.
        Gate::define('submit', function ($user, ESBTPAttendance $absence) {
            return app(AbsenceJustificationPolicy::class)->submit($user, $absence);
        });
        Gate::define('process', function ($user, ESBTPAttendance $absence) {
            return app(AbsenceJustificationPolicy::class)->process($user, $absence);
        });
        Gate::define('viewDocument', function ($user, ESBTPAttendance $absence) {
            return app(AbsenceJustificationPolicy::class)->viewDocument($user, $absence);
        });

        // Lot 5 : la matrice "qui peut gérer qui" et l'assignation de rôle
        // passent par UserManagementPolicy. Les anciens Gate::define
        // 'manage-user' / 'assign-role' ont été retirés (jamais appelés).
    }
}
