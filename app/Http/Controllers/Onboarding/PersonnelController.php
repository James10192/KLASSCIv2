<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Rules\MotDePasseNonGenerique;
use App\Services\Personnel\CreationPersonnel;
use App\Services\Personnel\InvitationsPersonnel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final class PersonnelController extends Controller
{
    public function creer(Request $request, CreationPersonnel $creation)
    {
        $resultat = $creation->creer($request->user(), $request->only(CreationPersonnel::CHAMPS));

        return redirect()->route('onboarding.index', ['step' => 'personnel'])
            ->with($resultat['envoyee'] ? 'success' : 'warning', $resultat['envoyee']
                ? 'Compte créé. L’invitation a été transmise au service de messagerie.'
                : 'Compte créé. L’envoi a échoué. Renvoyez l’invitation ci-dessous.');
    }

    public function brouillon(Request $request, CreationPersonnel $creation)
    {
        abort_unless($creation->ouvert($request->user()), 403);

        return response()->json($creation->brouillon($request->user()))->header('Cache-Control', 'private, no-store');
    }

    public function attente(Request $request, CreationPersonnel $creation, InvitationsPersonnel $service)
    {
        abort_unless($creation->ouvert($request->user()), 403);
        $fonctions = $creation->fonctions($request->user());
        $invitations = $service->enAttente($request->user(), $fonctions)
            ->withPath(route('onboarding.index'))->appends('step', 'personnel');

        return response()->view('onboarding.invitations-personnel', compact('fonctions', 'invitations'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function renvoyer(Request $request, int $invitation, CreationPersonnel $creation, InvitationsPersonnel $invitations)
    {
        $acteur = $request->user();
        $fonction = $invitations->fonction($invitation, $acteur);
        abort_unless($fonction && isset($creation->fonctions($acteur, $fonction)[$fonction]), 403);
        $envoyee = $invitations->envoyer($invitation, $acteur, $creation->ecole());

        return back()->with($envoyee ? 'success' : 'warning', $envoyee
            ? 'Nouvelle invitation transmise. Le lien précédent a expiré.'
            : 'Invitation non transmise. Vérifiez la fiche et la messagerie de l’établissement.');
    }

    public function formulaireActivation()
    {
        return $this->pageActivation();
    }

    public function activer(Request $request, InvitationsPersonnel $invitations)
    {
        try {
            // Sans redirection de validation : aucun jeton ou mot de passe en session.
            $donnees = Validator::make($request->only('invitation', 'password', 'password_confirmation'), [
                'invitation' => ['required', 'string', 'size:64', 'alpha_num'],
                'password' => ['required', 'string', 'max:72', 'confirmed', new MotDePasseNonGenerique, Password::min(8)->letters()->numbers()],
            ], [
                'invitation.*' => 'Ouvrez le lien complet du dernier courriel d’invitation.',
                'password.confirmed' => 'Les deux mots de passe doivent être identiques.',
            ])->validate();
            $invitations->activer($donnees['invitation'], $donnees['password']);
        } catch (ValidationException $erreur) {
            return $this->pageActivation([
                'message' => $erreur->validator->errors()->first(),
                'invitation' => isset($erreur->errors()['invitation']) ? '' : $request->input('invitation'),
            ], 422);
        }

        return $this->pageActivation(['active' => true]);
    }

    private function pageActivation(array $valeurs = [], int $statut = 200)
    {
        return response()->view('onboarding.activation-personnel', $valeurs, $statut)
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
