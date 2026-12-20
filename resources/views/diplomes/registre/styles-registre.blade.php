@push('styles')
<style>
.dip-register {
    --reg-cols:minmax(0,3fr) minmax(0,4fr) 9rem 10rem;
    --reg-rule:1px solid #dce5f2;
}
.dip-register .reg-tools {background:white;border:var(--reg-rule);border-radius:14px 14px 0 0;padding:1.25rem 1.5rem 0}
.dip-register .reg-tools h2 {margin:0;font-size:1.125rem;color:#0f172a}
.dip-register .reg-tools h2 i {color:#0453cb;margin-right:.375rem}
.dip-register .reg-tools>[data-dip-filter] {display:block;border:0;margin:0;padding:1rem 0 0}
.dip-register .reg-search {display:flex;align-items:center;gap:.5rem;flex-wrap:wrap}
.dip-register .reg-search label {display:flex;flex:1 1 12rem;min-width:0;align-items:center;gap:.75rem;background:#f8fafc;border:1px solid #8393a8;border-radius:10px;padding:0 .875rem;margin:0;color:#475569}
.dip-register .reg-search label:focus-within,.dip-register .reg-states input:focus-visible+span {outline:3px solid #0453cb;outline-offset:2px}
.dip-register .reg-search label input[type=search] {color:#0f172a;min-width:0;width:100%;font-size:1rem;min-height:44px;margin:0;padding:0;border:0;background:none;outline:0;box-shadow:none}
.dip-register .reg-search input::placeholder {color:#475569}
.dip-register .reg-states {display:flex;flex-wrap:wrap;gap:.25rem .75rem;border:0;padding:0;margin:1rem 0 0;min-width:0}
.dip-register .reg-states label {position:relative;margin:0;cursor:pointer;min-width:0}
.dip-register .reg-states input[type=radio] {position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer;margin:0}
.dip-register .reg-states span {min-height:44px;display:flex;align-items:center;justify-content:center;padding:.5rem .75rem;font-size:.9375rem;color:#475569;font-weight:550;border-bottom:3px solid transparent}
.dip-register .reg-states label:hover span {background:#f1f6ff}
.dip-register .reg-states input:checked+span {color:#0347ac;border-color:currentColor;font-weight:700}
.dip-register .reg-columns {display:none}
.dip-register>p[role=status]:empty {display:none}
.dip-wrap.dip-register>[data-dip-results] {border:var(--reg-rule);border-top:0;margin:0;background:#fff}
.dip-wrap.dip-register>[data-dip-results]>article.dip-record {background:white;padding:1rem 1.5rem;margin:0;box-shadow:none;border-radius:0}
.dip-wrap.dip-register>[data-dip-results]>article.dip-record:last-of-type {border-radius:0 0 14px 14px}
.dip-wrap.dip-register .dip-record .reg-name {color:#0f172a;overflow-wrap:anywhere}
.dip-wrap.dip-register .dip-record .reg-decision {color:#334155;font-weight:600}
@container dip-work (min-width:52rem) {
    .dip-register .reg-columns {display:grid;grid-template-columns:var(--reg-cols);padding:.75rem 1.5rem;gap:1rem;background:#f1f5fb;color:#334155;font-size:.875rem;font-weight:650;border:var(--reg-rule);border-top:0}
    .dip-register .reg-columns span:last-child {text-align:right}
    .dip-wrap.dip-register>[data-dip-results]>article.dip-record {grid-template-columns:var(--reg-cols)}
}
 .dip-register .reg-tools .reg-toggle,.dip-register .reg-search button>i {display:none}
@container dip-work (max-width:40rem) {
    .dip-register .reg-tools .reg-toggle:not([x-cloak]) {display:inline-flex}
    .dip-register .reg-tools #reg-actions.reg-collapsed {display:none}
    .dip-register .reg-tools>.dip-line {padding:0;gap:.25rem}
    .dip-register .reg-tools h2 {font-size:1rem;flex:1 1 8rem;overflow-wrap:anywhere}
    .dip-register .reg-tools h2 i,.dip-register .reg-search label i,.dip-register .reg-search button>span {display:none}
    .dip-register .reg-search button>i {display:inline;margin:0}
    .dip-register .reg-tools .reg-search>button.dip-btn {flex:0 0 44px;padding:0}
    .dip-register .reg-search>a {flex-basis:100%}
    .dip-register .reg-tools>[data-dip-filter] {padding-top:.5rem}
    .dip-register .reg-tools {padding:1rem .75rem 0}
    .dip-register .reg-tools>.dip-line>.dip-actions {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.5rem;width:100%}
    .dip-register .reg-tools>.dip-line>.dip-actions>a:last-child:nth-child(odd) {grid-column:1/-1}
    .dip-register .reg-tools .dip-btn {font-size:.875rem;padding:.5rem;justify-content:center}
    .dip-register .reg-search label {flex-basis:7rem;padding-inline:.5rem}
    .dip-register .reg-search>.dip-btn {flex:auto}
    .dip-register .reg-states {display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:.25rem;margin:.75rem 0}
    .dip-register .reg-states label {grid-column:span 2}
    .dip-register .reg-states label:nth-last-child(-n+2) {grid-column:span 3}
    .dip-register .reg-states span {font-size:.8125rem;padding:.25rem;border-radius:8px;background:#f1f5fb;line-height:1.2;text-align:center;border:1px solid transparent;height:100%}
    .dip-register .reg-states input:checked+span {background:#eaf2ff}
    .dip-wrap.dip-register>[data-dip-results]>article.dip-record {padding:1rem}

    .dip-register .reg-tools {background:#fff;border-radius:14px;padding-top:.75rem}
    .dip-register .reg-search {gap:0}
    .dip-register .reg-search label {flex:1 1 6rem;border:0;background:#f1f5fa;border-radius:10px 0 0 10px;padding-inline:10px 0}
    .dip-register .reg-search label input[type=search]::placeholder {font-size:.875rem}
    .dip-register .reg-tools .reg-search>button.dip-btn {border:0;border-radius:0;background:#f1f5fa;color:#0347ac;margin:0}
    .dip-register .reg-tools .reg-search>button[data-reg-clear] {border-radius:0 10px 10px 0;color:#475569}
    .dip-register .reg-search label:focus-within {position:relative;z-index:1}
    .dip-register .reg-states {grid-template-columns:repeat(10,minmax(0,1fr));margin:.625rem 0}
    .dip-register .reg-states label {grid-column:span 3}
    .dip-register .reg-states label:nth-child(4) {grid-column:span 4}
    .dip-register .reg-states label:nth-last-child(-n+2) {grid-column:span 5}
    .dip-register .reg-states span {padding:.25rem .125rem}
    .dip-register .reg-states input:checked+span {background:#0453cb;color:white;border-color:#0453cb}
    .dip-wrap.dip-register>[data-dip-results] {margin-top:12px;border-radius:14px;overflow:visible}
    .dip-wrap.dip-register>[data-dip-results]>article.dip-record:first-child {border-radius:14px 14px 0 0}
    .dip-wrap.dip-register>[data-dip-results]>article.dip-record:only-child {border-radius:14px}
    .dip-register .dip-record>.dip-line:first-child {display:flex;flex-wrap:wrap;gap:6px;align-items:start;justify-content:space-between;padding:0}
    .dip-register .dip-record>.dip-line:first-child>div {flex:1 1 9rem}
    .dip-register .dip-record .reg-name {font-size:1.0625rem}
    .dip-register .dip-record .dip-line:last-child>a.dip-btn {justify-content:space-between;background:white;border-radius:0;border-top:1px solid #e2e8f0;padding-inline:0;margin:0}

}
</style>
@endpush
