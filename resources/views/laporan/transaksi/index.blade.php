@extends('layouts.app')

@section('content')
    <style>
        #previewTable {
            font-size: 12.5px;
        }
        #previewTable thead tr.header-titles th {
            background-color: #f8fafc;
            color: #475569;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.04em;
            border-bottom: 1px solid #e2e8f0;
            padding: 8px 8px;
            vertical-align: middle;
            white-space: nowrap;
        }
        #columnFilterRow {
            text-transform: none !important;
        }
        #columnFilterRow th {
            background-color: #f8fafc;
            border-bottom: 1px solid #cbd5e1;
            padding: 4px 4px !important;
            vertical-align: middle;
            text-transform: none !important;
        }
        #columnFilterRow .filter-input-wrap {
            position: relative;
        }
        #columnFilterRow .filter-input-wrap .ti-search {
            position: absolute;
            left: 6px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 11px;
            color: #94a3b8;
            pointer-events: none;
        }
        #columnFilterRow .filter-input-wrap input.col-filter {
            padding-left: 20px;
        }
        #columnFilterRow .col-filter {
            font-size: 11px;
            border-radius: 5px;
            border: 1px solid #dce3ec;
            background-color: #ffffff;
            color: #334155;
            height: 26px;
            min-height: 26px;
            padding: 2px 6px;
            text-transform: none !important;
            transition: border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
        }
        #columnFilterRow select.col-filter {
            padding-right: 20px;
            background-position: right 5px center;
            background-size: 10px 8px;
        }
        #columnFilterRow .col-filter::placeholder {
            color: #94a3b8;
            font-size: 10.5px;
        }
        #columnFilterRow .col-filter:focus {
            border-color: #4f46e5;
            box-shadow: 0 0 0 2px rgba(79, 70, 229, 0.12);
            outline: none;
        }
        #columnFilterRow .col-filter.filter-active {
            border-color: #4f46e5;
            background-color: #eef2ff;
            color: #312e81;
            font-weight: 600;
        }
        #btnResetColFilter {
            width: 26px;
            height: 26px;
            border-radius: 5px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #dce3ec;
            background-color: #ffffff;
            color: #64748b;
            padding: 0;
            transition: all 0.15s ease;
        }
        #btnResetColFilter:hover {
            background-color: #fee2e2;
            border-color: #fca5a5;
            color: #dc2626;
        }
        #btnResetColFilter.has-active-filter {
            background-color: #eef2ff;
            border-color: #818cf8;
            color: #4f46e5;
        }
        /* Compact Select2 inside column filter row */
        #columnFilterRow .select2-container {
            width: 100% !important;
            max-width: 165px;
            text-transform: none !important;
        }
        #columnFilterRow .select2-container--default .select2-selection--single {
            position: relative;
            height: 26px !important;
            min-height: 26px !important;
            border: 1px solid #dce3ec;
            border-radius: 5px;
            background-color: #ffffff;
            display: block !important;
            overflow: hidden;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        #columnFilterRow .select2-container--default .select2-selection--single .select2-selection__rendered {
            display: block !important;
            line-height: 24px !important;
            height: 24px !important;
            padding: 0 32px 0 7px !important;
            color: #334155;
            font-size: 11px !important;
            font-weight: 400;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            text-transform: none !important;
        }
        #columnFilterRow .select2-container--default .select2-selection--single .select2-selection__placeholder {
            color: #64748b;
            font-size: 11px;
        }
        #columnFilterRow .select2-container--default .select2-selection--single .select2-selection__clear {
            position: absolute !important;
            right: 17px !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            float: none !important;
            margin: 0 !important;
            padding: 0 2px !important;
            line-height: 1 !important;
            height: auto !important;
            font-size: 13px !important;
            color: #94a3b8;
            z-index: 2;
        }
        #columnFilterRow .select2-container--default .select2-selection--single .select2-selection__clear:hover {
            color: #dc2626;
        }
        #columnFilterRow .select2-container--default .select2-selection--single .select2-selection__arrow {
            position: absolute !important;
            right: 2px !important;
            top: 0 !important;
            height: 24px !important;
            width: 16px !important;
        }
        #columnFilterRow select.col-filter.filter-active + .select2-container--default .select2-selection--single {
            border-color: #4f46e5;
            background-color: #eef2ff;
        }
        #columnFilterRow select.col-filter.filter-active + .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: #312e81;
            font-weight: 600;
        }
        .select2-container--default .select2-results__option {
            font-size: 12px;
            padding: 5px 10px;
        }
        /* Floating Scroll Buttons */
        .floating-scroll-btns {
            position: fixed;
            right: 22px;
            bottom: 24px;
            z-index: 1050;
            display: flex;
            flex-direction: column;
            gap: 8px;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.2s ease, visibility 0.2s ease;
        }
        .floating-scroll-btns.show {
            opacity: 1;
            visibility: visible;
        }
        .floating-scroll-btn {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            border: 1px solid #e2e8f0;
            background-color: #ffffff;
            color: #4f46e5;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.12);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.18s ease;
        }
        .floating-scroll-btn:hover {
            background-color: #4f46e5;
            border-color: #4f46e5;
            color: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(79, 70, 229, 0.28);
        }
        .floating-scroll-btn:active {
            transform: translateY(0);
        }
    </style>
    <div class="container-fluid">
        <!-- Page Title Header -->
        <div class="page-title-head d-flex align-items-center flex-wrap gap-2 mb-4">
            <div class="flex-grow-1">
                <h4 class="page-main-title m-0 fw-semibold">
                    <i class="ti ti-file-analytics me-2 text-primary"></i>Laporan Transaksi
                </h4>
            </div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb m-0 py-0">
                    <li class="breadcrumb-item">
                        <a href="{{ route('home') }}" class="text-decoration-none text-reset">Home</a>
                    </li>
                    <li class="breadcrumb-item">
                        <a href="javascript:void(0)" class="text-decoration-none text-reset">Laporan</a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page">Laporan Transaksi</li>
                </ol>
            </nav>
        </div>

        <!-- Filter Card -->
        <div class="row">
            <div class="col-12">
                <div class="card shadow-sm border-0">
                    <!-- Card Header -->
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                        <h4 class="card-title mb-0 fw-semibold">
                            <i class="ti ti-filter me-2"></i>Filter Laporan
                        </h4>
                    </div>
                    <div class="card-body">
                        <form id="filterForm">
                            @csrf
                            <div class="row g-3">
                                @php
                                    $isMultiKlinik = auth()->user()->hasRole('Superadmin') || auth()->user()->hasRole('Management');
                                    $colDate = $isMultiKlinik ? 'col-md-2' : 'col-md-3';
                                @endphp

                                @if($isMultiKlinik)
                                <div class="col-md-3">
                                    <label for="klinik_id" class="form-label fw-semibold">
                                        <i class="ti ti-building me-1"></i>Klinik
                                    </label>
                                    <select class="form-select" id="klinik_id" name="klinik_id" style="width: 100%;">
                                        <option value="">Semua Klinik</option>
                                        @if(isset($klinik) && count($klinik))
                                            @foreach($klinik as $item)
                                                <option value="{{ $item->Kode }}">{{ $item->Nama }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                </div>
                                @else
                                    @if(isset($klinik) && count($klinik))
                                        @foreach($klinik as $item)
                                            @if(auth()->user()->kodeperusahaan == $item->Kode)
                                                <input type="hidden" id="klinik_id" name="klinik_id" value="{{ $item->Kode }}">
                                            @endif
                                        @endforeach
                                    @endif
                                @endif

                                {{-- Metode Pembayaran --}}
                                <div class="{{ $isMultiKlinik ? 'col-md-2' : 'col-md-3' }}">
                                    <label for="metode_pembayaran" class="form-label fw-semibold">
                                        <i class="ti ti-credit-card me-1"></i>Metode Pembayaran
                                    </label>
                                    <select class="form-select" id="metode_pembayaran" name="metode_pembayaran" style="width: 100%;">
                                        <option value="">Semua Metode</option>
                                        @if(isset($metodePembayaran) && count($metodePembayaran))
                                            @foreach($metodePembayaran as $mp)
                                                <option value="{{ $mp->id }}">{{ $mp->Nama }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                </div>

                                {{-- Tanggal Mulai --}}
                                <div class="{{ $colDate }}">
                                    <label for="tanggal_mulai" class="form-label fw-semibold">
                                        <i class="ti ti-calendar me-1"></i>Tanggal Mulai
                                    </label>
                                    <input type="date" class="form-control" id="tanggal_mulai" name="tanggal_mulai"
                                           value="{{ date('Y-m-01') }}">
                                </div>

                                {{-- Tanggal Akhir --}}
                                <div class="{{ $colDate }}">
                                    <label for="tanggal_akhir" class="form-label fw-semibold">
                                        <i class="ti ti-calendar me-1"></i>Tanggal Akhir
                                    </label>
                                    <input type="date" class="form-control" id="tanggal_akhir" name="tanggal_akhir"
                                           value="{{ date('Y-m-d') }}">
                                </div>

                                {{-- Buttons --}}
                                <div class="col-md-3">
                                    <label class="form-label fw-semibold d-block">&nbsp;</label>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-primary flex-fill" id="btnPreview">
                                            <i class="ti ti-eye me-1"></i>Preview
                                        </button>
                                        <button type="button" class="btn btn-success flex-fill" id="btnDownload">
                                            <i class="ti ti-download me-1"></i>Download
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Preview Card -->
        <div class="row mt-3">
            <div class="col-12">
                <div class="card shadow-sm border-0" id="previewSection" style="display: none;">
                    <!-- Card Header -->
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                        <h4 class="card-title mb-0 fw-semibold">
                            <i class="ti ti-table me-2"></i>Preview Data
                        </h4>
                        <span class="badge bg-primary" id="totalData">0 Transaksi</span>
                    </div>
                    <div class="datatables">
                        <!-- Card Body -->
                        <div class="card-body">
                            <!-- DataTable -->
                            <div class="table-responsive">
                                <table class="table table-striped align-middle mb-0" id="previewTable">
                                    <thead class="thead-sm text-uppercase fs-xxs">
                                        <tr class="header-titles">
                                            <th style="width:38px;" class="text-center">No</th>
                                            <th style="min-width:105px;">Kode</th>
                                            <th style="min-width:120px;">Nama Cabang</th>
                                            <th style="min-width:95px;">Tanggal</th>
                                            <th style="min-width:125px;">Nama Pasien</th>
                                            <th style="min-width:85px;">Jenis Pasien</th>
                                            <th style="min-width:130px;">Metode Pembayaran</th>
                                            <th style="min-width:155px; max-width:170px;">Layanan</th>
                                            <th style="min-width:100px;" class="text-end">Total Bayar</th>
                                            <th style="min-width:140px; max-width:165px;">Petugas</th>
                                            <th style="min-width:82px;">Shift</th>
                                        </tr>
                                        <tr id="columnFilterRow">
                                            <th class="text-center">
                                                <button type="button" id="btnResetColFilter" title="Reset Semua Filter Kolom">
                                                    <i class="ti ti-filter-off" style="font-size: 13px;"></i>
                                                </button>
                                            </th>
                                            <th>
                                                <div class="filter-input-wrap">
                                                    <i class="ti ti-search"></i>
                                                    <input type="text" class="form-control form-control-sm col-filter" data-col="kode" placeholder="Kode...">
                                                </div>
                                            </th>
                                            <th>
                                                <select class="form-select form-select-sm col-filter" data-col="nama_cabang">
                                                    <option value="">Semua</option>
                                                </select>
                                            </th>
                                            <th>
                                                <div class="filter-input-wrap">
                                                    <i class="ti ti-search"></i>
                                                    <input type="text" class="form-control form-control-sm col-filter" data-col="tanggal" placeholder="Tgl...">
                                                </div>
                                            </th>
                                            <th>
                                                <div class="filter-input-wrap">
                                                    <i class="ti ti-search"></i>
                                                    <input type="text" class="form-control form-control-sm col-filter" data-col="nama_pasien" placeholder="Pasien...">
                                                </div>
                                            </th>
                                            <th>
                                                <select class="form-select form-select-sm col-filter" data-col="jenis_pasien">
                                                    <option value="">Semua</option>
                                                </select>
                                            </th>
                                            <th>
                                                <select class="form-select form-select-sm col-filter col-filter-select2" data-col="metode_pembayaran" data-match="includes">
                                                    <option value="">Semua</option>
                                                    @if(isset($metodePembayaran) && count($metodePembayaran))
                                                        @foreach($metodePembayaran as $mp)
                                                            <option value="{{ $mp->Nama }}">{{ $mp->Nama }}</option>
                                                        @endforeach
                                                    @endif
                                                </select>
                                            </th>
                                            <th>
                                                <select class="form-select form-select-sm col-filter col-filter-select2" data-col="layanan" data-match="includes">
                                                    <option value="">Semua</option>
                                                </select>
                                            </th>
                                            <th>
                                                <div class="filter-input-wrap">
                                                    <i class="ti ti-search"></i>
                                                    <input type="text" class="form-control form-control-sm col-filter text-end" data-col="total_bayar" placeholder="Nominal...">
                                                </div>
                                            </th>
                                            <th>
                                                <select class="form-select form-select-sm col-filter col-filter-select2" data-col="petugas" data-match="includes">
                                                    <option value="">Semua</option>
                                                </select>
                                            </th>
                                            <th>
                                                <select class="form-select form-select-sm col-filter" data-col="shift">
                                                    <option value="">Semua</option>
                                                </select>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody id="tableBody">
                                        <tr>
                                            <td colspan="11" class="text-center text-muted py-4">
                                                Klik tombol Preview untuk menampilkan data
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Floating Scroll Up & Down Buttons -->
    <div class="floating-scroll-btns" id="floatingScrollBtns">
        <button type="button" class="floating-scroll-btn" id="btnScrollUp" title="Ke Atas">
            <i class="ti ti-arrow-up fs-5"></i>
        </button>
        <button type="button" class="floating-scroll-btn" id="btnScrollDown" title="Ke Bawah">
            <i class="ti ti-arrow-down fs-5"></i>
        </button>
    </div>
@endsection

@push('scripts')
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        $(document).ready(function() {
            // Toast notification config
            const Toast = Swal.mixin({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true,
            });

            let allPreviewData = [];

            // Initialize Select2 for Layanan & Petugas column filters
            function initColFilterSelect2() {
                $('.col-filter-select2').select2({
                    placeholder: 'Semua',
                    allowClear: true,
                    width: '100%',
                    dropdownAutoWidth: true
                });
            }
            initColFilterSelect2();

            // Preview Button
            $('#btnPreview').click(function() {
                previewData();
            });

            // Reset Column Filter Button
            $('#btnResetColFilter').click(function() {
                $('.col-filter').val('').removeClass('filter-active');
                $('.col-filter-select2').val(null).trigger('change.select2');
                applyColumnFilters();
            });

            // Trigger column filter on input/change
            $(document).on('input change', '.col-filter', function() {
                applyColumnFilters();
            });

            // Download Button
            $('#btnDownload').click(function() {
                downloadData();
            });

            function getFormData() {
                return {
                    _token: '{{ csrf_token() }}',
                    klinik_id: $('#klinik_id').val(),
                    metode_pembayaran: $('#metode_pembayaran').val(),
                    tanggal_mulai: $('#tanggal_mulai').val(),
                    tanggal_akhir: $('#tanggal_akhir').val()
                };
            }

            function populateSelectFilter(colName, values) {
                const $select = $(`.col-filter[data-col="${colName}"]`);
                const uniqueVals = [...new Set(values.filter(v => v && v !== '-'))].sort();
                let options = '<option value="">Semua</option>';
                uniqueVals.forEach(val => {
                    options += `<option value="${val}">${val}</option>`;
                });
                $select.html(options);
            }

            function extractUniqueLayanan(data) {
                const set = new Set();
                data.forEach(item => {
                    const raw = item.layanan ?? '-';
                    if (!raw || raw === '-') return;
                    raw.split(';').forEach(part => {
                        const cleaned = part
                            .replace(/\s*\[Rp[^\]]*\]/gi, '')
                            .replace(/\s+x\d+$/i, '')
                            .trim();
                        if (cleaned) set.add(cleaned);
                    });
                });
                return [...set].sort();
            }

            function extractUniquePetugas(data) {
                const set = new Set();
                data.forEach(item => {
                    const raw = item.petugas ?? '-';
                    if (!raw || raw === '-') return;
                    raw.split(/<br\s*\/?>/i).forEach(part => {
                        const cleaned = part.replace(/<[^>]*>/g, '').trim();
                        if (cleaned && cleaned !== '-') set.add(cleaned);
                    });
                });
                return [...set].sort();
            }

            function applyColumnFilters() {
                const filters = {};
                let activeCount = 0;
                $('.col-filter').each(function() {
                    const col = $(this).data('col');
                    const rawVal = ($(this).val() || '').toString().trim();
                    const val = rawVal.toLowerCase();
                    if (val !== '') {
                        filters[col] = {
                            val: val,
                            isSelect: $(this).is('select'),
                            matchMode: $(this).data('match') || 'exact'
                        };
                        $(this).addClass('filter-active');
                        activeCount++;
                    } else {
                        $(this).removeClass('filter-active');
                    }
                });
                $('#btnResetColFilter').toggleClass('has-active-filter', activeCount > 0);

                const filtered = allPreviewData.filter(item => {
                    for (const [col, filterObj] of Object.entries(filters)) {
                        const keyword = filterObj.val;
                        let cellVal = '';
                        if (col === 'tanggal') {
                            cellVal = formatDate(item.tanggal ?? '-');
                        } else if (col === 'nama_pasien') {
                            cellVal = item.pelanggan ?? item.nama_pasien ?? '-';
                        } else if (col === 'total_bayar') {
                            const raw = (item.total_bayar ?? item.total ?? 0).toString();
                            const formatted = formatRupiah(item.total_bayar ?? item.total ?? 0);
                            if (!raw.toLowerCase().includes(keyword) && !formatted.toLowerCase().includes(keyword)) {
                                return false;
                            }
                            continue;
                        } else if (col === 'petugas') {
                            cellVal = (item.petugas ?? '-').replace(/<br\s*\/?>/gi, ' ');
                        } else {
                            cellVal = (item[col] ?? '-').toString();
                        }

                        if (filterObj.isSelect && filterObj.matchMode !== 'includes') {
                            if (cellVal.toLowerCase() !== keyword) return false;
                        } else {
                            if (!cellVal.toLowerCase().includes(keyword)) return false;
                        }
                    }
                    return true;
                });

                renderPreviewTable(filtered);
            }

            function formatListCell(rawText) {
                if (!rawText || rawText === '-') return '-';
                const items = rawText.split(';').map(s => s.trim()).filter(Boolean);
                if (items.length <= 1) return rawText;
                return items
                    .map(s => `<div style="padding-left:10px; text-indent:-10px; line-height:1.45;">&bull; ${s}</div>`)
                    .join('');
            }

            function getSelectedMetodePembayaran() {
                const colVal = ($('.col-filter[data-col="metode_pembayaran"]').val() || '').toString().trim();
                if (colVal) return colVal;

                const topVal = ($('#metode_pembayaran').val() || '').toString().trim();
                if (topVal) {
                    return ($('#metode_pembayaran option:selected').text() || '').trim();
                }
                return '';
            }

            function sumMetodePembayaran(rawText, targetMetode) {
                if (!rawText || rawText === '-' || !targetMetode) return 0;
                const targetLower = targetMetode.toLowerCase();
                let sum = 0;
                rawText.split(';').forEach(part => {
                    const match = part.match(/^\s*(.+?)\s*:\s*Rp\s*([\d.]+)/i);
                    if (match && match[1].trim().toLowerCase() === targetLower) {
                        const num = parseFloat(match[2].replace(/\./g, '')) || 0;
                        sum += num;
                    }
                });
                return sum;
            }

            function renderPreviewTable(data) {
                let html = '';
                let total = 0;
                const selectedMetode = getSelectedMetodePembayaran();
                let totalMetode = 0;

                if (data.length === 0) {
                    html = '<tr><td colspan="11" class="text-center text-muted py-4">Tidak ada data yang cocok</td></tr>';
                } else {
                    data.forEach((item, index) => {
                        total += parseFloat(item.total_bayar ?? item.total ?? 0);
                        if (selectedMetode) {
                            totalMetode += sumMetodePembayaran(item.metode_pembayaran, selectedMetode);
                        }
                        let kode = item.kode ?? '-';
                        let cabang = item.nama_cabang ?? '-';
                        let tanggal = item.tanggal ?? '-';
                        let namaPasien = item.pelanggan ?? item.nama_pasien ?? '-';
                        let jenisPasien = item.jenis_pasien ?? '-';
                        let metodePembayaran = formatListCell(item.metode_pembayaran ?? '-');
                        let layanan = formatListCell(item.layanan ?? '-');
                        let petugas = item.petugas ?? '-';
                        let shift = item.shift ?? '-';

                        html += `
                            <tr>
                                <td class="text-center">${index + 1}</td>
                                <td>${kode}</td>
                                <td>${cabang}</td>
                                <td>${formatDate(tanggal)}</td>
                                <td>${namaPasien}</td>
                                <td>${jenisPasien}</td>
                                <td>${metodePembayaran}</td>
                                <td>${layanan}</td>
                                <td class="text-end fw-semibold">Rp ${formatRupiah(item.total_bayar ?? item.total ?? 0)}</td>
                                <td>${petugas}</td>
                                <td>${shift}</td>
                            </tr>
                        `;
                    });

                    html += `
                        <tr class="table-primary fw-bold">
                            <td colspan="8" class="text-end">Total:</td>
                            <td class="text-end">Rp ${formatRupiah(total)}</td>
                            <td colspan="2"></td>
                        </tr>
                    `;

                    if (selectedMetode) {
                        html += `
                            <tr class="table-info fw-bold">
                                <td colspan="8" class="text-end">Total ${selectedMetode}:</td>
                                <td class="text-end">Rp ${formatRupiah(totalMetode)}</td>
                                <td colspan="2"></td>
                            </tr>
                        `;
                    }
                }

                $('#tableBody').html(html);
                $('#totalData').text(data.length + ' Transaksi');
                setTimeout(toggleFloatingScrollBtns, 50);
            }

            function previewData() {
                const formData = getFormData();

                $.ajax({
                    url: '{{ route("laporan-transaksi.preview") }}',
                    method: 'POST',
                    data: formData,
                    beforeSend: function() {
                        $('#tableBody').html('<tr><td colspan="11" class="text-center py-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></td></tr>');
                        $('#previewSection').show();
                    },
                    success: function(response) {
                        if (response.success) {
                            allPreviewData = response.data || [];
                            $('.col-filter').val('').removeClass('filter-active');
                            $('#btnResetColFilter').removeClass('has-active-filter');
                            populateSelectFilter('nama_cabang', allPreviewData.map(i => i.nama_cabang ?? '-'));
                            populateSelectFilter('jenis_pasien', allPreviewData.map(i => i.jenis_pasien ?? '-'));
                            populateSelectFilter('shift', allPreviewData.map(i => i.shift ?? '-'));
                            populateSelectFilter('layanan', extractUniqueLayanan(allPreviewData));
                            populateSelectFilter('petugas', extractUniquePetugas(allPreviewData));
                            $('.col-filter-select2').val(null).trigger('change.select2');
                            renderPreviewTable(allPreviewData);
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: response.message || 'Terjadi kesalahan'
                            });
                        }
                    },
                    error: function(xhr) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: xhr.responseJSON?.message || 'Terjadi kesalahan saat memuat data'
                        });
                    }
                });
            }

            function downloadData() {
                const formData = getFormData();

                // Langsung download dalam format excel tanpa prompt
                downloadFile(formData, 'excel');
            }


            function downloadFile(formData, format) {
                let loadingSwal;

                $.ajax({
                    url: '{{ route("laporan-transaksi.store") }}',
                    method: 'POST',
                    data: { ...formData, format: format },
                    xhrFields: {
                        responseType: 'blob'
                    },
                    beforeSend: function() {
                        loadingSwal = Swal.fire({
                            title: 'Mengunduh...',
                            text: 'Mohon tunggu sebentar',
                            allowOutsideClick: false,
                            didOpen: () => {
                                Swal.showLoading();
                            }
                        });
                    },
                    success: function(blob, status, xhr) {
                        loadingSwal.close();

                        const disposition = xhr.getResponseHeader('Content-Disposition');
                        let filename = 'laporan-transaksi.' + format;
                        if (disposition && disposition.indexOf('attachment') !== -1) {
                            const filenameRegex = /filename\*?=['"]?(?:UTF-\d['"]*)?([^;\r\n"']*)['"]?;?/i;
                            const matches = filenameRegex.exec(disposition);
                            if (matches && matches[1]) {
                                filename = decodeURIComponent(matches[1]);
                            }
                        }

                        const url = window.URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = url;
                        a.download = filename;
                        document.body.appendChild(a);
                        a.click();
                        window.URL.revokeObjectURL(url);
                        document.body.removeChild(a);

                        Toast.fire({
                            icon: 'success',
                            title: 'File berhasil diunduh'
                        });
                    },
                    error: function(xhr) {
                        loadingSwal.close();
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: xhr.responseJSON?.message || 'Gagal mengunduh file'
                        });
                    }
                });
            }

            function formatDate(dateString) {
                if(!dateString) return '-';
                const date = new Date(dateString);
                if (isNaN(date.getTime()) || dateString === '-') return '-';
                const options = { day: '2-digit', month: 'short', year: 'numeric' };
                return date.toLocaleDateString('id-ID', options);
            }

            function formatRupiah(angka) {
                return new Intl.NumberFormat('id-ID').format(angka);
            }

            // Floating Scroll Up & Down
            function toggleFloatingScrollBtns() {
                const isScrollable = $(document).height() > $(window).height() + 150;
                $('#floatingScrollBtns').toggleClass('show', isScrollable);
            }

            $(window).on('scroll resize', toggleFloatingScrollBtns);

            $('#btnScrollUp').click(function() {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });

            $('#btnScrollDown').click(function() {
                window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'smooth' });
            });
        });
    </script>
@endpush
