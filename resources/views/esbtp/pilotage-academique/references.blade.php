@extends('layouts.app')
@section('title', 'Référentiels et validations')
@push('styles')
    @include('esbtp.pilotage-academique.partials._apercu-styles')
    <style>
        .ar-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.4fr);gap:1rem;align-items:start}
        .ar-panel{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:1rem;min-width:0}
        .ar-row{display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;justify-content:space-between}
        .ar-list{display:grid;gap:.5rem;margin-top:1rem}
        .ar-item{display:block;width:100%;text-align:left;padding:.75rem;border:1px solid #e2e8f0;border-radius:10px;background:#fff;color:#1e293b;overflow-wrap:anywhere}
        .ar-item[aria-pressed="true"]{border-color:#0453cb;background:#eff6ff}
        .ar-muted{color:#64748b;font-size:.85rem}
        .ar-detail{overflow-wrap:anywhere}
        .ar-detail pre{white-space:pre-wrap;overflow-wrap:anywhere;max-height:22rem;overflow:auto;background:#f8fafc;padding:.75rem;border-radius:8px;font-size:.82rem}
        .ar-detail summary{cursor:pointer;padding:.65rem 0;font-weight:600}
        .ar-actions button,.ar-row button{min-height:44px}
        .ar-form textarea{min-height:96px}
        .ar-history{border-top:1px solid #e2e8f0;padding:.75rem 0}
        @media(max-width:900px){.ar-grid{grid-template-columns:minmax(0,1fr)}}
    </style>
@endpush
@section('content')
<div class="container-fluid pa-shell" x-data="academicReferences(@js(['catalogue' => route('esbtp.academic-references.catalogue'), 'base' => url('/esbtp/academic-references'), 'annee' => $annee, 'csrf' => csrf_token()]))">
    <header class="pa-hero">
        <div class="pa-hero-top">
            <div class="pa-hero-left">
                <div class="pa-hero-icon"><i class="fas fa-shield-alt" aria-hidden="true"></i></div>
                <div><h1>Référentiels et validations</h1><p>Deux administrateurs distincts, une version précise, une décision motivée.</p></div>
            </div>
            <a href="{{ route('esbtp.pilotage-academique.index') }}" class="pa-btn pa-btn--glass"><i class="fas fa-arrow-left" aria-hidden="true"></i> Pilotage académique</a>
        </div>
    </header>
    <div class="alert alert-info">L'approbation atteste le contenu de la référence. Elle ne certifie pas son utilisation dans un ancien bulletin ou jury et ne modifie aucune note.</div>
    <div class="ar-grid">
        <section class="ar-panel" aria-label="Versions conservées">
            <h2 class="h5">Versions conservées</h2>
            <form @submit.prevent="charger()" class="ar-form">
                <div class="form-label">Année universitaire</div>
                <x-au-select class="w-100" name="annee" label="Année universitaire" :options="$annees" :value="(string) $annee" placeholder="Année universitaire" :placeholder-is-first-option="false" icon="fa-calendar" x-model="annee" x-bind:disabled="envoi" @change="charger()" />
                <label for="ar-search" class="form-label mt-2">Nom de la classe</label>
                <div class="ar-row">
                    <input id="ar-search" class="form-control flex-grow-1" style="width:auto;min-width:0" maxlength="80" x-model="recherche" placeholder="Rechercher une classe" :disabled="envoi">
                    <button type="submit" class="btn btn-primary" :disabled="listeCharge || envoi">Rechercher</button>
                </div>
            </form>
            <p class="ar-muted mt-2" role="status" x-show="listeCharge" x-cloak>Chargement des versions…</p>
            <p class="alert alert-danger mt-2" role="alert" x-show="erreurListe" x-text="erreurListe" x-cloak></p>
            <div class="ar-list">
                <template x-for="ligne in lignes" :key="ligne.id">
                    <button type="button" class="ar-item" :aria-pressed="choisie === ligne.id" :disabled="envoi" @click="ouvrir(ligne.id)">
                        <div class="ar-row"><strong x-text="ligne.classe"></strong><span class="badge bg-light text-dark" x-text="libelleStatut(ligne.statut)"></span></div>
                        <div class="ar-muted" x-text="ligne.systeme + ' · ' + ligne.periode + ' · version ' + ligne.version + ' · #' + ligne.id"></div>
                        <div class="ar-muted" x-text="ligne.capturee_le"></div>
                    </button>
                </template>
                <p class="ar-muted" x-show="!listeCharge && !erreurListe && lignes.length === 0" x-cloak>Aucune version conservée pour ce filtre.</p>
            </div>
            <button class="btn btn-outline-primary mt-3 w-100" type="button" x-show="suivant" x-cloak :disabled="listeCharge || envoi" @click="charger(true)">Afficher 25 versions de plus</button>
        </section>
        <section class="ar-panel ar-detail" id="ar-detail" aria-label="Détail de la référence" tabindex="-1">
            <h2 class="h5">Examen de la référence</h2>
            <p class="ar-muted" x-show="!choisie" x-cloak>Sélectionnez une version à examiner.</p>
            <p role="status" x-show="detailCharge" x-cloak>Chargement du détail…</p>
            <p role="alert" class="alert alert-danger" x-show="erreurDetail" x-text="erreurDetail" x-cloak></p>
            <p role="status" class="alert alert-success" x-show="succes" x-text="succes" x-cloak></p>
            <button type="button" class="btn btn-outline-primary mb-2" x-show="choisie" x-cloak :disabled="detailCharge || envoi" @click="ouvrir(choisie)">Relire la référence</button>
            <template x-if="detail">
                <div>
                    <div class="ar-row"><strong x-text="'Référence #' + detail.reference.id + ' · v' + detail.reference.version"></strong><span class="badge bg-light text-dark" x-text="libelleStatut(detail.demandes[0]?.status)"></span></div>
                    <p class="ar-muted" x-text="detail.reference.systeme + ' · ' + detail.reference.periode + ' · classe #' + detail.reference.classe_id + ' · année #' + detail.reference.annee_universitaire_id"></p>
                    <p class="alert alert-warning" x-show="detail.perimee">Le contenu ne correspond plus à l'empreinte de la dernière demande. Aucune approbation possible.</p>
                    <details open>
                        <summary x-text="'Matières conservées (' + detail.reference.contenu.subjects.length + ')'"></summary>
                        <template x-for="(matiere, i) in detail.reference.contenu.subjects" :key="i">
                            <details class="ar-history">
                                <summary><span x-text="(matiere.code ? matiere.code + ' · ' : '') + matiere.name"></span>
                                    <small class="ar-muted" x-text="resumeMatiere(matiere)"></small>
                                </summary>
                                <p class="ar-muted" x-show="matiere.ue_libelle" x-text="matiere.ue_libelle"></p>
                                <pre x-text="JSON.stringify(matiere, null, 2)"></pre>
                            </details>
                        </template>
                    </details>
                    <details open><summary>Règles académiques observées</summary>
                        <dl class="mb-2">
                            <template x-for="(valeur, cle) in detail.reference.contenu.regles_observees" :key="cle">
                                <div class="ar-history"><dt class="ar-muted" x-text="libelleRegle(cle)"></dt><dd class="mb-0" x-text="afficherValeur(valeur)"></dd></div>
                            </template>
                        </dl>
                        <details><summary>Données techniques complètes</summary><pre x-text="JSON.stringify(detail.reference.contenu.regles_observees, null, 2)"></pre></details>
                    </details>
                    <details><summary>Empreinte de contrôle</summary><code x-text="detail.empreinte"></code></details>
                    <h3 class="h6 mt-3">Historique des demandes</h3>
                    <p class="ar-muted" x-show="detail.demandes.length === 0">Aucune demande.</p>
                    <template x-for="demande in detail.demandes" :key="demande.id">
                        <article class="ar-history">
                            <strong x-text="libelleStatut(demande.status) + ' · #' + demande.id"></strong>
                            <p class="ar-muted mb-1" x-text="(demande.demandeur || 'Compte #' + demande.requested_by) + ' · ' + demande.created_at"></p>
                            <p class="mb-1" x-text="demande.motif"></p>
                            <template x-if="demande.decided_by"><div><p class="ar-muted mb-1" x-text="(demande.validateur || 'Compte #' + demande.decided_by) + ' · ' + demande.decided_at"></p><p x-text="demande.motif_decision"></p></div></template>
                        </article>
                    </template>
                    <form class="ar-form mt-3" @submit.prevent="envoyer('pending')" x-show="detail.actions.demander || detail.actions.approuver || detail.actions.refuser">
                        <label for="ar-motif" class="form-label">Motif obligatoire (10 à 500 caractères)</label>
                        <textarea id="ar-motif" class="form-control" x-model="motif" minlength="10" maxlength="500" required :disabled="envoi"></textarea>
                        <div class="ar-actions d-flex flex-wrap gap-2 mt-3">
                            <button type="submit" class="btn btn-primary" x-show="detail.actions.demander" :disabled="envoi || motif.trim().length < 10">Soumettre à validation</button>
                            <button type="button" class="btn btn-primary" x-show="detail.actions.approuver" :disabled="envoi || motif.trim().length < 10" @click="envoyer('approved')">Approuver</button>
                            <button type="button" class="btn btn-outline-danger" x-show="detail.actions.refuser" :disabled="envoi || motif.trim().length < 10" @click="envoyer('rejected')">Refuser</button>
                        </div>
                        <p role="status" x-show="envoi">Enregistrement en cours…</p>
                    </form>
                    <p class="ar-muted mt-3" x-show="detail.demandes[0]?.status === 'pending' && !detail.actions.refuser">En attente d'un autre superAdmin actif.</p>
                </div>
            </template>
        </section>
    </div>
</div>
@endsection
@push('scripts')
<script>
window.academicReferences = function (config) {
    return {
        annee: String(config.annee || ''), recherche: '', lignes: [], suivant: null,
        choisie: null, detail: null, motif: '', listeCharge: false, detailCharge: false,
        envoi: false, erreurListe: '', erreurDetail: '', succes: '', seqListe: 0, seqDetail: 0, filtreApplique: '',
        init() { if (this.annee) this.charger(); },
        libelleStatut(s) { return ({ pending: 'En attente', approved: 'Approuvée', rejected: 'Refusée' })[s] || 'Non soumise'; },
        resumeMatiere(m) {
            if (m.reference_bts) return '· Coef. ' + (m.reference_bts.coefficient_classe ?? 'non renseigné');
            if (m.reference_lmd) return '· ' + (m.reference_lmd.credit_ecue ?? '—') + ' crédits · Coef. ' + (m.reference_lmd.coefficient_ecue ?? '—');
            return '';
        },
        libelleRegle(cle) { return ({ validation:'Seuil de validation', eliminatoire:'Note éliminatoire', bareme_mentions:'Barème des mentions', compensation_inter_ue:'Compensation inter-UE', minimum_inter_ue:'Plancher de compensation', compensation_intra_ue:'Compensation intra-UE', ponderation:'Pondération contrôle continu / examen', credits_semestre:'Crédits attendus', conseil_bts:'Conseil BTS', regle_passage_configuree:'Règle de passage configurée' })[cle] || cle.replaceAll('_',' '); },
        afficherValeur(v) {
            if (v === null) return 'Non renseigné';
            if (typeof v === 'boolean') return v ? 'Oui' : 'Non';
            if (typeof v === 'object') return Array.isArray(v) ? v.map(x => typeof x === 'object' ? JSON.stringify(x) : String(x)).join(' · ') : Object.entries(v).map(([k,x]) => k.replaceAll('_',' ') + ' : ' + (typeof x === 'object' && x !== null ? JSON.stringify(x) : (x ?? '—'))).join(' · ');
            return String(v);
        },
        async requete(url, options = {}) {
            const response = await fetch(url, { ...options, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf, ...(options.headers || {}) }, credentials: 'same-origin' });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || 'Requête impossible (' + response.status + ').');
            return data;
        },
        async charger(suite = false) {
            if (this.envoi || !this.annee) return;
            const seq = ++this.seqListe;
            if (!suite) {
                this.filtreApplique = this.recherche.trim();
                this.lignes = []; this.suivant = null; this.choisie = null; this.detail = null; this.motif = ''; this.succes = ''; this.erreurDetail = '';
                ++this.seqDetail; this.detailCharge = false;
            }
            this.listeCharge = true; this.erreurListe = '';
            try {
                const params = new URLSearchParams({ annee: this.annee, recherche: this.filtreApplique });
                if (suite && this.suivant) params.set('avant', this.suivant);
                const data = await this.requete(config.catalogue + '?' + params);
                if (seq !== this.seqListe) return;
                this.lignes = suite ? [...this.lignes, ...data.references] : data.references;
                this.suivant = data.suivant;
            } catch (e) { if (seq === this.seqListe) this.erreurListe = e.message; }
            finally { if (seq === this.seqListe) this.listeCharge = false; }
        },
        async ouvrir(id, conserverSucces = false) {
            if (this.envoi) return;
            const seq = ++this.seqDetail;
            this.choisie = id; this.detail = null; this.detailCharge = true; this.motif = ''; this.erreurDetail = '';
            if (!conserverSucces) this.succes = '';
            try {
                const data = await this.requete(config.base + '/' + id + '/approval');
                if (seq !== this.seqDetail) return;
                this.detail = data;
                const ligne = this.lignes.find(l => l.id === id);
                if (ligne) ligne.statut = data.demandes[0]?.status || null;
                if (window.innerWidth < 901) this.$nextTick(() => document.getElementById('ar-detail')?.scrollIntoView({block:'start'}));
            } catch (e) { if (seq === this.seqDetail) this.erreurDetail = e.message; }
            finally { if (seq === this.seqDetail) this.detailCharge = false; }
        },
        async envoyer(decision) {
            if (!this.detail || this.envoi || this.motif.trim().length < 10) return;
            const action = { pending: 'demander', approved: 'approuver', rejected: 'refuser' }[decision];
            if (!this.detail.actions[action]) return;
            if (decision !== 'pending' && !window.confirm('Confirmer cette décision définitive sur la référence #' + this.choisie + ' ?')) return;
            const id = this.choisie, detail = this.detail;
            let url = config.base + '/' + id + '/approval';
            if (decision !== 'pending') url += '/' + detail.demandes[0].id + '/decision';
            this.envoi = true; this.erreurDetail = ''; this.succes = '';
            try {
                await this.requete(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ empreinte: detail.empreinte, motif: this.motif.trim(), decision }) });
                this.succes = 'Décision enregistrée.';
                this.envoi = false;
                await this.ouvrir(id, true);
            } catch (e) {
                this.erreurDetail = e.message + ' Relisez la référence avant toute nouvelle tentative.';
                this.detail = null;
            } finally { this.envoi = false; }
        }
    };
};
</script>
@endpush
