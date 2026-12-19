<style>
#dm-root { display:block; width:100%; min-width:0; container-type:inline-size; --dm-blue:#0453cb; font-family:system-ui,sans-serif; color:#0f172a; padding:clamp(12px,2.5vw,32px); max-width:1600px; margin:auto; }
#dm-root h1 {font-size:clamp(1.35rem,2vw,2rem); font-weight:750; margin:0 0 6px;letter-spacing:-.025em;}
#dm-root h2 {font-size:1.1rem;font-weight:700; margin:0 0 12px}
#dm-root .dm-muted {color:#526479; font-size:.88rem; line-height:1.5}
#dm-root .main-card {padding:20px;margin:0; border:1px solid #dce6ef; border-radius:16px; background:white;min-width:0;}
#dm-root .dm-tabs, #dm-root .dm-actions {display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:16px 0}
#dm-root .dm-grid {display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.05fr);gap:20px;align-items:start}
#dm-root .dm-two {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
#dm-root .dm-side {min-width:0; position:sticky;top:80px}
#dm-root label {display:block;margin:10px 0 0;font-size:.89rem;font-weight:600}
#dm-root input:not([type=hidden],[type=checkbox]), #dm-root select, #dm-root textarea {font:inherit;font-weight:400;color:#1e293b;width:100%;max-width:100%;border:1px solid #cbd5e1;border-radius:9px;padding:9px;margin-top:5px;background:#fff}
#dm-root input[type=color] {height:42px; padding:4px}
#dm-root input[type=checkbox] {accent-color:var(--dm-blue);vertical-align:middle}
#dm-root details {border-top:1px solid #e2e8f0;padding:0 0 8px}
#dm-root summary {font-weight:650;color:#0f172a;cursor:pointer;padding:15px 0 7px;min-height:44px}
#dm-root .dm-order,#dm-root .dm-version {display:flex;gap:10px;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid #edf2f7;flex-wrap:wrap}
#dm-root .dm-order button {border:1px solid #cbd5e1;border-radius:6px;background:white;min-width:44px;height:44px;color:var(--dm-blue)}
#dm-root .dm-order button:disabled,#dm-root .btn-acasi:disabled {opacity:.48;cursor:not-allowed}
#dm-root .btn-acasi {display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 14px;border-radius:10px;font-weight:600;border:1px solid #d8e3f1;white-space:normal}
#dm-root .btn-acasi.primary {background:var(--dm-blue);color:white;border-color:var(--dm-blue)}
#dm-root .btn-acasi.secondary {color:var(--dm-blue);background:#f5f9ff}
#dm-root .dm-empty {display:grid;place-items:center;text-align:center;background:#f4f8fc;border-radius:12px;padding:32px 16px;min-height:220px;align-content:center;gap:16px}
#dm-root #dm-frame {max-height:68vh; overflow:auto; background:#e7edf4; padding:8px; border-radius:10px; overscroll-behavior:contain}
#dm-root canvas {display:block; width:100%; height:auto; background:white; box-shadow:0 2px 5px #16375f25}
#dm-root #dm-frame:fullscreen {max-height:100vh; padding:16px}
#dm-root #dm-frame:fullscreen canvas {max-width:960px;margin:auto}
#dm-root .dm-side {align-self:start}
#dm-root .dm-two > * {min-width:0;overflow-wrap:anywhere}
@container (max-width:800px){#dm-root .dm-grid{grid-template-columns:minmax(0,1fr)}#dm-root .dm-side{position:static}}
@container (max-width:440px){#dm-root .dm-two{grid-template-columns:1fr}}
#dm-root .dm-result:not(:empty) {padding:12px 16px;margin:12px 0;border-radius:10px;background:#eef5ff;color:#133d74;white-space:pre-line}
#dm-root .dm-result[data-error]:not(:empty) {background:#fff1f2;color:#991b1b}
#dm-root .dm-flag {font-size:.8rem;background:#e9f7ef;color:#175e39;padding:4px 9px;border-radius:8px}
#dm-root [hidden] {display:none!important}
@media(max-width:1000px){#dm-root .dm-grid{grid-template-columns:minmax(0,1fr)}#dm-root .dm-side{position:static}}
#dm-root .dm-actions {gap:8px}
#dm-root .btn-acasi {font-size:.86rem;min-height:44px;line-height:1.4}
#dm-root .btn-acasi.secondary {background:white;color:#253b52;border-color:#d8e1eb}
#dm-root .btn-acasi:not(:disabled):hover {filter:brightness(.96)}
#dm-root .dm-side {min-width:0}
#dm-root #dm-preview {scroll-margin-top:90px}
#dm-root #dm-view {display:flex;flex-wrap:wrap;align-items:center;gap:8px}
#dm-root #dm-frame .dm-actions {margin:0 0 8px;justify-content:space-between}
#dm-root #dm-page {font-size:.8rem;font-weight:650;color:#40576c;padding:0 6px}
#dm-root #dm-frame .btn-acasi {padding:6px 10px;min-height:44px}
#dm-root #dm-preview h2 {display:flex;gap:10px;align-items:center}
#dm-root .dm-version:last-child {border:0}
#dm-root .dm-identity {margin:18px 0;padding:16px;background:#f2f6fd;border-radius:12px}
#dm-root .dm-brand {display:flex;align-items:flex-start;gap:12px;overflow-wrap:anywhere}
#dm-root .dm-brand small {display:block;color:#526479;margin-bottom:3px}
#dm-root .dm-palette {display:flex;flex:none;overflow:hidden;width:40px;height:40px;border-radius:11px}
#dm-root .dm-palette i {flex:1}
#dm-root .dm-identity .dm-actions {margin:12px 0}
#dm-root .dm-identity p {margin:0}
@media print { #dm-root .dm-grid{display:block}#dm-root .dm-side,#dm-root .dm-actions,#dm-root button{display:none} }
#dm-root .dm-header {display:flex;flex-direction:row;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;margin:0 0 22px}
#dm-root .dm-heading {flex:1 1 23rem;min-width:0}
#dm-root .dm-subtitle {margin:0;max-width:68ch}
#dm-root :is(h1,h2) i {color:var(--dm-blue);margin-right:.4em}
#dm-root .main-card {box-shadow:none;overflow-wrap:anywhere}
#dm-root .dm-tabs {margin:0 0 20px;gap:3px;padding:4px;background:#e6edf7;border-radius:14px;width:fit-content;max-width:100%}
#dm-root .dm-tabs a {display:flex;align-items:center;justify-content:center;gap:10px;min-height:44px;padding:9px 18px;color:#334155;font-size:.925rem;font-weight:600;border-radius:10px}
#dm-root :is(.dm-tabs a,.btn-acasi) {text-decoration:none}
#dm-root .dm-tabs a:hover {background:#f8fafc}
#dm-root .dm-tabs a[aria-current] {background:white;color:var(--dm-blue);box-shadow:0 2px 5px #0f172a14}
#dm-root .dm-tabs a[aria-current]::before {content:"";width:8px;height:8px;border-radius:50%;background:currentColor}
#dm-root #dm-workspace {scroll-margin-top:90px}
#dm-root .dm-empty::before {content:"";display:block;width:72px;aspect-ratio:210/297;background:white;border-radius:3px;box-shadow:0 3px 14px #0f172a21,5px 5px 0 #dce6f6;transform:rotate(-6deg)}
#dm-root .dm-empty {padding-inline:12%}
#dm-root .dm-side {display:grid;gap:18px}
#dm-root .dm-side:has(#dm-frame:not([hidden])) {position:static}
#dm-root :is(input,select,textarea):not([type=hidden],[type=checkbox]) {min-height:44px;border-color:#8393a8}
#dm-root :focus-visible {outline:3px solid var(--dm-blue);outline-offset:3px}
#dm-root summary::marker {color:var(--dm-blue)}
#dm-root .btn-acasi.primary:hover:not(:disabled) {background:#033a8e}
#dm-root .btn-acasi.secondary:hover:not(:disabled) {background:#edf4ff;color:#033a8e}
@container (max-width:560px) {
    #dm-root .dm-tabs {width:100%}
    #dm-root .dm-tabs a {flex:1 0 100%;justify-content:flex-start}
    #dm-root .main-card {padding:14px}
    #dm-root form .dm-actions > .btn-acasi {flex:1 0 100%}
    #dm-root :is(input,select,textarea):not([type=hidden],[type=checkbox]) {font-size:1rem}
}
#dm-root .dm-commands {display:flex;gap:8px;flex-wrap:wrap}
#dm-root #dm-guide {position:fixed;width:min(32rem,94vw);padding:20px;border:0;border-radius:18px;max-height:80dvh;margin:auto;color:#0f172a;background:white;box-shadow:0 16px 54px #0f172a33;overflow-wrap:anywhere}
#dm-root #dm-guide::backdrop {background:#0f172a55}
#dm-root #dm-guide.dm-tour {margin:auto auto 12px;max-height:43dvh}
#dm-root #dm-guide .dm-actions {margin:12px 0 0;justify-content:flex-end}
#dm-root #dm-guide [data-close] {margin-right:auto}
#dm-root .dm-highlight {outline:4px solid var(--dm-blue);outline-offset:3px;scroll-margin-bottom:40vh}
@media(max-width:520px) {
    #dm-root #dm-guide {padding:14px}
    #dm-root #dm-guide .btn-acasi {padding:8px}
}
</style>
