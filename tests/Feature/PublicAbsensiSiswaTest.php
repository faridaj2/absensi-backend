<?php

namespace Tests\Feature;

use App\Models\AbsensiSiswa;
use App\Models\GuruMapelKelas;
use App\Models\Instansi;
use App\Models\Mapel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicAbsensiSiswaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.public_api.key' => 'test-public-key', 'services.siswa_api.mock' => true]);
    }

    public function test_memisahkan_dan_memfilter_absensi_formal_dan_diniyah(): void
    {
        $formal = Instansi::create([
            'nama' => 'SMP Darussalam 2',
            'jenis' => 'SMP',
            'mode_absensi_siswa' => Instansi::MODE_PER_JAM,
            'jenis_kelas_siswa' => Instansi::KELAS_FORMAL,
            'kode_admin' => 'smp',
        ]);

        $diniyah = Instansi::create([
            'nama' => 'Madrasah Diniyah Darussalam 2',
            'jenis' => 'Diniyah',
            'mode_absensi_siswa' => Instansi::MODE_PER_JAM,
            'jenis_kelas_siswa' => Instansi::KELAS_DINIYAH,
            'kode_admin' => 'diniyah',
        ]);

        $guruFormal = User::create([
            'name' => 'Ustadz Formal',
            'email' => 'formal@test.com',
            'password' => 'password',
            'role' => User::ROLE_GURU,
            'instansi_id' => $formal->id,
        ]);

        $guruDiniyah = User::create([
            'name' => 'Ustadz Diniyah',
            'email' => 'diniyah@test.com',
            'password' => 'password',
            'role' => User::ROLE_GURU,
            'instansi_id' => $diniyah->id,
        ]);

        $mapelFormal = Mapel::create(['instansi_id' => $formal->id, 'nama_mapel' => 'Matematika']);
        $mapelDiniyah = Mapel::create(['instansi_id' => $diniyah->id, 'nama_mapel' => 'Fiqih']);

        $slotFormal = GuruMapelKelas::create([
            'instansi_id' => $formal->id,
            'mapel_id' => $mapelFormal->id,
            'guru_id' => $guruFormal->id,
            'kelas_id' => '1smp',
            'kelas_nama' => '7A SMP',
            'hari' => 1,
            'jam_ke' => 1,
        ]);

        $slotDiniyah = GuruMapelKelas::create([
            'instansi_id' => $diniyah->id,
            'mapel_id' => $mapelDiniyah->id,
            'guru_id' => $guruDiniyah->id,
            'kelas_id' => '1diniyah',
            'kelas_nama' => '1 Ula',
            'hari' => 1,
            'jam_ke' => 1,
        ]);

        $tanggal = now()->toDateString();

        AbsensiSiswa::create([
            'instansi_id' => $formal->id,
            'guru_mapel_kelas_id' => $slotFormal->id,
            'siswa_id' => '1001',
            'siswa_nama' => 'Ahmad Santri',
            'tanggal' => $tanggal,
            'jam_ke' => 1,
            'status' => AbsensiSiswa::STATUS_HADIR,
            'dicatat_oleh' => $guruFormal->id,
        ]);

        AbsensiSiswa::create([
            'instansi_id' => $diniyah->id,
            'guru_mapel_kelas_id' => $slotDiniyah->id,
            'siswa_id' => '1001',
            'siswa_nama' => 'Ahmad Santri',
            'tanggal' => $tanggal,
            'jam_ke' => 1,
            'status' => AbsensiSiswa::STATUS_IZIN,
            'dicatat_oleh' => $guruDiniyah->id,
        ]);

        // Tanpa filter jenis: return gabungan dengan breakdown formal & diniyah
        $resAll = $this->withHeaders(['X-API-Key' => 'test-public-key'])
            ->getJson("/api/public/absensi-siswa?nis=1001&dari={$tanggal}&sampai={$tanggal}");

        $resAll->assertOk()
            ->assertJsonPath('rekap.total', 2)
            ->assertJsonPath('rekap.formal.hadir', 1)
            ->assertJsonPath('rekap.diniyah.izin', 1)
            ->assertJsonPath('data.0.jenis', 'formal')
            ->assertJsonPath('data.1.jenis', 'diniyah');

        // Filter jenis=diniyah
        $resDiniyah = $this->withHeaders(['X-API-Key' => 'test-public-key'])
            ->getJson("/api/public/absensi-siswa?nis=1001&jenis=diniyah&dari={$tanggal}&sampai={$tanggal}");

        $resDiniyah->assertOk()
            ->assertJsonPath('filter.jenis', 'diniyah')
            ->assertJsonPath('rekap.total', 1)
            ->assertJsonPath('rekap.izin', 1)
            ->assertJsonPath('data.0.instansi', 'Madrasah Diniyah Darussalam 2')
            ->assertJsonPath('data.0.mapel', 'Fiqih');

        // Filter jenis=formal
        $resFormal = $this->withHeaders(['X-API-Key' => 'test-public-key'])
            ->getJson("/api/public/absensi-siswa?nis=1001&jenis=formal&dari={$tanggal}&sampai={$tanggal}");

        $resFormal->assertOk()
            ->assertJsonPath('filter.jenis', 'formal')
            ->assertJsonPath('rekap.total', 1)
            ->assertJsonPath('rekap.hadir', 1)
            ->assertJsonPath('data.0.instansi', 'SMP Darussalam 2');
    }
}
