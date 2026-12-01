<?php

namespace App\Http\Controllers\Pkl;

use App\Http\Controllers\Controller;
use App\Models\Jurusan;
use App\Models\PklPenempatan;
use App\Models\PklGelombang;
use App\Models\PklDudi;
use App\Models\Sekolah;
use Illuminate\Http\Request;

class LaporanPklController extends Controller
{
    private function applyFilters($query, Request $request, ?PklGelombang $selectedGelombang): void
    {
        if ($selectedGelombang) {
            $query->where('id_gelombang', $selectedGelombang->id_gelombang);
        }
        if ($request->filled('id_dudi')) {
            $query->where('id_dudi', $request->id_dudi);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('id_jurusan')) {
            $query->whereHas('siswa.kelas', fn($k) => $k->where('id_jurusan', $request->id_jurusan));
        }
    }

    public function index(Request $request)
    {
        $gelombangList = PklGelombang::orderByDesc('id_gelombang')->get();
        $gelombangAktif = PklGelombang::where('status', 'aktif')->first();
        $selectedGelombang = $request->filled('id_gelombang')
            ? PklGelombang::find($request->id_gelombang)
            : $gelombangAktif;

        // Query rekap siswa
        $query = PklPenempatan::with(['siswa.kelas.jurusan', 'dudi', 'pembimbing.guru']);
        $this->applyFilters($query, $request, $selectedGelombang);

        $penempatanAll = $query->get();

        // Paginasi untuk tabel
        $perPage    = (int) $request->input('per_page', 20);
        $penempatan = $query->paginate($perPage)->withQueryString();

        // Rekapitulasi per DUDI
        $rekapDudi = collect();
        if ($selectedGelombang) {
            $rekapBase = function ($q) use ($selectedGelombang, $request) {
                $q->where('id_gelombang', $selectedGelombang->id_gelombang);
                if ($request->filled('id_jurusan')) {
                    $q->whereHas('siswa.kelas', fn($k) => $k->where('id_jurusan', $request->id_jurusan));
                }
                return $q;
            };

            $rekapDudi = PklDudi::where('status', 'aktif')
                ->withCount([
                    'penempatan as total_siswa'   => fn($q) => $rekapBase($q),
                    'penempatan as aktif_siswa'   => fn($q) => $rekapBase($q)->where('status', 'aktif'),
                    'penempatan as selesai_siswa' => fn($q) => $rekapBase($q)->where('status', 'selesai'),
                    'penempatan as ditarik_siswa' => fn($q) => $rekapBase($q)->where('status', 'ditarik'),
                ])
                ->get()
                ->filter(fn($d) => $d->total_siswa > 0);
        }

        $dudis = PklDudi::where('status', 'aktif')->orderBy('nama_dudi')->get();
        $jurusanList = Jurusan::orderBy('nama_jurusan')->get();

        return view('pkl.laporan.index', compact(
            'penempatan', 'penempatanAll', 'gelombangList', 'selectedGelombang',
            'rekapDudi', 'dudis', 'jurusanList'
        ));
    }

    public function print(Request $request)
    {
        $selectedGelombang = PklGelombang::find($request->id_gelombang);
        $selectedJurusan   = $request->filled('id_jurusan') ? Jurusan::find($request->id_jurusan) : null;
        $sekolah = Sekolah::first();

        $query = PklPenempatan::with(['siswa.kelas.jurusan', 'dudi', 'pembimbing.guru']);
        $this->applyFilters($query, $request, $selectedGelombang);

        $penempatan = $query->get();

        return view('pkl.laporan.print', compact('penempatan', 'selectedGelombang', 'selectedJurusan', 'sekolah'));
    }
}
