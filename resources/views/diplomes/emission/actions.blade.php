@php
    $derniers = $dossier->attestations->sortByDesc('id')->unique('type')->keyBy('type');
    $peutEmettre = auth()->user()->can('diplomes.issue');
    $eligible = $peutEmettre && $blocage === null;
@endphp
<section class="main-card da-emission" data-emission aria-label="Attestations du dossier">
    <h3>Attestations</h3>
    <p class="da-note">Les aperçus portent la mention « BROUILLON ». Un téléchargement restitue le PDF original.</p>
    <p data-retour role="status" aria-live="polite" hidden></p>
    @foreach(\App\Domain\Diplomes\AttestationDiplome::TYPES as $type => $titre)
        @php($piece = $derniers->get($type))
        <article>
            <div class="da-ligne">
                <div>
                    <strong>{{ $titre }}</strong>
                    <div class="da-note">
                        @if($piece)
                            <span class="status-badge-{{ $piece->statut === 'valide' ? 'success' : 'danger' }}">
                                {{ $piece->statut === 'valide' ? 'Valide' : 'Annulée' }}
                            </span>
                            {{ $piece->reference }} · {{ $piece->created_at->format('d/m/Y') }}
                        @else
                            Aucun original émis
                        @endif
                    </div>
                </div>
                <div class="da-liens">
                    <a class="btn-acasi secondary" data-apercu href="{{ route('esbtp.diplomes.preview', [$dossier, $type]) }}" target="_blank" rel="noopener">Aperçu</a>
                    @if($piece)
                        <a class="btn-acasi secondary" href="{{ \App\Domain\Diplomes\AttestationDiplome::urlVerification($piece->jeton_qr) }}" target="_blank" rel="noreferrer noopener">Vérifier</a>
                        @if($piece->statut === 'valide')
                            <a class="btn-acasi secondary" data-apercu href="{{ route('esbtp.diplomes.download', $piece) }}">Voir le PDF émis</a>
                            <a class="btn-acasi primary" href="{{ route('esbtp.diplomes.download', $piece) }}">Télécharger</a>
                        @endif
                    @elseif($eligible)
                        <form method="post" action="{{ route('esbtp.diplomes.emettre', [$dossier, $type]) }}">
                            @csrf
                            <button type="submit" class="btn-acasi primary">Émettre</button>
                        </form>
                    @endif
                </div>
            </div>
            @if($peutEmettre && $piece && ($piece->statut === 'valide' || $eligible))
                @php($annuler = $piece->statut === 'valide')
                <details>
                    <summary>{{ $annuler ? 'Annuler cet original' : 'Réémettre une attestation' }}</summary>
                    <form method="post" action="{{ route($annuler ? 'esbtp.diplomes.annuler' : 'esbtp.diplomes.reemettre', $piece) }}">
                        @csrf
                        <p>{{ $annuler ? 'L’original restera archivé. Son QR indiquera l’annulation et le téléchargement sera désactivé.' : 'Un nouvel original sera lié à cette référence. L’ancien QR indiquera le remplacement.' }}</p>
                        <label for="motif-attestation-{{ $piece->id }}">Motif {{ $annuler ? 'de l’annulation' : 'de la réémission' }}</label>
                        <textarea class="form-control" rows="2" id="motif-attestation-{{ $piece->id }}" name="motif" required minlength="5" maxlength="1000"></textarea>
                        <button type="submit" class="btn-acasi {{ $annuler ? 'warning' : 'primary' }}">{{ $annuler ? 'Confirmer l’annulation' : 'Émettre le nouvel original' }}</button>
                    </form>
                </details>
            @endif
        </article>
    @endforeach
    @if($peutEmettre && ! $eligible)
        <p class="da-note">{{ $blocage ?: 'Une preuve conforme et la validation de la direction sont requises pour émettre.' }}</p>
    @endif
    <div data-doc hidden>
        <button class="btn-acasi secondary" type="button" data-fermer>Fermer l’aperçu</button>
        <div data-pages></div>
    </div>
