<style>
#dm-root { display:block; width:100%; min-width:0; container-type:inline-size; --dm-blue:#0453cb; font-family:system-ui,sans-serif; color:#0f172a; padding:clamp(12px,2.5vw,32px); max-width:1600px; margin:auto; }
#dm-root h1 {font-size:clamp(1.35rem,2vw,2rem); font-weight:750; margin:0 0 6px;letter-spacing:-.025em;}
#dm-root h2 {font-size:1.1rem;font-weight:700; margin:0 0 12px}
#dm-root .dm-muted {color:#526479; font-size:.88rem; line-height:1.5}
#dm-root .dm-actions {display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:16px 0}
#dm-root .dm-two {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
#dm-root .dm-side {min-width:0; position:sticky;top:80px}
#dm-root label {display:block;margin:10px 0 0;font-size:.89rem;font-weight:600}
#dm-root input:not([type=hidden],[type=checkbox]), #dm-root select:not(.au-select-native), #dm-root textarea {font:inherit;font-weight:400;color:#1e293b;width:100%;max-width:100%;border:1px solid #cbd5e1;border-radius:9px;padding:9px;margin-top:5px;background:#fff}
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
#dm-root #dm-frame {max-height:68vh; overflow:auto; background:#e7edf4; padding:8px; border-radius:10px; overscroll-behavior:contain}
#dm-root canvas {display:block; width:100%; height:auto; background:white; box-shadow:0 2px 5px #16375f25}
#dm-root #dm-frame:fullscreen {max-height:100vh; padding:16px}
#dm-root #dm-frame:fullscreen canvas {max-width:960px;margin:auto}
#dm-root .dm-side {align-self:start}
#dm-root .dm-two > * {min-width:0;overflow-wrap:anywhere}
@container (max-width:440px){#dm-root .dm-two{grid-template-columns:1fr}}
#dm-root .dm-result:not(:empty) {padding:12px 16px;margin:12px 0;border-radius:10px;background:#eef5ff;color:#133d74;white-space:pre-line}
#dm-root .dm-result[data-error]:not(:empty) {background:#fff1f2;color:#991b1b}
#dm-root .dm-flag {font-size:.8rem;background:#e9f7ef;color:#175e39;padding:4px 9px;border-radius:8px}
#dm-root [hidden] {display:none!important}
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
#dm-root .dm-brand {display:flex;align-items:flex-start;gap:12px;overflow-wrap:anywhere}
#dm-root .dm-brand small {display:block;color:#526479;margin-bottom:3px}
#dm-root .dm-palette {display:flex;flex:none;overflow:hidden;width:40px;height:40px;border-radius:11px}
#dm-root .dm-palette i {flex:1}
#dm-root .dm-identity .dm-actions {margin:12px 0}
#dm-root .dm-identity p {margin:0}
#dm-root .dm-subtitle {margin:0;max-width:68ch}
#dm-root :is(h1,h2) i {color:var(--dm-blue);margin-right:.4em}
#dm-root .main-card {box-shadow:none;overflow-wrap:anywhere}
#dm-root :is(.dm-tabs a,.btn-acasi) {text-decoration:none}
#dm-root #dm-workspace {scroll-margin-top:90px}
#dm-root :is(input,select:not(.au-select-native),textarea):not([type=hidden],[type=checkbox]) {min-height:44px;border-color:#8393a8}
#dm-root :focus-visible {outline:3px solid var(--dm-blue);outline-offset:3px}
#dm-root summary::marker {color:var(--dm-blue)}
#dm-root .btn-acasi.primary:hover:not(:disabled) {background:#033a8e}
#dm-root .btn-acasi.secondary:hover:not(:disabled) {background:#edf4ff;color:#033a8e}
@container (max-width:560px) {
    #dm-root .main-card {padding:14px}
    #dm-root form .dm-actions > .btn-acasi {flex:1 0 100%}
    #dm-root :is(input,select:not(.au-select-native),textarea):not([type=hidden],[type=checkbox]) {font-size:1rem}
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
#dm-root .dm-header {
    display:flex; flex-direction:row; align-items:center; justify-content:space-between; flex-wrap:wrap;
    gap:12px; margin:0 0 18px; padding:0; background:none; box-shadow:none;
}
#dm-root .dm-heading {flex:1 1 25rem;min-width:0}
#dm-root .dm-heading h1 {display:flex;align-items:center;gap:12px;line-height:1.15;color:#0f172a}
#dm-root .dm-heading h1 i {display:grid;place-items:center;flex:none;width:40px;height:40px;border-radius:10px;color:#fff;background:var(--dm-blue);font-size:1.2rem;margin:0}
#dm-root #dm-workspace {background:#fff;border:1px solid #d8e1ef;border-radius:16px;box-shadow:0 4px 14px #033a8e0a}
#dm-root .dm-tabs {gap:0;margin:0;display:grid;grid-template-columns:repeat(3,1fr);border-bottom:1px solid #d8e1ef}
#dm-root .dm-tabs a {display:grid;place-items:center;min-height:52px;text-align:center;font-size:.92rem;font-weight:600;color:#475569;padding:8px;border-bottom:3px solid transparent}
#dm-root .dm-tabs a:hover {color:#033a8e}
#dm-root .dm-tabs a[aria-current] {color:var(--dm-blue);border-color:currentColor}
#dm-root .dm-short {display:none}
#dm-root .dm-grid {display:grid;grid-template-columns:minmax(0,1.18fr) minmax(0,1fr);align-items:start}
#dm-root .dm-grid .main-card {padding:clamp(16px,2vw,28px);margin:0;min-width:0;border:0;background:none;border-radius:0}
#dm-root .dm-grid h2 {margin:0 0 4px}
#dm-root .dm-grid > section {border-left:1px solid #d8e1ef}
#dm-root .dm-grid > .dm-archive {grid-column:1/-1;border-left:0;border-top:1px solid #d8e1ef}
#dm-root .dm-side:has(#dm-frame:not([hidden])) {position:static}
#dm-root .dm-identity {padding:16px 0 6px;border-top:1px solid #d8e1ef}
#dm-root .dm-empty {display:grid;justify-items:center;align-content:center;gap:16px;text-align:center;margin-top:14px;padding:24px 12px;background:#edf2f9;border-radius:8px}
#dm-root .dm-empty > div:last-child {max-width:40ch}
#dm-root .dm-empty strong {color:#1e293b}
#dm-root .dm-sheet {
    display:flex;align-items:center;flex-direction:column;justify-content:space-between;
    width:min(68%,220px);aspect-ratio:210/297;gap:12px;padding:20px 14px;
    background:white;box-shadow:0 1px 3px #0f172a1a,0 8px 20px #033a8e14;
    font-size:.65rem;overflow-wrap:anywhere;line-height:1.3
}
#dm-root .dm-sheet[data-orientation="landscape"] {width:min(90%,310px);aspect-ratio:297/210}
#dm-root .dm-sheet[data-format="Letter"] {aspect-ratio:17/22}
#dm-root .dm-sheet[data-format="Letter"][data-orientation="landscape"] {aspect-ratio:22/17}
#dm-root .dm-sheet strong {width:100%;padding-bottom:8px;border-bottom:1px solid #cbd5e1;color:#033a8e}
#dm-root .dm-sheet b {font-size:.78rem;color:#0f172a}
#dm-root .dm-lines {display:block;width:100%;height:3px;background:#cbd5e1;box-shadow:0 7px #cbd5e1,0 14px #cbd5e1;margin-bottom:14px}
#dm-root .dm-signer {align-self:flex-end;max-width:62%;text-align:right}
#dm-root #dm-form > .dm-actions {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,185px),1fr))}
#dm-root #dm-form summary {padding:16px 0;line-height:1.35}
#dm-root #dm-form details[open] > summary {color:#033a8e}
#dm-root #dm-form details:not([open]) {padding-bottom:0}
@container (max-width:840px) {
    #dm-root .dm-grid {grid-template-columns:minmax(0,1fr)}
    #dm-root .dm-side {position:static;display:contents}
    #dm-root .dm-grid > section {border:0;border-top:1px solid #d8e1ef}
    #dm-root .dm-empty {grid-template-columns:auto 1fr;align-items:center;text-align:left;padding:12px;gap:12px}
    #dm-root .dm-sheet,#dm-root .dm-sheet[data-orientation] {width:48px;padding:8px 6px;justify-content:center}
    #dm-root .dm-sheet > :not(.dm-lines) {display:none}
    #dm-root .dm-lines {height:2px}
}
@container (max-width:670px) {
    #dm-root .dm-short {display:block}
    #dm-root .dm-long {display:none}
    #dm-root .dm-tabs {grid-template-columns:1fr 1.3fr 1fr}
    #dm-root .dm-tabs a {font-size:.82rem;min-height:44px;line-height:1.2;padding:6px 2px;overflow-wrap:anywhere}
    #dm-root .dm-header {text-align:left;margin-bottom:12px}
    #dm-root .dm-heading {flex:1 1 100%}
    #dm-root .dm-heading h1 {font-size:1.25rem;gap:8px}
    #dm-root .dm-heading .dm-subtitle {margin-top:6px}
    #dm-root .dm-commands {gap:4px;width:100%;justify-content:flex-start}
    #dm-root .dm-commands .btn-acasi {padding:6px 8px}
    #dm-root .dm-grid .main-card {padding:14px}
}
@media print { #dm-root .dm-grid{display:block}#dm-root .dm-side,#dm-root .dm-archive,#dm-root .dm-actions,#dm-root button{display:none} }
#dm-root .dm-choice {min-width:0;font-weight:600;margin:12px 0}
#dm-root .dm-choice .au-select {display:flex;width:100%;margin-top:6px}
#dm-root .dm-choice .au-select-trigger {border-color:#8393a8;min-height:44px;font-size:1rem}
#dm-root .dm-choice .au-select-value {white-space:normal;overflow-wrap:anywhere}
#dm-root .dm-grid .main-card {overflow:visible}
</style>
