{{-- Search, filter buttons and exports for a list whose last column holds the buttons.
     Expects $title (export title), $search (placeholder) and $empty (text for an empty list). --}}
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.10.25/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.2.2/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.70/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.html5.min.js"></script>
<script>
$(function () {
    // The button marked active when the page opens is applied straight away.
    let filter = $('.rv-filters button.active').attr('data-filter') || '';
    $.fn.dataTable.ext.search.push(function (settings, data, index) {
        const row = settings.aoData[index].nTr;
        return !filter || (filter === 'todo' ? row.classList.contains('todo') : (row.dataset.filter || '').split(' ').includes(filter));
    });

    const exportOptions = { columns: ':not(:last-child)' };
    const title = @json($title);
    const table = $('.rv-table').DataTable({
        order: [], // the server puts what is waiting on you first
        pageLength: 25,
        dom: 'frtipB',
        columnDefs: [{ targets: -1, orderable: false, searchable: false }],
        language: { search: '', searchPlaceholder: @json($search), emptyTable: @json($empty), zeroRecords: 'Nothing matches.' },
        buttons: [
            { extend: 'copy', title, exportOptions },
            { extend: 'csv', text: 'CSV', title, exportOptions },
            { extend: 'excel', text: 'Excel', title, exportOptions },
            { extend: 'pdf', text: 'PDF', title, orientation: 'landscape', exportOptions },
        ],
    });

    $('.rv-filters button').on('click', function () {
        $('.rv-filters button').removeClass('active');
        $(this).addClass('active');
        filter = this.dataset.filter;
        table.draw();
    });
});
</script>
