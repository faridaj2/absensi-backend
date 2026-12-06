<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AbsensiSiswa;
use App\Services\SiswaApiService;
use Carbon\Carbon;
use Illuminate\Http\Request;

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
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date'],
        ]);

        $nis = $request->string('nis')->toString();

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

        $rows = AbsensiSiswa::query()
            ->with(['assignment.mapel', 'dicatatOleh'])
            ->where('siswa_id', $siswaId)
            ->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->orderBy('tanggal')
            ->orderBy('jam_ke')
            ->get();

        $pertama = $rows->first();

        return response()->json([
            'siswa' => [
                'nis' => $nis,
                'id' => (string) $siswaId,
                'nama' => $siswa['nama'] ?? $pertama?->siswa_nama,
                'kelas' => $siswa['kelas'] ?? $pertama?->assignment?->kelas_nama,
            ],
            'periode' => [
                'dari' => $dari->toDateString(),
                'sampai' => $sampai->toDateString(),
            ],
            'rekap' => [
                'total' => $rows->count(),
                'hadir' => $rows->where('status', AbsensiSiswa::STATUS_HADIR)->count(),
                'sakit' => $rows->where('status', AbsensiSiswa::STATUS_SAKIT)->count(),
                'izin' => $rows->where('status', AbsensiSiswa::STATUS_IZIN)->count(),
                'alpa' => $rows->where('status', AbsensiSiswa::STATUS_ALPA)->count(),
            ],
            'data' => $rows->map(fn (AbsensiSiswa $r) => [
                'tanggal' => is_string($r->tanggal) ? $r->tanggal : $r->tanggal?->toDateString(),
                'jam_ke' => $r->jam_ke,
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
