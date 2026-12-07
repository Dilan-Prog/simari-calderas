@push('styles')
    @vite(['resources/css/admin/pages/erp-core.css', 'resources/css/admin/pages/erp-crm.css'])
    <style>
        .aud-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 14px; }
        .aud-card { background: #fff; border: 1px solid var(--erp-line); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px; min-width: 0; }
        .aud-card:hover { border-color: #fbd5b3; }
        .aud-card-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; }
        .aud-card-name { font-size: 15px; font-weight: 800; color: var(--erp-ink); text-decoration: none; overflow-wrap: anywhere; }
        .aud-card-name:hover { color: var(--erp-accent-dark); }
        .aud-card-desc { margin: 0; font-size: 12.5px; color: var(--erp-muted); overflow-wrap: anywhere; }
        .aud-count { font-size: 28px; font-weight: 800; color: var(--erp-ink); font-variant-numeric: tabular-nums; line-height: 1; }
        .aud-count small { font-size: 12px; font-weight: 600; color: var(--erp-muted); margin-left: 4px; }
        .aud-meta { font-size: 11.5px; color: var(--erp-muted); display: flex; flex-wrap: wrap; gap: 4px 12px; }
        .aud-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: auto; padding-top: 8px; border-top: 1px solid var(--erp-line-soft); }
        .aud-actions form { margin: 0; }
        .aud-tag { display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 999px; background: #f3f4f6; color: #374151; margin: 1px 3px 1px 0; white-space: nowrap; }
        .aud-tag i { width: 7px; height: 7px; border-radius: 50%; display: inline-block; }
        .aud-type { font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; padding: 1px 7px; border-radius: 5px; }
        .aud-type--lead { background: var(--erp-info-bg); color: var(--erp-info); }
        .aud-type--customer { background: var(--erp-ok-bg); color: var(--erp-ok); }
        .aud-rules { margin: 0; padding-left: 18px; font-size: 13px; color: var(--erp-text); }
        .aud-rules li { margin: 2px 0; }

        /* Constructor de reglas */
        .aud-rule { display: grid; grid-template-columns: minmax(160px, 1.1fr) minmax(130px, .8fr) minmax(180px, 1.4fr) auto; gap: 8px; align-items: start; padding: 10px; border: 1px solid var(--erp-line); border-radius: 10px; background: #fafbfc; margin-bottom: 8px; }
        .aud-rule .erp-select, .aud-rule .erp-input { width: 100%; box-sizing: border-box; min-width: 0; }
        .aud-rule-remove { border: 1px solid #f3c2c2; color: var(--erp-bad); background: #fff; border-radius: 8px; width: 36px; height: 36px; cursor: pointer; font-size: 18px; line-height: 1; }
        .aud-range { display: flex; gap: 6px; align-items: center; }
        .aud-range span { font-size: 12px; color: var(--erp-muted); }
        .aud-suffix { display: flex; gap: 6px; align-items: center; }
        .aud-suffix span { font-size: 12px; color: var(--erp-muted); white-space: nowrap; }
        .aud-multi { position: relative; }
        .aud-multi summary { list-style: none; cursor: pointer; border: 1px solid #d4d7dc; border-radius: 8px; padding: 8px 28px 8px 10px; font-size: 13px; background: #fff; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; position: relative; }
        .aud-multi summary::-webkit-details-marker { display: none; }
        .aud-multi summary::after { content: '▾'; position: absolute; right: 10px; top: 8px; color: var(--erp-muted); }
        .aud-multi[open] summary { border-color: var(--erp-accent); }
        .aud-multi-list { position: absolute; z-index: 30; left: 0; right: 0; top: calc(100% + 4px); background: #fff; border: 1px solid var(--erp-line); border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,.12); max-height: 260px; overflow: auto; padding: 6px; }
        .aud-multi-list label { display: flex; align-items: center; gap: 8px; padding: 7px 8px; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; }
        .aud-multi-list label:hover { background: var(--erp-accent-soft); }
        .aud-multi-empty { padding: 8px; font-size: 12px; color: var(--erp-muted); }
        .aud-match { display: flex; flex-wrap: wrap; gap: 8px; }
        .aud-match label { display: inline-flex; gap: 6px; align-items: center; border: 1px solid #d4d7dc; border-radius: 999px; padding: 6px 12px; font-size: 13px; font-weight: 600; cursor: pointer; background: #fff; }
        .aud-match label:has(input:checked) { border-color: var(--erp-accent); background: var(--erp-accent-soft); color: var(--erp-accent-dark); }
        .aud-preview { position: sticky; top: 16px; }
        .aud-preview-count { font-size: 34px; font-weight: 800; color: var(--erp-ink); font-variant-numeric: tabular-nums; line-height: 1.1; }
        .aud-preview-list { list-style: none; margin: 10px 0 0; padding: 0; max-height: 520px; overflow: auto; }
        .aud-preview-list li { padding: 8px 0; border-bottom: 1px solid var(--erp-line-soft); font-size: 12.5px; min-width: 0; }
        .aud-preview-list li:last-child { border-bottom: 0; }
        .aud-preview-list .aud-pname { font-weight: 700; color: var(--erp-ink); overflow-wrap: anywhere; }
        .aud-preview-list .aud-psub { color: var(--erp-muted); overflow-wrap: anywhere; }
        .aud-loading { opacity: .55; transition: opacity .15s; }
        .aud-split { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: 16px; align-items: start; }
        .aud-export { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .aud-export label { font-size: 12px; font-weight: 600; display: inline-flex; gap: 6px; align-items: center; }
        .aud-hint { font-size: 12px; color: var(--erp-muted); margin: 6px 0 0; }

        @media (max-width: 1000px) {
            .aud-split { grid-template-columns: 1fr; }
            .aud-preview { position: static; }
        }
        @media (max-width: 720px) {
            .aud-rule { grid-template-columns: 1fr; }
            .aud-rule-remove { width: 100%; }
            .aud-range { flex-wrap: wrap; }
            .aud-range input { flex: 1 1 130px; }
            .aud-members thead { display: none; }
            .aud-members tbody tr { display: block; padding: 10px 12px; border-bottom: 1px solid var(--erp-line-soft); }
            .aud-members tbody td { display: block; padding: 2px 0 !important; border: 0 !important; }
            .aud-members tbody td[data-label]::before { content: attr(data-label) ': '; font-size: 11px; font-weight: 700; color: var(--erp-muted); }
        }
    </style>
@endpush
