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
</style>
