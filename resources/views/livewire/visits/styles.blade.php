@once
<style>
.visit-screen{min-width:0}.visit-screen .visit-actions{display:flex;flex-wrap:wrap;gap:8px}.visit-screen .visit-sections{display:grid;gap:20px}
.visit-screen .visit-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}.visit-screen .visit-wide{grid-column:1/-1}
.visit-screen .visit-details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;margin:0}.visit-screen .visit-details dt{font-size:.85rem;color:var(--muted);margin-block-end:4px}
.visit-screen .visit-details dd{margin:0;white-space:pre-wrap;overflow-wrap:anywhere}.visit-screen .visit-states{display:flex;flex-wrap:wrap;gap:8px}
.visit-screen .visit-state{display:flex;align-items:center;gap:8px;min-height:44px;padding:8px 14px;border:1px solid var(--line);border-radius:var(--radius-sm);cursor:pointer}
.visit-screen .visit-state:has(input:checked){border-color:var(--brand);background:var(--brand-soft);color:var(--brand)}.visit-screen .visit-state input{accent-color:var(--brand)}
.visit-screen .visit-footer{display:flex;justify-content:flex-end;flex-wrap:wrap;gap:10px}.visit-screen .visit-notice{margin-block-end:18px}.visit-screen .visit-small{font-size:.85rem;color:var(--muted)}
.visit-screen .visit-links{display:grid;gap:6px;margin:0;padding:0;list-style:none}.visit-screen .visit-links a{overflow-wrap:anywhere}
@media (max-width:640px){.visit-screen .visit-grid,.visit-screen .visit-details{grid-template-columns:1fr}}
.visit-screen .survey-summary{display:grid;gap:6px;padding:14px 16px;border:1px solid var(--line);border-radius:var(--radius-sm);background:var(--surface)}.visit-screen .survey-count{margin:0;font-weight:700}
.visit-screen .survey-bar{block-size:6px;border-radius:3px;background:var(--line);overflow:hidden}.visit-screen .survey-bar span{display:block;block-size:100%;background:var(--brand-fill);transition:inline-size .2s}
.visit-screen .survey-save{display:flex;align-items:center;justify-content:flex-end;flex-wrap:wrap;gap:10px}
.visit-screen .survey-slot,.visit-screen .survey-grid{border-block-start:1px solid var(--line);padding-block-start:14px;display:grid;gap:12px}
.visit-screen .survey-slot h3,.visit-screen .survey-grid h3{margin:0;font-size:.95rem}.visit-screen .survey-3{grid-template-columns:repeat(3,minmax(0,1fr))}
.visit-screen .survey-row{border:1px solid var(--line);border-radius:var(--radius-sm);padding:12px;display:grid;gap:10px}.visit-screen .visit-yesno{border:0;margin:0;padding:0;min-width:0}
.visit-screen .survey-retired{background:var(--surface-2,rgba(0,0,0,.03));border-radius:var(--radius-sm);padding:10px 12px}.visit-screen .survey-tabs{display:flex;gap:8px;margin-block-end:18px;flex-wrap:wrap}
.visit-screen .survey-rail .hc-guided-step{min-height:40px}@media (pointer:coarse){.visit-screen .survey-rail .hc-guided-step{min-height:44px}}
@media (min-width:1100px){.visit-screen .survey-rail .hc-guided-step .t{white-space:normal;line-height:1.45}.visit-screen .survey-rail .hc-guided-steps{min-block-size:0;overflow-y:auto;padding:6px;border:1px solid var(--line);border-radius:var(--radius-sm);background:var(--surface)}.visit-screen .survey-rail .survey-save{display:grid;justify-items:stretch;text-align:center}}
@media (max-width:1099px){.visit-screen .survey-rail .hc-guided-step .t{max-inline-size:none}.visit-screen .survey-rail .survey-save{order:1}.visit-screen .survey-section{scroll-margin-block-start:calc(var(--header-h) + 72px)}}
@media (max-width:900px){.visit-screen .survey-3{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width:640px){.visit-screen .survey-3{grid-template-columns:1fr}}
.visit-screen .survey-people{display:flex;flex-wrap:wrap;gap:8px;margin-block-end:18px}.visit-screen .survey-person{display:inline-flex;align-items:center;gap:8px;min-height:44px;padding:6px 14px;border:1px solid var(--line);border-radius:var(--radius-sm);background:var(--surface);color:inherit;font:inherit;cursor:pointer;text-align:start}
.visit-screen .survey-person small{color:var(--muted);font-size:.8rem}.visit-screen .survey-person.is-active{border-color:var(--brand);background:var(--brand-soft);color:var(--brand)}.visit-screen .survey-person svg{color:var(--brand)}
.visit-screen .survey-sub{margin:6px 0 0;font-size:1rem}
</style>
@endonce
