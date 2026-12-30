<div x-data="rectificationDate">
    <button type="button" class="ps-btn ghost" x-on:click="$refs.fiche.showModal()">
        <i class="fas fa-calendar-day" aria-hidden="true"></i> Corriger la date
    </button>
    <dialog class="rbt-piece" x-ref="fiche" aria-labelledby="rectifier-titre" x-on:cancel="if (envoi) $event.preventDefault()">
        <form method="POST" x-on:submit.prevent="enregistrer" action="{{ route('esbtp.paiements.date-reelle', $paiement) }}">
            @csrf
            @method('PATCH')
            <header class="rbt-titre">
                <h2 id="rectifier-titre">Corriger la date du versement</h2>
                <button type="button" class="btn" :disabled="envoi" aria-label="Fermer" x-on:click="$refs.fiche.close()">×</button>
            </header>
            <div class="rbt-corps">
                <p class="rbt-solde">{{ $paiement->numero_recu }} <strong>{{ number_format($paiement->montant, 0, ',', ' ') }} FCFA</strong></p>
                <p>Date enregistrée <strong x-text="affichage"></strong></p>
                <label>Date réelle du versement
                    <input type="date" name="date_paiement" required max="{{ today()->toDateString() }}" x-model="jour">
                </label>
                <label>Motif et référence du justificatif
                    <textarea name="motif_date" required minlength="10" maxlength="300" rows="3"></textarea>
                </label>
                <p x-show="erreur" role="alert" class="rbt-erreur" x-text="erreur"></p>
            </div>
            <footer class="rbt-pied">
                <button type="button" class="btn btn-light" :disabled="envoi" x-on:click="$refs.fiche.close()">Annuler</button>
                <button type="submit" class="btn btn-primary" :disabled="envoi || jour === origine">Confirmer la correction</button>
            </footer>
        </form>
    </dialog>
    <span role="status" class="text-success" x-text="succes"></span>
</div>
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/paiements/remboursement.css') }}?v={{ filemtime(public_path('css/paiements/remboursement.css')) }}">
@endpush
@push('scripts')
    <script src="{{ asset('js/paiements/rectifier-date.js') }}?v={{ filemtime(public_path('js/paiements/rectifier-date.js')) }}"></script>
@endpush
