@once
<style>
.people-screen{min-width:0}.people-screen .people-actions{display:flex;flex-wrap:wrap;gap:8px}
.people-screen .people-notice{margin-block-end:16px}
.people-screen .people-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px 18px}
.people-screen .people-wide{grid-column:1/-1}
.people-screen .people-sections{display:grid;gap:18px}
.people-screen .people-details{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px 18px;margin:0}
.people-screen .people-details dt{font-size:.78rem;color:var(--muted);font-weight:700}.people-screen .people-details dd{margin:2px 0 0;overflow-wrap:anywhere}
.people-screen .people-check{display:inline-flex;align-items:center;gap:8px;min-height:44px}
.people-screen .people-radios{display:flex;gap:16px;flex-wrap:wrap;min-height:44px;align-items:center}
.people-screen .people-sub{margin:4px 0 0;font-size:.95rem;font-weight:700}
.people-screen .people-footer{display:flex;justify-content:flex-end;gap:8px;margin-block-start:18px}
.people-screen .people-picks{display:flex;flex-wrap:wrap;gap:8px;margin-block-start:12px}
.people-screen .people-picks .hc-chip[aria-pressed="true"]{border-color:var(--brand)}
.people-screen .people-small{font-size:.85rem;color:var(--muted);margin:0}
@media(max-width:1023px){.people-screen .people-grid,.people-screen .people-details{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:767px){.people-screen .people-grid,.people-screen .people-details{grid-template-columns:minmax(0,1fr)}.people-screen .people-footer .hc-btn{flex:1}}
</style>
@endonce
