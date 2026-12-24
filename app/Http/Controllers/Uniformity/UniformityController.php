<?php

namespace App\Http\Controllers\Uniformity;

use App\Http\Controllers\Controller;
use App\Http\Controllers\LbReport\LbReportController as Lb;
use App\Models\LbPenerimaan;
use App\Models\UniformityRit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UniformityController extends Controller
{
    public function index(): View
    {
        return view('uniformity.index');
    }

    public function data(): JsonResponse
    {
        $rits = UniformityRit::orderBy('tanggal')->orderBy('no_po')->orderBy('no_rit')->get();

        return response()->json($rits->map(fn (UniformityRit $r) => [
            'tanggal'      => $r->tanggal->format('Y-m-d'),
            'noPo'         => $r->no_po,
            'noRit'        => $r->no_rit,
            'asalKandang'  => $r->asal_kandang,
            'sizeMin'      => (float) $r->size_min,
            'sizeMax'      => (float) $r->size_max,
            'kgDta'        => (float) $r->kg_dta,
            'ekorDta'      => (int) $r->ekor_dta,
            'rerataAbw'    => (float) $r->rerata_abw,
            'jumlahSample' => $r->jumlah_sample,
            'undersize'    => (float) $r->undersize_percent,
            'sizeMasuk'    => (float) $r->size_masuk_percent,
            'oversize'     => (float) $r->oversize_percent,
        ]));
    }

    /** Saran No PO dari data LB Report. */
    public function poList(): JsonResponse
    {
        return response()->json(
            LbPenerimaan::select('no_po')->groupBy('no_po')->orderByRaw('MAX(id) DESC')->limit(50)->pluck('no_po')
        );
    }

    public function dtaByRit(Request $request): JsonResponse
    {
        $noPo = Lb::formatPo($request->query('no_po'));
        $noRit = Lb::formatRit($request->query('no_rit'));

        if ($noPo === '' || $noRit === '') {
            return response()->json(['message' => 'No PO dan Nomor Rit wajib diisi.'], 422);
        }

        $data = LbPenerimaan::where('no_po', $noPo)->where('no_rit', $noRit)->latest('tanggal')->first();

        if (! $data) {
            return response()->json(['message' => "{$noRit} tidak ditemukan pada PO {$noPo}."], 404);
        }

        return response()->json([
            'tanggal'  => $data->tanggal->format('Y-m-d'),
            'no_po'    => $data->no_po,
            'farm'     => $data->farm,
            'size'     => $data->size,
            'kg_dta'   => $data->kg_dta,
            'ekor_dta' => $data->ekor_dta,
        ]);
    }

    public function verifyPin(Request $request): JsonResponse
    {
        $data = $request->validate(['pin' => ['required', 'string']]);
        $valid = hash_equals((string) config('uniformity.input_pin'), $data['pin']);

        if ($valid) {
            $request->session()->put('uniformity_unlocked', true);
        }

        return response()->json(['valid' => $valid]);
    }

    public function store(Request $request): JsonResponse
    {
        // Penyimpanan hanya boleh setelah key benar (dicek di server)
        if (! $request->session()->get('uniformity_unlocked')) {
            return response()->json(['message' => 'Masukkan key terlebih dahulu (muat ulang halaman).'], 403);
        }

        $data = $request->validate([
            'tanggal'      => ['required', 'date'],
            'no_po'        => ['required', 'string', 'max:50'],
            'no_rit'       => ['required', 'string', 'max:50'],
            'asal_kandang' => ['required', 'string'],
            'size_min'     => ['required', 'numeric', 'min:0'],
            'size_max'     => ['required', 'numeric', 'min:0'],
            'kg_dta'       => ['required', 'numeric', 'min:0'],
            'ekor_dta'     => ['required', 'integer', 'min:0'],
            'samples'      => ['required', 'array', 'min:1', 'max:200'],
            'samples.*'    => ['numeric', 'min:0'],
        ]);

        $noPo = Lb::formatPo($data['no_po']);
        $noRit = Lb::formatRit($data['no_rit']);

        $duplikat = UniformityRit::whereDate('tanggal', $data['tanggal'])
            ->where('no_po', $noPo)->where('no_rit', $noRit)->exists();

        if ($duplikat) {
            return response()->json([
                'message' => "{$noRit} PO {$noPo} sudah tersimpan pada tanggal {$data['tanggal']}!",
            ], 422);
        }

        DB::transaction(function () use ($data, $noPo, $noRit) {
            $rit = UniformityRit::create([
                'tanggal'      => $data['tanggal'],
                'no_po'        => $noPo,
                'no_rit'       => $noRit,
                'asal_kandang' => strtoupper(trim($data['asal_kandang'])),
                'size_min'     => $data['size_min'],
                'size_max'     => $data['size_max'],
                'kg_dta'       => $data['kg_dta'],
                'ekor_dta'     => $data['ekor_dta'],
            ]);

            foreach (array_values($data['samples']) as $i => $berat) {
                $rit->samples()->create(['sample_index' => $i + 1, 'berat' => $berat]);
            }

            $rit->recalculateFromSamples();
            $rit->save();
        });

        return response()->json(['status' => 'success', 'message' => "Data {$noRit} berhasil disimpan!"]);
    }

    public function samples(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'no_po'   => ['required', 'string'],
            'no_rit'  => ['required', 'string'],
        ]);

        $rit = UniformityRit::whereDate('tanggal', $data['tanggal'])
            ->where('no_po', $data['no_po'])->where('no_rit', $data['no_rit'])->first();

        if (! $rit) {
            return response()->json(['message' => 'Data rit tidak ditemukan.'], 404);
        }

        return response()->json([
            'samples' => $rit->samples()->orderBy('sample_index')->pluck('berat')->map(fn ($b) => (float) $b),
        ]);
    }
}
