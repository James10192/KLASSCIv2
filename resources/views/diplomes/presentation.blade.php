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
/* Une seule feuille par registre, y compris après le renouvellement AJAX. */
.dip-wrap.dip-register {container:dip-work / inline-size}
.dip-wrap>a:first-child:not(.dip-btn),.dip-wrap>.dip-line:first-child>a:not(.dip-btn) {
    border:0;background:transparent;box-shadow:none;padding-inline:.5rem;color:#334d70;
}
.dip-wrap>a:first-child:not(.dip-btn):hover,.dip-wrap>.dip-line:first-child>a:not(.dip-btn):hover {background:#e6efff}
.dip-wrap>.dip-line:first-child {padding:0}
.dip-wrap>h1,.dip-wrap>.dip-line>h1 {color:var(--dip-ink);margin:.5rem 0 1.5rem;text-wrap:balance}
.dip-wrap>h1+p,.dip-wrap form.dip-card>p {color:#435977;max-width:74ch;line-height:1.55}
.dip-wrap form.dip-card>h2.dip-group {
    font-size:1rem;color:#033a8e;margin:1.5rem 0 1rem;
    display:flex;align-items:center;gap:1rem;
}
.dip-wrap .dip-group::after {content:"";height:1px;flex:1;background:var(--dip-line)}
.dip-wrap form.dip-card>.dip-grid {grid-template-columns:repeat(auto-fit,minmax(min(17rem,100%),1fr));align-items:start}
.dip-wrap form.dip-card>.dip-field {margin-block:1.5rem .5rem}
.dip-wrap form.dip-card>.dip-field+p {font-size:.875rem}
.dip-wrap .dip-field input[type=file]::file-selector-button {
    border:none;border-radius:8px;padding:.5rem .75rem;margin-right:.75rem;
    background:#eaf2ff;color:#033a8e;font:inherit;font-weight:600;cursor:pointer;
}
.dip-wrap form.dip-card:not([data-dip-filter])>.dip-btn:last-child {margin-top:.5rem}
.dip-wrap form.dip-card:has(.dip-group)>.dip-btn:last-child {display:flex;margin-left:auto}
.dip-wrap section.dip-card>form.dip-grid {align-items:end}
.dip-wrap [data-dip-lot] .dip-line:has(:checked) {background:#eef5ff}
.dip-wrap [data-dip-lot] .dip-line>label {flex:1 1 18rem;display:flex;gap:.75rem;align-items:center;min-height:44px;margin:0}
.dip-wrap [data-dip-lot] .dip-line input[type=checkbox] {flex:none}
.dip-wrap [data-dip-lot] .dip-line>.dip-badge {border-radius:8px}
.dip-wrap [data-dip-lot]>.dip-btn {margin-left:auto;display:flex}
.dip-wrap .dip-field small {font-size:.8125rem;color:#465a75}
.dip-wrap.dip-register>.dip-card:has(+[data-dip-results]) {
    margin-bottom:0;border-radius:14px 14px 0 0;border-bottom:1px solid var(--dip-line);
}
.dip-wrap.dip-register>[data-dip-results] {
    background:white;border-radius:0 0 14px 14px;box-shadow:0 6px 16px #1234640c;
}
.dip-wrap.dip-register>[data-dip-results]>p.dip-card {margin:0;box-shadow:none}
.dip-wrap [data-dip-results]>p.dip-card strong {display:block;color:var(--dip-ink);margin-bottom:.25rem}
.dip-wrap [data-dip-results]>a[data-dip-next] {margin:1rem}
.dip-wrap .dip-card [data-dip-results]:has(>article) {box-shadow:none}
.dip-wrap [data-dip-results]>article.dip-record {
    display:grid;gap:.5rem;align-items:center;font-size:.9375rem;
}
.dip-wrap .dip-record>.dip-line {display:contents}
.dip-wrap .dip-record>.dip-line>div {min-width:0}
.dip-wrap .dip-record .dip-badge {justify-self:start;border-radius:8px;padding:.25rem .5rem}
.dip-wrap .dip-record .dip-ready {background:#dcfce7;color:#166534}
.dip-wrap .dip-record .dip-pending {background:#eef3fa;color:#324967}
.dip-wrap .dip-record p {font-size:.875rem;margin:.125rem 0}
.dip-wrap .dip-record p.dip-reason {color:#92400e;font-weight:550}
.dip-wrap .dip-record p.dip-reason i {margin-right:.25rem}
.dip-wrap .dip-record a.dip-btn.secondary {background:#eef5ff;color:#033a8e;border-color:transparent}
.dip-wrap .dip-record a.dip-btn.secondary:hover {background:#dbeafe}
.dip-wrap.dip-register>details.dip-card {background:transparent;box-shadow:none;padding:.5rem}
.dip-wrap details>summary {min-height:44px;padding-block:.625rem}
@container dip-work (min-width: 52rem) {
    .dip-wrap [data-dip-results]>article.dip-record {grid-template-columns:3fr 4fr 9rem 10rem;gap:1rem}
    .dip-wrap .dip-record .dip-line:first-child>.dip-badge {grid-column:3;grid-row:1}
    .dip-wrap .dip-record .dip-line:last-child>a {justify-self:end}
    .dip-wrap .dip-record .dip-line:last-child>div {padding-left:1rem;border-left:1px solid var(--dip-line)}
}
@media(max-width:576px) {
    .dip-wrap form.dip-card:has(.dip-group)>.dip-btn:last-child {width:100%}
    .dip-wrap .dip-record .dip-line:last-child>a {margin-top:.5rem}
    .dip-wrap.dip-register section.dip-card>.dip-line>.dip-actions {display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}
    .dip-wrap.dip-register section.dip-card>.dip-line>.dip-actions>:last-child:nth-child(odd) {grid-column:1/-1}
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
@include('diplomes.styles-parcours')

@media screen and (max-width:767px) {
    body:has(.ast-launcher) .dip-wrap { padding-bottom:96px }
    .dip-wrap .dip-field input[type=file]::file-selector-button {max-width:100%;white-space:normal}
    .dip-wrap [data-dip-results]>p.dip-card.dip-empty {padding:24px 12px}
}

</style>
@endpush
