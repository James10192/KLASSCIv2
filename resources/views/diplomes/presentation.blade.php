@push('styles')
<style>
.dip-wrap [data-registre-preuve][hidden] { display:none!important; }
.dip-wrap {
    --dip-ink:#0f172a;
    --dip-blue:#0453cb;
    --dip-line:#dae4f2;
    font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",system-ui,sans-serif;
    font-variant-numeric:tabular-nums;
    line-height:1.5;
    caret-color:var(--dip-blue);
    scrollbar-color:#5e91de #f8fafc;
}
.dip-wrap ::selection {color:white;background:var(--dip-blue)}
.dip-wrap .dip-hero {
    display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:1rem;
    background:linear-gradient(135deg,#0a3d8f,#0453cb 40%,#3b7ddb);
    border-radius:18px;padding:1.25rem;margin:0 0 1.25rem;color:#fff;
}
.dip-wrap>a+.dip-hero {margin-top:1rem}
.dip-wrap .dip-heading>div,.dip-wrap .dip-field>.au-select {min-width:0}
.dip-wrap .dip-field>.au-select {width:100%}
.dip-wrap .dip-grid {column-gap:1.5rem;row-gap:1.25rem}
.dip-wrap .dip-field :is(input,textarea):focus-visible {outline:3px solid #0453cb;outline-offset:2px}
.dip-wrap .dip-field :is(input,textarea):hover {border-color:#5e91de}
.dip-wrap .dip-card>.dip-actions:last-child:not(:first-child) {margin-top:1rem}
.dip-wrap .dip-card>.dip-line:has(h2) {padding-bottom:0}
.dip-wrap .dip-heading {display:flex;align-items:center;gap:1rem;flex:1 1 26rem}
.dip-wrap .dip-heading>i {display:grid;place-items:center;background:#ffffff24;border:1px solid #ffffff50;border-radius:14px;flex:none;width:52px;height:52px;font-size:1.4rem}
.dip-wrap .dip-heading h1 {margin:0;color:white;line-height:1.18;text-wrap:balance}
.dip-wrap .dip-heading p {color:#fff;font-size:.9375rem;max-width:58ch;margin:.5rem 0 0}
.dip-wrap .dip-hero a.dip-btn {background:white;color:#033a8e;border-color:transparent}
.dip-wrap .dip-hero a.dip-btn:hover {color:#033a8e;background:#eaf2ff}
.dip-wrap .dip-hero a:focus-visible {outline-color:white}
.dip-wrap .dip-card {border-radius:14px;border:none;box-shadow:0 1px 3px #12346414,0 8px 24px #12346409}
.dip-wrap .dip-card .dip-card {box-shadow:none;border-radius:0;border-top:1px solid var(--dip-line);padding-inline:0}
.dip-wrap .dip-card h2 {color:var(--dip-ink);letter-spacing:-.015em;line-height:1.35;margin-bottom:1rem}
.dip-wrap .dip-line h2 {margin:0}
.dip-wrap h2>i {color:var(--dip-blue);margin-right:.5rem}
.dip-wrap .dip-card>.dip-line:first-child {padding-top:0}
.dip-wrap .dip-card>.dip-line:last-child {padding-bottom:0}
.dip-wrap .dip-line>* {min-width:0;max-width:100%}
.dip-wrap .dip-line p {margin:.25rem 0;color:#465a75}
.dip-wrap .dip-alert {border:0}
.dip-wrap .dip-btn,.dip-wrap a:not(.dip-btn),.dip-wrap .au-select-trigger {min-height:44px;transition:background .2s ease,color .2s ease}
.dip-wrap .dip-actions {gap:.5rem}
.dip-wrap .dip-actions .dip-field {flex-basis:14rem}
.dip-wrap .dip-actions .dip-field:first-of-type {flex-basis:18rem}
.dip-wrap .dip-field input::placeholder {color:#536884;opacity:1}
.dip-wrap section>[data-dip-filter] {border-top:1px solid var(--dip-line);padding-top:1rem;margin-top:.5rem}
.dip-wrap [data-dip-results]:has(>article) {background:white;border-radius:14px;box-shadow:0 2px 10px #1234640d}
.dip-wrap [data-dip-results]>article.dip-card {margin:0;box-shadow:none;padding:1rem;border-radius:0;background:transparent}
.dip-wrap [data-dip-results]>article+article {border-top:1px solid var(--dip-line)}
.dip-wrap [data-dip-results]>article:hover {background:#f5f9ff}
.dip-wrap [data-dip-results]>article .dip-line+.dip-line {border:0;padding-top:0}
.dip-wrap [data-dip-results]>article .dip-line:first-child strong {font-size:1.0625rem;color:var(--dip-ink)}
.dip-wrap [data-dip-results]>article .dip-line div>.dip-badge {background:#edf1f7;color:#334155;margin-right:.5rem}
.dip-wrap [data-dip-results]>p.dip-card {text-align:center;padding:2rem;color:#465a75}
.dip-wrap details>summary {cursor:pointer;color:#033a8e;font-weight:600}
.dip-wrap details[open]>summary {margin-bottom:1rem}
@media(max-width:576px){
    .dip-wrap .dip-heading {align-items:flex-start;gap:.75rem}
    .dip-wrap .dip-heading>i,.dip-wrap .dip-hero .dip-btn i {display:none}
    .dip-wrap .dip-hero {padding:.625rem .75rem;gap:.5rem;margin-bottom:.625rem}
    .dip-wrap .dip-heading h1 {font-size:1.125rem}
    .dip-wrap .dip-heading p {font-size:.84375rem;line-height:1.25;margin-top:.125rem}
    .dip-wrap .dip-hero .dip-actions {display:flex;flex-wrap:wrap;gap:.25rem}
    .dip-wrap .dip-hero .dip-actions a.dip-btn {flex:1 1 min-content;min-width:min-content;line-height:1.2;padding:.125rem .25rem;overflow-wrap:normal;text-align:center;justify-content:center}
    .dip-wrap .dip-hero a.dip-btn {font-size:.8125rem;padding:.375rem;min-height:44px;white-space:normal}
    .dip-wrap .dip-actions {width:100%}
    .dip-wrap .dip-actions>:is(a,button) {flex:1 1 auto;justify-content:center}
    .dip-wrap .dip-field input:not([type=checkbox]),.dip-wrap .au-select-trigger {font-size:1rem}
    .dip-wrap .dip-btn {padding-inline:.75rem}
}
@media(min-width:768px){
    .dip-wrap .dip-hero {padding:1.5rem}
    .dip-wrap [data-dip-results]>article.dip-card {padding:1.25rem 1.5rem}
}
@media(min-width:992px){.dip-wrap .dip-hero {padding:2rem 2.5rem 1.5rem}}
@media(prefers-reduced-motion:reduce){.dip-wrap * {transition:none!important}}
@media print, (forced-colors:active){
    .dip-wrap .dip-hero,.dip-wrap .dip-heading :is(h1,p) {color:CanvasText;background:Canvas}
}
</style>
@endpush
