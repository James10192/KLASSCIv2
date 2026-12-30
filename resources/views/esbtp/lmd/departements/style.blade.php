<style>
.dpt .jhm-hero {background:linear-gradient(135deg,#0a3d8f,#0453cb 45%,#2261bb)}
.dpt .jhm-hero h1{color:#fff}
.dpt .jhm-sheet{box-shadow:0 1px 2px #033a8e09,0 4px 14px #033a8e06,0 12px 36px #033a8e05}
.dpt .jhm-hero>.jhm-bar>.jhm-row:first-child{flex-wrap:nowrap}
.dpt .dpt-totals{display:flex;gap:.5rem 1.5rem;flex-wrap:wrap;border-top:1px solid #ffffff45;padding-top:.75rem;font-size:.875rem}
.dpt .dpt-totals b{font-size:1.1rem;margin-right:.25rem}
.dpt input[type=search]{min-height:46px!important}
.dpt-work,.dpt-fields{display:grid;grid-template-columns:minmax(14rem,27%) minmax(0,1fr);gap:1rem;align-items:start}
.dpt-fields{grid-template-columns:minmax(0,1fr) minmax(7rem,28%)}
.dpt .dpt-choice{display:block;text-align:left;color:var(--ink);background:white;border:0;border-left:4px solid transparent;border-radius:8px;font:inherit;min-height:44px;width:100%;padding:.75rem;cursor:pointer;overflow-wrap:anywhere}
.dpt .dpt-choice:hover,.dpt .dpt-choice[aria-pressed=true]{background:#eef5ff;color:#033a8e;border-color:var(--blue)}
.dpt-options,.dpt-list{max-height:42vh;overflow:auto;padding:4px}
.dpt .dpt-person{border-top:1px solid var(--line);padding-top:.5rem}
.dpt .dpt-search{flex:1 1 16rem}
.dpt .jhm-row:has(>.dpt-search){align-items:end}
.dpt-tree{border:1px solid #0453cb30;background:#f6f9ff;border-radius:12px;padding:.5rem}
.dpt-node{display:flex;align-items:center;position:relative;gap:.5rem;border-radius:8px;min-height:44px;margin-top:.25rem}
.dpt-node:hover{background:#0453cb0c}
.dpt-node .jhm-check{flex:1;min-width:0;font-size:.93rem}
.dpt-node button,.dpt-folder{border:0;border-radius:8px;background:transparent;min-height:44px;color:var(--blue);font:600 .88rem system-ui;cursor:pointer}
.dpt-node button:hover{background:#deebff}
.dpt .dpt-folder{flex:none;display:grid;place-items:center;width:44px;font-size:1rem;background:#e6f0ff}
.dpt span.dpt-folder{cursor:default}
.dpt-level-1{margin-left:1.6rem}
.dpt-level-2{margin-left:3.2rem}
.dpt-level-1::before,.dpt-level-2::before{content:'';position:absolute;left:calc(22px - 1.6rem);top:calc(-50% - .25rem);bottom:50%;width:.65rem;border-left:2px solid #0453cb55;border-bottom:2px solid #0453cb55;border-bottom-left-radius:7px;pointer-events:none}
.dpt small.dpt-alert{color:#a01e1e}
.dpt .dpt-save{position:sticky;bottom:.5rem;z-index:9;border-color:#accaf2;box-shadow:0 4px 24px #033a8e20}
.dpt dialog .jhm-scroll{max-height:45vh}
@media(max-width:992px){.dpt-work{grid-template-columns:minmax(0,1fr)}.dpt-list{max-height:15rem}}
@media(max-width:768px){.dpt .jhm-hero{gap:.5rem}.dpt .dpt-totals{gap:.25rem .75rem;padding-top:.5rem}.dpt-node{flex-wrap:wrap}.dpt .dpt-inherit{margin-left:3rem}.dpt-node .jhm-check{flex-basis:calc(100% - 3.5rem)}}
@media(max-width:576px){.dpt-fields{grid-template-columns:minmax(0,1fr)}.dpt .dpt-save{position:static}.dpt-tree{padding:.25rem}.dpt .dpt-folder{width:44px}.dpt-level-1{margin-left:1rem}.dpt-level-2{margin-left:2rem}.dpt-level-1::before,.dpt-level-2::before{left:0}}
@media print{.dpt-work{display:block}.dpt-options,.dpt-list{max-height:none}.dpt .dpt-choice{display:block}.dpt-node{break-inside:avoid}}
.dpt .dpt-guide {display:grid;gap:.5rem}
.dpt .dpt-guide h2 span{color:#033a8e}
.dpt .dpt-track{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,12rem),1fr));gap:.5rem}
.dpt .dpt-step{display:flex;align-items:center;text-align:left;gap:.75rem;border:1px solid var(--line);border-radius:10px;color:#033a8e;min-width:0;min-height:44px;padding:.5rem;background:#fff;font:600 .9rem/1.4 system-ui;transition:background .2s ease}
.dpt .dpt-step i{display:grid;place-items:center;flex:none;width:32px;height:32px;border-radius:8px;color:var(--blue);background:var(--light)}
.dpt .dpt-step:enabled:hover{background:var(--light);border-color:var(--blue)}
.dpt .dpt-step:disabled,.dpt .dpt-outside .dpt-choice:disabled{opacity:1;cursor:default;color:var(--ink)}
.dpt .dpt-step:enabled small{color:var(--blue)}
.dpt .dpt-step small{font-weight:400}
.dpt .dpt-step span,.dpt .dpt-fields label{min-width:0}
.dpt .dpt-count{border-radius:8px;padding:.5rem;color:#033a8e;background:var(--light);font-size:.86rem;font-weight:600}
.dpt [x-ref=formation],.dpt [data-path],.dpt summary{scroll-margin-block:6rem}
@media(max-width:992px){.dpt .dpt-track{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:576px){.dpt .dpt-track{grid-template-columns:minmax(0,1fr);gap:0}.dpt .dpt-step{border:0;border-top:1px solid var(--line);border-radius:0;padding:.5rem 0}.dpt .dpt-guide>.jhm-bar{gap:.25rem}}
@media(max-width:576px){
    .dpt .dpt-changes thead{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
    .dpt .dpt-changes tr{display:grid;grid-template-columns:minmax(0,1fr);border-top:1px solid var(--line);padding:.5rem 0}
    .dpt .dpt-changes td{border:0;padding:.25rem 0}
    .dpt .dpt-changes td[data-label]{display:grid;grid-template-columns:4rem minmax(0,1fr)}
    .dpt .dpt-changes td[data-label]::before{content:attr(data-label);font-weight:600;color:#033a8e}
}
@media print{.dpt .dpt-guide{display:none}}
.dpt .dpt-diagnostic{border-left:4px solid var(--blue);padding-block:.4rem;overflow-wrap:anywhere}
.dpt .dpt-diagnostic .dpt-count{display:inline-block;font-variant-numeric:tabular-nums}
.dpt .dpt-diagnostic .jhm-scroll{max-height:42vh}
.dpt .dpt-diagnostic td:last-child{font-weight:650;color:#033a8e;font-variant-numeric:tabular-nums}
@media(max-width:576px){.dpt .dpt-diagnostic td[data-label]{grid-template-columns:minmax(0,42%) minmax(0,1fr);gap:.5rem}}
@media print{.dpt .dpt-diagnostic .jhm-scroll{max-height:none}}
</style>
