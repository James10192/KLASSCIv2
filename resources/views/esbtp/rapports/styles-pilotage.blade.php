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
.rp-toolbar,.rp-detail {
    background:white; margin:0 0 1rem; padding:1rem; border-radius:14px;
    box-shadow:0 1px 3px #0f172a0d,0 6px 20px #033a8e09;
}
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
.rp-detail h2 { font-size:1.2rem; font-weight:700; letter-spacing:-.02em; color:var(--rp-ink); margin:0 0 1rem; }
.rp-sem p { font-size:.9375rem; margin:.5rem 0 0; }
.rp-ratios,.rp-progress,.rp-overview { display:grid; gap:1.5rem; margin:1rem 0; }
.rp-ratios { grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr)); }
.rp-ratios > div > div { display:flex; flex-wrap:wrap; align-items:baseline; justify-content:space-between; gap:.5rem; }
.rp-ratios strong,.rp-progress strong { color:#033a8e; font-size:1.125rem; font-weight:650; }
.rp-progress strong { display:block; }
.rp-progress,.rp-ratios small,.rp-overview span,.rp-key,.rp-filter small { color:var(--rp-muted); font-size:.875rem; }
.rp-sem progress { display:block; width:100%; height:.5rem; margin:.5rem 0; border:none; border-radius:8px; overflow:hidden; background:#e0ecfc; accent-color:var(--rp-blue); }
.rp-sem progress::-webkit-progress-bar { background:#e0ecfc; }
.rp-sem progress::-webkit-progress-value { background:var(--rp-blue); border-radius:8px; }
.rp-actions { display:flex; align-items:baseline; flex-wrap:wrap; gap:.5rem 1.5rem; font-size:.9375rem; padding:1rem; background:#eff6ff; border-radius:10px; color:#033a8e; }
.rp-overview { align-items:center; padding:1.5rem 0; border-block:1px solid var(--rp-line); }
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
.rp-sem .table-responsive { border:1px solid var(--rp-line); border-radius:10px; }
.rp-matrix { width:100%; font-size:.875rem; border-collapse:separate; border-spacing:0; }
.rp-matrix tr[hidden] { display:none; }
.rp-matrix :is(th,td) { padding:.875rem .75rem; text-align:right; border-bottom:1px solid var(--rp-line); white-space:nowrap; }
.rp-matrix th:first-child { text-align:left; position:sticky; left:0; background:white; max-width:8rem; white-space:normal; min-width:6rem; overflow-wrap:anywhere; }
.rp-matrix thead th,.rp-matrix thead th:first-child { background:#f1f5f9; color:#334155; font-weight:600; }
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
    .rp-detail { box-shadow:none; }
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
