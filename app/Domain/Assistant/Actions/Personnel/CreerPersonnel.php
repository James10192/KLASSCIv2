<?php

namespace App\Domain\Assistant\Actions\Personnel;

use App\Domain\Assistant\Actions\ActionAgent;
use App\Domain\Assistant\Actions\Proposition;
use App\Domain\Assistant\Actions\PropositionPerimee;
use App\Enums\TeacherRegime;
use App\Models\User;
use App\Services\Personnel\CreationPersonnel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Exception bornée à la création d'un seul compte métier pendant la mise en route. */
final class CreerPersonnel extends ActionAgent
{
    public function __construct(private CreationPersonnel $creation) {}

    public function cle(): string
    {
        return 'creation_personnel';
    }

    public function isAvailableFor($user): bool
    {
        return $user instanceof User && parent::isAvailableFor($user) && $this->creation->ouvert($user);
    }

    public function description(): string
    {
        return 'PROPOSE un seul compte du personnel, sur demande explicite, avec sa fonction et son e-mail. '
            .'Appelle aussi cet outil avec les champs partiels pour préparer le formulaire. '
            .'Aucun mot de passe ni droit. Attends la confirmation humaine pour créer le compte.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object', 'additionalProperties' => false,
            'properties' => [
                'fonction' => ['type' => 'string', 'enum' => CreationPersonnel::FONCTIONS],
                'nom' => ['type' => 'string', 'description' => 'Nom complet fourni par la personne.'],
                'email' => ['type' => 'string', 'description' => 'Adresse individuelle destinataire de l’invitation.'],
                'telephone' => ['type' => 'string'],
                'specialite' => ['type' => 'string', 'description' => 'Spécialité de l’enseignant.'],
                'regime' => ['type' => 'string', 'enum' => TeacherRegime::values()],
            ],
        ];
    }

    public function executeAuthorized(array $args, $user): array
    {
        $resultat = parent::executeAuthorized($args, $user);
        // Le flux SSE se termine après la fermeture de la session Laravel.
        // Seul un brouillon éphémère lié à cette session alimente le formulaire.
        if (isset($resultat['manques']) || isset($resultat['proposition'])) {
            $this->creation->memoriser($user, $args);
        }

        return $resultat;
    }

    public function preparer(array $args, $user): Proposition
    {
        $titre = 'Créer un compte du personnel';
        if (array_diff(array_keys($args), CreationPersonnel::CHAMPS)) {
            return new Proposition($titre, '', manques: ['Utilisez uniquement les champs de la fiche du personnel.']);
        }
        try {
            $fiche = $this->creation->preparer($user, $args);
        } catch (AuthorizationException) {
            return new Proposition($titre, '', manques: ['Cette fonction est indisponible pour votre compte ou votre école.']);
        } catch (ValidationException $erreur) {
            return new Proposition($titre, '', manques: $erreur->validator->errors()->all());
        }

        $champs = $fiche['champs'];
        $lignes = [
            ['Établissement', $fiche['ecole']], ['Fonction', $fiche['libelle']],
            ['Nom complet', $champs['nom']], ['E-mail', $champs['email']],
        ];
        if (! empty($champs['telephone'])) {
            $lignes[] = ['Téléphone', $champs['telephone']];
        }
        if ($champs['fonction'] === 'enseignant') {
            $lignes[] = ['Spécialité', $champs['specialite']];
            $lignes[] = ['Régime', TeacherRegime::from($champs['regime'])->label()];
        }

        return new Proposition(
            titre: $titre, resume: 'Une invitation personnelle sera envoyée après votre confirmation.',
            tableau: ['colonnes' => ['Champ', 'Valeur'], 'lignes' => $lignes],
            avertissements: ['Vérifiez l’adresse de la personne qui recevra cet accès.'],
            donnees: $champs, etat: [$fiche['ecole'], $fiche['libelle'], config('app.tenant_code')], risque: 'eleve',
        );
    }

    public function executer(Proposition $proposition, $user): array
    {
        try {
            $resultat = $this->creation->creer($user, $proposition->donnees);
        } catch (ValidationException $erreur) {
            throw new PropositionPerimee($erreur->validator->errors()->first());
        } catch (AuthorizationException) {
            throw new PropositionPerimee('Vos droits ou la mise en route ont changé.');
        } catch (Throwable) {
            // Ne jamais transmettre les paramètres SQL ou le contenu d’un mail au journal de l’assistant.
            throw new \RuntimeException('Création du compte indisponible.');
        }

        return [
            'message' => $resultat['envoyee']
                ? 'Compte créé. L’invitation a été transmise au service de messagerie.'
                : 'Compte créé. L’envoi a échoué. Renvoyez l’invitation depuis la liste de l’équipe.',
            'lien' => route('onboarding.index', ['step' => 'personnel'], false),
            'model_type' => 'invitations_personnel', 'model_id' => $resultat['id'],
        ];
    }
}
