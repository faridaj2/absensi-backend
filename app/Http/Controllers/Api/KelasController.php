<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreKelasRequest;
use App\Http\Resources\KelasResource;
use App\Models\Instansi;
use App\Models\Kelas;
use App\Services\SiswaApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KelasController extends Controller
{
    public function __construct(private readonly SiswaApiService $siswaApi)
    {
    }

    public function index()
    {
        return KelasResource::collection(Kelas::orderBy('tingkat')->orderBy('nama')->get());
    }

    public function store(StoreKelasRequest $request)
    {
        $kelas = Kelas::create($request->validated());

        return new KelasResource($kelas);
    }

    public function update(StoreKelasRequest $request, Kelas $kelas)
    {
        $kelas->update($request->validated());

        return new KelasResource($kelas->fresh());
    }

    public function destroy(Kelas $kelas)
    {
        $kelas->delete();

        return response()->json(['message' => 'Kelas dihapus.']);
    }

    public function sync(Request $request)
    {
        $instansi = Instansi::find($request->user()->instansi_id);

        if (! $instansi) {
            return response()->json(['message' => 'Instansi tidak ditemukan.'], 422);
        }

        $master = $this->siswaApi->daftarKelasDariAdmin();
        $jenis = $instansi->jenis_kelas_siswa === Instansi::KELAS_DINIYAH ? 'diniyah' : 'formal';
        $allGroups = collect($master[$jenis] ?? [])->filter(function ($g) {
            $key = mb_strtolower((string) ($g['key'] ?? ''));
            $label = mb_strtolower((string) ($g['instansi'] ?? ''));

            return ! str_contains($key, 'lulus') && ! str_contains($label, 'lulus');
        });

        // Diniyah terpadu: 1 akun mengakses seluruh kelas diniyah (tanpa kode_admin)
        // Formal: per unit sesuai kode_admin
        if ($instansi->jenis_kelas_siswa === Instansi::KELAS_DINIYAH && ! $instansi->kode_admin) {
            $groups = $allGroups;
        } else {
            if (! $instansi->kode_admin) {
                return response()->json([
                    'message' => 'Kode admin belum diatur di instansi. Atur dulu di menu Instansi.',
                ], 422);
            }

            $groups = $allGroups->where('key', $instansi->kode_admin);
            if ($groups->isEmpty()) {
                return response()->json([
                    'message' => "Grup '{$instansi->kode_admin}' tidak ditemukan di master {$jenis} admin.",
                ], 422);
            }
        }

        $entries = collect();
        foreach ($groups as $grup) {
            foreach ($grup['kelas'] ?? [] as $k) {
                $kode = (string) ($k['key'] ?? '').(string) ($grup['key'] ?? '');
                $label = trim((string) ($k['label'] ?? ''));
                if ($kode === '' || $label === '') {
                    continue;
                }
                if (str_contains(mb_strtolower($kode), 'lulus') || str_contains(mb_strtolower($label), 'lulus')) {
                    continue;
                }
                $nama = trim($label.' '.(string) ($grup['instansi'] ?? ''));
                $entries->push(['kode' => $kode, 'nama' => $nama]);
            }
        }

        if ($entries->isEmpty()) {
            return response()->json(['message' => 'Tidak ada kelas untuk disinkronkan dari admin.'], 200);
        }

        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($entries, $instansi, &$created, &$updated) {
            foreach ($entries as $entry) {
                $kelas = Kelas::withoutGlobalScope('instansi')
                    ->where('instansi_id', $instansi->id)
                    ->where('kode', $entry['kode'])
                    ->first();

                if ($kelas) {
                    $kelas->update(['nama' => $entry['nama']]);
                    $updated++;
                } else {
                    Kelas::create([
                        'instansi_id' => $instansi->id,
                        'nama' => $entry['nama'],
                        'kode' => $entry['kode'],
                    ]);
                    $created++;
                }
            }
        });

        return response()->json([
            'message' => "Sinkron selesai. {$created} kelas baru, {$updated} kelas diperbarui.",
            'created' => $created,
            'updated' => $updated,
        ]);
    }
}
