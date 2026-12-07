<style>
    .rp-stat { background: #fff; border: 1px solid #dfe3ea; border-radius: 4px; padding: 1rem 1.1rem; }
    .rp-stat-value { font-size: 1.75rem; font-weight: 700; color: #0a2463; line-height: 1.1; }
    .rp-stat-label { color: #5d6779; font-size: .85rem; margin-top: .25rem; }
    .rp-card { display: flex; gap: .9rem; height: 100%; padding: 1.1rem; background: #fff; border: 1px solid #dfe3ea; border-radius: 4px; text-decoration: none; color: #1c2434; }
    .rp-card:hover, .rp-card:focus { border-color: #0a2463; box-shadow: 0 2px 10px rgba(10, 36, 99, .12); color: #1c2434; }
    .rp-card i { color: #0a2463; font-size: 1.2rem; width: 1.5rem; text-align: center; margin-top: .15rem; }
    .rp-card strong { color: #0a2463; }
    .rp-bar { display: grid; grid-template-columns: minmax(90px, 220px) 1fr; gap: .75rem; align-items: center; padding: .2rem 0; font-size: .9rem; }
    .rp-bar:hover { background: #f4f6fa; }
    .rp-bar-label { text-align: right; color: #3b4558; overflow-wrap: anywhere; }
    .rp-bar-track { display: flex; align-items: center; gap: .5rem; padding-right: 3rem; border-left: 1px solid #c3ccdf; }
    .rp-bar-fill { height: 16px; background: #0a2463; border-radius: 0 4px 4px 0; flex: none; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .rp-bar-value { color: #1c2434; font-weight: 600; margin-right: -3rem; }
    .rp-table th { white-space: nowrap; background: #f4f6fa; color: #0a2463; }
    .rp-table th button { all: unset; cursor: pointer; }
    .rp-table th button:focus-visible { outline: 2px solid #0a2463; }
    .rp-table th[aria-sort=ascending] button::after { content: ' ▲'; font-size: .7em; }
    .rp-table th[aria-sort=descending] button::after { content: ' ▼'; font-size: .7em; }
    .rp-table .num { text-align: right; font-variant-numeric: tabular-nums; }
    .rp-print-only { display: none; }
    @media print {
        #app > *:not(main), footer, .rp-no-print { display: none !important; }
        .rp-print-only { display: block; }
        body, main, .page-card { background: #fff !important; box-shadow: none !important; }
        .container { max-width: none; margin: 0 !important; padding: 0; }
        main { padding: 0 !important; }
        .rp-table { font-size: 9pt; }
        .rp-table thead { display: table-header-group; }
        .rp-table tr, .rp-bar, .rp-stat { break-inside: avoid; }
        /* The totals cover every row, so print every row even mid-search. */
        .rp-table tr[hidden] { display: table-row !important; }
        .rp-table a { color: inherit; text-decoration: none; }
        .table-responsive { overflow: visible !important; }
    }
</style>
