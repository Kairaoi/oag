{{-- Look of the criminal lists: case reviews, appeals by the accused, returned to Police. --}}
<link rel="stylesheet" href="https://cdn.datatables.net/1.10.25/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/1.7.1/css/buttons.dataTables.min.css">
<style>
    .rv-filters { display: flex; flex-wrap: wrap; gap: .4rem; }
    .rv-filters button { border: 1px solid #d5dbe7; background: #fff; border-radius: 999px; padding: .3rem .8rem; font-size: .85rem; color: #3b4458; }
    .rv-filters button.active { background: #0a2463; border-color: #0a2463; color: #fff; }
    .rv-filters .count { opacity: .7; margin-left: .3rem; }
    .rv-card { background: #fff; border: 1px solid #e3e7ef; border-radius: 12px; padding: 1rem 1.25rem; }
    .rv-card table.rv-table { width: 100% !important; }
    .rv-card table.rv-table thead th { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: #5d6779; border-bottom: 1px solid #e3e7ef; }
    .rv-card table.rv-table, .rv-card table.rv-table tbody td { border-bottom-color: #e3e7ef; }
    .rv-card table.rv-table tbody td { vertical-align: middle; border-top: 1px solid #f0f2f6; }
    .rv-card table.rv-table tbody tr.todo td:first-child { box-shadow: inset 4px 0 0 #f5a623; }
    .rv-name { font-weight: 600; color: #1c2434; text-decoration: none; }
    .rv-name:hover { color: #0a2463; text-decoration: underline; }
    .rv-why { max-width: 260px; font-size: .9rem; }
    .rv-card .dataTables_filter { margin-bottom: .75rem; }
    .rv-card .dt-buttons { margin: .6rem 0 0 1rem; }
    .rv-card .dt-buttons .dt-button { font-size: .8rem; padding: .25rem .7rem; border: 1px solid #d5dbe7; border-radius: 6px; background: #fff; }
</style>
