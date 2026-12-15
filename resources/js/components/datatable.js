import DataTable from 'datatables.net-bs5';
import 'datatables.net-buttons-bs5';
import 'datatables.net-responsive-bs5';
import 'datatables.net-bs5/css/dataTables.bootstrap5.css';
import 'datatables.net-buttons-bs5/css/buttons.bootstrap5.css';
import 'datatables.net-responsive-bs5/css/responsive.bootstrap5.css';
import { showToast } from './toast.js';

const language = {
    emptyTable: 'Belum ada data',
    info: 'Menampilkan _START_–_END_ dari _TOTAL_ aplikasi',
    infoEmpty: 'Menampilkan 0 aplikasi',
    infoFiltered: '(disaring dari _MAX_ aplikasi)',
    lengthMenu: 'Tampilkan _MENU_ entri',
    loadingRecords: 'Memuat data…',
    processing: 'Memproses data…',
    search: 'Cari:',
    zeroRecords: 'Tidak ada aplikasi yang sesuai',
    paginate: {
        first: 'Awal',
        last: 'Akhir',
        next: 'Berikutnya',
        previous: 'Sebelumnya',
    },
    aria: {
        orderable: 'Urutkan kolom ini',
        orderableReverse: 'Balik urutan kolom ini',
        orderableRemove: 'Hapus urutan kolom ini',
        paginate: {
            first: 'Halaman pertama',
            last: 'Halaman terakhir',
            next: 'Halaman berikutnya',
            previous: 'Halaman sebelumnya',
            number: 'Halaman %d',
        },
    },
    buttons: {
        copy: 'Salin',
        copyTitle: 'Salin ke papan klip',
        copySuccess: { 1: '1 baris disalin', _: '%d baris disalin' },
        copyKeys: 'Tekan Ctrl+C atau ⌘+C untuk menyalin data. Tekan Escape untuk menutup.',
        print: 'Cetak',
    },
};

async function registerExcel() {
    if (!DataTable.Buttons.jszip()) {
        const { default: JSZip } = await import('jszip');
        DataTable.Buttons.jszip(JSZip);
    }
}

async function registerPdf() {
    if (!DataTable.Buttons.pdfMake()) {
        const [{ default: pdfMake }, { default: fonts }] = await Promise.all([
            import('pdfmake/build/pdfmake.js'),
            import('pdfmake/build/vfs_fonts.js'),
        ]);

        pdfMake.addVirtualFileSystem(fonts);
        DataTable.Buttons.pdfMake(pdfMake);
    }
}

function lazyExport(extend, load) {
    return {
        extend,
        available: () => typeof FileReader !== 'undefined',
        async action(event, table, button, config, done) {
            try {
                await load();
                DataTable.ext.buttons[extend].action.call(this, event, table, button, config, done);
            } catch (error) {
                done();
                showToast('Ekspor gagal. Silakan coba lagi.', { type: 'error' });
                console.error(error);
            }
        },
    };
}

export function initDataTable(table, { serverSide = false, exports = !serverSide, ...options } = {}) {
    if (DataTable.isDataTable(table)) {
        return new DataTable(table);
    }

    return new DataTable(table, {
        responsive: true,
        serverSide,
        processing: serverSide,
        lengthMenu: [10, 25, 50, 100],
        pageLength: 10,
        ...options,
        language: DataTable.util.object.assignDeep({}, language, options.language ?? {}),
        layout: {
            top2: exports ? {
                buttons: {
                    dom: {
                        container: { className: 'dt-buttons' },
                        button: { className: 'btn btn-outline-secondary' },
                    },
                    buttons: [
                        { extend: 'copyHtml5', exportOptions: { escapeExcelFormula: true } },
                        lazyExport('excelHtml5', registerExcel),
                        { extend: 'csvHtml5', bom: true },
                        lazyExport('pdfHtml5', registerPdf),
                        'print',
                    ],
                },
            } : null,
            topStart: 'pageLength',
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: 'paging',
            ...options.layout,
        },
    });
}
