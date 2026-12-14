@php
    $officialDocumentPayload = $officialDocument ? [
        'reference' => $officialDocument->reference,
        'version' => (int) $officialDocument->version,
        'status' => $officialDocument->status,
        'checksum_sha256' => $officialDocument->checksum_sha256,
        'issued_at' => $officialDocument->issued_at?->toIso8601String(),
        'pv_numero' => $officialDocument->pv_numero,
        'actions' => [
            'canDownload' => true,
            'canPreview' => true,
        ],
    ] : null;
@endphp
<script>
function jurySalle(juryId) {
    return {
        tab: 'composition',
        membres: @json($membresData),
        decisions: @json($decisionsData),
        stats: @json($stats),
        statut: @json($jury->libelleStatut()),
        juryStatus: @json($jury->status),
        juryLocked: @json($jury->isLocked()),
        pvGenere: @json($jury->pv_genere_at !== null),
        pvNumero: @json($jury->pv_numero),
        decisionLabels: @json(\App\Models\ESBTPLMDJuryDecision::LIBELLES_DECISIONS),
        quorum: @json($quorum),
        readiness: @json($readiness),
        newMembreUserId: '',
        newMembreRole: 'assesseur',
        busy: false,
        overrideOpen: false,
        reviewOpen: false,
        review: { kind: '', title: '', message: '', actionLabel: '', member: null, motif: '' },
        signatureOpen: false,
        signatureMember: null,
        signatureDrawing: false,
        signatureDrawn: false,
        reconcileEndpoint: '{{ route('esbtp.lmd.jurys.pv-reconcile', $jury) }}',
        rectificationEndpoint: '{{ route('esbtp.lmd.jurys.pv-rectify', $jury) }}',
        reconciliationState: 'idle',
        reconciliationMessage: '',
        officialDocument: {!! \Illuminate\Support\Js::from($officialDocumentPayload) !!},
        juryPvPathExists: @json((bool) $jury->pv_path),
        form: { etudiantId: null, etudiant_name: '', decision_auto: '', decision: '', motif: '', vote_resultat: '' },

        init() {
            window.addEventListener('jury:decision-updated', (ev) => {
                this.applyDecisionUpdate(ev.detail);
            });
        },

        async request(method, url, body = null) {
            this.busy = true;
            try {
                const res = await fetch(url, {
                    method,
                    headers: {
                        'Content-Type': body === null ? null : 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        Accept: 'application/json',
                    },
                    body: body === null ? null : JSON.stringify(body),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    throw new Error(data.message || ('Erreur ' + res.status));
                }
                return data;
            } finally {
                this.busy = false;
            }
        },

        post(url, body = {}) {
            return this.request('POST', url, body);
        },

        patch(url, body) {
            return this.request('PATCH', url, body);
        },

        delete(url) {
            return this.request('DELETE', url, null);
        },

        toast(type, message) {
            window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));
        },

        async addMembre() {
            if (!this.newMembreUserId) {
                return;
            }
            try {
                const data = await this.post('{{ route('esbtp.lmd.jurys.membres.store', $jury) }}', {
                    user_id: parseInt(this.newMembreUserId),
                    role: this.newMembreRole,
                    present: true,
                });
                const existing = this.membres.findIndex(m => m.user_id === data.membre.user_id);
                if (existing >= 0) {
                    this.membres[existing] = data.membre;
                } else {
                    this.membres.push(data.membre);
                }
                this.quorum = data.quorum;
                this.readiness = data.readiness;
                this.newMembreUserId = '';
                this.toast('success', 'Membre ajouté.');
            } catch (e) {
                this.toast('error', e.message);
            }
        },

        requestRemoveMembre(m) {
            this.review = {
                kind: 'remove',
                title: 'Retirer ce membre',
                message: `Retirer ${m.user_name} de la composition du jury ? Le quorum sera recalculé.`,
                actionLabel: 'Retirer',
                member: m,
                motif: ''
            };
            this.reviewOpen = true;
        },

        async removeMembre(m) {
            try {
                const data = await this.delete(`/esbtp/lmd/jurys/${juryId}/membres/${m.id}`);
                this.membres = this.membres.filter(x => x.id !== m.id);
                this.quorum = data.quorum;
                this.readiness = data.readiness;
                this.toast('success', 'Membre retiré.');
            } catch (e) {
                this.toast('error', e.message);
            }
        },

        async requestAutoDecisions() {
            if (this.quorum && this.quorum.ok === false) {
                this.toast('error', 'Quorum non atteint : ' + (this.quorum.reasons || []).join(', ') + '. Complétez la composition du jury d’abord.');
                return;
            }
            this.review = {
                kind: 'auto',
                title: 'Revue des décisions automatiques',
                message: 'Choisissez les règles du calcul. Une référence approuvée fixe les paramètres de décision, sans certifier la génération des bulletins.',
                actionLabel: 'Appliquer les décisions',
                member: null, motif: '', references: [], pinned: false, loaded: false,
                mode: '', selected: null, preview: null, error: '', nextReference: null, page: 1,
                votes: [], voteDossiers: [], index: 0, annuel: false, groupes: [], selections: {},
            };
            this.reviewOpen = true;
            try {
                const data = await this.request('GET', '{{ route('esbtp.lmd.jurys.decisions.references', $jury) }}');
                if (!this.reviewOpen || this.review.kind !== 'auto') return;
                this.review.references = data.references;
                this.review.annuel = !!data.annuel;
                this.review.groupes = data.groupes || [];
                this.review.pinned = data.reference_epinglee;
                this.review.nextReference = data.suivant;
                this.review.loaded = true;
            } catch (e) {
                this.review.error = e.message;
            }
        },

        choisirReferenceAnnuelle(semestre, reference) {
            if (this.busy) return;
            this.review.selections[semestre] = reference;
            this.review.mode = '';
            this.review.preview = null;
            this.review.error = '';
        },

        async chargerReferencesAnnuellesSuivantes(groupe) {
            if (this.busy || !groupe.suivant) return;
            try {
                const data = await this.request('GET', '{{ route('esbtp.lmd.jurys.decisions.references', $jury) }}?semestre='+encodeURIComponent(groupe.semestre)+'&avant='+encodeURIComponent(groupe.suivant));
                const page = data.groupes?.[0];
                if (!page || page.semestre !== groupe.semestre) throw new Error('Références hors périmètre.');
                if (data.reference_epinglee) {
                    groupe.references = page.references;
                    this.review.pinned = true;
                    this.review.selections = {};
                    this.review.mode = '';
                    this.review.preview = null;
                } else {
                    groupe.references.push(...page.references);
                }
                groupe.suivant = page.suivant;
            } catch (e) { this.review.error = e.message; }
        },

        async revoirAnnuel() {
            if (this.busy || this.review.groupes.length !== 2 || !this.review.groupes.every(g => this.review.selections[g.semestre])) return;
            this.review.preview = null;
            this.review.mode = '';
            this.review.error = '';
            try {
                const references = this.review.groupes.map(g => {
                    const r = this.review.selections[g.semestre];
                    return {semestre: g.semestre, reference_id: r.reference_id, approval_id: r.approval_id, empreinte: r.empreinte};
                });
                const data = await this.post('{{ route('esbtp.lmd.jurys.decisions.revue-reference', $jury) }}', {references});
                if (!this.reviewOpen || this.review.kind !== 'auto') return;
                this.review.mode = 'approved';
                this.review.preview = data;
                this.review.page = 1;
                this.initialiserNouveauxVotes(data);
            } catch (e) { this.review.error = e.message; }
        },

        async chargerReferencesSuivantes() {
            if (this.busy || !this.review.nextReference) return;
            try {
                const data = await this.request('GET', '{{ route('esbtp.lmd.jurys.decisions.references', $jury) }}?avant='+encodeURIComponent(this.review.nextReference));
                if (data.reference_epinglee) {
                    this.review.references = data.references;
                    this.review.pinned = true;
                    this.review.mode = '';
                    this.review.preview = null;
                    this.review.selected = null;
                } else {
                    this.review.references.push(...data.references);
                }
                this.review.nextReference = data.suivant;
            } catch (e) {
                this.review.error = e.message;
            }
        },

        async chargerPageRevue(page) {
            if (this.busy || !this.review.preview || page < 1) return;
            try {
                const data = await this.post('{{ route('esbtp.lmd.jurys.decisions.revue-reference.page', $jury) }}', {
                    jeton: this.review.preview.jeton, page,
                });
                this.review.preview.exemples = data.lignes;
                this.review.preview.suivant = data.suivant;
                this.review.page = data.page;
                this.review.error = '';
            } catch (e) {
                this.review.error = e.message;
                this.review.preview = null;
            }
        },

        async choisirReference(reference) {
            if (this.busy) return;
            this.review.mode = 'approved';
            this.review.selected = reference;
            this.review.preview = null;
            this.review.error = '';
            try {
                const data = await this.post('{{ route('esbtp.lmd.jurys.decisions.revue-reference', $jury) }}', {
                    reference_id: reference.reference_id, approval_id: reference.approval_id, empreinte: reference.empreinte,
                });
                if (this.reviewOpen && this.review.kind === 'auto' && this.review.selected?.reference_id === reference.reference_id) {
                    this.review.preview = data;
                    this.review.page = 1;
                    this.initialiserNouveauxVotes(data);
                }
            } catch (e) {
                this.review.error = e.message;
            }
        },

        choisirCourant() {
            if (this.busy || this.review.pinned) return;
            this.review.mode = 'current';
            this.initialiserNouveauxVotes({});
            this.review.selected = null;
            this.review.preview = null;
            this.review.error = '';
        },

        async appliquerAuto(review) {
            try {
                const data = await this.post('{{ route('esbtp.lmd.jurys.decisions.auto', $jury) }}', {
                    confirmed: true, jeton_revue: review.preview?.jeton || null, votes: review.votes || [],
                });
                this.stats = data.stats;
                this.readiness = data.readiness;
                this.decisions = data.decisions;
                this.statut = data.statut;
                this.tab = 'deliberation';
                this.reviewOpen = false;
                this.toast((data.incompletes || []).length ? 'warning' : 'success', data.message || `${data.created_count} décision(s) calculée(s).`);
            } catch (e) {
                this.review.error = e.message;
                this.review.preview = null;
                this.toast('error', e.message);
            }
        },

        openOverride(d) {
            @if(!$jury->isLocked())
            if (this.juryLocked) return;
            this.form = {
                etudiantId: d.etudiant_id,
                etudiant_name: d.etudiant_name,
                decision_auto: d.decision_auto,
                decision: d.decision,
                motif: d.motif_override || '',
                vote_resultat: d.vote_resultat || '',
            };
            this.overrideOpen = true;
            @endif
        },

        closeOverride() {
            this.overrideOpen = false;
        },

        async saveOverride() {
            if (!this.form.motif || this.form.motif.length < 5) {
                this.toast('error', 'Motif obligatoire (min 5 caractères).');
                return;
            }
            try {
                const data = await this.patch(`/esbtp/lmd/jurys/${juryId}/decisions/${this.form.etudiantId}`, {
                    decision: this.form.decision,
                    motif: this.form.motif,
                    vote_resultat: this.form.vote_resultat || null,
                });
                window.dispatchEvent(new CustomEvent('jury:decision-updated', { detail: data.decision }));
                this.stats = data.stats;
                this.readiness = data.readiness;
                this.overrideOpen = false;
                this.toast('success', 'Décision enregistrée.');
            } catch (e) {
                this.toast('error', e.message);
            }
        },

        applyDecisionUpdate(updated) {
            const idx = this.decisions.findIndex(d => d.etudiant_id === updated.etudiant_id);
            if (idx >= 0) {
                this.decisions[idx] = { ...this.decisions[idx], ...updated, etudiant_name: this.decisions[idx].etudiant_name };
            } else {
                this.decisions.push(updated);
            }
        },

        appliquerEtatJury(etat) {
            if (!etat) return;
            this.statut = etat.statut;
            this.juryStatus = etat.status;
            this.juryLocked = etat.locked;
            this.pvGenere = etat.pv_genere;
            this.pvNumero = etat.pv_numero;
            if (etat.pv_genere) this.juryPvPathExists = true;
            if (etat.locked) {
                this.overrideOpen = false;
                this.signatureOpen = false;
                this.membres = this.membres.map(m => ({ ...m, can_sign: false }));
            }
        },

        requestPv() {
            this.review = {
                kind: 'pv',
                title: 'Générer le procès-verbal',
                message: 'Les décisions seront verrouillées. Vérifiez la cohorte, les décisions et toutes les signatures avant de continuer.',
                actionLabel: 'Générer et verrouiller',
                member: null,
                motif: ''
            };
            this.reviewOpen = true;
        },

        async genererPv() {
            try {
                const data = await this.post('{{ route('esbtp.lmd.jurys.pv.generer', $jury) }}');
                this.appliquerEtatJury(data.jury);
                if (data.pv.reference) {
                    this.officialDocument = {
                        reference: data.pv.reference, version: data.pv.version, status: data.pv.status,
                        pv_numero: data.pv.numero, checksum_sha256: data.pv.checksum_sha256, issued_at: data.pv.issued_at,
                        actions: { canDownload: true, canPreview: true },
                    };
                }
                this.tab = 'pv';
                this.toast('success', `PV ${data.pv.numero} généré.`);
            } catch (e) {
                this.toast('error', e.message);
            }
        },

        requestPublication() {
            this.review = {
                kind: 'publish',
                title: 'Publier les décisions',
                message: 'Les décisions officielles seront projetées vers les bulletins et visibles par les étudiants.',
                actionLabel: 'Publier officiellement',
                member: null,
                motif: ''
            };
            this.reviewOpen = true;
        },

        async requestRectification() {
            if (this.busy) return;
            this.review = {
                kind: 'rectify',
                title: 'Émettre un PV rectificatif',
                message: 'Une nouvelle version officielle sera générée. La version actuelle restera archivée avec le statut remplacé.',
                actionLabel: 'Émettre le rectificatif',
                member: null, motif: '', rectification: null, votes: [], voteDossiers: [], index: 0, error: '',
            };
            this.reviewOpen = true;
            await this.chargerRectification();
        },

        async chargerRectification() {
            if (this.busy) return;
            this.review.error = '';
            this.review.rectification = null;
            try {
                const data = await this.post('{{ route('esbtp.lmd.jurys.pv-revoir-rectification', $jury) }}');
                this.review.rectification = data;
                this.initialiserNouveauxVotes(data);
            } catch (e) {
                this.review.error = e.message;
            }
        },

        initialiserNouveauxVotes(data) {
            this.review.voteDossiers = data.derogations_a_revoir || [];
            this.review.votes = this.review.voteDossiers.map(d => ({
                etudiant_id: d.etudiant_id, decision: '', motif: '', vote_resultat: '',
            }));
            this.review.index = 0;
        },

        votesComplets() {
            return (this.review.votes || []).every(v => v.decision && v.motif.trim().length >= 5 && v.vote_resultat);
        },

        rectificationComplete() {
            return !!this.review.rectification && this.review.motif.trim().length >= 12 && this.votesComplets();
        },

        async rectifierPv(review) {
            try {
                const data = await this.post(this.rectificationEndpoint, {
                    motif: review.motif, jeton_rectification: review.rectification?.jeton || null, votes: review.votes,
                });
                const document = data.document;
                this.officialDocument = {
                    ...(this.officialDocument || {}),
                    reference: document.reference,
                    version: document.version,
                    status: document.status,
                    checksum_sha256: document.checksum_sha256,
                    issued_at: document.issued_at,
                    pv_numero: document.pv_numero || this.officialDocument?.pv_numero,
                    actions: {
                        canDownload: true,
                        canPreview: true,
                        ...(document.actions || {}),
                    },
                };
                this.juryPvPathExists = true;
                this.appliquerEtatJury(data.jury);
                this.decisions = data.decisions;
                this.stats = data.stats;
                this.tab = 'pv';
                this.reviewOpen = false;
                this.toast('success', data.message || 'PV rectificatif émis.');
            } catch (e) {
                this.review.error = e.message;
                this.review.rectification = null;
                this.toast('error', e.message);
            }
        },

        async publier() {
            try {
                const data = await this.post('{{ route('esbtp.lmd.jurys.publier', $jury) }}');
                this.appliquerEtatJury(data.jury);
                this.toast('success', 'Jury publié.');
            } catch (e) {
                this.toast('error', e.message);
            }
        },

        closeReview() {
            if (!this.busy) this.reviewOpen = false;
        },

        async confirmReview() {
            if (this.busy) return;
            const review = this.review;
            if (review.kind === 'auto') {
                if (!review.loaded || !review.mode || (review.mode === 'approved' && (!review.preview || !this.votesComplets()))) return;
                await this.appliquerAuto(review);
                return;
            }
            if (review.kind === 'rectify') {
                if (this.rectificationComplete()) await this.rectifierPv(review);
                return;
            }
            this.reviewOpen = false;
            if (review.kind === 'remove') {
                await this.removeMembre(review.member);
            }
            if (review.kind === 'pv') {
                await this.genererPv();
            }
            if (review.kind === 'publish') {
                await this.publier();
            }
        },

        openSignature(member) {
            this.signatureMember = member;
            this.signatureOpen = true;
            this.signatureDrawn = false;
            this.$nextTick(() => this.clearSignature());
        },

        closeSignature() {
            this.signatureOpen = false;
            this.signatureMember = null;
            this.signatureDrawing = false;
        },

        signaturePoint(event) {
            const canvas = this.$refs.signatureCanvas;
            const rect = canvas.getBoundingClientRect();
            return {
                x: (event.clientX - rect.left) * canvas.width / rect.width,
                y: (event.clientY - rect.top) * canvas.height / rect.height,
            };
        },

        startSignature(event) {
            const canvas = this.$refs.signatureCanvas;
            const point = this.signaturePoint(event);
            const context = canvas.getContext('2d');
            context.beginPath();
            context.moveTo(point.x, point.y);
            this.signatureDrawing = true;
        },

        drawSignature(event) {
            if (!this.signatureDrawing) {
                return;
            }
            const canvas = this.$refs.signatureCanvas;
            const point = this.signaturePoint(event);
            const context = canvas.getContext('2d');
            context.lineWidth = 2;
            context.lineCap = 'round';
            context.strokeStyle = '#0f172a';
            context.lineTo(point.x, point.y);
            context.stroke();
            this.signatureDrawn = true;
        },

        stopSignature() {
            this.signatureDrawing = false;
        },

        clearSignature() {
            const canvas = this.$refs.signatureCanvas;
            if (!canvas) {
                return;
            }
            const rect = canvas.getBoundingClientRect();
            canvas.width = Math.max(600, Math.round(rect.width * window.devicePixelRatio));
            canvas.height = Math.max(240, Math.round(rect.height * window.devicePixelRatio));
            canvas.getContext('2d').clearRect(0, 0, canvas.width, canvas.height);
            this.signatureDrawn = false;
        },

        async saveSignature() {
            if (!this.signatureMember || !this.signatureDrawn) {
                return;
            }
            try {
                const data = await this.post(`/esbtp/lmd/jurys/${juryId}/membres/${this.signatureMember.id}/signer`, {
                    signature_data: this.$refs.signatureCanvas.toDataURL('image/png'),
                });
                const member = this.membres.find(item => item.id === this.signatureMember.id);
                if (member) {
                    member.has_signed = data.membre.has_signed;
                    member.can_sign = data.membre.can_sign;
                }
                this.readiness = data.readiness;
                this.closeSignature();
                this.toast('success', 'Signature enregistrée avec preuve d\'authentification.');
            } catch (e) {
                this.toast('error', e.message);
            }
        },
        async reconcilePv() {
            this.reconciliationState = 'loading';
            this.reconciliationMessage = 'Réconciliation en cours...';
            try {
                const data = await this.post(this.reconcileEndpoint);
                const document = data?.document ?? null;
                const actions = {
                    canDownload: true,
                    canPreview: true,
                    ...(this.officialDocument?.actions || {}),
                    ...(document?.actions || {}),
                };
                if (!document) {
                    throw new Error(data?.message || 'Réponse de réconciliation invalide.');
                }
                this.officialDocument = {

                    reference: document.reference ?? this.officialDocument?.reference ?? null,
                    version: document.version ?? this.officialDocument?.version ?? null,
                    status: document.status ?? this.officialDocument?.status ?? null,
                    hash: document.hash ?? document.checksum_sha256 ?? this.officialDocument?.hash ?? this.officialDocument?.checksum_sha256 ?? null,
                    checksum_sha256: document.hash ?? document.checksum_sha256 ?? this.officialDocument?.hash ?? this.officialDocument?.checksum_sha256 ?? null,
                    issued_at: document.issued_at ?? this.officialDocument?.issued_at ?? null,
                    pv_numero: this.officialDocument?.pv_numero ?? '{{ $jury->pv_numero }}',
                    actions,
                };
                this.juryPvPathExists = true;
                this.reconciliationState = 'success';
                this.reconciliationMessage = document.message || data?.message || 'Réconciliation réalisée avec succès.';
                this.toast('success', this.reconciliationMessage);
            } catch (e) {
                this.reconciliationState = 'error';
                this.reconciliationMessage = e.message || 'Échec de la réconciliation. Réessayez.';
                this.toast('error', this.reconciliationMessage);
            }
        },
    };
}
</script>







