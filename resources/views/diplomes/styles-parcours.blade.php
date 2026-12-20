/* Décisions, sessions et attestations. Les filtres et leur résultat forment un même ensemble. */
.dip-wrap.dip-parcours {container:dip-work dip-parcours / inline-size}
.dip-parcours .dip-form-head {
    display:flex;flex-direction:row;gap:16px;align-items:center;justify-content:space-between;
    flex-wrap:wrap;text-align:left;margin:0 0 16px;padding:0;background:none;box-shadow:none
}
.dip-parcours .dip-form-head .header-left {flex:1 1 23rem;min-width:0}
.dip-parcours .dip-form-head h1 {color:var(--dip-ink);margin:0;line-height:1.2;text-wrap:balance}
.dip-parcours .dip-form-head .header-actions {justify-content:flex-start;max-width:100%}
.dip-parcours .dip-form-head a {white-space:normal;max-width:100%}
.dip-parcours.dip-wrap .dip-card {background:#fff}
.dip-parcours.dip-wrap .dip-card h2>i,.dip-parcours .dip-empty>i {
    display:inline-grid;place-items:center;flex:none;width:36px;height:36px;
    color:var(--dip-blue);background:#eaf2ff;border-radius:10px;font-size:1rem
}
.dip-parcours.dip-wrap form.dip-card>h2.dip-group {color:var(--dip-ink);gap:12px;font-size:1.0625rem;margin:24px 0 16px}
.dip-parcours.dip-wrap form.dip-card>h2.dip-group i {margin:0}
.dip-parcours.dip-wrap form.dip-card>.dip-note {
    padding:12px 16px;margin:0;max-width:none;background:#f0f6ff;color:#25456f;
    font-size:.9375rem;border-left:3px solid var(--dip-blue);border-radius:0 8px 8px 0
}
.dip-parcours.dip-wrap .dip-field input[readonly] {color:#344760;background:#f1f5f9}
.dip-parcours.dip-wrap form.dip-card .dip-group+.dip-field {margin-top:0}
.dip-parcours .dip-field input[type=file] {height:auto;max-width:100%;cursor:pointer}
.dip-parcours.dip-wrap [data-dip-filter] .dip-field {flex-basis:min(17rem,100%)}
.dip-parcours.dip-wrap [data-dip-filter] :is(a:not(.dip-btn),button) {justify-content:center;gap:8px}
.dip-parcours.dip-wrap [data-dip-results] .dip-empty>i {display:grid;margin:0 auto 12px;width:48px;height:48px;font-size:1.25rem}
.dip-parcours.dip-wrap .dip-card>.dip-facts {gap:16px 24px;padding:12px 0 20px}
.dip-parcours .dip-facts strong {display:block;color:#465a75;font-size:.875rem;font-weight:500}
.dip-parcours .dip-facts p {font-weight:650;margin:.125rem 0 0;color:var(--dip-ink)}
.dip-parcours .dip-facts-title {font-size:1rem;color:#033a8e;font-weight:700;padding-top:16px;border-top:1px solid var(--dip-line);margin:0}
.dip-parcours.dip-wrap [data-dip-lot] .dip-line label {min-height:44px;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.dip-parcours.dip-wrap [data-dip-lot] .dip-line .dip-badge {max-width:100%;white-space:normal}
.dip-parcours [data-dip-reply] {padding-top:16px}
@container dip-parcours (min-width:56rem) {
    .dip-parcours.dip-wrap form.dip-card>.dip-grid,.dip-parcours.dip-wrap .dip-grid.dip-facts {grid-template-columns:repeat(3,minmax(0,1fr))}
    .dip-parcours.dip-wrap .dip-ask {grid-template-columns:minmax(0,1fr) minmax(0,1.25fr) auto}
}
@container dip-parcours (max-width:38rem) {
    .dip-parcours .dip-form-head {gap:8px}
    .dip-parcours.dip-wrap .dip-form-head .header-left {flex:1 1 100%}
    .dip-parcours.dip-wrap .dip-form-head h1 {font-size:1.375rem}
    .dip-parcours.dip-wrap form.dip-card>.dip-grid {grid-template-columns:minmax(0,1fr);gap:16px}
    .dip-parcours.dip-wrap .dip-grid.dip-facts {grid-template-columns:minmax(0,1fr);gap:0}
    .dip-parcours .dip-facts>div {padding:8px 0;display:grid;align-items:baseline;grid-template-columns:2fr 3fr;gap:12px}
    .dip-parcours .dip-facts>div+div {border-top:1px solid #e9eef6}
    .dip-parcours .dip-facts p {margin:0;font-size:.9375rem}
    .dip-parcours.dip-wrap [data-dip-filter] .dip-field {flex-basis:100%}
    .dip-parcours.dip-wrap [data-dip-lot]>.dip-btn {width:100%;white-space:normal}
}

@media screen and (max-width:767px) {
    .dip-wrap.dip-parcours .dip-card,.dip-wrap.dip-parcours [data-dip-results] {background:#fff;backdrop-filter:none}
    .dip-wrap.dip-parcours>.dip-card {padding:16px;margin-block:12px}
    .dip-wrap.dip-parcours .dip-card h2 {font-size:1.0625rem;margin-bottom:12px}
    .dip-wrap.dip-parcours form.dip-card>.dip-grid {gap:12px}
    .dip-wrap.dip-parcours .dip-field input:not([type=checkbox],[type=radio],[type=hidden]),.dip-wrap.dip-parcours .dip-field textarea {font-size:1rem;background:#f8fafc;min-height:44px}
    .dip-wrap.dip-parcours .dip-form-head {gap:4px}
    .dip-wrap.dip-parcours .dip-facts>div {padding-block:12px}
}
