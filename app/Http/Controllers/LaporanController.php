<?php

namespace App\Http\Controllers;

use App\Exports\JenisPerawatanExport;
use App\Exports\PasienExport;
use App\Exports\TransactionExport;
use App\Exports\TransaksiExport;
use App\Models\DentalUnit;
use App\Models\InsentifKaryawan;
use App\Models\MasterJenisPerawatan;
use App\Models\MasterJenisPerawatans;
use App\Models\MasterKlinik;
use App\Models\MasterMetodePembayaran;
use App\Models\MasterShift;
use App\Models\Transaksi;
use App\Models\TransaksiDetail;
use App\Models\User;
use App\Services\InsentifService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\DataTables;

class LaporanController extends Controller
{
    public function indexUmum(Request $request)
    {
        $dokter = User::role('Dokter')->get();
        $perawat = User::role('Perawat')->get();
        $kasir = User::role('Kasir / Resepsionis')->get();
        $shift = MasterShift::get();
        $cabang = MasterKlinik::get();

        if ($request->filled('FilterTanggal')) {
            $parts = explode(' - ', $request->FilterTanggal);
            $startDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($parts[0]))->startOfDay();
            $endDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($parts[1]))->endOfDay();
        } else {
            $startDate = \Carbon\Carbon::now()->startOfMonth();
            $endDate = \Carbon\Carbon::now()->endOfMonth();
        }

        // Total Biaya
        $totalBiaya = Transaksi::whereBetween('Tanggal', [$startDate, $endDate])
            ->where('KodeCabang', auth()->user()->kodeperusahaan)
            ->sum('TotalBayar');
        // jumlah total pasien
        $totalPasien = Transaksi::whereBetween('Tanggal', [$startDate, $endDate])
            ->where('KodeCabang', auth()->user()->kodeperusahaan)
            ->count();
        // Pasien Baru & Lama
        $pasienBaru = Transaksi::whereBetween('Tanggal', [$startDate, $endDate])
            ->where('KodeCabang', auth()->user()->kodeperusahaan)
            ->where('JenisPasien', 'Baru')
            ->count();

        $pasienLama = Transaksi::whereBetween('Tanggal', [$startDate, $endDate])
            ->where('KodeCabang', auth()->user()->kodeperusahaan)
            ->where('JenisPasien', 'Lama')
            ->count();

        // Chart Payment
        $paymentChartData = Transaksi::with('getMetodePembayaran')
            ->whereBetween('Tanggal', [$startDate, $endDate])
            ->where('KodeCabang', auth()->user()->kodeperusahaan)
            ->get();

        // Ambil data label dan total pembayaran dari relasi getMetodePembayaran
        $metodePembayaranTotals = [];

        foreach ($paymentChartData as $transaksi) {
            foreach ($transaksi->getMetodePembayaran as $pembayaran) {
                $nama = $pembayaran->getMetodeBayar->Nama ?? ($pembayaran->MetodePembayaran ?? '-');
                if (!isset($metodePembayaranTotals[$nama])) {
                    $metodePembayaranTotals[$nama] = 0;
                }
                $metodePembayaranTotals[$nama] += (float) $pembayaran->Nominal;
            }
        }

        $paymentChartLabels = array_keys($metodePembayaranTotals);
        $paymentChartTotals = array_values($metodePembayaranTotals);

        // Transaksi Terbaru
        $transaksiTerbaru = Transaksi::with(['getPerawat'])
            ->where('KodeCabang', auth()->user()->kodeperusahaan)
            ->whereBetween('Tanggal', [$startDate, $endDate])
            ->latest()
            ->get();

        // Jenis Perawatan Terbanyak
        $jenisPerawatanTerbanyak = Transaksi::whereBetween('Tanggal', [$startDate, $endDate])
            ->where('KodeCabang', auth()->user()->kodeperusahaan)
            ->with([
                'TransaksiDetail' => function ($q) {
                    $q
                        ->select('IdTransaksi', 'JenisPerawatan')
                        ->with('MasterJenisPerawatan');
                }
            ])
            ->get()
            ->pluck('TransaksiDetail')
            ->flatten()
            ->groupBy('JenisPerawatan')
            ->map(function ($items) {
                return [
                    'JenisPerawatan' => $items->first()->MasterJenisPerawatan->Nama ?? '-',
                    'jumlah' => $items->count(),
                    'jenis_perawatan_id' => $items->first()->JenisPerawatan,  // tambahkan ID sebagai tiebreaker
                ];
            })
            ->sort(function ($a, $b) {
                if ($b['jumlah'] === $a['jumlah']) {
                    return strcmp($a['JenisPerawatan'], $b['JenisPerawatan']);
                }
                return $b['jumlah'] <=> $a['jumlah'];
            })
            ->take(5)
            ->values();

        $data = [
            'dokter' => $dokter,
            'perawat' => $perawat,
            'kasir' => $kasir,
            'shift' => $shift,
            'totalBiaya' => $totalBiaya,
            'totalPasien' => $totalPasien,
            'pasienBaru' => $pasienBaru,
            'pasienLama' => $pasienLama,
            'paymentChartLabels' => $paymentChartLabels,
            'paymentChartTotals' => $paymentChartTotals,
            'startDate' => $startDate->format('d/m/Y'),
            'endDate' => $endDate->format('d/m/Y'),
            'transaksiTerbaru' => $transaksiTerbaru,
            'jenisPerawatanTerbanyak' => $jenisPerawatanTerbanyak,
            'cabang' => $cabang,
        ];

        return view('laporan.umum.index', $data);
    }

    public function dataDashboardUmum(Request $request)
    {
        $dokter = User::role('Dokter')->get();
        $perawat = User::role('Perawat')->get();
        $kasir = User::role('Kasir / Resepsionis')->get();
        $shift = MasterShift::get();
        $cabang = MasterKlinik::get();

        $kodeCabang = $request->filled('FilterCabang') && $request->FilterCabang
            ? $request->FilterCabang
            : auth()->user()->kodeperusahaan;

        if ($request->filled('FilterTanggal')) {
            $parts = explode(' - ', $request->FilterTanggal);
            $startDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($parts[0]))->startOfDay();
            $endDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($parts[1]))->endOfDay();
        } else {
            $startDate = \Carbon\Carbon::now()->startOfMonth();
            $endDate = \Carbon\Carbon::now()->endOfMonth();
        }

        // Total Biaya
        $totalBiaya = Transaksi::whereBetween('Tanggal', [$startDate, $endDate])
            ->where('KodeCabang', $kodeCabang)
            ->sum('TotalBayar');
        $totalPasien = Transaksi::whereBetween('Tanggal', [$startDate, $endDate])
            ->where('KodeCabang', $kodeCabang)
            ->count();
        $pasienBaru = Transaksi::whereBetween('Tanggal', [$startDate, $endDate])
            ->where('KodeCabang', $kodeCabang)
            ->where('JenisPasien', 'Baru')
            ->count();

        $pasienLama = Transaksi::whereBetween('Tanggal', [$startDate, $endDate])
            ->where('KodeCabang', $kodeCabang)
            ->where('JenisPasien', 'Lama')
            ->count();

        // PERBAIKAN DI SINI: Ganti auth()->user()->kodeperusahaan menjadi $kodeCabang
        $paymentChartData = Transaksi::with('getMetodePembayaran')
            ->whereBetween('Tanggal', [$startDate, $endDate])
            ->where('KodeCabang', $kodeCabang)  // ✅ SUDAH BENAR
            ->get();

        // Ambil data label dan total pembayaran dari relasi getMetodePembayaran
        $metodePembayaranTotals = [];

        foreach ($paymentChartData as $transaksi) {
            foreach ($transaksi->getMetodePembayaran as $pembayaran) {
                $nama = $pembayaran->getMetodeBayar->Nama ?? ($pembayaran->MetodePembayaran ?? '-');
                if (!isset($metodePembayaranTotals[$nama])) {
                    $metodePembayaranTotals[$nama] = 0;
                }
                $metodePembayaranTotals[$nama] += (float) $pembayaran->Nominal;
            }
        }

        $paymentChartLabels = array_keys($metodePembayaranTotals);
        $paymentChartTotals = array_values($metodePembayaranTotals);

        $transaksiTerbaru = Transaksi::with(['getPerawat'])
            ->where('KodeCabang', $kodeCabang)
            ->whereBetween('Tanggal', [$startDate, $endDate])
            ->latest()
            ->get();

        // Jenis Perawatan Terbanyak
        $jenisPerawatanTerbanyak = Transaksi::whereBetween('Tanggal', [$startDate, $endDate])
            ->where('KodeCabang', $kodeCabang)
            ->with([
                'TransaksiDetail' => function ($q) {
                    $q
                        ->select('IdTransaksi', 'JenisPerawatan')
                        ->with('MasterJenisPerawatan');
                }
            ])
            ->get()
            ->pluck('TransaksiDetail')
            ->flatten()
            ->groupBy('JenisPerawatan')
            ->map(function ($items) {
                return [
                    'JenisPerawatan' => $items->first()->MasterJenisPerawatan->Nama ?? '-',
                    'jumlah' => $items->count(),
                ];
            })
            ->sortByDesc('jumlah')
            ->take(5)
            ->values();

        $data = [
            'dokter' => $dokter,
            'perawat' => $perawat,
            'kasir' => $kasir,
            'shift' => $shift,
            'totalBiaya' => $totalBiaya,
            'totalPasien' => $totalPasien,
            'pasienBaru' => $pasienBaru,
            'pasienLama' => $pasienLama,
            'paymentChartLabels' => $paymentChartLabels,
            'paymentChartTotals' => $paymentChartTotals,
            'startDate' => $startDate->format('d/m/Y'),
            'endDate' => $endDate->format('d/m/Y'),
            'transaksiTerbaru' => $transaksiTerbaru,
            'jenisPerawatanTerbanyak' => $jenisPerawatanTerbanyak,
            'cabang' => $cabang,
        ];

        return view('laporan.umum.index', $data);
    }

    public function indexPerawat(Request $request)
    {
        $dokter = User::role('Dokter')->orderBy('name', 'asc')->get();
        $perawat = User::role('Perawat')->orderBy('name', 'asc')->get();
        $kasir = User::role('Kasir / Resepsionis')->orderBy('name', 'asc')->get();
        $shift = MasterShift::get();
        // dd($OmsetSatuShift);
        return view('laporan.perawat.index', compact('dokter', 'perawat', 'kasir', 'shift'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function dataDashboardPerawat(Request $request)
    {
        // =============================================
        // 1. VALIDASI
        // =============================================
        $validator = Validator::make($request->all(), [
            'FilterTanggal' => [
                'required',
                'string',
                'regex:/^[0-9]{2}\/[0-9]{2}\/[0-9]{4}\s\-\s[0-9]{2}\/[0-9]{2}\/[0-9]{4}$/'
            ],
            'perawat' => [
                'nullable',
                function ($attribute, $value, $fail) {
                    if ($value && !Transaksi::where('IdPerawat', $value)->orWhere('IdPerawatPendamping', $value)->exists()) {
                        $fail('Perawat tidak bertugas di tanggal / shift tersebut.');
                    }
                }
            ],
            'shift' => 'nullable|exists:transaksis,Shift',
        ], [
            'FilterTanggal.required' => 'Tanggal periode wajib diisi.',
            'FilterTanggal.regex' => 'Format tanggal tidak sesuai (00/00/0000 - 00/00/0000).',
            'perawat.exists' => 'Perawat tidak bertugas di tanggal / shift tersebut.',
            'shift.exists' => 'Tidak Bertugas di Shit Tersebut.',
        ]);


        if ($validator->fails()) {
            $errorHtml = collect(['FilterTanggal', 'perawat', 'shift'])
                ->filter(fn($field) => $validator->errors()->has($field))
                ->map(fn($field) => $validator->errors()->first($field))
                ->implode('<br>');

            return redirect()
                ->route('laporan-perawat.index')
                ->withErrors($validator)
                ->withInput()
                ->with('fail_message', $errorHtml ?: 'Terjadi kesalahan validasi.');
        }

        // =============================================
        // 2. PARSE PARAMETER
        // =============================================
        [$startRaw, $endRaw] = explode(' - ', $request->FilterTanggal);
        $startDate = Carbon::createFromFormat('m/d/Y', trim($startRaw))->startOfDay();
        $endDate = Carbon::createFromFormat('m/d/Y', trim($endRaw))->endOfDay();
        $perawatId = $request->perawat;
        $shiftFilter = $request->filled('shift') ? $request->shift : null;
        $user = auth()->user();
        // Jangan batasi hanya dari cabang asal karyawan, izinkan semua cabang
        $kodeCabang = null;

        // =============================================
        // 3. BASE SCOPE — dua closure reusable
        //    Semua query InsentifKaryawan pakai $scopeInsentif
        //    Semua query Transaksi pakai $scopeTransaksi
        // =============================================
        $scopeTransaksi = function ($q) use ($startDate, $endDate, $perawatId, $shiftFilter, $kodeCabang) {
            $q
                ->whereBetween('Tanggal', [$startDate, $endDate])
                ->when($kodeCabang, fn($qq) => $qq->where('KodeCabang', $kodeCabang))
                ->where(function ($qq) use ($perawatId) {
                    $qq->where('IdPerawat', $perawatId)
                        ->orWhere('IdPerawatPendamping', $perawatId);
                })
                ->when($shiftFilter, fn($qq) => $qq->where('Shift', $shiftFilter));
        };

        $scopeInsentif = function ($q) use ($startDate, $endDate, $perawatId, $shiftFilter, $kodeCabang) {
            $q
                ->whereBetween('Tanggal', [$startDate, $endDate])
                ->when($kodeCabang, fn($qq) => $qq->where('KodeCabang', $kodeCabang))
                ->where('UserId', $perawatId)
                ->when($shiftFilter, fn($qq) => $qq->where('Shift', $shiftFilter));
        };

        // =============================================
        // 4. VALIDASI DATA KOSONG
        // =============================================
        $adaTransaksi = Transaksi::where($scopeTransaksi)->exists();
        if (!$adaTransaksi) {
            return redirect()->back()->withInput()->with(
                'fail_message',
                'Data tidak ditemukan untuk filter yang dipilih.'
            );
        }

        // =============================================
        // 5. QUERY — masing-masing fokus, mudah dibaca
        // =============================================

        // 5a. Omset & Total Shift
        $omsetRow = Transaksi::where($scopeTransaksi)
            ->selectRaw('
            COUNT(DISTINCT CONCAT(DATE(Tanggal), "-", Shift)) as total_shift,
            SUM(TotalBayar) as total_omset
        ')
            ->first();

        $OmsetSatuShift = [
            'total_shift' => $omsetRow->total_shift ?? 0,
            'total_omset' => $omsetRow->total_omset ?? 0,
        ];

        // 5b. Total pasien (count transaksi)
        $totalPasienDilayani = Transaksi::where($scopeTransaksi)->count();

        // 5c. Total insentif semua rule
        $TotalInsentif = InsentifKaryawan::where($scopeInsentif)
            ->whereHas('getTransaksi')
            ->sum('Nominal');


        // 5d. Omzet per shift (rule: omzet_shift)
        $ShiftTotalBiayaKlinik = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->where($scopeInsentif)
            ->where('JenisRule', 'omzet_shift')
            ->whereHas('getTransaksi')
            ->orderByDesc('Tanggal')
            ->get();


        // 5e. 8 pasien lama per shift (rule: pasien_lama
        $countpasienlama = Transaksi::where($scopeTransaksi)->where('JenisPasien', 'Lama')->count();

        $Shift8PasienLama = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->where($scopeInsentif)
            ->where('JenisRule', 'pasien_lama')
            ->whereHas('getTransaksi')
            ->orderByDesc('Tanggal')
            ->get()
            ->groupBy(fn($item) => ($item->Tanggal ? \Carbon\Carbon::parse($item->Tanggal)->format('Y-m-d') : '') . '|' . $item->Shift . '|' . ($item->KodeCabang ?? $item->getTransaksi?->KodeCabang ?? ''))
            ->map(function ($group) use ($countpasienlama) {
                $first = $group->first();
                return [
                    'created_at' => $first->Tanggal,
                    'cabang_nama' => $first->getCabang?->Nama ?? $first->getTransaksi?->getCabang?->Nama ?? $first->KodeCabang ?? '-',
                    'jumlah_pasien_lama' => $countpasienlama . ' Pasien',
                    'perawat_nama' => $first->getUser->name ?? '-',
                    'shift' => $first->Shift ?? null,
                    'insentif' => $group->sum('Nominal'),
                ];
            })
            ->values();


        // 5f. Billing minimal 1jt (rule: transaksi, TotalBayar >= 1jt)
        $pasienBillingMinimal = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->where($scopeInsentif)
            ->where('JenisRule', 'transaksi')
            ->whereHas('getTransaksi')
            ->whereHas('getTransaksi', fn($q) => $q->where('TotalBayar', '>=', 1_000_000))
            ->orderByDesc('Tanggal')
            ->get();


        // 5g. Odontektomi (rule: tindakan)
        $Odontektomi = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->where($scopeInsentif)
            ->where('JenisRule', 'tindakan')
            ->whereHas('getTransaksi')
            ->get();


        // 5h. Pasien baru (rule: pasien_baru) — grouped per tanggal+shift
        $PasienBaru = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->where($scopeInsentif)
            ->where('JenisRule', 'pasien_baru')
            ->whereHas('getTransaksi')
            ->get()
            ->groupBy(fn($item) => $item->Tanggal . '|' . $item->Shift)
            ->map(function ($group) {
                $first = $group->first();
                return [
                    'tanggal' => $first->Tanggal,
                    'cabang_nama' => $first->getCabang?->Nama ?? $first->getTransaksi?->getCabang?->Nama ?? $first->KodeCabang ?? '-',
                    'jumlah' => $group->count(),
                    'perawat' => $first->getUser->name ?? '-',
                    'insentif' => $group->sum('Nominal'),
                ];
            })
            ->values();


        // 5h. Pasien lama (rule: pasien_lama) — grouped per tanggal+shift
        $countpasienlama = Transaksi::where('JenisPasien', 'Lama')->count();
        $PasienLama = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->where($scopeInsentif)
            ->where('JenisRule', 'pasien_lama')
            ->whereHas('getTransaksi')
            ->get()
            ->groupBy(fn($item) => $item->Tanggal . '|' . $item->Shift)
            ->map(function ($group) use ($countpasienlama) {
                $first = $group->first();
                return [
                    'tanggal' => $first->Tanggal,
                    'cabang_nama' => $first->getCabang?->Nama ?? $first->getTransaksi?->getCabang?->Nama ?? $first->KodeCabang ?? '-',
                    'jumlah' => $countpasienlama,
                    'perawat' => $first->getUser->name ?? '-',
                    'insentif' => $group->sum('Nominal'),
                ];
            })
            ->values();


        // 5j. Insentif Hari Libur (rule: insentif_hari_libur)
        // Kumpulkan seluruh insentif dengan JenisRule 'insentif_hari_libur' dengan filter yang sama
        $InsentifHariLibur = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->where($scopeInsentif)
            ->where('JenisRule', 'insentif_hari_libur')
            ->whereHas('getTransaksi')
            ->get();


        // ================================
        // 5i. Ringkasan per JenisRule (+ insentif_hari_libur)
        // ================================
        $jenisRuleInfo = [
            'omzet_shift' => ['label' => 'Omset Shift ≥ Rp 6.000.000', 'badge' => 'bg-primary', 'order' => 1],
            'transaksi' => ['label' => 'Transaksi ≥ Rp 1.000.000', 'badge' => 'bg-success', 'order' => 2],
            'pasien_lama' => ['label' => '8 Pasien Lama per Shift', 'badge' => 'bg-info', 'order' => 3],
            'pasien_baru' => ['label' => 'Pasien Baru', 'badge' => 'bg-danger', 'order' => 4],
            'tindakan' => ['label' => 'Tindakan Odontektomi', 'badge' => 'bg-warning text-white', 'order' => 5],
            'insentif_hari_libur' => ['label' => 'Insentif Hari Libur', 'badge' => 'bg-warning text-white', 'order' => 6],
            'target_tercapai' => ['label' => 'Target klinik tercapai', 'badge' => 'bg-success text-white', 'order' => 7],
        ];

        // Ambil sum per JenisRule sekali query termasuk insentif_hari_libur
        $ringkasanDb = InsentifKaryawan::where($scopeInsentif)
            ->whereHas('getTransaksi') // Hanya insentif yang punya transaksi terkait
            ->selectRaw('JenisRule, SUM(Nominal) as total_insentif, COUNT(*) as total_data')
            ->groupBy('JenisRule')
            ->get()
            ->keyBy('JenisRule');  // key = JenisRule untuk akses O(1)

        $Ringkasan = collect($jenisRuleInfo)->map(function ($info, $key) use ($ringkasanDb) {
            $db = $ringkasanDb->get($key);
            return (object) [
                'JenisRule' => $key,
                'label' => $info['label'],
                'badge' => $info['badge'],
                'order' => $info['order'],
                'total_insentif' => $db->total_insentif ?? 0,
                'total_data' => $db->total_data ?? 0,
            ];
        })->values();


        // =============================================
        // 6. DROPDOWN (untuk form filter)
        // =============================================
        $dokter = User::role('Dokter')->orderBy('name', 'asc')->get();
        $perawat = User::role('Perawat')->orderBy('name', 'asc')->get();
        $kasir = User::role('Kasir / Resepsionis')->orderBy('name', 'asc')->get();
        $shift = MasterShift::get();

        // =============================================
        // 7. KIRIM KE VIEW
        // =============================================
        $data = [
            'OmsetSatuShift' => $OmsetSatuShift,
            'TotalInsentif' => $TotalInsentif,
            'totalPasienDilayani' => $totalPasienDilayani,
            'ShiftTotalBiayaKlinik' => $ShiftTotalBiayaKlinik,
            'Shift8PasienLama' => $Shift8PasienLama,
            'pasienBillingMinimal' => $pasienBillingMinimal,
            'Odontektomi' => $Odontektomi,
            'PasienBaru' => $PasienBaru,
            'PasienLama' => $PasienLama,
            'InsentifHariLibur' => $InsentifHariLibur,
            'Ringkasan' => $Ringkasan,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'perawatId' => $perawatId,
            'shiftFilter' => $shiftFilter,
            'kodeCabang' => $kodeCabang,
        ];

        return view('laporan.perawat.index', compact('dokter', 'perawat', 'kasir', 'shift', 'data'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function indexResepsionis(Request $request)
    {
        $dokter = User::role('Dokter')->orderBy('name', 'asc')->get();
        $perawat = User::role('Perawat')->orderBy('name', 'asc')->get();
        $kasir = User::role('Kasir / Resepsionis')->orderBy('name', 'asc')->get();
        $shift = MasterShift::get();
        // dd($OmsetSatuShift);
        return view('laporan.resepsionis.index', compact('dokter', 'perawat', 'kasir', 'shift'));
    }

    /**
     * Display the specified resource.
     */
    public function dataDashboardResepsionis(Request $request)
    {
        // 1. VALIDASI
        $validator = Validator::make($request->all(), [
            'FilterTanggal' => [
                'required',
                'string',
                'regex:/^[0-9]{2}\/[0-9]{2}\/[0-9]{4}\s\-\s[0-9]{2}\/[0-9]{2}\/[0-9]{4}$/'
            ],
            'perawat' => [
                'required',
                function ($attribute, $value, $fail) {
                    if (!Transaksi::where('IdResepsionis', $value)->orWhere('IdResepsionisPendamping', $value)->exists()) {
                        $fail('Kasir tidak bertugas di tanggal / shift tersebut');
                    }
                }
            ],
            'shift' => 'nullable|exists:transaksis,Shift',
        ], [
            'FilterTanggal.required' => 'Tanggal periode wajib diisi.',
            'FilterTanggal.regex' => 'Format tanggal tidak sesuai (00/00/0000 - 00/00/0000).',
            'perawat.required' => 'Kasir / Resepsionis wajib dipilih.',
            'shift.exists' => 'Shift tidak valid / tidak ditemukan.',
            'perawat.exists' => 'Kasir tidak bertugas di tanggal / shift tersebut',
        ]);
        if ($validator->fails()) {
            $errorHtml = collect(['FilterTanggal', 'perawat', 'shift'])
                ->filter(fn($field) => $validator->errors()->has($field))
                ->map(fn($field) => $validator->errors()->first($field))
                ->implode('<br>');

            return redirect()
                ->route('laporan-resepsionis.index')
                ->withErrors($validator)
                ->withInput()
                ->with('fail_message', $errorHtml ?: 'Terjadi kesalahan validasi.');
        }

        // 2. PARSE PARAMETER
        [$startRaw, $endRaw] = explode(' - ', $request->FilterTanggal);
        $startDate = Carbon::createFromFormat('m/d/Y', trim($startRaw))->startOfDay();
        $endDate = Carbon::createFromFormat('m/d/Y', trim($endRaw))->endOfDay();

        $kasirId = $request->perawat;
        $shiftFilter = $request->filled('shift') ? $request->shift : null;

        $user = auth()->user();
        // Jangan batasi hanya dari cabang asal karyawan, izinkan semua cabang
        $kodeCabang = null;

        // 3. BASE SCOPE (Reusable Closures)
        $scopeTransaksi = function ($q) use ($startDate, $endDate, $kodeCabang, $kasirId, $shiftFilter) {
            $q
                ->whereBetween('Tanggal', [$startDate, $endDate])
                ->when($kodeCabang, fn($qq) => $qq->where('KodeCabang', $kodeCabang))
                ->where(function ($qq) use ($kasirId) {
                    $qq->where('IdResepsionis', $kasirId)
                        ->orWhere('IdResepsionisPendamping', $kasirId);
                })
                ->when($shiftFilter, fn($qq) => $qq->where('Shift', $shiftFilter));
        };

        $scopeInsentif = function ($q) use ($startDate, $endDate, $kodeCabang, $kasirId, $shiftFilter) {
            $q
                ->whereBetween('Tanggal', [$startDate, $endDate])
                ->when($kodeCabang, fn($qq) => $qq->where('KodeCabang', $kodeCabang))
                ->where('UserId', $kasirId)
                ->when($shiftFilter, fn($qq) => $qq->where('Shift', $shiftFilter));
        };

        // 4. VALIDASI DATA KOSONG
        if (!Transaksi::where($scopeTransaksi)->exists()) {
            return redirect()->back()->withInput()->with(
                'error',
                'Data tidak ditemukan untuk filter yang dipilih.'
            );
        }

        // 5. QUERY

        // 5a. Omset & Total Shift
        $omsetRow = Transaksi::where($scopeTransaksi)
            ->selectRaw('
            COUNT(DISTINCT CONCAT(DATE(Tanggal), "-", Shift)) as total_shift,
            SUM(TotalBayar) as total_omset
        ')
            ->first();

        $OmsetSatuShift = [
            'total_shift' => $omsetRow->total_shift ?? 0,
            'total_omset' => $omsetRow->total_omset ?? 0,
        ];

        // 5b. Total pasien
        $totalPasienDilayani = Transaksi::where($scopeTransaksi)->count();

        // 5c. Total insentif semua rule
        $TotalInsentif = InsentifKaryawan::where($scopeInsentif)
            ->whereHas('getTransaksi')
            ->sum('Nominal');


        // 5d. Omzet per shift (rule: omzet_shift)
        $ShiftTotalBiayaKlinik = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->where($scopeInsentif)
            ->where('JenisRule', 'omzet_shift')
            ->whereHas('getTransaksi')
            ->orderByDesc('Tanggal')
            ->get();


        // 5e. 8 pasien lama per shift (rule: pasien_lama)
        $countpasienlama = Transaksi::where($scopeTransaksi)->where('JenisPasien', 'Lama')->count();
        // dd($countpasienlama);
        $Shift8PasienLama = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->where($scopeInsentif)
            ->where('JenisRule', 'pasien_lama')
            ->whereHas('getTransaksi')
            ->orderByDesc('Tanggal')
            ->get()
            ->groupBy(fn($item) => ($item->Tanggal ? \Carbon\Carbon::parse($item->Tanggal)->format('Y-m-d') : '') . '|' . $item->Shift . '|' . ($item->KodeCabang ?? $item->getTransaksi?->KodeCabang ?? ''))
            ->map(function ($group) use ($countpasienlama) {
                $first = $group->first();
                return [
                    'created_at' => $first->Tanggal,
                    'cabang_nama' => $first->getCabang?->Nama ?? $first->getTransaksi?->getCabang?->Nama ?? $first->KodeCabang ?? '-',
                    'jumlah_pasien_lama' => $countpasienlama,
                    'perawat_nama' => $first->getUser->name ?? '-',
                    'shift' => $first->Shift ?? null,
                    'insentif' => $group->sum('Nominal'),
                ];
            })
            ->values();
        // dd($Shift8PasienLama);

        // 5f. Insentif Hari Libur (rule: hari_libur)
        $InsentifHariLibur = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->where($scopeInsentif)
            ->where('JenisRule', 'insentif_hari_libur')
            ->whereHas('getTransaksi')
            ->get();

        // dd($InsentifHariLibur);
        // 5g. Ringkasan per JenisRule
        $jenisRuleInfo = [
            'omzet_shift' => ['label' => 'Shift ≥ Rp 6.000.000 / 2 ≥ Rp 12.000.000', 'badge' => 'bg-primary', 'order' => 1],
            'pasien_lama' => ['label' => 'Shift dengan 8 Pasien Lama', 'badge' => 'bg-info', 'order' => 2],
            'insentif_hari_libur' => ['label' => 'Insentif Hari Libur', 'badge' => 'bg-warning', 'order' => 3],
            'target_tercapai' => ['label' => 'Target Tercapai', 'badge' => 'bg-success', 'order' => 4],
        ];

        $ringkasanDb = InsentifKaryawan::where($scopeInsentif)
            ->whereHas('getTransaksi')
            ->selectRaw('JenisRule, SUM(Nominal) as total_insentif, COUNT(*) as total_data')
            ->groupBy('JenisRule')
            ->get()
            ->keyBy('JenisRule');


        $Ringkasan = collect($jenisRuleInfo)->map(function ($info, $key) use ($ringkasanDb) {
            $db = $ringkasanDb->get($key);
            return (object) [
                'JenisRule' => $key,
                'label' => $info['label'],
                'badge' => $info['badge'],
                'order' => $info['order'],
                'total_insentif' => $db->total_insentif ?? 0,
                'total_data' => $db->total_data ?? 0,
            ];
        })->sortBy('order')->values();

        // 6. DROPDOWN (Data untuk Filter)
        $dokter = User::role('Dokter')->orderBy('name', 'asc')->get();
        $perawat = User::role('Perawat')->orderBy('name', 'asc')->get();
        $kasir = User::role('Kasir / Resepsionis')->orderBy('name', 'asc')->get();
        $shift = MasterShift::get();
        // dd($InsentifHariLibur);
        // 7. KIRIM KE VIEW
        $data = [
            'OmsetSatuShift' => $OmsetSatuShift,
            'TotalInsentif' => $TotalInsentif,
            'totalPasienDilayani' => $totalPasienDilayani,
            'ShiftTotalBiayaKlinik' => $ShiftTotalBiayaKlinik,
            'Shift8PasienLama' => $Shift8PasienLama,
            'InsentifHariLibur' => $InsentifHariLibur,  // <<-- DITAMBAHKAN
            'Ringkasan' => $Ringkasan,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'kasirId' => $kasirId,
            'kodeCabang' => $kodeCabang,
            'shiftFilter' => $shiftFilter,
        ];
        $data_req = $request->all();
        // dd($data_req);
        return view('laporan.resepsionis.index', compact('dokter', 'perawat', 'kasir', 'shift', 'data', 'data_req'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function indexDokter(Request $request)
    {
        // dd(123);
        $dokter = User::role('Dokter')->get();
        $perawat = User::role('Perawat')->get();
        $kasir = User::role('Kasir / Resepsionis')->get();
        $shift = MasterShift::get();

        if ($request->filled('dokter') && $request->filled('FilterTanggal')) {
            $parts = explode(' - ', $request->FilterTanggal);

            $startDate = Carbon::createFromFormat('m/d/Y', trim($parts[0]))->startOfDay();
            $endDate = Carbon::createFromFormat('m/d/Y', trim($parts[1]))->endOfDay();

            $perawatId = $request->perawat;
        } elseif ($request->filled('FilterTanggal')) {
            $parts = explode(' - ', $request->FilterTanggal);

            $startDate = Carbon::createFromFormat('m/d/Y', trim($parts[0]))->startOfDay();
            $endDate = Carbon::createFromFormat('m/d/Y', trim($parts[1]))->endOfDay();
        } else {
            $startDate = Carbon::now()->startOfMonth();
            $endDate = Carbon::now()->endOfMonth();
        }

        $TotalPasienBaru = Transaksi::where('JenisPasien', 'Baru')->where('KodeCabang', auth()->user()->kodeperusahaan);
        $TotalPasienLama = Transaksi::where('JenisPasien', 'Lama')->where('KodeCabang', auth()->user()->kodeperusahaan);

        if ($request->filled('dokter')) {
            $TotalPasienBaru = $TotalPasienBaru->where('IdDokter', $request->dokter);
            $TotalPasienLama = $TotalPasienLama->where('IdDokter', $request->dokter);
        }
        if ($request->filled('shift')) {
            $TotalPasienBaru = $TotalPasienBaru->where('Shift', $request->shift);
            $TotalPasienLama = $TotalPasienLama->where('Shift', $request->shift);
        }
        $TotalPasienBaru = $TotalPasienBaru->count();
        $TotalPasienLama = $TotalPasienLama->count();
        $TotalPasien = $TotalPasienBaru + $TotalPasienLama;

        $TotalPerawatan = TransaksiDetail::query();
        if ($request->filled('KodeCabang') || $request->filled('dokter') || $request->filled('shift') || (isset($startDate) && isset($endDate))) {
            $TotalPerawatan = $TotalPerawatan->whereHas('getTransaksi', function ($query) use ($request, $startDate, $endDate) {
                $query->where('KodeCabang', auth()->user()->kodeperusahaan);
                if ($request->filled('dokter')) {
                    $query->where('IdDokter', $request->dokter);
                }
                if ($request->filled('shift')) {
                    $query->where('Shift', $request->shift);
                }
                if (isset($startDate) && isset($endDate)) {
                    $query->whereBetween('Tanggal', [$startDate, $endDate]);
                }
            });
        }
        $TotalPerawatan = $TotalPerawatan->whereNotNull('JenisPerawatan')->count();

        // Correct usage: just build the builder, don't call ->query() on a builder
        $TotalBiayaPerawatan = Transaksi::where('KodeCabang', auth()->user()->kodeperusahaan);

        if ($request->filled('dokter')) {
            $TotalBiayaPerawatan = $TotalBiayaPerawatan->where('IdDokter', $request->dokter);
        }
        if ($request->filled('shift')) {
            $TotalBiayaPerawatan = $TotalBiayaPerawatan->where('Shift', $request->shift);
        }
        if (isset($startDate) && isset($endDate)) {
            $TotalBiayaPerawatan = $TotalBiayaPerawatan->whereBetween('Tanggal', [$startDate, $endDate]);
        }
        // Hitung Biaya Admin
        $TotalBiayaAdmin = Transaksi::where('KodeCabang', auth()->user()->kodeperusahaan);

        if ($request->filled('dokter')) {
            $TotalBiayaAdmin = $TotalBiayaAdmin->where('IdDokter', $request->dokter);
        }
        if ($request->filled('shift')) {
            $TotalBiayaAdmin = $TotalBiayaAdmin->where('Shift', $request->shift);
        }
        if (isset($startDate) && isset($endDate)) {
            $TotalBiayaAdmin = $TotalBiayaAdmin->whereBetween('Tanggal', [$startDate, $endDate]);
        }

        $TotalBiayaAdmin = $TotalBiayaAdmin->sum('BiayaAdmin');

        $TotalBiayaPerawatan = $TotalBiayaPerawatan->sum('TotalBayar');
        // dd($TotalBiayaPerawatan);

        $dataTransaksi = Transaksi::with('TransaksiDetail')
            ->where('KodeCabang', auth()->user()->kodeperusahaan)
            ->when($request->filled('dokter'), function ($query) use ($request) {
                $query->where('IdDokter', $request->dokter);
            })
            ->when($request->filled('shift'), function ($query) use ($request) {
                $query->where('Shift', $request->shift);
            })
            ->get();
        // dd($dataTransaksi);
        $klinik = MasterKlinik::get();
        return view('laporan.dokter.index', compact('klinik', 'TotalPasienBaru', 'TotalBiayaAdmin', 'dataTransaksi', 'TotalPerawatan', 'TotalBiayaPerawatan', 'TotalPasienLama', 'TotalPasien', 'dokter', 'perawat', 'kasir', 'shift'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function dataDashboardDokter(Request $request)
    {
        // =============================================
        // 1. VALIDASI
        // =============================================
        $validator = Validator::make($request->all(), [
            'FilterTanggal' => [
                'nullable', // <-- tetap nullable
                'string',
                'regex:/^[0-9]{2}\/[0-9]{2}\/[0-9]{4}\s\-\s[0-9]{2}\/[0-9]{2}\/[0-9]{4}$/'
            ],
            'dokter' => 'nullable',
            'shift' => 'nullable|exists:transaksis,Shift',
            'KodeCabang' => 'nullable',
        ]);
        if ($validator->fails()) {
            $errorHtml = collect(['FilterTanggal', 'dokter', 'shift'])
                ->filter(fn($field) => $validator->errors()->has($field))
                ->map(fn($field) => $validator->errors()->first($field))
                ->implode('<br>');

            return redirect()
                ->route('laporan-dokter.index')
                ->withErrors($validator)
                ->withInput()
                ->with('fail_message', $errorHtml ?: 'Terjadi kesalahan validasi.');
        }

        // =============================================
        // 2. PARSE PARAMETER
        // =============================================
        [$startRaw, $endRaw] = explode(' - ', $request->FilterTanggal);
        $startDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($startRaw))->startOfDay()->format('Y-m-d H:i:s');
        $endDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($endRaw))->endOfDay()->format('Y-m-d H:i:s');
        $dokterId = $request->dokter;
        $shiftFilter = $request->filled('shift') ? $request->shift : null;
        $kodeCabang = $request->KodeCabang ?? null; // pastikan bila null

        // =============================================
        // 3. BASE SCOPE — siap untuk filter "Semua Cabang"
        // =============================================
        // Jika $kodeCabang bernilai null/"" (Semua Klinik), maka tidak di-filter KodeCabang
        $scopeTransaksi = function ($q) use ($startDate, $endDate, $kodeCabang, $dokterId, $shiftFilter) {
            $q->whereBetween('Tanggal', [$startDate, $endDate]);
            if (!empty($kodeCabang)) {
                $q->where('KodeCabang', $kodeCabang);
            }
            if (!empty($dokterId)) {
                $q->where('IdDokter', $dokterId);
            }
            if (!empty($shiftFilter)) {
                $q->where('Shift', $shiftFilter);
            }
        };

        // =============================================
        // 4. VALIDASI DATA KOSONG
        // =============================================
        if (!Transaksi::where($scopeTransaksi)->exists()) {
            return redirect()->back()->withInput()->with(
                'error',
                'Data tidak ditemukan untuk filter yang dipilih.'
            );
        }

        // =============================================
        // 5. QUERY
        // =============================================

        // 5a. Pasien Baru & Lama
        $TotalPasienBaru = Transaksi::where($scopeTransaksi)
            ->where('JenisPasien', 'Baru')
            ->count();

        $TotalPasienLama = Transaksi::where($scopeTransaksi)
            ->where('JenisPasien', 'Lama')
            ->count();

        $TotalPasien = $TotalPasienBaru + $TotalPasienLama;

        // 5b. Total Perawatan (via TransaksiDetail → relasi ke Transaksi)
        $TotalPerawatan = TransaksiDetail::whereNotNull('JenisPerawatan')
            ->whereHas('getTransaksi', $scopeTransaksi)
            ->count();

        // 5c. Total Biaya Perawatan & Admin
        $TotalBiayaPerawatan = Transaksi::where($scopeTransaksi)->sum('TotalBayar');
        $TotalBiayaAdmin = Transaksi::where($scopeTransaksi)->sum('BiayaAdmin');

        // 5d. Detail transaksi untuk tabel
        $dataTransaksi = Transaksi::with([
            'TransaksiDetail.MasterJenisPerawatan',
            'getPerawat',
            'getResepsionis',
        ])
            ->where($scopeTransaksi)
            ->orderByDesc('Tanggal')
            ->get();

        // 5e. Rincian per jenis perawatan (sidebar)
        $RincianJenisPerawatan = TransaksiDetail::with('MasterJenisPerawatan')
            ->selectRaw('JenisPerawatan, COUNT(*) as jumlah, AVG(Biaya) as rata_rata_biaya')
            ->whereNotNull('JenisPerawatan')
            ->whereHas('getTransaksi', $scopeTransaksi)
            ->groupBy('JenisPerawatan')
            ->orderByDesc('jumlah')
            ->limit(10)
            ->get();

        $NamaDokter = User::where('id', $dokterId)->first();
        setlocale(LC_TIME, 'id_ID.utf8');  // Pastikan locale Bahasa Indonesia tersedia di server
        $Hari = \Carbon\Carbon::parse($startDate)->translatedFormat('l, d F Y');

        // Ambil perawat yang bertugas pada shift dan tanggal tersebut (via relasi pada transaksi)
        $PerawatBertugas = Transaksi::with(['getPerawat', 'getPerawatPendamping'])
            ->where($scopeTransaksi)
            ->get()
            ->flatMap(fn($t) => array_filter([$t->getPerawat, $t->getPerawatPendamping]))
            ->unique('id')
            ->values();
        // Ambil resepsionis yang terkait dengan transaksi pada filter saat ini
        $ResepsionisBertugas = Transaksi::with(['getResepsionis', 'getResepsionisPendamping'])
            ->where($scopeTransaksi)
            ->get()
            ->flatMap(fn($t) => array_filter([$t->getResepsionis, $t->getResepsionisPendamping]))
            ->unique('id')
            ->values();

        // =============================================
        // 6. DROPDOWN
        // =============================================
        $dokter = User::role('Dokter')->get();
        $perawat = User::role('Perawat')->get();
        $kasir = User::role('Kasir / Resepsionis')->get();
        $shift = MasterShift::get();
        $klinik = MasterKlinik::get();

        // =============================================
        // 7. KIRIM KE VIEW
        // =============================================
        return view('laporan.dokter.index', compact(
            'TotalPasienBaru',
            'TotalPasienLama',
            'TotalPasien',
            'TotalPerawatan',
            'TotalBiayaPerawatan',
            'TotalBiayaAdmin',
            'dataTransaksi',
            'RincianJenisPerawatan',
            'dokter',
            'perawat',
            'kasir',
            'shift',
            'NamaDokter',
            'Hari',
            'PerawatBertugas',
            'ResepsionisBertugas',
            'klinik'
        ));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function downloadExcel(Request $request)
    {
        $validated = $request->validate([
            'FilterTanggal' => 'required|string',
            'dokter' => 'nullable|integer',
            'shift' => 'nullable|integer',
        ]);

        $filename = 'Transaksi_' . date('Y-m-d_His') . '.xlsx';

        return Excel::download(
            new TransactionExport($validated),
            $filename
        );
    }

    public function billingMinimalPerawat(Request $request)
    {
        $validated = $request->validate([
            'FilterTanggal' => 'required|string',
            'perawat' => 'nullable|integer',
            'shift' => 'nullable|integer',
        ]);
        // Pisahkan FilterTanggal menjadi $startRaw dan $endRaw, lalu parsing ke Carbon
        [$startRaw, $endRaw] = explode(' - ', $validated['FilterTanggal']);
        $startDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($startRaw))->startOfDay();
        $endDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($endRaw))->endOfDay();

        $perawatId = $validated['perawat'] ?? null;
        $shift = $validated['shift'] ?? null;
        $kodeCabang = null;

        // Query billing minimal per perawat, disimpan di $billingByPerawat
        $billingByPerawat = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->whereBetween('Tanggal', [$startDate, $endDate])
            ->where('JenisRule', 'transaksi')
            ->when($kodeCabang, fn($q) => $q->where('KodeCabang', $kodeCabang))
            ->when($perawatId, fn($q) => $q->where('UserId', $perawatId))
            ->when($shift, fn($q) => $q->where('Shift', $shift))
            ->whereHas('getTransaksi', fn($q) => $q->where('TotalBayar', '>=', 1_000_000))
            ->orderByDesc('Tanggal')
            ->get();
        // dd($billingByPerawat);

        return view('laporan.perawat.billing_minimal', [
            'billingByPerawat' => $billingByPerawat,
            // Format tanggal Indonesia: "dd/mm/yyyy - dd/mm/yyyy"
            'FilterTanggal' => \Carbon\Carbon::createFromFormat('m/d/Y', trim($startRaw))->format('d/m/Y') . ' - ' . \Carbon\Carbon::createFromFormat('m/d/Y', trim($endRaw))->format('d/m/Y'),
            'shift' => $billingByPerawat->first()?->Shift ?? null,
        ]);
    }
    public function pasienLamaPerawat(Request $request)
    {
        // dd($request->perawat);
        $validated = $request->validate([
            'FilterTanggal' => 'required|string',
            'perawat' => 'nullable|integer',
            'shift' => 'nullable|integer',
        ]);
        // Pisahkan FilterTanggal menjadi $startRaw dan $endRaw, lalu parsing ke Carbon
        [$startRaw, $endRaw] = explode(' - ', $validated['FilterTanggal']);
        $startDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($startRaw))->startOfDay();
        $endDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($endRaw))->endOfDay();

        $perawatId = $validated['perawat'] ?? null;
        $shift = $validated['shift'] ?? null;
        $kodeCabang = null;

        // Query billing minimal per perawat, disimpan di $billingByPerawat
        $billingByPerawat = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->whereBetween('Tanggal', [$startDate, $endDate])
            ->where('JenisRule', 'pasien_lama')
            ->when($kodeCabang, fn($q) => $q->where('KodeCabang', $kodeCabang))
            ->when($perawatId, fn($q) => $q->where('UserId', $perawatId))
            ->when($shift, fn($q) => $q->where('Shift', $shift))
            ->whereHas('getTransaksi', fn($q) => $q->where('JenisPasien', '=', 'Lama'))
            ->orderByDesc('Tanggal')
            ->get();
        // dd($billingByPerawat);

        return view('laporan.perawat.pasien_lama', [
            'billingByPerawat' => $billingByPerawat,
            'roleName' => 'Perawat',
            'FilterTanggal' => \Carbon\Carbon::createFromFormat('m/d/Y', trim($startRaw))->format('d/m/Y') . ' - ' . \Carbon\Carbon::createFromFormat('m/d/Y', trim($endRaw))->format('d/m/Y'),
            'shift' => $billingByPerawat->first()?->Shift ?? null,
        ]);
    }

    public function pasienLamaResepsionis(Request $request)
    {
        $validated = $request->validate([
            'FilterTanggal' => 'required|string',
            'perawat' => 'nullable|integer',
            'shift' => 'nullable|integer',
        ]);
        [$startRaw, $endRaw] = explode(' - ', $validated['FilterTanggal']);
        $startDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($startRaw))->startOfDay();
        $endDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($endRaw))->endOfDay();

        $kasirId = $validated['perawat'] ?? null;
        $shift = $validated['shift'] ?? null;
        $kodeCabang = null;

        $billingByPerawat = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->whereBetween('Tanggal', [$startDate, $endDate])
            ->where('JenisRule', 'pasien_lama')
            ->when($kodeCabang, fn($q) => $q->where('KodeCabang', $kodeCabang))
            ->when($kasirId, fn($q) => $q->where('UserId', $kasirId))
            ->when($shift, fn($q) => $q->where('Shift', $shift))
            ->whereHas('getTransaksi', fn($q) => $q->where('JenisPasien', '=', 'Lama'))
            ->orderByDesc('Tanggal')
            ->get();

        return view('laporan.perawat.pasien_lama', [
            'billingByPerawat' => $billingByPerawat,
            'roleName' => 'Kasir / Resepsionis',
            'FilterTanggal' => \Carbon\Carbon::createFromFormat('m/d/Y', trim($startRaw))->format('d/m/Y') . ' - ' . \Carbon\Carbon::createFromFormat('m/d/Y', trim($endRaw))->format('d/m/Y'),
            'shift' => $billingByPerawat->first()?->Shift ?? null,
        ]);
    }

    public function omzetShiftPerawat(Request $request)
    {
        return $this->detailOmzetShift($request, 'Perawat');
    }

    public function omzetShiftResepsionis(Request $request)
    {
        return $this->detailOmzetShift($request, 'Kasir / Resepsionis');
    }

    private function detailOmzetShift(Request $request, $roleName = 'Perawat')
    {
        $validated = $request->validate([
            'FilterTanggal' => 'required|string',
            'perawat' => 'nullable|integer',
            'shift' => 'nullable|integer',
        ]);
        [$startRaw, $endRaw] = explode(' - ', $validated['FilterTanggal']);
        $startDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($startRaw))->startOfDay();
        $endDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($endRaw))->endOfDay();

        $userId = $validated['perawat'] ?? null;
        $shift = $validated['shift'] ?? null;
        $kodeCabang = null;

        $billingData = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->whereBetween('Tanggal', [$startDate, $endDate])
            ->where('JenisRule', 'omzet_shift')
            ->when($kodeCabang, fn($q) => $q->where('KodeCabang', $kodeCabang))
            ->when($userId, fn($q) => $q->where('UserId', $userId))
            ->when($shift, fn($q) => $q->where('Shift', $shift))
            ->whereHas('getTransaksi')
            ->orderByDesc('Tanggal')
            ->get();

        return view('laporan.omzet_shift', [
            'billingData' => $billingData,
            'roleName' => $roleName,
            'FilterTanggal' => \Carbon\Carbon::createFromFormat('m/d/Y', trim($startRaw))->format('d/m/Y') . ' - ' . \Carbon\Carbon::createFromFormat('m/d/Y', trim($endRaw))->format('d/m/Y'),
            'shift' => $shift ?? ($billingData->first()?->Shift ?? null),
        ]);
    }
    public function pasienBaruPerawat(Request $request)
    {
        $validated = $request->validate([
            'FilterTanggal' => 'required|string',
            'perawat' => 'nullable|integer',
            'shift' => 'nullable|integer',
        ]);
        // Pisahkan FilterTanggal menjadi $startRaw dan $endRaw, lalu parsing ke Carbon
        [$startRaw, $endRaw] = explode(' - ', $validated['FilterTanggal']);
        $startDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($startRaw))->startOfDay();
        $endDate = \Carbon\Carbon::createFromFormat('m/d/Y', trim($endRaw))->endOfDay();

        $perawatId = $validated['perawat'] ?? null;
        $shift = $validated['shift'] ?? null;
        $kodeCabang = null;

        // Query billing minimal per perawat, disimpan di $billingByPerawat
        $billingByPerawat = InsentifKaryawan::with(['getTransaksi.getCabang', 'getUser', 'getCabang'])
            ->whereBetween('Tanggal', [$startDate, $endDate])
            ->where('JenisRule', 'pasien_baru')
            ->when($kodeCabang, fn($q) => $q->where('KodeCabang', $kodeCabang))
            ->when($perawatId, fn($q) => $q->where('UserId', $perawatId))
            ->when($shift, fn($q) => $q->where('Shift', $shift))
            ->whereHas('getTransaksi', fn($q) => $q->where('JenisPasien', '=', 'Baru'))
            ->orderByDesc('Tanggal')
            ->get();
        // dd($billingByPerawat);

        return view('laporan.perawat.pasien_baru', [
            'billingByPerawat' => $billingByPerawat,
            'FilterTanggal' => \Carbon\Carbon::createFromFormat('m/d/Y', trim($startRaw))->format('d/m/Y') . ' - ' . \Carbon\Carbon::createFromFormat('m/d/Y', trim($endRaw))->format('d/m/Y'),
            'shift' => $billingByPerawat->first()?->Shift ?? null,
        ]);
    }
    public function indexTransaksi(Request $request)
    {
        $klinik = MasterKlinik::get();
        $metodePembayaran = MasterMetodePembayaran::orderBy('Nama')->get();
        return view('laporan.transaksi.index', compact('klinik', 'metodePembayaran'));
    }

    private function buildLaporanTransaksiQuery(Request $request, array $with)
    {
        $user = auth()->user();
        $klinikId = $request->klinik_id;
        if (!$user->hasRole('Superadmin') && !$user->hasRole('Management')) {
            $klinikId = $user->kodeperusahaan;
        }

        return Transaksi::with($with)
            ->when($klinikId, function ($q) use ($klinikId) {
                $q->where('KodeCabang', $klinikId);
            })
            ->when($request->tanggal_mulai, function ($q) use ($request) {
                $q->whereDate('Tanggal', '>=', $request->tanggal_mulai);
            })
            ->when($request->tanggal_akhir, function ($q) use ($request) {
                $q->whereDate('Tanggal', '<=', $request->tanggal_akhir);
            })
            ->when($request->metode_pembayaran, function ($q) use ($request) {
                $q->whereHas('getMetodePembayaran', function ($sub) use ($request) {
                    $sub->where('MetodePembayaran', $request->metode_pembayaran);
                });
            })
            ->orderBy('Tanggal', 'desc')
            ->get();
    }

    public function preview(Request $request)
    {
        $query = $this->buildLaporanTransaksiQuery($request, [
            'getCabang',
            'TransaksiDetail',
            'getMetodePembayaran.getMetodeBayar',
            'getShift',
            'getDokter',
            'getPerawat',
            'getResepsionis',
        ]);

        return response()->json([
            'success' => true,
            'data' => $query->values()->map(function ($item, $idx) {
                $metodePembayaran = '-';
                if (isset($item->getMetodePembayaran) && $item->getMetodePembayaran->count()) {
                    $pembayaranList = [];
                    foreach ($item->getMetodePembayaran as $p) {
                        $pembayaranList[] = ($p->getMetodeBayar->Nama ?? '-') . ': Rp ' . number_format($p->Nominal ?? 0, 0, ',', '.');
                    }
                    $metodePembayaran = implode('; ', $pembayaranList);
                }
                $layananOut = '-';
                if (isset($item->TransaksiDetail) && $item->TransaksiDetail->count()) {
                    $rekap = [];
                    foreach ($item->TransaksiDetail as $detail) {
                        $layananNama = optional($detail->MasterJenisPerawatan)->Nama;
                        if ($layananNama) {
                            if (!isset($rekap[$layananNama])) {
                                $rekap[$layananNama] = [
                                    'nama' => $layananNama,
                                    'harga' => 0,
                                    'count' => 0
                                ];
                            }
                            $rekap[$layananNama]['harga'] += (int) ($detail->Biaya ?? 0);
                            $rekap[$layananNama]['count'] += 1;
                        }
                    }
                    $layananStrs = [];
                    foreach ($rekap as $itemLayanan) {
                        $str = $itemLayanan['nama'];
                        if ($itemLayanan['count'] > 1) {
                            $str .= ' x' . $itemLayanan['count'];
                        }
                        $str .= ' [Rp ' . number_format($itemLayanan['harga'], 0, ',', '.') . ']';
                        $layananStrs[] = $str;
                    }
                    $layananOut = implode('; ', $layananStrs);
                }

                return [
                    'no' => $idx + 1,
                    'kode' => $item->Kode ?? '-',
                    'nama_cabang' => $item->getCabang->Nama ?? $item->KodeCabang ?? '-',
                    'tanggal' => $item->Tanggal ?? $item->tanggal ?? $item->Tanggal,
                    'nama_pasien' => $item->pelanggan->nama ?? $item->NamaPasien ?? '-',
                    'jenis_pasien' => $item->JenisPasien ?? '-',
                    'metode_pembayaran' => $metodePembayaran,
                    'layanan' => $layananOut,
                    'total_bayar' => $item->total ?? $item->TotalBayar ?? 0,
                    // Pakai 'dd' (Dokter) atau 'dt' (Perawat) sebagai petugas
                    'petugas' =>
                            // Tampilkan dokter, perawat, dan resepsionis dengan label dan <br>
                        (isset($item->getDokter) && $item->getDokter ? 'Dokter: ' . $item->getDokter->name . '<br>' : '')
                        . (isset($item->getPerawat) && $item->getPerawat ? 'Perawat: ' . $item->getPerawat->name . '<br>' : '')
                        . (isset($item->getResepsionis) && $item->getResepsionis ? 'Resepsionis: ' . $item->getResepsionis->name : '')
                        ?: '-',
                    'shift' => $item->getShift?->Nama ?? '-',
                    'aksi' => null
                ];
            })
        ]);
    }

    public function downloadTransaksi(Request $request)
    {
        $request->validate([
            'format' => 'required|in:excel,pdf'
        ]);

        $user = auth()->user();
        $klinikId = $request->klinik_id;
        if (!$user->hasRole('Superadmin') && !$user->hasRole('Management')) {
            $klinikId = $user->kodeperusahaan;
        }

        $query = $this->buildLaporanTransaksiQuery($request, [
            'getCabang',
            'TransaksiDetail.MasterJenisPerawatan',
            'getMetodePembayaran.getMetodeBayar',
            'getShift',
            'getDokter',
            'getPerawat',
            'getResepsionis',
        ]);

        // Ambil nama klinik untuk filter info
        $klinikNama = 'Semua';
        if ($klinikId) {
            $klinikNama = MasterKlinik::where('Kode', $klinikId)->value('Nama') ?? $klinikId;
        }

        $metodePembayaranNama = 'Semua';
        if ($request->metode_pembayaran) {
            $metodePembayaranNama = MasterMetodePembayaran::where('id', $request->metode_pembayaran)->value('Nama') ?? '-';
        }

        $filterInfo = [
            'klinik' => $klinikNama,
            'metode_pembayaran' => $metodePembayaranNama,
            'tanggal_mulai' => $request->tanggal_mulai,
            'tanggal_akhir' => $request->tanggal_akhir,
        ];

        return Excel::download(
            new TransaksiExport($query, $filterInfo),
            'Laporan-Transaksi-' . date('Y-m-d') . '.xlsx'
        );
    }

    public function indexJenisPerawatan(Request $request)
    {
        $klinik = MasterKlinik::get();
        $jenisPerawatan = MasterJenisPerawatan::get();
        return view('laporan.jenis-perawatan.index', compact('klinik', 'jenisPerawatan'));
    }

    public function previewJenisPerawatan(Request $request)
    {
        $user = auth()->user();
        $klinikId = $request->klinik_id;
        if (!$user->hasRole('Superadmin') && !$user->hasRole('Management')) {
            $klinikId = $user->kodeperusahaan;
        }

        // Cast ke array (saat pilih 1 item)
        $jenisPerawatanIds = $request->jenis_perawatan;
        if (is_string($jenisPerawatanIds)) {
            $jenisPerawatanIds = [$jenisPerawatanIds];
        }
        $jenisPerawatanIds = $jenisPerawatanIds ?: [];

        // Closure untuk scope filter transaksi (reusable)
        $scopeTransaksi = fn($q) => $q
            ->when($klinikId, fn($qq) => $qq->where('KodeCabang', $klinikId))
            ->when($request->tanggal_mulai, fn($qq) => $qq->whereDate('Tanggal', '>=', $request->tanggal_mulai))
            ->when($request->tanggal_akhir, fn($qq) => $qq->whereDate('Tanggal', '<=', $request->tanggal_akhir))
            ->when(!empty($jenisPerawatanIds), function ($qq) use ($jenisPerawatanIds) {
                $qq->whereHas('TransaksiDetail', fn($q2) => $q2->whereIn('JenisPerawatan', $jenisPerawatanIds));
            });

        // ✅ Query 1: Data per jenis perawatan (tanpa pembagian admin)
        $query = TransaksiDetail::select(
            'transaksi_details.JenisPerawatan',
            \DB::raw('COUNT(*) as jumlah_penjualan'),
            \DB::raw('COALESCE(SUM(transaksi_details.Biaya), 0) as total_revenue')
        )
            ->join('transaksis', 'transaksis.id', '=', 'transaksi_details.IdTransaksi')
            ->when($klinikId, fn($q) => $q->where('transaksis.KodeCabang', $klinikId))
            ->when($request->tanggal_mulai, fn($q) => $q->whereDate('transaksis.Tanggal', '>=', $request->tanggal_mulai))
            ->when($request->tanggal_akhir, fn($q) => $q->whereDate('transaksis.Tanggal', '<=', $request->tanggal_akhir))
            ->when(!empty($jenisPerawatanIds), fn($q) => $q->whereIn('transaksi_details.JenisPerawatan', $jenisPerawatanIds))
            ->groupBy('transaksi_details.JenisPerawatan')
            ->orderByDesc('total_revenue')
            ->get();

        // ✅ Query 2: TOTAL BIAYA ADMIN (terpisah, dari tabel transaksis)
        $totalBiayaAdmin = Transaksi::where($scopeTransaksi)->sum('BiayaAdmin');

        $masterJenisPerawatan = MasterJenisPerawatan::whereIn('id', $query->pluck('JenisPerawatan'))
            ->get()
            ->keyBy('id');

        return response()->json([
            'success' => true,
            'data' => $query->map(function ($item) use ($masterJenisPerawatan) {
                return [
                    'id' => $item->JenisPerawatan,
                    'nama_perawatan' => $masterJenisPerawatan[$item->JenisPerawatan]->Nama ?? '-',
                    'jumlah_terjual' => (int) $item->jumlah_penjualan,
                    'total_revenue' => (float) $item->total_revenue,
                ];
            }),
            'total_biaya_admin' => (float) $totalBiayaAdmin, // ✅ FIELD BARU
        ]);
    }

    public function downloadJenisPerawatan(Request $request)
    {
        $user = auth()->user();
        $klinikId = $request->klinik_id;
        if (!$user->hasRole('Superadmin') && !$user->hasRole('Management')) {
            $klinikId = $user->kodeperusahaan;
        }

        $jenisPerawatanIds = $request->jenis_perawatan;
        if (is_string($jenisPerawatanIds)) {
            $jenisPerawatanIds = [$jenisPerawatanIds];
        }
        $jenisPerawatanIds = $jenisPerawatanIds ?: [];

        // ✅ Query 1: Data per jenis perawatan
        $query = TransaksiDetail::select(
            'transaksi_details.JenisPerawatan',
            \DB::raw('COUNT(*) as jumlah_penjualan'),
            \DB::raw('COALESCE(SUM(transaksi_details.Biaya), 0) as total_revenue')
        )
            ->join('transaksis', 'transaksis.id', '=', 'transaksi_details.IdTransaksi')
            ->when($klinikId, fn($q) => $q->where('transaksis.KodeCabang', $klinikId))
            ->when($request->tanggal_mulai, fn($q) => $q->whereDate('transaksis.Tanggal', '>=', $request->tanggal_mulai))
            ->when($request->tanggal_akhir, fn($q) => $q->whereDate('transaksis.Tanggal', '<=', $request->tanggal_akhir))
            ->when(!empty($jenisPerawatanIds), fn($q) => $q->whereIn('transaksi_details.JenisPerawatan', $jenisPerawatanIds))
            ->groupBy('transaksi_details.JenisPerawatan')
            ->orderByDesc('total_revenue')
            ->get();

        // ✅ Query 2: Total Biaya Admin (terpisah)
        $totalBiayaAdmin = Transaksi::query()
            ->when($klinikId, fn($q) => $q->where('KodeCabang', $klinikId))
            ->when($request->tanggal_mulai, fn($q) => $q->whereDate('Tanggal', '>=', $request->tanggal_mulai))
            ->when($request->tanggal_akhir, fn($q) => $q->whereDate('Tanggal', '<=', $request->tanggal_akhir))
            ->when(!empty($jenisPerawatanIds), function ($q) use ($jenisPerawatanIds) {
                $q->whereHas('TransaksiDetail', fn($qq) => $qq->whereIn('JenisPerawatan', $jenisPerawatanIds));
            })
            ->sum('BiayaAdmin');

        $masterJenisPerawatan = MasterJenisPerawatan::whereIn('id', $query->pluck('JenisPerawatan'))
            ->get()
            ->keyBy('id');

        // Info filter untuk header Excel
        $klinikNama = $klinikId
            ? (MasterKlinik::where('Kode', $klinikId)->value('Nama') ?? $klinikId)
            : 'Semua';

        $jenisPerawatanNama = 'Semua';
        if (!empty($jenisPerawatanIds)) {
            $jenisPerawatanNama = MasterJenisPerawatan::whereIn('id', $jenisPerawatanIds)
                ->pluck('Nama')
                ->implode(', ');
        }

        $filterInfo = [
            'klinik' => $klinikNama,
            'jenis_perawatan' => $jenisPerawatanNama,
            'tanggal_mulai' => $request->tanggal_mulai,
            'tanggal_akhir' => $request->tanggal_akhir,
        ];

        $data = $query->map(function ($item) use ($masterJenisPerawatan) {
            return [
                'id' => $item->JenisPerawatan,
                'nama_perawatan' => $masterJenisPerawatan[$item->JenisPerawatan]->Nama ?? '-',
                'jumlah_terjual' => (int) $item->jumlah_penjualan,
                'total_revenue' => (float) $item->total_revenue,
            ];
        });

        // ✅ Kirim totalBiayaAdmin ke Export Class
        return Excel::download(
            new JenisPerawatanExport($data, $filterInfo, (float) $totalBiayaAdmin),
            'Laporan-Jenis-Perawatan-' . date('Y-m-d') . '.xlsx'
        );
    }
    public function insentifKaryawan(Request $request)
    {
        if ($request->ajax()) {
            $data = InsentifKaryawan::with(['getUser', 'getTransaksi'])
                ->select('insentif_karyawans.*')
                ->whereHas('getTransaksi');

            // 🔥 FILTER (sama seperti sebelumnya)
            if ($request->filled('user_id'))
                $data->where('UserId', $request->user_id);
            if ($request->filled('start_date'))
                $data->whereDate('Tanggal', '>=', $request->start_date);
            if ($request->filled('end_date'))
                $data->whereDate('Tanggal', '<=', $request->end_date);
            if ($request->filled('shift'))
                $data->where('Shift', $request->shift);
            if ($request->filled('kode_cabang'))
                $data->where('KodeCabang', $request->kode_cabang);

            $data->orderBy('created_at', 'desc');

            $cloneData = clone $data;
            $totalNominal = $cloneData->sum('Nominal');
            $totalRecords = $cloneData->count();
            $rataRata = $totalRecords > 0 ? $totalNominal / $totalRecords : 0;

            return DataTables::of($data)
                ->addIndexColumn()
                ->editColumn('Tanggal', function ($row) {
                    $tgl = $row->getTransaksi ? $row->getTransaksi->Tanggal : $row->Tanggal;
                    return Carbon::parse($tgl)->format('d M Y');
                })
                // 🔥 TAMBAHAN: Kolom Kode Transaksi
                ->editColumn('KodeTransaksi', function ($row) {
                    // Sesuaikan 'KodeTransaksi' dengan nama kolom di tabel transaksi Anda (misal: NoTransaksi, Kode, dll)
                    return $row->getTransaksi ? $row->getTransaksi->Kode : '-';
                })
                ->editColumn('Nominal', function ($row) {
                    return 'Rp ' . number_format($row->Nominal, 0, ',', '.');
                })
                ->editColumn('Role', function ($row) {
                    $roles = [
                        2 => '<span class="badge bg-primary">Dokter</span>',
                        3 => '<span class="badge bg-info">Resepsionis</span>',
                        4 => '<span class="badge bg-success">Perawat</span>'
                    ];
                    return $roles[$row->Role] ?? '<span class="badge bg-secondary">Unknown</span>';
                })
                ->editColumn('UserId', function ($row) {
                    return $row->getUser ? $row->getUser->name : '<span class="text-muted">N/A</span>';
                })
                ->editColumn('Shift', function ($row) {
                    return $row->getShift && $row->getShift->Nama
                        ? $row->getShift->Nama
                        : '<span class="text-muted">N/A</span>';
                })
                ->addColumn('action', function ($row) {
                    $encryptedId = encrypt($row->id);
                    $namaKaryawan = $row->getUser ? $row->getUser->name : 'Karyawan';
                    $keterangan = addslashes($row->Keterangan ?? ''); // Escape untuk data attribute
    
                    return '
                    <div class="btn-group">
                        <button class="btn btn-sm btn-warning text-white btn-edit"
                                data-id="' . $encryptedId . '"
                                data-nominal="' . $row->Nominal . '"
                                data-keterangan="' . $keterangan . '"
                                data-nama="' . $namaKaryawan . '"
                                title="Edit Data">
                            <i class="ti ti-edit"></i>
                        </button>
                        <button class="btn btn-sm btn-danger btn-delete"
                                data-id="' . $encryptedId . '"
                                data-nama="' . $namaKaryawan . '"
                                title="Hapus">
                            <i class="ti ti-trash"></i>
                        </button>
                    </div>
                ';
                })
                ->rawColumns(['Role', 'UserId', 'Nominal', 'action'])
                ->with('totalNominal', $totalNominal)
                ->with('totalRecords', $totalRecords)
                ->with('rataRata', $rataRata)
                ->make(true);
        }

        // Data untuk dropdown filter (sama seperti sebelumnya)
        $users = User::whereIn('id', function ($query) {
            $query->select('UserId')->from('insentif_karyawans')->whereNotNull('UserId');
        })->get();

        $shifts = MasterShift::get();
        $cabangs = InsentifKaryawan::distinct()->pluck('KodeCabang')->filter()->values();
        $masterKliniks = MasterKlinik::all();

        return view('laporan.insentif-karyawan.index', compact('users', 'shifts', 'cabangs', 'masterKliniks'));
    }

    public function hitungTargetBulanan(Request $request, InsentifService $insentifService)
    {
        $request->validate([
            'bulan' => 'required|integer|min:1|max:12',
            'tahun' => 'required|integer|min:2020|max:2099',
            'kode_cabang' => 'nullable|string',
        ]);

        try {
            $result = $insentifService->hitungTargetBulanan(
                (int) $request->tahun,
                (int) $request->bulan,
                $request->kode_cabang ?: null
            );

            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Terjadi kesalahan saat menghitung insentif: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function destroyInsentifKaryawan($encryptedId)
    {
        try {
            $id = decrypt($encryptedId);
            $insentif = InsentifKaryawan::findOrFail($id);
            $insentif->delete();

            return response()->json([
                'success' => true,
                'message' => 'Data insentif berhasil dihapus.'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus data: ' . $e->getMessage()
            ], 500);
        }
    }
    // Update hanya untuk Shift
    public function update(Request $request, $encryptedId)
    {
        try {
            $request->validate([
                'shift' => 'required|exists:master_shifts,id',
            ]);

            $id = decrypt($encryptedId);
            $insentif = InsentifKaryawan::findOrFail($id);

            $insentif->update([
                'Shift' => $request->shift,
                'UserUpdate' => auth()->user()->name ?? 'System'
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Shift insentif berhasil diperbarui.'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui shift: ' . $e->getMessage()
            ], 500);
        }
    }

    public function indexPasien(Request $request)
    {
        $klinik = MasterKlinik::get();
        return view('laporan.pasien.index', compact('klinik'));
    }

    protected function resolvePeriodeRange(Request $request): array
    {
        if ($request->filled('FilterTanggal')) {
            $parts = explode(' - ', $request->FilterTanggal);
            try {
                $startDate = Carbon::createFromFormat('m/d/Y', trim($parts[0]))->startOfDay();
                $endDate = Carbon::createFromFormat('m/d/Y', trim($parts[1]))->endOfDay();
            } catch (\Exception $e) {
                try {
                    $startDate = Carbon::parse(trim($parts[0]))->startOfDay();
                    $endDate = Carbon::parse(trim($parts[1]))->endOfDay();
                } catch (\Exception $e2) {
                    $startDate = Carbon::now()->startOfDay();
                    $endDate = Carbon::now()->endOfDay();
                }
            }
            $label = $startDate->format('d/m/Y') . ' - ' . $endDate->format('d/m/Y');
        } elseif ($request->filled('tanggal_mulai') && $request->filled('tanggal_akhir')) {
            $startDate = Carbon::parse($request->tanggal_mulai)->startOfDay();
            $endDate = Carbon::parse($request->tanggal_akhir)->endOfDay();
            $label = $startDate->format('d/m/Y') . ' - ' . $endDate->format('d/m/Y');
        } else {
            $startDate = Carbon::now()->startOfDay();
            $endDate = Carbon::now()->endOfDay();
            $label = $startDate->format('d/m/Y') . ' - ' . $endDate->format('d/m/Y');
        }

        return [$startDate, $endDate, $label];
    }

    public function previewPasien(Request $request)
    {
        $user = auth()->user();
        $klinikId = $request->klinik_id;
        if (!$user->hasRole('Superadmin') && !$user->hasRole('Management')) {
            $klinikId = $user->kodeperusahaan;
        }

        [$startDate, $endDate, $periodeLabel] = $this->resolvePeriodeRange($request);

        $query = Transaksi::with([
            'getCabang',
            'getDentalUnit',
            'TransaksiDetail.MasterJenisPerawatan',
            'getDokter',
            'getPerawat',
            'getResepsionis',
        ])
            ->when($klinikId, function ($q) use ($klinikId) {
                $q->where('KodeCabang', $klinikId);
            })
            ->when($request->filled('tipe_pasien'), function ($q) use ($request) {
                $q->where('JenisPasien', $request->tipe_pasien);
            })
            ->whereBetween('Tanggal', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->orderBy('Tanggal', 'desc')
            ->get();

        $totalPendapatan = (float) $query->sum('TotalBayar');
        $totalPasien = $query->count();
        $pasienBaruCount = $query->where('JenisPasien', 'Baru')->count();
        $pasienBaruPendapatan = (float) $query->where('JenisPasien', 'Baru')->sum('TotalBayar');
        $pasienLamaCount = $query->where('JenisPasien', 'Lama')->count();
        $pasienLamaPendapatan = (float) $query->where('JenisPasien', 'Lama')->sum('TotalBayar');

        $data = $query->values()->map(function ($item, $idx) {
            $tanggalRaw = $item->Tanggal ?? $item->tanggal ?? $item->created_at ?? '';
            $tanggal = $tanggalRaw ? Carbon::parse($tanggalRaw)->format('d/m/Y') : '-';

            $tipePasien = '-';
            if ($item->JenisPasien === 'Baru') {
                $tipePasien = 'Pasien Baru';
            } elseif ($item->JenisPasien === 'Lama') {
                $tipePasien = 'Pasien Lama';
            } elseif (!empty($item->JenisPasien)) {
                $tipePasien = $item->JenisPasien;
            }

            $perawatanList = [];
            if (isset($item->TransaksiDetail) && $item->TransaksiDetail->count()) {
                foreach ($item->TransaksiDetail as $detail) {
                    $nama = optional($detail->MasterJenisPerawatan)->Nama ?? $detail->JenisPerawatan ?? null;
                    if ($nama) {
                        $perawatanList[] = $nama;
                    }
                }
            }
            $jenisPerawatan = !empty($perawatanList) ? implode(', ', $perawatanList) : '-';

            return [
                'no' => $idx + 1,
                'kode' => $item->Kode ?? '-',
                'tanggal' => $tanggal,
                'nama_pasien' => $item->NamaPasien ?? '-',
                'tipe_pasien' => $tipePasien,
                'dental_unit' => $item->getDentalUnit?->Nama ?? $item->DentalUnit ?? '-',
                'dokter' => $item->getDokter?->name ?? $item->getDokter?->Nama ?? '-',
                'perawat' => $item->getPerawat?->name ?? $item->getPerawat?->Nama ?? '-',
                'resepsionis' => $item->getResepsionis?->name ?? $item->getResepsionis?->Nama ?? '-',
                'cabang' => $item->getCabang?->Nama ?? $item->KodeCabang ?? '-',
                'total_biaya' => (float) ($item->TotalBayar ?? $item->total ?? 0),
                'jenis_perawatan' => $jenisPerawatan,
            ];
        });

        return response()->json([
            'success' => true,
            'summary' => [
                'total_pendapatan' => $totalPendapatan,
                'total_pasien' => $totalPasien,
                'pasien_baru_count' => $pasienBaruCount,
                'pasien_baru_pendapatan' => $pasienBaruPendapatan,
                'pasien_lama_count' => $pasienLamaCount,
                'pasien_lama_pendapatan' => $pasienLamaPendapatan,
                'periode_label' => $periodeLabel,
            ],
            'data' => $data,
        ]);
    }

    public function downloadPasien(Request $request)
    {
        $user = auth()->user();
        $klinikId = $request->klinik_id;
        if (!$user->hasRole('Superadmin') && !$user->hasRole('Management')) {
            $klinikId = $user->kodeperusahaan;
        }

        [$startDate, $endDate, $periodeLabel] = $this->resolvePeriodeRange($request);

        $query = Transaksi::with([
            'getCabang',
            'getDentalUnit',
            'TransaksiDetail.MasterJenisPerawatan',
            'getDokter',
            'getPerawat',
            'getResepsionis',
        ])
            ->when($klinikId, function ($q) use ($klinikId) {
                $q->where('KodeCabang', $klinikId);
            })
            ->when($request->filled('tipe_pasien'), function ($q) use ($request) {
                $q->where('JenisPasien', $request->tipe_pasien);
            })
            ->whereBetween('Tanggal', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->orderBy('Tanggal', 'desc')
            ->get();

        $klinikNama = 'Semua';
        if ($klinikId) {
            $klinikNama = MasterKlinik::where('Kode', $klinikId)->value('Nama') ?? $klinikId;
        }

        $tipePasienLabel = 'Semua';
        if ($request->tipe_pasien === 'Baru') {
            $tipePasienLabel = 'Pasien Baru';
        } elseif ($request->tipe_pasien === 'Lama') {
            $tipePasienLabel = 'Pasien Lama';
        }

        $filterInfo = [
            'klinik' => $klinikNama,
            'tipe_pasien' => $tipePasienLabel,
            'periode_label' => $periodeLabel,
        ];

        return Excel::download(
            new PasienExport($query, $filterInfo),
            'Laporan-Pasien-' . date('Y-m-d') . '.xlsx'
        );
    }
}
