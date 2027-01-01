@php
    $modesSortie = collect(\App\Enums\ModePaiement::cases())
        ->filter(fn ($mode) => $mode->estSaisissable() && ! $mode->estPriseEnCharge())
        ->mapWithKeys(fn ($mode) => [$mode->value => $mode->label()])->all();
@endphp
<div id="rbt-historique">
    @foreach($inscription->paiements as $piece)
        @if($piece->isAvoir() && $piece->status === 'validé' && isset($piece->metadata['decharge']))
            <a href="{{ route('esbtp.paiements.avoir.pdf', $piece) }}" target="_blank" rel="noopener"
               class="btn btn-outline-primary mb-2">
                <i class="fas fa-file-pdf me-1"></i> Décharge {{ $piece->numero_avoir }} · {{ number_format($piece->montant, 0, ',', ' ') }} FCFA
            </a>
        @endif
    @endforeach
</div>
<dialog id="rbt-piece" class="rbt-piece" aria-labelledby="rbt-titre"
        x-data="dialogueRemboursement()" x-on:ouvrir-remboursement.window="ouvrir($event.detail)"
        x-on:cancel="if (envoi) $event.preventDefault()" x-on:close="requete?.abort()">
    <form method="POST" x-on:submit.prevent="soumettre" action="{{ route('esbtp.inscriptions.remboursements.store', $inscription) }}">
        @csrf
        <header class="rbt-titre">
            <h2 id="rbt-titre">Effectuer un remboursement</h2>
            <button class="btn" type="button" x-on:click="$root.close()" :disabled="envoi" aria-label="Fermer">×</button>
        </header>
        <div class="rbt-corps">
            <p class="mb-0"><strong>{{ $inscription->etudiant->nom.' '.$inscription->etudiant->prenoms }}</strong> · <span x-text="frais"></span></p>
            <p role="status" x-show="chargement">Vérification du trop-perçu…</p>
            <div class="rbt-erreur" x-show="erreur" x-text="erreur" role="alert" tabindex="-1"></div>
            <div x-show="!chargement && recus.length && !piece" x-cloak>
                <p class="rbt-solde">Maximum remboursable <strong x-text="argent(plafond)"></strong></p>
                <details class="mb-3" x-show="calcul && calcul.excedent_frais > plafond">
                    <summary>Pourquoi ce plafond ?</summary>
                    <div>Excédent sur ce frais · <span x-text="argent(calcul?.excedent_frais)"></span></div>
                    <div>Crédit après les frais de l’année · <span x-text="argent(calcul?.credit_annuel)"></span></div>
                    <div>Autres années hors reports · <span x-text="argent(calcul?.autres_annees)"></span></div>
                    <div>Reliquats encore dus · <span x-text="argent(calcul?.reliquats)"></span></div>
                </details>
                <div x-show="!confirmer">
                    <input type="hidden" name="frais_id" x-bind:value="categorie">
                    <fieldset>
                        <legend>Versement d’origine</legend>
                        <template x-for="r in recus" x-bind:key="r.id">
                            <label class="rbt-choix">
                                <input type="radio" required name="paiement_id" x-model="source" :value="r.id" x-on:change="montant = r.maximum">
                                <span x-text="r.recu + ' · ' + afficherDate(r.date) + ' · ' + argent(r.maximum) + ' disponibles'"></span>
                            </label>
                        </template>
                    </fieldset>
                    <div class="rbt-grille">
                        <label>Montant remis (FCFA)
                            <input type="number" name="montant" required min="1" step="1" x-model.number="montant" :max="recu?.maximum">
                        </label>
                        <label>Date réelle de remise
                            <input type="date" name="date_paiement" required x-model="jour" :max="auj"
                                @can('paiements.antidater') :min="recu?.date" @else :min="auj" readonly @endcan>
                        </label>
                    </div>
                    <label for="rbt-mode">Moyen de remboursement</label>
                    <x-au-select id="rbt-mode" name="mode_paiement" :options="$modesSortie" placeholder="Choisir le mode de remise" />
                    <label>Personne qui a reçu l’argent
                        <input type="text" name="beneficiaire" required minlength="3" maxlength="120" autocomplete="off" placeholder="Nom et prénoms">
                    </label>
                    <label>Référence de la remise
                        <input name="reference" required minlength="3" maxlength="80" placeholder="Bordereau, pièce de caisse ou transaction">
                    </label>
                    <label>Motif du remboursement
                        <textarea name="motif" required minlength="10" maxlength="180" rows="2" placeholder="Indiquez l’origine du trop-perçu"></textarea>
                    </label>
                    @canany(['paiements.antidater', 'paiements.regulariser_caisse_cloturee'])
                        <label>Justification de la régularisation
                            <input name="motif_date" :required="jour !== auj || recu?.verrouille" minlength="10" maxlength="300"
                                   placeholder="Obligatoire pour une date passée ou une caisse clôturée">
                        </label>
                    @endcanany
                </div>
                <div x-show="confirmer" x-cloak>
                    <p>Reçu <strong x-text="recu?.recu"></strong> · <span x-text="afficherDate(jour)"></span></p>
                    <p>Sortie de caisse de <strong x-text="argent(montant)"></strong> au bénéfice de
                        <strong x-text="destinataire"></strong> par <span x-text="mode"></span>.</p>
                    <p>Plafond restant pour ce frais après remboursement <strong x-text="argent(plafond - montant)"></strong>.</p>
                    <p x-show="jour !== auj || recu?.verrouille">La saisie reste datée d’aujourd’hui. Toute clôture existante sera conservée.</p>
                    <label class="rbt-choix">
                        <input type="checkbox" name="remise_confirmee" value="1" x-model="remis">
                        Je confirme que l’argent a déjà été remis et que cette sortie n’a pas encore été enregistrée.
                    </label>
                </div>
            </div>
            <div role="status" x-show="piece" x-cloak>
                <p x-text="bilan"></p>
                <a class="btn btn-primary" :href="piece" target="_blank" rel="noopener">Ouvrir et imprimer la décharge</a>
            </div>
        </div>
        <footer class="rbt-pied">
            <button type="button" class="btn btn-light" :disabled="envoi"
                x-on:click="confirmer && !piece ? confirmer = false : $root.close()"
                x-text="piece ? 'Fermer' : (confirmer ? 'Revenir' : 'Annuler')"></button>
            <button class="btn btn-primary" type="submit" x-show="recus.length && !piece" x-cloak
                :disabled="envoi || chargement || (confirmer && !remis)"
                x-text="envoi ? 'Enregistrement…' : (confirmer ? 'Enregistrer et émettre la décharge' : 'Vérifier le remboursement')"></button>
        </footer>
    </form>
</dialog>
@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/paiements/remboursement.css') }}?v={{ filemtime(public_path('css/paiements/remboursement.css')) }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('js/paiements/remboursement.js') }}?v={{ filemtime(public_path('js/paiements/remboursement.js')) }}"></script>
    @endpush
@endonce
