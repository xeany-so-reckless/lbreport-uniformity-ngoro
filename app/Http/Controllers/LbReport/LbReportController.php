<?php

namespace App\Http\Controllers\LbReport;

use App\Http\Controllers\Controller;
use App\Models\LbHanging;
use App\Models\LbPenerimaan;
use App\Models\UniformityRit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LbReportController extends Controller
{
    /** "1", "rit 1", "RIT-01" menjadi "RIT-01". */
    public static function formatRit(?string $rit): string
    {
        $rit = strtoupper(trim((string) $rit));

        return preg_match('/^(?:RIT[-\s]*)?(\d+)$/', $rit, $m)
            ? 'RIT-'.str_pad((string) (int) $m[1], 2, '0', STR_PAD_LEFT)
            : $rit;
    }

    public static function formatPo(?string $po): string
    {
        return strtoupper(trim((string) $po));
    }

    public function dashboard(): View
    {
        return view('lb-report.dashboard');
    }

    public function workspace(): View
    {
        return view('lb-report.workspace');
    }

    /** Saran No PO dari yang pernah diketik. */
    public function daftarPo(): JsonResponse
    {
        return response()->json(
            LbPenerimaan::select('no_po')->groupBy('no_po')->orderByRaw('MAX(id) DESC')->limit(50)->pluck('no_po')
        );
    }

    public function rekap(Request $request): JsonResponse
    {
        $po = self::formatPo($request->query('po'));
        $bulan = $request->query('bulan'); // yyyy-MM
        $tanggal = $request->query('tanggal');

        $hasil = [
            'kgNetto' => 0, 'ekorNetto' => 0, 'mati' => 0, 'persenSusut' => 0,
            'totalKgDta' => 0, 'rincianRit' => [], 'hasUpdate' => false, 'area' => [],
        ];
        foreach (['1', '2', '3', '4'] as $a) {
            $hasil['area'][$a] = ['kgDta' => 0, 'kgNet' => 0, 'persen' => 0];
        }

        if ($po === '' && ! $bulan && ! $tanggal) {
            return response()->json(['harian' => $hasil]);
        }

        $query = LbPenerimaan::orderBy('tanggal')->orderBy('no_po')->orderBy('no_rit');
        if ($po !== '') {
            $query->where('no_po', $po);
        } elseif ($bulan) {
            $query->whereYear('tanggal', substr($bulan, 0, 4))->whereMonth('tanggal', substr($bulan, 5, 2));
        } else {
            $query->whereDate('tanggal', $tanggal);
        }

        // Susut hanya dihitung dari rit yang sudah ditimbang
        $dtaDitimbang = 0;

        foreach ($query->get() as $row) {
            $area = preg_replace('/\D/', '', $row->area);
            $sudahTimbang = $row->status !== 'Proses Bongkar';

            $hasil['hasUpdate'] = $hasil['hasUpdate'] || $row->status === 'Baru';
            $hasil['kgNetto'] += (float) $row->kg_netto;
            $hasil['ekorNetto'] += (int) $row->ekor_netto;
            $hasil['mati'] += (int) $row->ayam_mati;
            $hasil['totalKgDta'] += (float) $row->kg_dta;

            if ($sudahTimbang) {
                $dtaDitimbang += (float) $row->kg_dta;
                if (isset($hasil['area'][$area])) {
                    $hasil['area'][$area]['kgDta'] += (float) $row->kg_dta;
                    $hasil['area'][$area]['kgNet'] += (float) $row->kg_netto;
                }
            }

            $hasil['rincianRit'][] = [
                'jam'          => $row->jam_kedatangan,
                'tanggal'      => $row->tanggal->format('d/m/Y'),
                'tanggalIso'   => $row->tanggal->format('Y-m-d'),
                'noRit'        => $row->no_rit,
                'asal'         => $row->farm,
                'area'         => 'Area '.$area,
                'po'           => $row->no_po,
                'kgDta'        => (float) $row->kg_dta,
                'ekorDta'      => (int) $row->ekor_dta,
                'kgNetto'      => (float) $row->kg_netto,
                'ekorNetto'    => (int) $row->ekor_netto,
                'mati'         => (int) $row->ayam_mati,
                'susutPercent' => (float) $row->susut_percent,
                'statusData'   => $row->status,
            ];
        }

        if ($dtaDitimbang > 0) {
            $hasil['persenSusut'] = round(($dtaDitimbang - $hasil['kgNetto']) / $dtaDitimbang * 100, 2);
        }
        foreach ($hasil['area'] as $key => $a) {
            if ($a['kgDta'] > 0) {
                $hasil['area'][$key]['persen'] = round(($a['kgDta'] - $a['kgNet']) / $a['kgDta'] * 100, 2);
            }
        }

        return response()->json(['harian' => $hasil]);
    }

    public function detail(Request $request): JsonResponse
    {
        $matches = $this->cariPenerimaan(
            $request->query('tanggal'),
            self::formatRit($request->query('no_rit')),
            self::formatPo($request->query('po'))
        )->get();

        if ($matches->count() !== 1) {
            $pesan = $matches->isEmpty() ? 'Data tidak ditemukan.' : 'Rit ada di beberapa data. Sertakan No PO.';

            return response()->json(['error' => $pesan, 'message' => $pesan], $matches->isEmpty() ? 404 : 422);
        }

        $p = $matches->first();
        $tanggal = $p->tanggal->format('Y-m-d');

        $abw = $p->ekor_netto > 0
            ? $p->kg_netto / $p->ekor_netto
            : ($p->ekor_dta > 0 ? $p->kg_dta / $p->ekor_dta : 0);

        $h = $this->cariHanging($tanggal, $p->no_rit, $p->no_po)->first();
        $u = UniformityRit::whereDate('tanggal', $tanggal)
            ->where('no_po', $p->no_po)->where('no_rit', $p->no_rit)->first();

        return response()->json([
            'tanggal'          => $p->tanggal->format('d/m/Y'),
            'noRit'            => $p->no_rit,
            'po'               => $p->no_po,
            'size'             => $p->size ?: '-',
            'ekspedisi'        => $p->ekspedisi ?: '-',
            'noPolisi'         => $p->no_polisi ?: '-',
            'noDta'            => $p->no_dta ?: '-',
            'noSppa'           => $p->no_sppa ?: '-',
            'area'             => $p->area,
            'jamDatang'        => $p->jam_kedatangan,
            'totalEkorDta'     => (int) $p->ekor_dta,
            'totalKgDta'       => (float) $p->kg_dta,
            'abw'              => round($abw, 2),
            'jamHanging'       => $h ? "{$h->jam_bongkar} - {$h->jam_selesai}" : '-',
            'ayamDiterima'     => $h->total_diterima ?? 0,
            'statusHanging'    => $h->status ?? '-',
            'selisihEkor'      => $p->ekor_dta - ($h->total_diterima ?? 0),
            'mati'             => (int) $p->ayam_mati,
            'undersizeKg'      => (float) $p->kg_undersize,
            'beratRejectTotal' => (float) $p->kg_undersize + ($p->ayam_mati * $abw),
            'uniUndersize'     => $u ? $u->undersize_percent.'%' : '-',
            'uniSizeMasuk'     => $u ? $u->size_masuk_percent.'%' : '-',
            'uniOversize'      => $u ? $u->oversize_percent.'%' : '-',
            'kgBasah'          => (float) $p->kg_basah,
            'keterangan'       => $p->keterangan ?: '-',
        ]);
    }

    public function storeSebelum(Request $request): JsonResponse
    {
        $data = $this->validasiSebelum($request);

        if (! preg_match('/^RIT-\d+$/', $data['no_rit'])) {
            return response()->json(['message' => 'Nomor Rit tidak valid. Isi angka atau format RIT-01.'], 422);
        }

        if ($this->cariPenerimaan($data['tanggal'], $data['no_rit'], $data['no_po'])->exists()) {
            return response()->json([
                'message' => "{$data['no_rit']} sudah terdaftar pada PO {$data['no_po']} tanggal {$data['tanggal']}!",
            ], 422);
        }

        LbPenerimaan::create($data + ['status' => 'Proses Bongkar']);

        return response()->json(['status' => 'success', 'message' => "Data tersimpan: PO {$data['no_po']} {$data['no_rit']}"]);
    }

    /** Data mentah Sebelum Bongkar untuk diisi ke form edit. */
    public function showSebelum(LbPenerimaan $penerimaan): JsonResponse
    {
        return response()->json([
            'id'             => $penerimaan->id,
            'tanggal'        => $penerimaan->tanggal->format('Y-m-d'),
            'no_po'          => $penerimaan->no_po,
            'no_rit'         => $penerimaan->no_rit,
            'area'           => $penerimaan->area,
            'farm'           => $penerimaan->farm,
            'size'           => $penerimaan->size,
            'jam_kedatangan' => substr((string) $penerimaan->jam_kedatangan, 0, 5),
            'ekspedisi'      => $penerimaan->ekspedisi,
            'no_polisi'      => $penerimaan->no_polisi,
            'kg_dta'         => (float) $penerimaan->kg_dta,
            'ekor_dta'       => (int) $penerimaan->ekor_dta,
        ]);
    }

    public function updateSebelum(Request $request, LbPenerimaan $penerimaan): JsonResponse
    {
        $data = $this->validasiSebelum($request);

        if (! preg_match('/^RIT-\d+$/', $data['no_rit'])) {
            return response()->json(['message' => 'Nomor Rit tidak valid. Isi angka atau format RIT-01.'], 422);
        }

        $duplikat = $this->cariPenerimaan($data['tanggal'], $data['no_rit'], $data['no_po'])
            ->where('id', '!=', $penerimaan->id)
            ->exists();

        if ($duplikat) {
            return response()->json([
                'message' => "{$data['no_rit']} sudah terdaftar pada PO {$data['no_po']} tanggal {$data['tanggal']}!",
            ], 422);
        }

        // Kunci lama dipakai untuk mencari Hanging dan Uniformity milik rit ini
        $tglLama = $penerimaan->tanggal->format('Y-m-d');
        $poLama = $penerimaan->no_po;
        $ritLama = $penerimaan->no_rit;

        $kunciBerubah = $tglLama !== date('Y-m-d', strtotime($data['tanggal']))
            || $poLama !== $data['no_po']
            || $ritLama !== $data['no_rit'];

        $hangingLama = fn () => $this->cariHanging($tglLama, $ritLama)->where('no_po', $poLama);
        $uniformityLama = fn () => UniformityRit::whereDate('tanggal', $tglLama)
            ->where('no_po', $poLama)->where('no_rit', $ritLama);

        if ($kunciBerubah) {
            // Jangan sampai dua data Hanging/Uniformity bertumpuk di rit yang sama
            $hangingBentrok = $hangingLama()->exists()
                && $this->cariHanging($data['tanggal'], $data['no_rit'])->where('no_po', $data['no_po'])->exists();
            $uniformityBentrok = $uniformityLama()->exists()
                && UniformityRit::whereDate('tanggal', $data['tanggal'])
                    ->where('no_po', $data['no_po'])->where('no_rit', $data['no_rit'])->exists();

            if ($hangingBentrok || $uniformityBentrok) {
                $jenis = $hangingBentrok ? 'Hanging' : 'Uniformity';

                return response()->json([
                    'message' => "Tidak bisa dipindah: sudah ada data {$jenis} untuk PO {$data['no_po']} {$data['no_rit']} tanggal {$data['tanggal']}.",
                ], 422);
            }
        }

                if ($penerimaan->status !== 'Proses Bongkar' && $data['kg_dta'] > 0 && $penerimaan->kg_netto > $data['kg_dta'] * 2) {
            return response()->json([
                'message' => "Kg Netto ({$penerimaan->kg_netto}) jauh lebih besar dari Kg DTA. Betulkan dulu di Setelah Bongkar.",
            ], 422);
        }

        DB::transaction(function () use ($penerimaan, $data, $kunciBerubah, $hangingLama, $uniformityLama) {
            $penerimaan->fill($data);

            if ($penerimaan->status !== 'Proses Bongkar') {
                $penerimaan->susut_percent = $data['kg_dta'] > 0
                    ? round(($data['kg_dta'] - $penerimaan->kg_netto) / $data['kg_dta'] * 100, 2)
                    : 0;
            }

            $penerimaan->save();

            // Total SJ dan status Hanging mengikuti Ekor DTA
            foreach ($hangingLama()->get() as $h) {
                LbHanging::whereKey($h->getKey())->update([
                    'tanggal_penerimaan' => $data['tanggal'],
                    'no_po'              => $data['no_po'],
                    'no_rit'             => $data['no_rit'],
                    'total_sj'           => $data['ekor_dta'],
                    'status'             => $h->total_diterima >= $data['ekor_dta'] ? 'OVER/PAS' : 'KURANG',
                ]);
            }

            if ($kunciBerubah) {
                $uniformityLama()->update([
                    'tanggal' => $data['tanggal'],
                    'no_po'   => $data['no_po'],
                    'no_rit'  => $data['no_rit'],
                ]);
            }
        });

        return response()->json(['status' => 'success', 'message' => "Data diperbarui: PO {$data['no_po']} {$data['no_rit']}"]);
    }

    /** Daftar rit menurut No PO, atau menurut tanggal jika PO kosong. */
    public function daftarRitByPo(Request $request): JsonResponse
    {
        $po = self::formatPo($request->query('no_po'));
        $tanggal = $request->query('tanggal');

        if ($po === '' && ! $tanggal) {
            return response()->json(['list' => []]);
        }

        $rows = LbPenerimaan::query()
            ->when($po !== '', fn ($q) => $q->where('no_po', $po), fn ($q) => $q->whereDate('tanggal', $tanggal))
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'list' => $rows->map(fn (LbPenerimaan $r) => [
                'id'      => $r->id,
                'tanggal' => $r->tanggal->format('Y-m-d'),
                'noPo'    => $r->no_po,
                'noRit'   => $r->no_rit,
                'farm'    => $r->farm ?: '-',
                'status'  => $r->status ?: '-',
            ]),
        ]);
    }

    public function ekorNettoHanging(Request $request): JsonResponse
    {
        $rows = $this->cariHanging(
            $request->query('tanggal'),
            self::formatRit($request->query('no_rit')),
            self::formatPo($request->query('no_po'))
        )->get();

        if ($rows->isEmpty()) {
            return response()->json(['message' => 'Data rit ini belum diinput di Hanging/Counter!'], 404);
        }
        if ($rows->count() > 1) {
            return response()->json(['message' => 'Rit ada di beberapa PO. Isi No PO dulu.'], 422);
        }

        $h = $rows->first();
        $p = $this->cariPenerimaan(
            $request->query('tanggal'),
            self::formatRit($request->query('no_rit')),
            $h->no_po
        )->first();

        // Rit yang sudah ditimbang: kirim data lamanya supaya form terisi (mode edit)
        $timbang = $p && $p->status !== 'Proses Bongkar' ? [
            'kg_netto'       => (float) $p->kg_netto,
            'kg_basah'       => (float) $p->kg_basah,
            'ayam_mati'      => (int) $p->ayam_mati,
            'kg_rphu'        => (float) $p->kg_rphu,
            'ekor_undersize' => (int) $p->ekor_undersize,
            'no_sppa'        => $p->no_sppa,
            'keterangan'     => $p->keterangan,
        ] : null;

        return response()->json([
            'ekorNetto' => $h->total_diterima,
            'noPo'      => $h->no_po,
            'timbang'   => $timbang,
        ]);
    }

    public function storeSetelah(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tanggal_update' => ['required', 'date'],
            'no_rit_update'  => ['required', 'string'],
            'no_po_update'   => ['required', 'string'],
            'kg_netto'       => ['required', 'numeric', 'min:0'],
            'ekor_netto'     => ['required', 'integer', 'min:0'],
            'ayam_mati'      => ['required', 'integer', 'min:0'],
            'kg_undersize'   => ['required', 'numeric', 'min:0'],
            'ekor_undersize' => ['required', 'integer', 'min:0'],
            'kg_rphu'        => ['required', 'numeric', 'min:0'],
            'kg_basah'       => ['required', 'numeric', 'min:0'],
            'no_sppa'        => ['nullable', 'string'],
            'keterangan'     => ['nullable', 'string'],
        ]);

        $p = $this->cariPenerimaan(
            $data['tanggal_update'],
            self::formatRit($data['no_rit_update']),
            self::formatPo($data['no_po_update'])
        )->first();

        if (! $p) {
            return response()->json(['message' => 'Data rit TIDAK DITEMUKAN.'], 404);
        }

                if ($p->kg_dta > 0 && $data['kg_netto'] > $p->kg_dta * 2) {
            return response()->json(['message' => "Kg Netto tidak wajar (DTA {$p->kg_dta} Kg). Cek lagi angkanya."], 422);
        }

        $abw = $data['ekor_netto'] > 0 ? $data['kg_netto'] / $data['ekor_netto'] : 0;
        $noSppa = strtoupper(trim($data['no_sppa'] ?? ''));

        $p->update([
            'kg_netto'       => $data['kg_netto'],
            'ekor_netto'     => $data['ekor_netto'],
            'ayam_mati'      => $data['ayam_mati'],
            'susut_percent'  => $p->kg_dta > 0 ? round(($p->kg_dta - $data['kg_netto']) / $p->kg_dta * 100, 2) : 0,
            'status'         => 'Baru',
            'kg_undersize'   => $data['kg_undersize'],
            'ekor_undersize' => $data['ekor_undersize'],
            'berat_reject'   => $data['kg_undersize'] + $data['ayam_mati'] * $abw,
            'kg_rphu'        => $data['kg_rphu'],
            'kg_basah'       => $data['kg_basah'],
            'no_sppa'        => $noSppa !== '' ? $noSppa : $p->no_sppa,
            'keterangan'     => $data['keterangan'] ?? null,
        ]);

        return response()->json(['status' => 'success', 'message' => 'Data berhasil di-update!']);
    }

    public function detailHangingLengkap(Request $request): JsonResponse
    {
        $tanggal = $request->query('tanggal');
        $noRit = self::formatRit($request->query('no_rit'));

        $rows = $this->cariHanging($tanggal, $noRit, self::formatPo($request->query('no_po')))->get();

        if ($rows->count() !== 1) {
            return response()->json([
                'message' => $rows->isEmpty() ? 'Data Hanging belum diinput!' : 'Rit ada di beberapa PO. Isi No PO dulu.',
            ], $rows->isEmpty() ? 404 : 422);
        }

        $h = $rows->first();
        $p = $this->cariPenerimaan($tanggal, $noRit, $h->no_po)->first();

        return response()->json([
            'tanggal'       => $tanggal,
            'noRit'         => $noRit,
            'noPo'          => $h->no_po,
            'jamBongkar'    => $h->jam_bongkar ?: '-',
            'jamSelesai'    => $h->jam_selesai ?: '-',
            'totalDiterima' => $h->total_diterima,
            'totalSJ'       => $h->total_sj,
            'totalKosong'   => $h->total_kosong,
            'gridData'      => $h->grid_json ?? [],
            'namaTally'     => $h->nama_tally ?: '',
            'namaForeman'   => $h->nama_foreman ?: '',
            'farm'          => $p->farm ?? '-',
            'ekorDTA'       => $p->ekor_dta ?? 0,
            'ekspedisi'     => $p->ekspedisi ?? '-',
        ]);
    }

    public function ritase(Request $request): JsonResponse
    {
        $noRit = self::formatRit($request->query('no_rit'));
        $noPo = self::formatPo($request->query('no_po'));

        // Tanpa No PO: cari jadwal hari ini. Dengan No PO: ambil yang terbaru.
        $matches = $this->cariPenerimaan($noPo === '' ? now()->toDateString() : null, $noRit, $noPo)
            ->orderByDesc('tanggal')->get();

        if ($matches->isEmpty() || ($noPo === '' && $matches->count() > 1)) {
            return response()->json([
                'status'  => 'NOT_FOUND',
                'message' => $matches->isEmpty()
                    ? "{$noRit} tidak ditemukan. Isi No PO jika data beda hari."
                    : "{$noRit} ada di beberapa PO ({$matches->pluck('no_po')->implode(', ')}). Isi No PO dulu.",
            ]);
        }

        $p = $matches->first();
        $tanggal = $p->tanggal->format('Y-m-d');

        $result = [
            'status'            => 'SUCCESS',
            'farm'              => $p->farm ?: '-',
            'size'              => $p->size ?: '-',
            'ekorSJ'            => (int) $p->ekor_dta,
            'kgSJ'              => (float) $p->kg_dta,
            'tanggalPenerimaan' => $tanggal,
            'noPo'              => $p->no_po,
        ];

        if ($h = $this->cariHanging($tanggal, $noRit, $p->no_po)->first()) {
            $result['sudahAdaData'] = true;
            $result['isEdit'] = true;
            $result['dataHanging'] = [
                'jamBongkar'  => $h->jam_bongkar,
                'jamSelesai'  => $h->jam_selesai,
                'grid'        => $h->grid_json ?? [],
                'namaTally'   => $h->nama_tally,
                'namaForeman' => $h->nama_foreman,
            ];
        }

        return response()->json($result);
    }

    public function storeHanging(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tanggal_penerimaan' => ['required', 'date'],
            'no_po'              => ['required', 'string'],
            'no_rit'             => ['required', 'string'],
            'jam_bongkar'        => ['required'],
            'jam_selesai'        => ['required'],
            'total_sj'           => ['required', 'integer', 'min:0'],
            'total_diterima'     => ['required', 'integer', 'min:0'],
            'total_kosong'       => ['required', 'integer', 'min:0'],
            'grid'               => ['required', 'array'],
            'nama_tally'         => ['required', 'string'],
            'nama_foreman'       => ['required', 'string'],
        ]);

        $hanging = LbHanging::updateOrCreate(
            [
                'tanggal_penerimaan' => $data['tanggal_penerimaan'],
                'no_po'              => self::formatPo($data['no_po']),
                'no_rit'             => self::formatRit($data['no_rit']),
            ],
            [
                'jam_bongkar'    => $data['jam_bongkar'],
                'jam_selesai'    => $data['jam_selesai'],
                'total_diterima' => $data['total_diterima'],
                'total_sj'       => $data['total_sj'],
                'total_kosong'   => $data['total_kosong'],
                'status'         => $data['total_diterima'] >= $data['total_sj'] ? 'OVER/PAS' : 'KURANG',
                'grid_json'      => $data['grid'],
                'nama_tally'     => $data['nama_tally'],
                'nama_foreman'   => strtoupper(trim($data['nama_foreman'])),
            ]
        );

        $this->sinkronTimbang($hanging);

        return response()->json([
            'status'  => $hanging->wasRecentlyCreated ? 'SUCCESS_INSERT' : 'SUCCESS_UPDATE',
            'message' => 'Data Hanging berhasil disimpan!',
        ]);
    }

    private function validasiSebelum(Request $request): array
    {
        $data = $request->validate([
            'tanggal'        => ['required', 'date'],
            'no_po'          => ['required', 'string', 'max:50'],
            'no_rit'         => ['required', 'string', 'max:50'],
            'area'           => ['required', 'string', 'max:20'],
            'farm'           => ['required', 'string'],
            'size'           => ['required', 'string'],
            'jam_kedatangan' => ['required'],
            'ekspedisi'      => ['nullable', 'string'],
            'no_polisi'      => ['nullable', 'string'],
            'kg_dta'         => ['required', 'numeric', 'min:0'],
            'ekor_dta'       => ['required', 'integer', 'min:0'],
            'no_dta'         => ['nullable', 'string'],
            'no_sppa'        => ['nullable', 'string'],
        ]);

        $data['no_po'] = self::formatPo($data['no_po']);
        $data['no_rit'] = self::formatRit($data['no_rit']);

        foreach (['farm', 'size', 'ekspedisi', 'no_polisi', 'no_dta', 'no_sppa'] as $kolom) {
            if (isset($data[$kolom])) {
                $data[$kolom] = strtoupper(trim($data[$kolom]));
            }
        }

        return $data;
    }

    /** Hanging diubah setelah timbang: Ekor Netto, Undersize (Kg) dan berat reject ikut diperbarui. */
    private function sinkronTimbang(LbHanging $h): void
    {
        $p = $this->cariPenerimaan(
            date('Y-m-d', strtotime((string) $h->tanggal_penerimaan)),
            $h->no_rit,
            $h->no_po
        )->first();

        if (! $p || $p->status === 'Proses Bongkar') {
            return;
        }

        $ekor = (int) $h->total_diterima;
        $abw = $ekor > 0 ? $p->kg_netto / $ekor : 0;
        $kgUndersize = round($p->ekor_undersize * $abw, 2);

        $p->update([
            'ekor_netto'   => $ekor,
            'kg_undersize' => $kgUndersize,
            'berat_reject' => $kgUndersize + $p->ayam_mati * $abw,
        ]);
    }

    private function cariPenerimaan(?string $tanggal, string $noRit, string $noPo = '')
    {
        return LbPenerimaan::where('no_rit', $noRit)
            ->when($tanggal, fn ($q) => $q->whereDate('tanggal', $tanggal))
            ->when($noPo !== '', fn ($q) => $q->where('no_po', $noPo));
    }

    private function cariHanging(?string $tanggal, string $noRit, string $noPo = '')
    {
        return LbHanging::whereDate('tanggal_penerimaan', $tanggal)
            ->where('no_rit', $noRit)
            ->when($noPo !== '', fn ($q) => $q->where('no_po', $noPo));
    }
}