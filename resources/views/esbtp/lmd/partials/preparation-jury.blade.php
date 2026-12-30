{{-- Bouton et fenêtre « Préparer un jury ». Paramètres : $bouton (classes CSS du
     bouton), $annees, $annee (celle affichée), $classeJury et $semestreJury (contexte de la fiche). --}}
@can('lmd.bulletins.view')
@can('lmd.bulletins.export.bulk')
<button type="button" class="{{ $bouton }}" data-prj-ouvrir="{{ $anneeRegistre ?? '' }}"><i class="fas fa-table-list" aria-hidden="true"></i> Préparer un jury</button>
@push('styles')
<style>
.prj-dialog{position:fixed;inset:0;margin:auto;box-sizing:border-box;width:min(640px,calc(100vw - 24px));max-width:calc(100vw - 24px);max-height:calc(100dvh - 24px);padding:0;border:0;border-radius:16px;background:#fff;color:#1e293b;box-shadow:0 24px 60px rgba(8,25,51,.28);overflow:hidden}
.prj-dialog::backdrop{background:rgba(8,25,51,.55)}
.prj-dialog form{display:flex;flex-direction:column;max-height:calc(100dvh - 24px);margin:0}
.prj-dialog header,.prj-dialog footer{display:flex;align-items:center;gap:.6rem;padding:.85rem 1.25rem}
.prj-dialog header{justify-content:space-between;border-bottom:1px solid #e2e8f0}
.prj-dialog footer{flex-wrap:wrap;justify-content:flex-end;border-top:1px solid #e2e8f0}
.prj-dialog h2{margin:0;font-size:1.05rem;font-weight:700}
.prj-corps{padding:1rem 1.25rem;overflow-y:auto}
.prj-corps>p{margin:0 0 .9rem;font-size:.86rem;color:#475569}
.prj-formats{display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin:0 0 1rem;padding:0;border:0}
.prj-formats legend{grid-column:1/-1;float:none;margin:0;font-size:.8rem;font-weight:600}
.prj-formats label{display:flex;gap:.6rem;padding:.65rem .75rem;border:1px solid #dce3ef;border-radius:10px;cursor:pointer}
.prj-formats label:has(:checked){border-color:#0453cb;box-shadow:inset 0 0 0 1px #0453cb}
.prj-formats input{margin-top:.2rem;accent-color:#0453cb}
.prj-formats span{display:flex;flex-direction:column;font-size:.86rem;line-height:1.3}
.prj-formats small{color:#64748b}
.prj-filtres{display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-bottom:.5rem}
.prj-filtres label{display:block;margin-bottom:.3rem;font-size:.8rem;font-weight:600}
.prj-filtres .au-select{display:flex;width:100%}
.prj-filtres input{width:100%;min-height:44px;padding:.5rem .75rem;border:1px solid #dce3ef;border-radius:10px;font-size:.9rem}
.prj-filtres input:disabled,.prj-semestre:has(input:disabled){background:#f1f5f9;color:#475569;opacity:1;cursor:not-allowed;border-radius:8px}
.prj-semestre:has(input:disabled){padding:0 .6rem}
.prj-tout{min-height:44px;padding:0;border:0;background:none;color:#0453cb;font-size:.84rem;font-weight:600}
.prj-classe{margin:0;padding:.7rem 0;border:0;border-top:1px solid #e2e8f0}
.prj-classe legend{float:none;width:auto;margin:0;padding:.5rem 0 0;font-size:.9rem;font-weight:700}
.prj-classe legend small,.prj-semestre small{font-weight:400;color:#64748b}
.prj-semestre{display:inline-flex;align-items:center;gap:.6rem;min-height:44px;margin-right:1.5rem;cursor:pointer}
.prj-semestre input{width:20px;height:20px;accent-color:#0453cb}
.prj-semestre span{display:flex;flex-direction:column;font-size:.86rem;line-height:1.25}
.prj-semestre em{font-style:normal;color:#b45309}
.prj-btn{display:inline-flex;align-items:center;justify-content:center;gap:.45rem;min-height:44px;padding:0 1rem;border:1px solid #cbd8ec;border-radius:10px;background:#fff;color:#0453cb;font-size:.86rem;font-weight:600}
.prj-btn--plein{border-color:#0453cb;background:#0453cb;color:#fff}
.prj-btn:disabled{opacity:.55;cursor:not-allowed}
.prj-fermer{width:44px;height:44px;border:0;border-radius:10px;background:none;color:#64748b}
.prj-etat{flex:1 1 100%;margin:0;font-size:.84rem;color:#475569}
.prj-etat--erreur{color:#b91c1c}
.prj-vide{padding:1.5rem 0;text-align:center;color:#64748b}
@@media(max-width:576px){.prj-dialog{inset:auto 0 0;margin:0;width:100%;max-width:none;max-height:92dvh;border-radius:20px 20px 0 0}.prj-dialog form{max-height:92dvh}.prj-filtres,.prj-formats{grid-template-columns:1fr}.prj-filtres input{font-size:16px}.prj-dialog footer{padding-bottom:calc(.85rem + env(safe-area-inset-bottom))}.prj-dialog footer .prj-btn{flex:1}}
</style>
@endpush
@push('scripts')
<dialog class="prj-dialog" id="prj-dialog" aria-labelledby="prj-titre" data-url="{{ route('esbtp.lmd.preparation-jury.perimetres') }}" @isset($classeJury) data-classe="{{ $classeJury->id }}" data-semestre="{{ $semestreJury }}" @endisset>
    <form>
        <header><h2 id="prj-titre">Préparer un jury</h2><button type="button" class="prj-fermer" data-prj-fermer aria-label="Fermer"><i class="fas fa-xmark" aria-hidden="true"></i></button></header>
        <div class="prj-corps">
            <p>Documents de travail pour le jury. Ils ne remplacent pas le PV officiel et ne modifient rien.</p>
            <fieldset class="prj-formats">
                <legend>Présentation</legend>
                <label><input type="radio" name="presentation" value="tableau" checked><span><strong>Tableau de la classe</strong><small>Une ligne par étudiant : notes, moyennes, crédits, décision proposée.</small></span></label>
                <label><input type="radio" name="presentation" value="fiches"><span><strong>Fiche par étudiant</strong><small>Une page ou une feuille chacun, avec chaque évaluation.</small></span></label>
            </fieldset>
            <div class="prj-filtres">
                @isset($classeJury)
                    <input type="hidden" name="annee_universitaire_id" value="{{ $anneeId }}">
                    <div><label for="prj-annee">Année universitaire</label><input id="prj-annee" disabled value="{{ $annee?->display_name ?? $annee?->name ?? $annee?->libelle ?? $anneeId }}"></div>
                    <div><label for="prj-classe">Classe</label><input id="prj-classe" disabled value="{{ $classeJury->name }}"></div>
                @else
                <div><label>Année universitaire</label><x-au-select name="annee_universitaire_id" :value="$annee?->id" icon="fa-calendar-alt" :placeholder-is-first-option="false" :options="$annees->mapWithKeys(fn ($a) => [$a->id => $a->display_name ?? $a->name ?? $a->libelle])->all()" /></div>
                <div><label for="prj-recherche">Classe ou filière</label><input id="prj-recherche" type="search" autocomplete="off" placeholder="Rechercher"></div>
                @endisset
            </div>
            @isset($classeJury)
                <p>Le semestre {{ $semestreJury }} est fixé par la fiche de classe. Vous pouvez ajouter un autre semestre disponible.</p>
            @endisset
            <button hidden type="button" class="prj-tout" data-prj-tout>Tout cocher</button>
            <div data-prj-liste aria-live="polite"></div>
        </div>
        <footer>
            <p class="prj-etat" data-prj-etat role="status"></p>
            <button type="button" class="prj-btn" data-prj-format="pdf"><i class="fas fa-file-pdf" aria-hidden="true"></i> PDF</button>
            <button type="button" class="prj-btn prj-btn--plein" data-prj-format="excel"><i class="fas fa-file-excel" aria-hidden="true"></i> Excel</button>
        </footer>
    </form>
</dialog>
<script src="{{ asset('js/preparation-jury.js') }}?v={{ @filemtime(public_path('js/preparation-jury.js')) }}" defer></script>
@endpush
@endcan
@endcan
