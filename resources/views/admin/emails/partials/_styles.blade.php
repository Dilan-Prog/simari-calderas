{{-- Gestión de correos: estilos en línea (prefijo mx-) sobre los tokens del ERP (erp-core.css). Sin build. --}}
<style>
    .mx-shell {
        --mx-hover: #fff8f2; --mx-active: #fff1e6; --mx-unread: var(--erp-accent);
        flex: 1; min-height: 0; display: flex; flex-direction: column; background: var(--erp-bg); color: var(--erp-text);
        font-family: 'Inter Tight', 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif; -webkit-font-smoothing: antialiased;
        width: 100%; min-width: 0; overflow: hidden;
    }
    .mx-shell *, .mx-shell *::before, .mx-shell *::after { box-sizing: border-box; }
    .mx-ic { width: 16px; height: 16px; flex-shrink: 0; }
    .mx-sr { position: absolute !important; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    .mx-muted { color: var(--erp-muted); }

    /* Barra superior */
    .mx-top { display: flex; align-items: center; gap: 12px; padding: 8px 16px; min-height: 56px; background: var(--erp-surface); border-bottom: 1px solid var(--erp-line); flex-shrink: 0; }
    .mx-title { margin: 0; font-size: 18px; font-weight: 800; color: var(--erp-ink); white-space: nowrap; letter-spacing: -.01em; }
    .mx-search { position: relative; flex: 1; max-width: 560px; display: flex; align-items: center; gap: 8px; margin-left: 8px; }
    .mx-search .mx-ic { position: absolute; left: 11px; color: var(--erp-faint); pointer-events: none; }
    .mx-search input[type=search] { width: 100%; height: 36px; padding: 0 12px 0 34px; border: 1px solid var(--erp-line); border-radius: 9px; background: var(--erp-bg); font: inherit; font-size: 13.5px; color: var(--erp-ink); }
    .mx-search input[type=search]:focus { outline: none; border-color: var(--erp-accent); background: var(--erp-surface); box-shadow: 0 0 0 3px var(--erp-accent-soft); }
    .mx-search-all { display: inline-flex; align-items: center; gap: 5px; font-size: 12px; color: var(--erp-muted); white-space: nowrap; cursor: pointer; }
    .mx-icbtn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 34px; min-width: 34px; padding: 0 9px; border: 1px solid var(--erp-line); border-radius: 8px; background: var(--erp-surface); color: var(--erp-text); font: inherit; font-size: 12.5px; font-weight: 700; cursor: pointer; text-decoration: none; white-space: nowrap; }
    .mx-icbtn:hover { border-color: var(--erp-accent); color: var(--erp-accent-dark); }
    .mx-icbtn.is-on { background: var(--erp-accent-soft); border-color: var(--erp-accent); color: var(--erp-accent-dark); }
    .mx-icbtn--danger:hover { border-color: var(--erp-bad); color: var(--erp-bad); }
    .mx-icbtn[disabled] { opacity: .5; cursor: not-allowed; }
    .mx-folders-btn { display: none; }
    .mx-top-compose { margin-left: auto; }

    /* Tres paneles */
    .mx { flex: 1; min-height: 0; display: grid; grid-template-columns: 240px minmax(320px, 400px) minmax(0, 1fr); }
    .mx > * { min-height: 0; min-width: 0; }

    /* Panel de carpetas */
    .mx-folders { background: var(--erp-surface); border-right: 1px solid var(--erp-line); overflow-y: auto; padding: 12px 10px 16px; display: flex; flex-direction: column; gap: 4px; }
    .mx-acct { padding: 2px 6px 10px; }
    .mx-acct b { display: block; font-size: 13.5px; color: var(--erp-ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mx-acct span { display: block; font-size: 12px; color: var(--erp-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mx-compose-btn { display: flex; justify-content: center; width: 100%; height: 40px; align-items: center; font-size: 14px; margin-bottom: 8px; border-radius: 10px; }
    .mx-sec { margin-top: 12px; padding: 0 8px 4px; font-size: 10.5px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--erp-faint); display: flex; justify-content: space-between; align-items: center; }
    .mx-sec a { text-transform: none; letter-spacing: 0; font-weight: 700; color: var(--erp-accent-dark); text-decoration: none; }
    .mx-folder { display: flex; align-items: center; gap: 9px; min-height: 34px; padding: 0 8px; border-radius: 8px; color: var(--erp-text); text-decoration: none; font-size: 13.5px; font-weight: 600; }
    .mx-folder:hover { background: var(--mx-hover); color: var(--erp-ink); }
    .mx-folder.is-on { background: var(--mx-active); color: var(--erp-accent-dark); }
    .mx-folder.is-on .mx-ic { color: var(--erp-accent); }
    .mx-folder-name { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mx-folder.has-unread .mx-folder-name { font-weight: 800; color: var(--erp-ink); }
    .mx-cnt { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-variant-numeric: tabular-nums; }
    .mx-cnt b { min-width: 20px; padding: 0 6px; height: 18px; line-height: 18px; border-radius: 9px; background: var(--erp-accent); color: #fff; font-size: 11px; text-align: center; font-weight: 800; }
    .mx-cnt span { color: var(--erp-faint); font-weight: 600; }
    .mx-folder.is-empty .mx-cnt span { opacity: .6; }
    .mx-dot { width: 10px; height: 10px; border-radius: 3px; flex-shrink: 0; background: var(--c, #9ca3af); }
    .mx-syncbox { margin-top: auto; padding: 14px 8px 0; font-size: 11.5px; color: var(--erp-muted); line-height: 1.5; }
    .mx-syncbox button { border: 0; background: none; padding: 0; font: inherit; font-weight: 700; color: var(--erp-accent-dark); cursor: pointer; }
    .mx-syncbox button[disabled] { opacity: .6; cursor: progress; }
    .mx-syncerr { margin-top: 6px; padding: 6px 8px; border-radius: 7px; background: var(--erp-bad-bg); color: var(--erp-bad); }

    /* Lista */
    .mx-list { display: flex; flex-direction: column; background: var(--erp-surface); border-right: 1px solid var(--erp-line); overflow: hidden; }
    .mx-list-head { padding: 12px 14px 8px; border-bottom: 1px solid var(--erp-line-soft); flex-shrink: 0; }
    .mx-list-title { display: flex; align-items: baseline; gap: 8px; margin: 0 0 8px; }
    .mx-list-title h2 { margin: 0; font-size: 16px; font-weight: 800; color: var(--erp-ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mx-list-title span { font-size: 12px; color: var(--erp-muted); white-space: nowrap; }
    .mx-list-title .mx-icbtn { margin-left: auto; height: 28px; min-width: 28px; padding: 0 6px; }
    .mx-chips { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
    .mx-chip { display: inline-flex; align-items: center; gap: 5px; height: 26px; padding: 0 10px; border-radius: 13px; border: 1px solid var(--erp-line); background: var(--erp-surface); color: var(--erp-text); font-size: 12px; font-weight: 700; text-decoration: none; white-space: nowrap; }
    .mx-chip:hover { border-color: var(--erp-accent); }
    .mx-chip.is-on { background: var(--erp-accent-soft); border-color: var(--erp-accent); color: var(--erp-accent-dark); }
    .mx-chip select { border: 0; background: transparent; font: inherit; color: inherit; padding: 0; cursor: pointer; max-width: 140px; }
    .mx-note { margin: 8px 0 0; font-size: 12px; color: var(--erp-muted); }
    .mx-note a { color: var(--erp-accent-dark); font-weight: 700; text-decoration: none; }
    .mx-banner { margin: 10px 14px 0; padding: 10px 12px; border-radius: 9px; font-size: 12.5px; background: var(--erp-info-bg); color: var(--erp-info); display: flex; gap: 8px; align-items: center; }
    .mx-banner--warn { background: var(--erp-warn-bg); color: var(--erp-warn); }
    .mx-banner--bad { background: var(--erp-bad-bg); color: var(--erp-bad); }
    .mx-spin { width: 14px; height: 14px; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: mxspin .8s linear infinite; flex-shrink: 0; }
    @keyframes mxspin { to { transform: rotate(360deg); } }

    .mx-bulk { display: none; align-items: center; gap: 6px; padding: 6px 10px; border-bottom: 1px solid var(--erp-line-soft); background: var(--erp-accent-soft); flex-wrap: wrap; flex-shrink: 0; }
    .mx-list.has-sel .mx-bulk { display: flex; }
    .mx-bulk .mx-icbtn { height: 30px; font-size: 12px; }
    .mx-bulk-n { font-size: 12px; font-weight: 800; color: var(--erp-accent-dark); margin-right: 4px; }
    .mx-selall { display: flex; align-items: center; gap: 8px; padding: 6px 14px; font-size: 12px; color: var(--erp-muted); border-bottom: 1px solid var(--erp-line-soft); flex-shrink: 0; }

    .mx-rows { flex: 1; overflow-y: auto; overscroll-behavior: contain; }
    .mx-row { position: relative; display: flex; align-items: stretch; border-bottom: 1px solid var(--erp-line-soft); background: var(--erp-surface); }
    .mx-row:hover { background: var(--mx-hover); }
    .mx-row.is-active { background: var(--mx-active); box-shadow: inset 3px 0 0 var(--erp-accent); }
    .mx-row.is-sel { background: #fff4e8; }
    .mx-row-check { display: flex; align-items: flex-start; padding: 14px 0 0 10px; cursor: pointer; }
    .mx-row-check input { width: 15px; height: 15px; accent-color: var(--erp-accent); cursor: pointer; }
    .mx-row-link { flex: 1; min-width: 0; display: flex; gap: 10px; padding: 10px 6px 10px 8px; color: inherit; text-decoration: none; }
    .mx-av { width: 36px; height: 36px; border-radius: 50%; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; font-size: 12.5px; font-weight: 800; color: #fff; background: hsl(var(--h, 24), 55%, 52%); letter-spacing: .02em; }
    .mx-row-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 1px; }
    .mx-row-top { display: flex; align-items: baseline; gap: 8px; }
    .mx-row-who { flex: 1; min-width: 0; font-size: 13.5px; color: var(--erp-ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-weight: 600; }
    .mx-row-who em { font-style: normal; color: var(--erp-muted); font-weight: 600; font-size: 12px; }
    .mx-row-date { font-size: 11.5px; color: var(--erp-muted); white-space: nowrap; font-variant-numeric: tabular-nums; }
    .mx-row-subj { font-size: 13px; color: var(--erp-text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mx-row-snip { font-size: 12.5px; color: var(--erp-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mx-row.is-unread .mx-row-who, .mx-row.is-unread .mx-row-subj { font-weight: 800; color: var(--erp-ink); }
    .mx-row.is-unread .mx-row-date { color: var(--erp-accent-dark); font-weight: 800; }
    .mx-row.is-unread::before { content: ''; position: absolute; left: 3px; top: 18px; width: 6px; height: 6px; border-radius: 50%; background: var(--mx-unread); }
    .mx-row-meta { display: flex; gap: 4px; flex-wrap: wrap; margin-top: 4px; }
    .mx-row-meta:empty { display: none; }
    .mx-tag { display: inline-flex; align-items: center; gap: 4px; height: 19px; padding: 0 7px; border-radius: 5px; font-size: 11px; font-weight: 700; background: var(--erp-neu-bg); color: var(--erp-neu); white-space: nowrap; max-width: 160px; overflow: hidden; text-overflow: ellipsis; }
    .mx-tag--label { background: color-mix(in srgb, var(--c, #6b7280) 16%, #fff); color: color-mix(in srgb, var(--c, #6b7280) 75%, #000); }
    .mx-tag--cat { background: var(--erp-info-bg); color: var(--erp-info); }
    .mx-tag--party { background: var(--erp-ok-bg); color: var(--erp-ok); }
    .mx-tag--draft { background: var(--erp-bad-bg); color: var(--erp-bad); }
    .mx-tag--bounce { background: var(--erp-bad-bg); color: var(--erp-bad); }
    .mx-tag--who { background: var(--erp-acc-bg); color: var(--erp-acc); }
    .mx-row-side { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 10px 10px 0 0; }
    .mx-star { border: 0; background: none; padding: 2px; cursor: pointer; color: var(--erp-faint); line-height: 0; }
    .mx-star:hover { color: #f59e0b; }
    .mx-star.is-on { color: #f59e0b; }
    .mx-star.is-on svg { fill: #f59e0b; }
    .mx-row-side .mx-clip { color: var(--erp-muted); }
    .mx-pager { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 10px 14px; font-size: 12px; color: var(--erp-muted); border-top: 1px solid var(--erp-line-soft); flex-shrink: 0; }
    .mx-pager div { display: flex; gap: 6px; }
    .mx-empty { padding: 40px 20px; text-align: center; color: var(--erp-muted); font-size: 13px; }
    .mx-empty b { display: block; font-size: 15px; color: var(--erp-ink); margin-bottom: 4px; }

    /* Lector */
    .mx-reader { display: flex; flex-direction: column; overflow: hidden; background: var(--erp-bg); }
    .mx-reader-scroll { flex: 1; overflow-y: auto; }
    .mx-rhead { background: var(--erp-surface); border-bottom: 1px solid var(--erp-line); padding: 12px 18px 10px; position: sticky; top: 0; z-index: 3; }
    .mx-back { display: none; align-items: center; gap: 4px; font-size: 13px; font-weight: 700; color: var(--erp-accent-dark); text-decoration: none; margin-bottom: 6px; }
    .mx-subject { margin: 0 0 10px; font-size: 19px; font-weight: 800; color: var(--erp-ink); letter-spacing: -.01em; line-height: 1.3; word-break: break-word; }
    .mx-actions { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
    .mx-actions .mx-sp { flex: 1; }
    .mx-rmeta { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 10px; font-size: 12.5px; }
    .mx-field { display: inline-flex; align-items: center; gap: 6px; height: 30px; padding: 0 4px 0 9px; border: 1px solid var(--erp-line); border-radius: 8px; background: var(--erp-surface); color: var(--erp-muted); font-weight: 700; font-size: 12px; }
    .mx-field select { border: 0; background: transparent; font: inherit; font-weight: 700; color: var(--erp-ink); padding: 0 2px; max-width: 170px; cursor: pointer; }
    .mx-field select:disabled { cursor: default; }

    /* Menús desplegables (details) */
    .mx-dd { position: relative; }
    .mx-dd > summary { list-style: none; }
    .mx-dd > summary::-webkit-details-marker { display: none; }
    .mx-dd-menu { position: absolute; z-index: 40; top: calc(100% + 4px); left: 0; min-width: 200px; max-width: min(320px, 90vw); max-height: 320px; overflow-y: auto; background: var(--erp-surface); border: 1px solid var(--erp-line); border-radius: 10px; box-shadow: 0 12px 32px rgba(0,0,0,.14); padding: 6px; }
    .mx-dd--right .mx-dd-menu { left: auto; right: 0; }
    .mx-dd-menu button, .mx-dd-menu a, .mx-dd-menu label { display: flex; align-items: center; gap: 8px; width: 100%; padding: 7px 9px; border: 0; border-radius: 7px; background: none; font: inherit; font-size: 13px; color: var(--erp-text); text-align: left; cursor: pointer; text-decoration: none; }
    .mx-dd-menu button:hover, .mx-dd-menu a:hover, .mx-dd-menu label:hover { background: var(--mx-hover); color: var(--erp-ink); }
    .mx-dd-menu hr { border: 0; border-top: 1px solid var(--erp-line-soft); margin: 4px 0; }
    .mx-dd-menu .mx-dd-h { padding: 6px 9px 2px; font-size: 10.5px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--erp-faint); }
    .mx-dd-menu input[type=checkbox] { accent-color: var(--erp-accent); }

    .mx-reader-grid { display: grid; grid-template-columns: minmax(0, 1fr) 290px; gap: 14px; padding: 14px 18px 40px; align-items: start; }
    .mx-msgs { display: flex; flex-direction: column; gap: 10px; min-width: 0; }
    .mx-msg { background: var(--erp-surface); border: 1px solid var(--erp-line); border-radius: 12px; overflow: hidden; }
    .mx-msg-h { display: flex; gap: 10px; align-items: flex-start; width: 100%; padding: 12px 14px; border: 0; background: none; text-align: left; font: inherit; cursor: pointer; color: inherit; }
    .mx-msg-h:hover { background: var(--mx-hover); }
    .mx-msg-who { flex: 1; min-width: 0; }
    .mx-msg-who b { font-size: 13.5px; color: var(--erp-ink); }
    .mx-msg-who small { font-size: 12px; color: var(--erp-muted); margin-left: 4px; word-break: break-all; }
    .mx-msg-to { display: block; font-size: 12px; color: var(--erp-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mx-msg-snip { display: block; font-size: 12.5px; color: var(--erp-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mx-msg.is-open .mx-msg-snip { display: none; }
    .mx-msg:not(.is-open) .mx-msg-to { display: none; }
    .mx-msg-date { font-size: 12px; color: var(--erp-muted); white-space: nowrap; display: inline-flex; gap: 6px; align-items: center; }
    .mx-msg-b { display: none; padding: 0 14px 14px; }
    .mx-msg.is-open .mx-msg-b { display: block; }
    .mx-msg.is-unread .mx-msg-who b { color: var(--erp-accent-dark); }
    .mx-hdrs { margin: 0 0 10px 46px; font-size: 12px; color: var(--erp-muted); display: grid; grid-template-columns: auto 1fr; gap: 2px 8px; }
    .mx-hdrs dt { font-weight: 700; }
    .mx-hdrs dd { margin: 0; word-break: break-word; }
    .mx-body { display: block; width: 100%; min-height: 60px; border: 0; background: #fff; border-radius: 6px; }
    .mx-imgs { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; padding: 7px 10px; border-radius: 8px; background: var(--erp-neu-bg); font-size: 12px; color: var(--erp-neu); }
    .mx-imgs button { border: 0; background: none; padding: 0; font: inherit; font-weight: 800; color: var(--erp-accent-dark); cursor: pointer; }
    .mx-bounce { display: flex; gap: 8px; align-items: flex-start; margin-bottom: 10px; padding: 10px 12px; border-radius: 9px; background: var(--erp-bad-bg); color: var(--erp-bad); font-size: 13px; }
    .mx-bounce b { color: inherit; }
    .mx-atts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
    .mx-att { display: flex; align-items: center; gap: 8px; max-width: 100%; padding: 6px 8px 6px 10px; border: 1px solid var(--erp-line); border-radius: 9px; background: var(--erp-bg); font-size: 12.5px; }
    .mx-att-name { min-width: 0; max-width: 220px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--erp-ink); font-weight: 600; }
    .mx-att small { color: var(--erp-muted); white-space: nowrap; }
    .mx-att a { display: inline-flex; padding: 3px; border-radius: 5px; color: var(--erp-muted); }
    .mx-att a:hover { color: var(--erp-accent-dark); background: var(--erp-accent-soft); }
    .mx-msg-foot { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 12px; }
    .mx-msg-foot .mx-icbtn { height: 30px; }

    .mx-side { display: flex; flex-direction: column; gap: 10px; position: sticky; top: 12px; }
    .mx-card { background: var(--erp-surface); border: 1px solid var(--erp-line); border-radius: 12px; padding: 12px 14px; }
    .mx-card h3 { margin: 0 0 8px; font-size: 11px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--erp-faint); display: flex; justify-content: space-between; align-items: center; gap: 6px; }
    .mx-card h3 button { border: 0; background: none; padding: 0; font: inherit; color: var(--erp-muted); cursor: pointer; text-transform: none; letter-spacing: 0; font-size: 11.5px; }
    .mx-card-name { font-size: 15px; font-weight: 800; color: var(--erp-ink); margin: 0; word-break: break-word; }
    .mx-card-name a { color: inherit; text-decoration: none; }
    .mx-card-name a:hover { color: var(--erp-accent-dark); }
    .mx-kv { display: grid; grid-template-columns: auto 1fr; gap: 3px 10px; margin: 8px 0 0; font-size: 12.5px; }
    .mx-kv dt { color: var(--erp-muted); }
    .mx-kv dd { margin: 0; color: var(--erp-ink); word-break: break-word; }
    .mx-links { list-style: none; margin: 6px 0 0; padding: 0; display: flex; flex-direction: column; gap: 4px; font-size: 12.5px; }
    .mx-links a { color: var(--erp-accent-dark); font-weight: 700; text-decoration: none; }
    .mx-links span { color: var(--erp-muted); }
    .mx-link-search { position: relative; }
    .mx-link-search input { width: 100%; height: 34px; padding: 0 10px; border: 1px solid var(--erp-line); border-radius: 8px; font: inherit; font-size: 13px; background: var(--erp-surface); color: var(--erp-ink); }
    .mx-sugg { position: absolute; z-index: 50; left: 0; right: 0; top: calc(100% + 4px); background: var(--erp-surface); border: 1px solid var(--erp-line); border-radius: 10px; box-shadow: 0 12px 32px rgba(0,0,0,.14); max-height: 300px; overflow-y: auto; padding: 4px; }
    .mx-sugg-h { padding: 6px 8px 2px; font-size: 10.5px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--erp-faint); }
    .mx-sugg button { display: block; width: 100%; padding: 6px 8px; border: 0; border-radius: 7px; background: none; text-align: left; font: inherit; cursor: pointer; }
    .mx-sugg button:hover, .mx-sugg button.is-hl { background: var(--mx-hover); }
    .mx-sugg b { display: block; font-size: 13px; color: var(--erp-ink); font-weight: 700; }
    .mx-sugg small { display: block; font-size: 11.5px; color: var(--erp-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mx-quick { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
    .mx-qform { display: grid; gap: 6px; margin-top: 8px; }
    .mx-qform input { height: 32px; padding: 0 9px; border: 1px solid var(--erp-line); border-radius: 7px; font: inherit; font-size: 12.5px; }
    .mx-reader-empty { flex: 1; display: flex; align-items: center; justify-content: center; padding: 30px; }

    /* Responsivo: tableta (carpetas como cajón) y teléfono (un panel a la vez). */
    @media (max-width: 1399px) {
        .mx-reader-grid { grid-template-columns: minmax(0, 1fr); }
        .mx-side { position: static; order: -1; display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
    }
    @media (max-width: 1199px) {
        .mx { grid-template-columns: minmax(300px, 360px) minmax(0, 1fr); }
        .mx-folders { position: fixed; z-index: 90; top: 0; bottom: 0; left: 0; width: min(290px, 86vw); transform: translateX(-105%); transition: transform .2s ease; box-shadow: 12px 0 40px rgba(0,0,0,.18); }
        .mx-shell.show-folders .mx-folders { transform: none; }
        .mx-backdrop { display: none; position: fixed; inset: 0; z-index: 89; background: rgba(15, 17, 20, .35); }
        .mx-shell.show-folders .mx-backdrop { display: block; }
        .mx-folders-btn { display: inline-flex; }
    }
    @media (min-width: 1200px) { .mx-backdrop { display: none; } }
    @media (max-width: 800px) {
        .mx { grid-template-columns: minmax(0, 1fr); }
        .mx-reader { display: none; }
        .mx-shell.has-thread .mx-list { display: none; }
        .mx-shell.has-thread .mx-reader { display: flex; }
        .mx-back { display: inline-flex; }
        .mx-top { padding: 8px 10px; gap: 8px; flex-wrap: wrap; }
        .mx-title { font-size: 16px; }
        .mx-search { order: 5; flex-basis: 100%; max-width: none; margin-left: 0; }
        .mx-search-all span { display: none; }
        .mx-top-compose span { display: none; }
        .mx-actions .mx-icbtn span { display: none; }
        .mx-rhead { padding: 10px 12px; }
        .mx-reader-grid { padding: 10px 8px 40px; }
        .mx-hdrs { margin-left: 0; }
        .mx-msg-h { padding: 10px; }
        .mx-msg-b { padding: 0 10px 12px; }
        .mx-subject { font-size: 17px; }
        .mx-side { grid-template-columns: minmax(0, 1fr); }
        .mx-row-check { padding-left: 6px; }
    }

    /* Redactor */
    .mx-compose { flex: 1; min-height: 0; overflow-y: auto; display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 16px; padding: 16px; align-items: start; }
    .mx-cform { background: var(--erp-surface); border: 1px solid var(--erp-line); border-radius: 12px; padding: 6px 16px 16px; min-width: 0; }
    .mx-crow { display: flex; align-items: flex-start; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--erp-line-soft); }
    .mx-clabel { width: 56px; flex-shrink: 0; padding-top: 7px; font-size: 12.5px; font-weight: 700; color: var(--erp-muted); }
    .mx-cval { flex: 1; min-width: 0; }
    .mx-crow-tools { display: flex; gap: 8px; padding-top: 4px; }
    .mx-crow-tools button { border: 0; background: none; padding: 0; font: inherit; font-size: 12.5px; font-weight: 700; color: var(--erp-accent-dark); cursor: pointer; }
    .mx-subj-input { width: 100%; height: 34px; border: 0; padding: 0 2px; font: inherit; font-size: 14.5px; font-weight: 700; color: var(--erp-ink); background: transparent; }
    .mx-subj-input:focus { outline: none; }
    .mx-recips { position: relative; display: flex; flex-wrap: wrap; gap: 5px; align-items: center; min-height: 34px; padding: 3px 0; cursor: text; }
    .mx-recips input { flex: 1; min-width: 160px; height: 28px; border: 0; padding: 0 2px; font: inherit; font-size: 13.5px; background: transparent; color: var(--erp-ink); }
    .mx-recips input:focus { outline: none; }
    .mx-rchip { display: inline-flex; align-items: center; gap: 4px; max-width: 100%; height: 26px; padding: 0 4px 0 9px; border-radius: 13px; background: var(--erp-neu-bg); color: var(--erp-ink); font-size: 12.5px; font-weight: 600; }
    .mx-rchip span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 260px; }
    .mx-rchip button { border: 0; background: none; width: 18px; height: 18px; border-radius: 50%; padding: 0; line-height: 0; cursor: pointer; color: var(--erp-muted); display: inline-flex; align-items: center; justify-content: center; }
    .mx-rchip button:hover { background: rgba(0,0,0,.08); color: var(--erp-ink); }
    .mx-rchip.is-bad { background: var(--erp-bad-bg); color: var(--erp-bad); }
    .mx-rchip--cliente { background: var(--erp-ok-bg); }
    .mx-rchip--proveedor { background: var(--erp-info-bg); }
    .mx-rchip--lead { background: var(--erp-acc-bg); }
    .mx-err { margin: 4px 0 0; font-size: 12px; font-weight: 600; color: var(--erp-bad); }
    .mx-ctools { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; padding: 10px 0; }
    .mx-ctools select { height: 34px; border: 1px solid var(--erp-line); border-radius: 8px; padding: 0 8px; font: inherit; font-size: 12.5px; font-weight: 700; background: var(--erp-surface); color: var(--erp-text); max-width: 220px; }
    .mx-editor-wrap { border: 1px solid var(--erp-line); border-radius: 10px; overflow: hidden; }
    .mx-editor-wrap .ql-toolbar.ql-snow { border: 0; border-bottom: 1px solid var(--erp-line); background: var(--erp-bg); }
    .mx-editor-wrap .ql-container.ql-snow { border: 0; font-family: inherit; font-size: 14px; }
    .mx-editor-wrap .ql-editor { min-height: 260px; max-height: 60vh; }
    .mx-editor-wrap .ql-editor p { margin: 0; }
    .mx-sig, .mx-quote { margin-top: 12px; }
    .mx-sig-h, .mx-quote-h { display: flex; align-items: center; justify-content: space-between; gap: 8px; font-size: 11px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--erp-faint); margin-bottom: 4px; }
    .mx-quote-h button { border: 0; background: none; padding: 0; font: inherit; font-size: 12px; text-transform: none; letter-spacing: 0; font-weight: 700; color: var(--erp-accent-dark); cursor: pointer; }
    .mx-frame { width: 100%; border: 1px dashed var(--erp-line); border-radius: 8px; min-height: 40px; background: #fff; }
    .mx-files { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
    .mx-file { display: inline-flex; align-items: center; gap: 6px; max-width: 100%; height: 30px; padding: 0 4px 0 10px; border: 1px solid var(--erp-line); border-radius: 8px; background: var(--erp-bg); font-size: 12.5px; }
    .mx-file span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 220px; color: var(--erp-ink); font-weight: 600; }
    .mx-file small { color: var(--erp-muted); }
    .mx-file button { border: 0; background: none; padding: 2px; line-height: 0; cursor: pointer; color: var(--erp-muted); }
    .mx-file--quote { background: var(--erp-ok-bg); border-color: transparent; }
    .mx-total { font-size: 12px; color: var(--erp-muted); margin-top: 6px; }
    .mx-total.is-bad { color: var(--erp-bad); font-weight: 700; }
    .mx-cstatus { font-size: 12px; color: var(--erp-muted); white-space: nowrap; }
    .mx-cbar { display: flex; gap: 8px; align-items: center; margin-left: auto; }
    @media (max-width: 1099px) {
        .mx-compose { grid-template-columns: minmax(0, 1fr); }
        .mx-compose-side { order: -1; }
    }
    @media (max-width: 800px) {
        .mx-compose { padding: 8px; gap: 8px; }
        .mx-cform { padding: 4px 10px 12px; }
        .mx-clabel { width: 44px; }
        .mx-cbar .erp-btn span { display: none; }
        .mx-editor-wrap .ql-editor { min-height: 200px; }
        .mx-cstatus { display: none; }
    }

    @media print {
        .mx-folders, .mx-list, .mx-top, .mx-actions, .mx-rmeta, .mx-side { display: none !important; }
    }
</style>
