@once
<style>
.accounts-module { min-width:0; }
.accounts-module .accounts-actions { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
.accounts-module .accounts-filters { display:grid; grid-template-columns:minmax(180px,2fr) minmax(140px,1fr) minmax(140px,1fr); gap:12px; margin-block-end:20px; }
.accounts-module .accounts-editor { margin-block-end:24px; scroll-margin-block-start:90px; }
.accounts-module .accounts-fields { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px; }
.accounts-module .accounts-check { display:flex; gap:10px; align-items:center; min-height:44px; cursor:pointer; }
.accounts-module input[type=checkbox] { width:18px; height:18px; accent-color:var(--brand); flex-shrink:0; }
.accounts-module .accounts-roles { margin-block-start:24px; display:grid; gap:12px; }
.accounts-module .accounts-role-set { border:1px solid var(--line); border-radius:var(--radius-sm); padding:12px 16px; }
.accounts-module .accounts-role-set legend { padding-inline:6px; font-weight:700; }
.accounts-module .accounts-role-options { display:flex; flex-wrap:wrap; gap:8px 24px; }
.accounts-module .accounts-scope { margin-block-start:12px; display:grid; gap:10px; }
.accounts-module .accounts-footer { display:flex; flex-wrap:wrap; justify-content:flex-end; gap:8px; margin-block-start:24px; padding-block-start:18px; border-block-start:1px solid var(--line); }
.accounts-module .accounts-id { color:var(--muted); font-size:.85rem; overflow-wrap:anywhere; }
.accounts-module .accounts-badges { display:flex; flex-wrap:wrap; gap:6px; }
.accounts-module .accounts-summary { margin-block-end:12px; color:var(--muted); }
.accounts-module .accounts-wide { grid-column:1/-1; }
.accounts-module .accounts-notice { margin-block-end:18px; }
.accounts-module .hc-input:disabled { background:var(--surface-2); opacity:.8; }
@media(max-width:767px) { .accounts-module .accounts-filters,.accounts-module .accounts-fields { grid-template-columns:minmax(0,1fr); } .accounts-module .accounts-role-options { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:4px 12px; } .accounts-module .accounts-footer .hc-btn { flex:1; } }
</style>
@endonce