</section>
@if(!request()->expectsJson())
<style>
    .da-emission{padding:1.25rem;margin-block:1rem;overflow-wrap:anywhere;color:#1e293b}
    .da-emission h3{font-size:1.15rem;font-weight:700;margin:0 0 .5rem}
    .da-emission .da-note,.da-emission details{font-size:.875rem;color:#475569;margin:.5rem 0}
    .da-emission article{padding:1rem 0;border-top:1px solid #e2e8f0}
    .da-emission .da-ligne,.da-emission .da-liens{display:flex;align-items:center;flex-wrap:wrap;gap:.5rem}
    .da-emission .da-ligne{justify-content:space-between}
    .da-emission summary{cursor:pointer;color:#0453cb}
    .da-emission [data-retour]{padding:.75rem;background:#eff6ff;border-radius:.5rem}
    .da-emission [data-retour].da-erreur{color:#9f1239;background:#fff1f2}
    .da-emission textarea{margin:.5rem 0;width:100%}
    .da-emission canvas{display:block;width:100%;max-width:920px;margin:auto;height:auto;border:1px solid #dbe4ef;margin-top:.75rem}
    @media print{.da-emission .da-liens,.da-emission details,.da-emission [data-doc]{display:none}}
</style>
<script>
(() => {

    const fermer = zone => {
        zone.querySelector('[data-doc]').hidden = true;
        zone.querySelector('[data-pages]').replaceChildren();
    };
    const informer = (zone, texte, erreur = false) => {
        const retour = zone.querySelector('[data-retour]');
        retour.textContent = texte;
        retour.classList.toggle('da-erreur', erreur);
        retour.hidden = false;
    };
    async function charger(zone, url, formulaire) {
        if (zone.getAttribute('aria-busy') === 'true') return;
        zone.setAttribute('aria-busy', 'true');
        fermer(zone);
        informer(zone, formulaire ? 'Enregistrement en cours…' : 'Préparation de l’aperçu…');
        try {
            const reponse = await fetch(url, {
                method: formulaire ? 'POST' : 'GET', body: formulaire ? new FormData(formulaire) : null,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!reponse.ok) {
                const donnees = await reponse.json().catch(() => ({}));
                throw new Error(donnees.message || 'Opération impossible. Vérifiez votre connexion et réessayez.');
            }
            if (!formulaire) {
                if (!reponse.headers.get('Content-Type')?.includes('application/pdf')) throw new Error('Aperçu indisponible.');
                const base = @json(asset('vendor/pdfjs-4.10.38')) + '/';
                const pdfjs = await import(base + 'pdf.min.js');
                pdfjs.GlobalWorkerOptions.workerSrc = base + 'pdf.worker.min.js';
                const documentPdf = await pdfjs.getDocument({ data: await reponse.arrayBuffer(), isEvalSupported: false }).promise;
                try {
                    for (let i = 1; i <= documentPdf.numPages; i++) {
                        const page = await documentPdf.getPage(i);
                        const viewport = page.getViewport({ scale: 2 });
                        const canvas = document.createElement('canvas');
                        canvas.width = viewport.width;
                        canvas.height = viewport.height;
                        canvas.setAttribute('aria-label', 'Attestation, page ' + i);
                        await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
                        zone.querySelector('[data-pages]').append(canvas);
                    }
                } finally {
                    await documentPdf.destroy();
                }
                zone.querySelector('[data-doc]').hidden = false;
                zone.querySelector('[data-doc]').scrollIntoView({block: 'start'});
                zone.querySelector('[data-retour]').hidden = true;
            } else {
                const resultat = await reponse.json();
                const fragment = document.createElement('template');
                fragment.innerHTML = resultat.html;
                const nouvelle = fragment.content.querySelector('[data-emission]');
                zone.replaceWith(nouvelle);
                informer(nouvelle, resultat.message);
                document.dispatchEvent(new CustomEvent('diplomes:actualiser'));
            }
        } catch (erreur) {
            informer(zone, erreur.message, true);
        } finally {
            zone.removeAttribute('aria-busy');
        }
    }
    document.addEventListener('submit', event => {
        const zone = event.target.closest('[data-emission]');
        if (!zone) return;
        event.preventDefault();
        charger(zone, event.target.action, event.target);
    });
    document.addEventListener('click', event => {
        const zone = event.target.closest('[data-emission]');
        if (!zone) return;
        const lien = event.target.closest('[data-apercu]');
        if (lien && !event.ctrlKey && !event.metaKey) {
            event.preventDefault();
            charger(zone, lien.href, null);
        }
        if (event.target.closest('[data-fermer]')) fermer(zone);
    });
})();
</script>
@endif
