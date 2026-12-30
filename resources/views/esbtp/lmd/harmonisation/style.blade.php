@include('esbtp.lmd.partials.navigation-mobile')
<style>
.jhm [x-cloak], .jhm [hidden] { display:none!important }
.jhm { --ink:#0f213b; --blue:#0453cb; --line:#dce3ef; --light:#f4f8ff; color:var(--ink); font: .93rem/1.45 system-ui,sans-serif; font-variant-numeric:tabular-nums; overflow-wrap:anywhere }
.jhm *, .jhm *::before, .jhm *::after { box-sizing:border-box }
.jhm h1,.jhm h2,.jhm h3,.jhm p {margin:0;color:inherit}
.jhm h1 {font-size:1.45rem;font-weight:700}
.jhm h2 {font-size:1.15rem;font-weight:700}
.jhm h3 {font-size:1rem;font-weight:650}
.jhm small {display:block;color:#52657d;font-size:.84rem}
.jhm-row,.jhm-bar {display:flex;align-items:center;gap:.5rem;flex-wrap:wrap}
.jhm-bar {justify-content:space-between;gap:1rem}
.jhm-stack {display:grid;grid-template-columns:minmax(0,1fr);align-content:start;gap:1rem}
.jhm-grid {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,11rem),1fr));gap:.75rem;align-items:end}
.jhm-progress summary {min-height:44px;line-height:1.6;padding:.5rem;cursor:pointer}
.jhm-progress summary span {display:inline-block;margin-inline:.5rem;color:var(--blue)}
.jhm-progress progress {width:min(100%,10rem);vertical-align:middle;accent-color:var(--blue)}
.jhm-grid>* {min-width:0}
.jhm-hero {background:linear-gradient(135deg,#0a3d8f,#0453cb 50%,#296ac0);border-radius:18px;color:#fff;padding:1.5rem 2rem}
.jhm-hero p {font-size:.9rem;color:#ecf5ff}
.jhm-hero-icon {background:#ffffff22;width:52px;height:52px;border-radius:14px;display:grid;place-items:center;font-size:1.35rem;flex-shrink:0}
.jhm .jhm-btn {display:inline-flex;align-items:center;justify-content:center;gap:.5rem;padding:.5rem .875rem;min-height:44px;border-radius:9px;border:1px solid #b8cbe6;background:#fff;color:var(--blue);text-decoration:none;font:600 .875rem/1.3 system-ui;cursor:pointer;text-align:center}
.jhm .jhm-btn:hover {background:#e8f1ff}
.jhm .jhm-main,.jhm .jhm-btn[aria-pressed=true] {color:white;background:var(--blue);border-color:var(--blue)}
.jhm .jhm-main:hover,.jhm .jhm-btn[aria-pressed=true]:hover {background:#033a8e}
.jhm .jhm-glass {color:white;border-color:#ffffff88;background:#ffffff15}
.jhm .jhm-glass:hover {color:white;background:#ffffff30}
.jhm :disabled{opacity:.55;cursor:not-allowed}
.jhm :focus-visible {outline:3px solid #327ae4;outline-offset:2px;box-shadow:0 0 0 2px #fff}
.jhm-sheet {background:white;border:1px solid var(--line);border-radius:14px;padding:1rem;min-width:0}
.jhm label, .jhm fieldset {margin:0;color:#314662;font-size:.86rem;font-weight:600}
.jhm fieldset {padding:0;border:0;min-width:0}
.jhm label {display:flex;flex-direction:column;gap:.35rem}
.jhm label.jhm-check {display:flex;flex-direction:row;align-items:center;min-height:44px;gap:.5rem;cursor:pointer}
.jhm input:not([type=radio],[type=checkbox],.au-select-search input),.jhm textarea {width:100%;min-width:0;background:white;color:var(--ink);font:400 1rem/1.3 system-ui;padding:.6rem .75rem;border-radius:9px;border:1px solid #c4d2e5;min-height:44px}
.jhm input:is([type=checkbox],[type=radio]) {width:1.15rem;height:1.15rem;accent-color:var(--blue);flex-shrink:0}
.jhm .au-select {display:flex;width:100%}
.jhm .au-select-trigger{min-height:44px}
.jhm details>summary {color:#033a8e;cursor:pointer;font-weight:650;padding:.7rem 0;min-height:44px}
.jhm details[open]>summary {margin-bottom:.5rem;border-bottom:1px solid var(--line)}
.jhm-scroll {overflow:auto}
.jhm table {border-collapse:collapse;width:100%;text-align:left;font:inherit;color:inherit}
.jhm th,.jhm td {padding:.65rem .75rem;border-bottom:1px solid var(--line);vertical-align:middle}
.jhm th {font-size:.85em;background:#f6f8fc;color:#415671;font-weight:600}
.jhm tbody tr:last-child td {border-bottom:0}
.jhm tr[aria-current=true] {background:var(--light);box-shadow:inset 3px 0 var(--blue)}
.jhm .jhm-num {text-align:right;white-space:nowrap}
.jhm .jhm-info,.jhm .jhm-error {padding:.75rem 1rem;background:var(--light);color:#033a8e;border-left:4px solid var(--blue);border-radius:4px}
.jhm .jhm-error {color:#991b1b;background:#fff3f3;border-color:#dc2626}
.jhm-work {display:grid;grid-template-columns:minmax(0,1fr) minmax(20rem,42%);gap:1rem;align-items:start}
.jhm dialog {position:fixed;inset:0;margin:auto;border:0;border-radius:16px;padding:1.25rem;width:min(620px,calc(100vw - 24px));max-height:calc(100dvh - 24px);overflow:auto;color:var(--ink);background:white}
.jhm dialog::backdrop {background:rgba(8,25,51,.55)}
@media(max-width:992px){.jhm-work{grid-template-columns:minmax(0,1fr)}}
@media(max-width:768px){.jhm-hero{padding:1rem}.jhm-hero-icon{display:none}.jhm h1{font-size:1.18rem}.jhm-sheet{padding:.75rem}.jhm th,.jhm td{padding:.6rem .5rem}}
@media(max-width:576px){.jhm .jhm-btn{flex-grow:1}.jhm .jhm-grid {grid-template-columns:minmax(0,1fr)}}
@media print{.jhm .jhm-controls,.jhm button{display:none!important}.jhm-work{display:block}.jhm-scroll{overflow:visible}.jhm-hero{background:white;color:black}.jhm-hero p{color:black}}
</style>
