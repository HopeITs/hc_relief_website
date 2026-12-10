@once
<style>
.balances-screen{min-width:0}
.balances-screen .balance-heading{gap:20px;align-items:flex-end}
.balances-screen .balance-controls{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}
.balances-screen .balance-controls .hc-field{min-width:100px}
.balances-screen .balance-controls .hc-badge{align-self:center}
.balances-screen .balance-breadcrumb{display:flex;flex-wrap:wrap;gap:8px;align-items:center;color:var(--muted);font-size:.875rem;margin-block-end:12px}
.balances-screen .balance-breadcrumb button{min-height:44px;background:none;border:0;padding:0;font:inherit;color:var(--muted);cursor:pointer}
.balances-screen .balance-breadcrumb button:hover{color:var(--brand)}
.balances-screen .balance-period{font-size:1rem;font-weight:400;color:var(--muted);margin-inline-start:8px}
.balances-screen .balance-notice{margin-block:16px}
.balances-screen .balance-statement{padding-block-end:24px;border-block-end:1px solid var(--line);margin-block-end:8px}
.balances-screen .balance-ledger{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));column-gap:44px;margin:0}
.balances-screen .balance-ledger-line{display:flex;justify-content:space-between;align-items:baseline;flex-wrap:wrap;gap:8px 18px;padding-block:12px;border-block-end:1px solid var(--line);min-width:0}
.balances-screen .balance-ledger dt{color:var(--muted);font-size:.875rem}
.balances-screen .balance-ledger dd{margin:0;margin-inline-start:auto;font-size:1.25rem;font-weight:600;line-height:1.5}
.balances-screen bdi,.balances-screen .balance-input{font-variant-numeric:tabular-nums;unicode-bidi:isolate}
.balances-screen bdi{white-space:nowrap;word-break:normal;overflow-wrap:normal}
.balances-screen .balance-closing{grid-column:1/-1;border:0;padding-block-start:24px;padding-block-end:0;gap:10px 24px}
.balances-screen .balance-closing dt{font-size:1rem;font-weight:700;color:var(--ink)}
.balances-screen .balance-closing dd{font-size:2rem;font-weight:700}
.balances-screen .balance-tabs{display:flex;gap:24px;overflow-x:auto;border-block-end:1px solid var(--line);margin-block-start:20px}
.balances-screen .balance-tabs button{min-height:48px;flex-shrink:0;padding:12px 0;border:0;border-block-end:3px solid transparent;background:none;color:var(--muted);font:inherit;cursor:pointer}
.balances-screen .balance-tabs button:hover{color:var(--ink)}
.balances-screen .balance-tabs button[aria-selected=true]{border-block-end-color:var(--brand);color:var(--brand);font-weight:700}
.balances-screen .balance-tabs button:focus-visible,.balances-screen .balance-breadcrumb button:focus-visible{outline:2px solid var(--brand);outline-offset:-2px;border-radius:var(--radius-sm)}
.balances-screen .balance-panel{padding-block-start:24px;min-width:0}
.balances-screen [hidden]{display:none!important}
.balances-screen .balance-panel h2,.balances-screen .balance-panel h3{font-size:1.0625rem;font-weight:700;margin-block-end:12px}
.balances-screen .balance-table-wrap{overflow-x:auto}
.balances-screen .hc-table{table-layout:auto}
.balances-screen .hc-table caption{text-align:start;padding-block-end:12px;font-weight:700;font-size:1rem}
.balances-screen .hc-table td,.balances-screen .hc-table th{max-width:none;overflow:visible;text-overflow:clip;white-space:normal;vertical-align:middle}
.balances-screen .hc-table tbody th{background:none;font-weight:600;color:var(--ink);text-align:start}
.balances-screen .hc-table .balance-number{text-align:end;white-space:nowrap;font-variant-numeric:tabular-nums}
.balances-screen .balance-number bdi{display:inline-block}
.balances-screen .balance-line-name{min-width:180px}
.balances-screen .balance-line-meta{display:block;color:var(--muted);font-size:.8125rem;font-weight:400;margin-block-start:4px}
.balances-screen .balance-row-action{text-align:end;white-space:nowrap}
.balances-screen .balance-editing-row{background:var(--surface-2)}
.balances-screen .balance-editor{background:var(--surface-2);border:1px solid var(--line);border-radius:var(--radius-sm);padding:20px;margin-block-start:20px;scroll-margin-block:24px}
.balances-screen .balance-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-block:16px}
.balances-screen .balance-fields .hc-field{min-width:0}
.balances-screen .balance-input{text-align:end;width:100%;min-width:0}
.balances-screen .balance-form-actions{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:10px}
.balances-screen .balance-form{max-width:760px;margin-block-start:20px}
.balances-screen .balance-copy{max-width:68ch;color:var(--muted);line-height:1.7}
.balances-screen .balance-adjustments{list-style:none;padding:0;margin:16px 0 24px}
.balances-screen .balance-adjustments li{display:flex;gap:16px;flex-wrap:wrap;padding-block:12px;border-block-end:1px solid var(--line)}
.balances-screen .balance-adjustments p{margin:0;overflow-wrap:anywhere}
.balances-screen .balance-adjustment-amount{font-weight:600;min-width:120px;text-align:end}
@media(max-width:700px){
    .balances-screen .balance-heading{align-items:flex-start}
    .balances-screen .balance-controls{width:100%}
    .balances-screen .balance-ledger{grid-template-columns:minmax(0,1fr)}
    .balances-screen .balance-closing dd{font-size:1.625rem}
    .balances-screen .balance-fields{grid-template-columns:minmax(0,1fr)}
    .balances-screen .balance-table-wrap{overflow:visible}
    .balances-screen .hc-table,.balances-screen .hc-table tbody,.balances-screen .hc-table tr{display:block;width:100%}
    .balances-screen .hc-table thead{display:none}
    .balances-screen .hc-table tbody tr{padding:14px 0;border-block-end:1px solid var(--line)}
    .balances-screen .balance-overview tbody tr{padding-inline:16px}
    .balances-screen .hc-table td,.balances-screen .hc-table tbody th{display:flex;justify-content:space-between;align-items:baseline;flex-wrap:wrap;gap:6px 12px;border:0;padding:8px 0;width:100%}
    .balances-screen .hc-table td[data-label]::before{content:attr(data-label);font-size:.8125rem;color:var(--muted);text-align:start;white-space:normal}
    .balances-screen .hc-table td.balance-number bdi{margin-inline-start:auto}
    .balances-screen .hc-table tbody th{display:block;padding-block-end:10px;overflow-wrap:anywhere}
    .balances-screen .hc-table .balance-row-action{justify-content:flex-end}
    .balances-screen .balance-editor{padding:16px}
    .balances-screen .balance-form-actions .hc-btn{flex:1}
    .balances-screen .balance-adjustment-amount{min-width:0}
}
</style>
@endonce
