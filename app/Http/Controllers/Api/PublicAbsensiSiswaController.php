<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AbsensiSiswa;
use App\Models\Instansi;
use App\Services\SiswaApiService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API publik (API key) untuk sistem eksternal: ambil absensi siswa per NIS.
 */
class PublicAbsensiSiswaController extends Controller
{
    public function __construct(private readonly SiswaApiService $siswaApi)
    {
    }

    public function index(Request $request)
    {
        if (! $this->apiKeyValid($request)) {
            return response()->json(['message' => 'API key tidak valid.'], 401);
        }

        $request->validate([
            'nis' => ['required', 'string'],
            'jenis' => ['nullable', Rule::in([Instansi::KELAS_FORMAL, Instansi::KELAS_DINIYAH])],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date'],
        ]);

        $nis = $request->string('nis')->toString();
        $jenis = $request->filled('jenis') ? $request->string('jenis')->toString() : null;

        // Resolusi NIS -> id siswa via sistem siswa; fallback memakai NIS sebagai siswa_id.
        $siswa = $this->siswaApi->cariSiswaByNis($nis);
        $siswaId = $siswa['id'] ?? $nis;

        $dari = $request->filled('dari') ? Carbon::parse($request->string('dari')) : now()->startOfMonth();
        $sampai = $request->filled('sampai') ? Carbon::parse($request->string('sampai')) : now();
        if ($sampai->lt($dari)) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        if ($dari->diffInDays($sampai) > 62) {
            return response()->json(['message' => 'Rentang maksimum 62 hari.'], 422);
        }

        $query = fn ($id) => AbsensiSiswa::query()
            ->with(['instansi', 'assignment.mapel', 'dicatatOleh'])
            ->where('siswa_id', $id)
            ->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->when($jenis !== null, fn ($q) => $q->whereHas('instansi', fn ($q2) => $q2->where('jenis_kelas_siswa', $jenis)))
            ->orderBy('tanggal')
            ->orderBy('jam_ke');

        $rows = $query($siswaId)->get();

        // Fallback: sebagian data lama menyimpan siswa_id = NIS.
        if ($rows->isEmpty() && $siswaId !== $nis) {
            $siswaId = $nis;
            $rows = $query($nis)->get();
        }

        $pertama = $rows->first();

        $kelasSiswa = match ($jenis) {
            Instansi::KELAS_DINIYAH => $siswa['kelas_diniyah'] ?? $pertama?->assignment?->kelas_nama ?? $siswa['kelas'] ?? null,
            Instansi::KELAS_FORMAL => $siswa['kelas_formal'] ?? $pertama?->assignment?->kelas_nama ?? $siswa['kelas'] ?? null,
            default => $siswa['kelas'] ?? $pertama?->assignment?->kelas_nama,
        };

        $summarize = fn ($collection) => [
            'total' => $collection->count(),
            'hadir' => $collection->where('status', AbsensiSiswa::STATUS_HADIR)->count(),
            'sakit' => $collection->where('status', AbsensiSiswa::STATUS_SAKIT)->count(),
            'izin' => $collection->where('status', AbsensiSiswa::STATUS_IZIN)->count(),
            'alpa' => $collection->where('status', AbsensiSiswa::STATUS_ALPA)->count(),
        ];

        $rekap = $summarize($rows);
        if ($jenis === null) {
            $rekap['formal'] = $summarize($rows->filter(fn (AbsensiSiswa $r) => $r->instansi?->jenis_kelas_siswa === Instansi::KELAS_FORMAL));
            $rekap['diniyah'] = $summarize($rows->filter(fn (AbsensiSiswa $r) => $r->instansi?->jenis_kelas_siswa === Instansi::KELAS_DINIYAH));
        }

        return response()->json([
            'siswa' => [
                'nis' => $nis,
                'id' => (string) $siswaId,
                'nama' => $siswa['nama'] ?? $pertama?->siswa_nama,
                'kelas' => $kelasSiswa,
                'kelas_formal' => $siswa['kelas_formal'] ?? null,
                'kelas_diniyah' => $siswa['kelas_diniyah'] ?? null,
            ],
            'filter' => [
                'jenis' => $jenis,
            ],
            'periode' => [
                'dari' => $dari->toDateString(),
                'sampai' => $sampai->toDateString(),
            ],
            'rekap' => $rekap,
            'data' => $rows->map(fn (AbsensiSiswa $r) => [
                'tanggal' => is_string($r->tanggal) ? $r->tanggal : $r->tanggal?->toDateString(),
                'jam_ke' => $r->jam_ke,
                'jenis' => $r->instansi?->jenis_kelas_siswa,
                'instansi' => $r->instansi?->nama,
                'mapel' => $r->assignment?->mapel?->nama_mapel,
                'kelas' => $r->assignment?->kelas_nama ?: $r->assignment?->kelas_id,
                'status' => $r->status,
                'keterangan' => $r->keterangan,
                // null berarti dicatat otomatis oleh sistem (cron check-alpa)
                'dicatat_oleh' => $r->dicatatOleh?->name,
            ])->values(),
        ]);
    }

    private function apiKeyValid(Request $request): bool
    {
        $key = (string) config('services.public_api.key', '');
        if ($key === '') {
            return false;
        }

        $diberikan = (string) ($request->header('X-API-Key') ?? $request->query('key', ''));

        return hash_equals($key, $diberikan);
    }
}
