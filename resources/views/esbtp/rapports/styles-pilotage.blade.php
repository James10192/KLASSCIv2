#rapport-pedagogique {
    --rp-blue:#0453cb;
    --rp-ink:#0f172a;
    --rp-muted:#475569;
    --rp-line:#dbe4ef;
    font-family:system-ui,-apple-system,sans-serif;
    font-variant-numeric:tabular-nums;
    color:var(--rp-ink);
    min-width:0;
}
#rapport-pedagogique .rdx-hero {
    background:linear-gradient(135deg,#0a3d8f 0%,#0453cb 40%,#3b7ddb 100%);
    color:white; border-radius:18px; padding:1rem; margin-bottom:1rem;
}
#rapport-pedagogique .rdx-hero p { color:white; display:block; overflow:visible; }
#rapport-pedagogique .rdx-hero .rdx-btn { min-height:44px; }
#rapport-pedagogique .rdx-hero h1 { color:white; letter-spacing:-.025em; }
#rapport-pedagogique .rdx-kpi-label { color:inherit; opacity:1; }
#rapport-pedagogique :focus-visible { outline:3px solid var(--rp-blue); outline-offset:3px; }
#rapport-pedagogique .rdx-hero :focus-visible { outline-color:white; }
#rapport-pedagogique :is(.rp-sheet,.rp-toolbar) {
    background:#fff; border-radius:14px; min-width:0; border:1px solid var(--rp-line);
    box-shadow:0 2px 4px #0f172a08,0 12px 32px #033a8e0a;
}
.rp-sheet {
    container:rapport / inline-size;
}
.rp-toolbar,.rp-detail { padding:1rem; }
.rp-toolbar { margin-bottom:1rem; }
.rp-views {
    display:flex; padding:.5rem; gap:.25rem; min-width:0; border:0;
    border-bottom:1px solid var(--rp-line); margin:0;
}
#rapport-pedagogique .rp-views label { position:relative; flex:1; min-width:0; cursor:pointer; }
.rp-views input { position:absolute; inset:0; width:100%; height:100%; margin:0; opacity:0; cursor:pointer; }
.rp-views span {
    display:flex; align-items:center; justify-content:center; gap:.5rem; min-height:44px;
    height:100%; padding:.5rem .25rem; border-radius:8px; overflow-wrap:anywhere;
}
.rp-views input:checked + span { box-shadow:inset 0 -3px #0453cb; background:#e7f0ff; color:#033a8e; font-weight:700; }
.rp-views input:focus-visible + span { outline:3px solid var(--rp-blue); }
.rp-views input:not(:checked):hover + span { color:#033a8e; background:#eff6ff; }
@container rapport (max-width:30rem) {
    .rp-views span i { display:none; }
    #rapport-pedagogique .rp-views label { font-size:.8125rem; }
}
@container rapport (min-width:40rem) {
    #rapport-pedagogique .rp-views label { flex:0 1 10rem; font-size:1rem; }
}
@media screen {
    .rp-sheet:has(.rp-views input:checked) > .rp-detail { display:none; }
    .rp-sheet:has([value="principal"]:checked) > #rp-principal,
    .rp-sheet:has([value="detail"]:checked) > #rp-detail { display:block; }
    .rp-sheet:has([value="calcul"]:checked) > #rp-calcul { display:grid; }
    #rapport-pedagogique .rp-detail .rp-empty {
        margin:0; padding:1.5rem 1rem; text-align:center; background:#f8fafc; border-radius:10px;
    }
    .rp-empty i { display:block; font-size:1.75rem; color:#0453cb; margin-bottom:.75rem; }
    .rp-matrix tbody tr:nth-child(even) > :not(.rp-gap) { background:#f8fafc; }
}
@media print { .rp-views { display:none; } }
@media (forced-colors:active) {
    .rp-views input:checked + span { border:2px solid Highlight; text-decoration:underline; }
}
.rp-detail p { line-height:1.6; color:var(--rp-muted); margin-bottom:0; }
.rp-method { background:#f8fafc; border-radius:0 0 16px 16px; font-size:.9375rem; }
.rp-method p { max-width:76ch; margin:0 0 .75rem; }
.rp-method p:last-child { margin:0; }
.rp-method p + h2 { margin-top:1.5rem; }
.rp-checks { list-style:none; margin:1rem 0 0; padding:0; }
.rp-checks li { display:flex; align-items:center; gap:.5rem 1rem; flex-wrap:wrap; padding:.875rem 0; border-top:1px solid var(--rp-line); }
.rp-checks strong { color:#033a8e; font-size:1.5rem; }
.rp-checks div { flex:1 1 14rem; font-weight:600; }
.rp-checks small { display:block; color:var(--rp-muted); font-weight:400; }
.rp-checks span { font-size:.875rem; }
.rp-pending { color:#92400e; font-weight:650; }
.rp-toolbar,.rp-filter { display:flex; flex-wrap:wrap; align-items:end; gap:1rem; }
.rp-toolbar { position:relative; overflow:visible; }
.rp-toolbar:has(.au-select-trigger--open),.rp-filter:has(.au-select-trigger--open) { position:relative; z-index:1000; }
.rp-control,.rp-filter > label { display:grid; gap:.5rem; flex:1 1 100%; min-width:0; }
#rapport-pedagogique label { color:#334155; font-size:.875rem; font-weight:600; margin:0; }
#rapport-pedagogique .au-select { min-width:0; width:100%; }
#rapport-pedagogique .au-select-trigger,.rp-filter input,.rp-submit {
    min-height:44px; border-radius:10px; font-size:1rem;
}
.rp-submit { width:100%; border:none; background:var(--rp-blue); color:white; padding:.5rem 1rem; font-weight:600; }
.rp-submit i { margin-right:.5rem; }
.rp-submit:hover { background:#033a8e; }
.rp-submit:disabled { opacity:.65; cursor:wait; }
.rp-toolbar [role=status]:empty { display:none; }
.rp-detail { min-width:0; overflow-wrap:anywhere; }
.rp-detail h2 { font-size:1.375rem; line-height:1.25; font-weight:700; letter-spacing:-.02em; color:var(--rp-ink); margin:0 0 1rem; }
.rp-sem p { font-size:.9375rem; margin:.5rem 0 0; }
.rp-ratios,.rp-progress,.rp-overview { display:grid; gap:1.5rem; margin:1rem 0; }
.rp-ratios { gap:0; margin:0; }
.rp-ratios > div {
    display:grid; align-items:center; grid-template-columns:minmax(0,1fr) auto;
    column-gap:1rem; padding:.875rem 0; font-weight:600;
}
.rp-ratios > div + div { border-top:1px solid var(--rp-line); }
.rp-ratios progress,.rp-ratios small { grid-column:1/-1; font-weight:400; }
.rp-ratios strong,.rp-progress strong { color:#033a8e; font-size:1.125rem; font-weight:650; }
@container rapport (min-width:49rem) {
    .rp-ratios > div { grid-template-columns:1fr 1fr 6rem 1.3fr; }
    .rp-ratios strong { grid-area:1/3; text-align:right; }
    .rp-ratios progress { grid-area:1/2; }
    .rp-ratios small { grid-area:1/4; text-align:right; }
    .rp-method { display:grid; grid-template-columns:1fr 2.5fr; column-gap:2rem; }
    .rp-method p { grid-column:2; }
    .rp-method p + h2 { margin-top:0; }
}
.rp-progress strong { display:block; }
.rp-progress,.rp-ratios small,.rp-overview span,.rp-key,.rp-filter small { color:var(--rp-muted); font-size:.875rem; }
.rp-sem progress { display:block; width:100%; height:.5rem; margin:.5rem 0; border:none; border-radius:8px; overflow:hidden; background:#e0ecfc; accent-color:var(--rp-blue); }
.rp-sem progress::-webkit-progress-bar { background:#e0ecfc; }
.rp-sem progress::-webkit-progress-value { background:var(--rp-blue); border-radius:8px; }
.rp-actions { display:flex; align-items:baseline; flex-wrap:wrap; gap:.5rem 1.5rem; font-size:.9375rem; padding:1rem 0 0; margin-top:1rem; border-top:1px solid var(--rp-line); color:var(--rp-muted); }
.rp-actions strong { color:var(--rp-ink); }
.rp-overview { align-items:center; padding:1.5rem 0 .5rem; border-top:1px solid var(--rp-line); }
.rp-mean { font-size:2.5rem; color:#033a8e; font-weight:700; letter-spacing:-.025em; }
.rp-mean small { font-size:1rem; color:var(--rp-muted); font-weight:500; }
.rp-spectrum { display:flex; height:12px; gap:2px; border-radius:6px; overflow:hidden; margin:1rem 0; }
.rp-key { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,150px),1fr)); gap:.5rem 1.5rem; padding:0; margin:0; }
.rp-key li { display:flex; align-items:center; gap:.5rem; }
.rp-key strong { margin-left:auto; color:var(--rp-ink); }
.rp-key i { width:10px; height:10px; border-radius:3px; }
.rp-band-0 { background:#b9d6ff; }
.rp-band-1 { background:#5e91de; }
.rp-band-2 { background:#0453cb; }
.rp-band-3 { background:#03306d; }
.rp-sem summary { padding:1rem 0; font-weight:600; color:#033a8e; cursor:pointer; }
.rp-filter { margin:1rem 0; }
.rp-filter input { min-width:0; width:100%; padding:.5rem .75rem; border:1px solid #94a3b8; background:white; color:var(--rp-ink); font-weight:400; }
.rp-filter output { line-height:44px; font-weight:600; color:#033a8e; }
.rp-filter small { flex:1 1 100%; }
.rp-sem .table-responsive { border-block:1px solid var(--rp-line); }
.rp-matrix { width:100%; font-size:.875rem; border-collapse:separate; border-spacing:0; }
.rp-matrix tr[hidden] { display:none; }
.rp-matrix :is(th,td) { padding:.875rem .75rem; text-align:right; border-bottom:1px solid var(--rp-line); white-space:nowrap; }
.rp-matrix th:first-child { text-align:left; position:sticky; left:0; background:white; max-width:8rem; white-space:normal; min-width:6rem; overflow-wrap:anywhere; }
.rp-matrix thead th,.rp-matrix thead th:first-child { background:#eff6ff; color:#033a8e; font-weight:600; }
.rp-matrix tbody tr:last-child > * { border-bottom:0; }
.rp-matrix tbody tr:hover > :not(.rp-gap) { background:#eff6ff; }
.rp-matrix .rp-gap { color:#92400e; background:#fff7ed; font-weight:700; }
.rp-matrix meter { width:5rem; vertical-align:middle; margin-right:.5rem; }
.rp-matrix meter::-webkit-meter-optimum-value { background:var(--rp-blue); }
@media (min-width:576px) {
    .rp-control,.rp-filter > label { flex:1 1 12rem; }
    .rp-submit { width:auto; }
    .rp-toolbar .rp-control { max-width:18rem; }
    .rp-key { grid-template-columns:repeat(2,minmax(0,1fr)); }
}
@media (min-width:768px) {
    .rp-detail { padding:1.5rem; }
    .rp-toolbar { padding:1rem 1.5rem; }
    .rp-detail h2 { font-size:1.5rem; }
    .rp-progress { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .rp-matrix th:first-child { max-width:16rem; }
}
@media (min-width:992px) {
    #rapport-pedagogique .rdx-hero { padding:2rem 2.5rem 1.5rem; }
    .rp-overview { grid-template-columns:minmax(12rem,2fr) 3fr; }
}
@media (forced-colors:active) {
    .rp-submit,.rp-detail,.rp-toolbar { border:1px solid ButtonText; }
}
@media print {
    .rp-filter { display:none; }
    .rp-matrix tr[hidden] { display:table-row !important; }
    #rapport-pedagogique .rp-sheet { box-shadow:none; border:0; container-type:normal; }
}

@media screen and (max-width:767px) {
    #rapport-pedagogique .rdx-hero { padding:.65rem .75rem; }
    #rapport-pedagogique .rdx-hero h1 { font-size:1.125rem; }
    #rapport-pedagogique .rdx-hero-top { gap:.4rem; }
    #rapport-pedagogique .rdx-hero .pdf-actions__label { display:inline; }
    #rapport-pedagogique .rdx-hero .pdf-actions { width:100%; }
    #rapport-pedagogique .rdx-hero .pdf-actions__btn {
        flex:1 1 auto; justify-content:center; border-radius:10px;
        padding:.375rem .45rem; color:#033a8e; background:white; font-size:.8125rem; gap:.25rem;
    }
    #rapport-pedagogique .rdx-kpis { margin-top:.45rem; gap:.25rem; }
    #rapport-pedagogique .rdx-kpi { padding:.375rem .5rem; border-radius:8px; min-height:0; justify-content:center; }
    #rapport-pedagogique .rdx-hero p { margin:.125rem 0 0; line-height:1.25; }
    #rapport-pedagogique .rdx-kpi-body { display:flex; flex-direction:row; flex-wrap:wrap; align-items:center; gap:.125rem .375rem; width:100%; }
    #rapport-pedagogique .rdx-kpi-body .rdx-kpi-label { flex:1 1 4.25rem; min-width:0; margin:0; overflow-wrap:anywhere; }
    #rapport-pedagogique .rdx-kpi-value { line-height:1.1; overflow-wrap:anywhere; }
    #rapport-pedagogique .rdx-kpi-icon { display:none; }
    #rapport-pedagogique .rdx-kpi-value { font-size:1.125rem; }
    #rapport-pedagogique .rdx-kpi-label { font-size:.8125rem; line-height:1.2; }
}
@media screen and (max-width:359px) {
    #rapport-pedagogique .rdx-kpi { padding:.25rem; }
    #rapport-pedagogique .rdx-kpi-body { flex-direction:column; align-items:flex-start; gap:.125rem; }
    #rapport-pedagogique .rdx-kpi-body .rdx-kpi-label { flex:none; width:100%; hyphens:auto; }
}

@media screen and (max-width:767px) {
    #rapport-pedagogique :is(.rp-sheet,.rp-toolbar) {background:#fff;backdrop-filter:none;border-radius:14px}
    #rapport-pedagogique #rp-annee {
        display:grid;grid-template-columns:minmax(0,1fr) 44px;align-items:end;
        padding:12px;gap:8px;margin-bottom:12px;
    }
    #rp-annee .rp-control {gap:6px}
    #rp-annee .rp-control label {font-size:.875rem;margin:0}
    #rp-annee .au-select-trigger {padding-inline:8px;gap:4px;min-height:44px}
    #rp-annee .au-select-value {white-space:normal;overflow-wrap:normal;word-break:normal}
    #rp-annee .rp-label-context {display:none}
    #rapport-pedagogique .rp-views label {flex:1 1 auto}
    #rapport-pedagogique .rp-views span {padding-inline:2px;overflow-wrap:normal}
    #rapport-pedagogique .rp-views {flex-wrap:wrap;padding-inline:4px}
    #rapport-pedagogique .rp-ratios strong {padding-right:24px}
    #rapport-pedagogique .rp-detail h2 {text-wrap:balance}
    #rp-annee .rp-submit {min-height:44px;padding:0}
    #rp-annee .rp-submit span {display:none}
    #rp-annee .rp-submit i {margin:0}
    #rp-annee [role=status] {grid-column:1/-1}
    #rapport-pedagogique #rp-annee:has(#rp-periode) {grid-template-columns:repeat(2,minmax(0,1fr))}
    #rp-annee:has(#rp-periode) .rp-submit {grid-column:1/-1}
    #rp-annee:has(#rp-periode) .rp-submit span {display:inline}
    #rp-annee:has(#rp-periode) .rp-submit i {margin-right:6px}
    #rapport-pedagogique .rp-detail {padding:14px}
}
@media screen and (min-width:440px) and (max-width:767px) {
    #rapport-pedagogique #rp-annee:has(#rp-periode) {grid-template-columns:repeat(2,minmax(0,1fr)) minmax(100px,auto)}
    #rp-annee:has(#rp-periode) .rp-submit {grid-column:auto;padding-inline:8px}
}

@media screen and (max-width:359px) {
    #rapport-pedagogique #rp-annee {padding:10px 8px;gap:6px}
    #rapport-pedagogique #rp-annee .au-select-trigger {padding-inline:5px;gap:2px;font-size:.875rem}
    #rp-annee .au-select-caret {margin:0;font-size:.625rem}
    #rapport-pedagogique .rp-views {gap:2px}
    #rapport-pedagogique .rp-ratios strong {font-size:1rem}
}

@media screen and (max-width:767px) {
    body:has(.ast-launcher) #rapport-pedagogique { padding-bottom:96px }
}

@media screen and (min-width:768px) {
    #rapport-pedagogique .rp-matrix thead th {
        white-space:normal; line-height:1.3; overflow-wrap:normal; word-break:normal;
    }
    #rapport-pedagogique .rp-matrix :is(th,td) {padding-inline:8px}
    #rapport-pedagogique .rp-matrix:has(.rp-subject) thead th:nth-child(2) {text-align:left}
    .rp-matrix .rp-subject {min-width:10rem;max-width:18rem;white-space:normal;overflow-wrap:anywhere;text-align:left}
}

/* Une seule table pour le filtrage, la lecture vocale et l’impression. */
@media screen {
    #rapport-pedagogique .table-responsive:has(> .rp-matrix) {container:rp-table / inline-size}
}
@container rp-table (max-width:56rem) {
    #rapport-pedagogique .rp-matrix,
    #rapport-pedagogique .rp-matrix tbody {display:block}
    #rapport-pedagogique .rp-matrix thead {
        position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%);
    }
    #rapport-pedagogique .rp-matrix tbody tr:not([hidden]) {
        display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr));
        gap:0 12px; padding:12px 0;
    }
    #rapport-pedagogique .rp-matrix tbody tr+tr {border-top:1px solid var(--rp-line)}
    #rapport-pedagogique .rp-matrix tbody :is(th,td) {
        position:static; max-width:none; min-width:0; text-align:left; white-space:normal;
        overflow-wrap:anywhere; padding:6px; border:0; background:transparent;
    }
    #rapport-pedagogique .rp-matrix tbody th,
    #rapport-pedagogique .rp-matrix .rp-subject {grid-column:1/-1; font-weight:650; color:#033a8e}
    #rapport-pedagogique .rp-matrix tbody th {font-size:1rem; background:#eff6ff; border-radius:6px; padding:10px}
    #rapport-pedagogique .rp-matrix td:not(.rp-subject) {
        display:flex; flex-wrap:wrap; align-items:baseline; justify-content:space-between;
        gap:2px 8px; font-weight:600; font-variant-numeric:tabular-nums;
    }
    body:has(.ast-launcher) #rapport-pedagogique .rp-matrix td:not(.rp-subject) {padding-right:20px}
    #rapport-pedagogique .rp-matrix td:not(.rp-subject)::before {
        content:attr(data-label); content:attr(data-label) / ""; color:var(--rp-muted); font-weight:400;
    }
    #rapport-pedagogique .rp-matrix .rp-gap {background:#fff7ed; border-radius:6px}
    #rapport-pedagogique .rp-matrix meter {display:none}
}
