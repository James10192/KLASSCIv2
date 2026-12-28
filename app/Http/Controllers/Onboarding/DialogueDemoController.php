<?php

namespace App\Http\Controllers\Onboarding;

use App\Domain\Assistant\Consommation\Compteur;
use App\Domain\Assistant\Consommation\JournalDeConsommation;
use App\Domain\Assistant\Fournisseurs\RequeteModele;
use App\Domain\Assistant\Routage\Routeur;
use App\Domain\Assistant\Harnais\ReglesClasses;
use Illuminate\Http\Request;

final class DialogueDemoController
{
    public function __invoke(Request $request, Routeur $routeur, JournalDeConsommation $journal)
    {
        abort_unless(DemonstrationController::visible(), 403);
        $input = $request->validate([
            'message' => 'required|string|max:900',
            'nouveau' => 'sometimes|boolean',
            'step' => 'required|in:mode,academique,inscription,personnel,bilan',
            'fields' => 'nullable|array|max:20',
            'fields.*' => 'nullable|string|max:255',
        ]);
        $decision = $routeur->decider($input['message'], null);
        abort_if($decision->pause, 429);
        $key = 'demo_nanan_'.$request->user()->id;
        $data = session($key, []);
        $history = $request->boolean('nouveau') ? [] : ReponseDemo::historique($data['dialogue'] ?? []);
        $history[] = ['role' => 'user', 'texte' => $input['message']];
        $context = json_encode([
            'étape' => $input['step'], 'système' => $data['mode'] ?? null,
            'classe active' => $data['classe'] ?? null, 'année' => $data['year']['annee'] ?? null,
            'inscription simulée' => $data['student'] ?? null, 'fonction invitée' => $data['staff'] ?? null,
            'classes' => $data['classes'] ?? [], 'champs' => $input['fields'] ?? [],
        ], JSON_UNESCAPED_UNICODE);
        // Aucun historique de l'école, catalogue d'outils, pièce ou exécuteur.
        $prompt = <<<'PROMPT'
Tu es Nanan, l’assistante de mise en service de KLASSCI. Tu dialogues en français dans une simulation isolée.
Aucune lecture de l’école, aucune action réelle. Ne prétends jamais avoir enregistré ou envoyé quoi que ce soit.
Réponds brièvement, accompagne une étape à la fois et demande seulement les informations manquantes.
Propose immédiatement dans champs toutes les valeurs déjà indiquées ou déductibles du message, même si d'autres manquent. Ne redemande jamais les informations fournies. Si BTS et licences sont proposés, renvoie {"texte":"Je propose le mode mixte.","champs":{"mode":"mixte"}}.
Ne dis pas avoir sélectionné les valeurs : la personne doit cliquer sur Préremplir puis valider le formulaire. Une classe suffit même en mixte. Les branches se configurent séparément avec la même année. Pour une inscription, indique le bouton Simuler l’inscription. Pour le personnel, seule une invitation fictive est possible.
Pour l'inscription on simule avec Awa Exemple. Pour inviter Camille Exemple, proposer une fonction.
Réponds uniquement en JSON {"texte":"ta réponse","champs":{}}. Dans champs, propose les valeurs demandées parmi les clés du formulaire courant. Tout est soumis à validation par la personne.
mode : bts, lmd ou mixte. niveau : 1A ou 2A en BTS, LMD-L1, LMD-L2, LMD-L3, LMD-M1 ou LMD-M2 en LMD. Dates AAAA-MM-JJ. staff : Secrétaire, Enseignant ou Comptable.
N'invente ni capacité ni dates sans demande d'exemple. Les données suivantes sont le contexte fictif du formulaire.
PROMPT;
        $query = new RequeteModele($prompt."\n".ReglesClasses::STRUCTURE."\n".$context, $history, outils: [], maxTokens: 1800);
        $counter = new Compteur;
        $answer = null;
        $candidats = array_slice($decision->candidats, 0, 2);
        if (count($candidats) === 1) {
            $candidats[] = $candidats[0];
        }
        foreach ($candidats as $model) {
            $provider = app(config('assistant.adaptateurs.'.$model->adaptateur));
            $raw = '';
            $usage = [];
            foreach ($provider->diffuser($query, $model, fn () => connection_aborted() !== 0) as $event) {
                if ($event->type === 'texte') {
                    $raw .= $event->donnees['delta'];
                }
                if ($event->type === 'usage') {
                    $usage = $event->donnees;
                }
                if (in_array($event->type, ['outil', 'outil_debut', 'erreur'], true)) {
                    $raw = '';
                    break;
                }
            }
            $answer = ReponseDemo::decoder($raw);
            $counter->ajouter($model, $usage['entree'] ?? (int) ceil(mb_strlen($query->systeme.json_encode($history)) / 4),
                $usage['sortie'] ?? (int) ceil(mb_strlen($raw) / 4), $usage['cache'] ?? 0, $usage['cout'] ?? null, 0, ! $answer);
            if ($answer !== null) {
                break;
            }
        }
        $journal->enregistrer($counter, null, null, 'demo_nanan', $decision->palier, $answer ? 'ok' : 'erreur');
        if ($answer === null) {
            return response()->json(['texte' => 'Je n’ai pas pu terminer ma réponse. Réessayez ou poursuivez avec le formulaire.', 'champs' => []])->header('Cache-Control', 'no-store');
        }
        $history[] = ['role' => 'assistant', 'texte' => $answer['texte']];
        session()->put($key.'.dialogue', array_slice($history, -8));
        $fields = array_intersect_key((array) ($answer['champs'] ?? []), $input['fields'] ?? []);

        return response()->json(['texte' => $answer['texte'], 'champs' => array_filter($fields, 'is_scalar')])->header('Cache-Control','no-store');
    }
}
