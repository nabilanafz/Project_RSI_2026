<?php

require_once dirname(__DIR__, 2) . '/app/Services/PendaftaranLamaranService.php';

use PHPUnit\Framework\TestCase;

/**
 * Pengujian white box UC-08 Mendaftar Pada Lowongan.
 * Target: PendaftaranLamaranService::daftar()  (V(G) = 5 menurut UC-08).
 *
 * WB-01 s.d. WB-05 memetakan 5 basis path.
 */
final class PendaftaranLamaranServiceTest extends TestCase
{
    // Catatan: sebagian dependensi di bawah (transaksi, draf, roadmap, notifikasi)
    // hanya diperlukan constructor service, bukan bagian alur UC-08.
    private function buatService(array $opsi, array &$panggilan): PendaftaranLamaranService
    {
        $panggilan = [
            'cek' => 0,
            'transaksi' => 0,
            'kunci' => 0,
            'simpan' => 0,
            'notifikasi' => 0,
            'rollback' => 0,
            'dataSimpan' => null,
        ];

        $hasilCek = $opsi['cekHasil'] ?? [false, false];

        return new PendaftaranLamaranService([
            'cekSudahMelamar' => function () use (&$panggilan, $hasilCek) {
                $index = $panggilan['cek']++;
                return $hasilCek[min($index, count($hasilCek) - 1)];
            },
            'unggahanSementara' => function () use ($opsi) {
                return $opsi['unggahan'] ?? [
                    'dokumenPersyaratan' => ['CV' => 1],
                    'portofolio' => 'https://example.com/portfolio',
                    'suratPengantar' => 'Surat pengantar',
                ];
            },
            'validasiLamaran' => function () use ($opsi) {
                return $opsi['errors'] ?? [];
            },
            'transaction' => function ($callback) use (&$panggilan) {
                $panggilan['transaksi']++;
                try {
                    return $callback();
                } catch (Throwable $e) {
                    $panggilan['rollback']++;
                    throw $e;
                }
            },
            'kunciLowongan' => function () use (&$panggilan) {
                $panggilan['kunci']++;
            },
            'tersedia' => function () {
                return [
                    'idPerusahaan' => 20,
                    'namaLowongan' => 'Programmer',
                ];
            },
            'getTahap' => function () use ($opsi) {
                return $opsi['tahap'] ?? [
                    ['idTahap' => 5],
                ];
            },
            'drafLama' => function () use ($opsi) {
                return $opsi['draft'] ?? null;
            },
            'simpanLamaran' => function ($data) use (&$panggilan, $opsi) {
                $panggilan['simpan']++;
                $panggilan['dataSimpan'] = $data;
                if (!empty($opsi['simpanGagal'])) {
                    throw new RuntimeException('Penyimpanan lamaran gagal.');
                }
                return 99;
            },
            'kirimNotifikasi' => function () use (&$panggilan, $opsi) {
                $panggilan['notifikasi']++;
                if (!empty($opsi['notifikasiGagal'])) {
                    throw new RuntimeException('Notifikasi gagal.');
                }
            },
        ]);
    }

    // WB-01: Path 1 (1-2-3-13) Alt Flow 1, mahasiswa sudah pernah melamar.
    public function testWB01SudahPernahMelamar(): void
    {
        $panggilan = [];
        $service = $this->buatService(['cekHasil' => [true]], $panggilan);

        $hasil = $service->daftar(10, 20, ['CV' => 1], true);

        $this->assertSame('sudah_melamar', $hasil['status']);
        $this->assertSame(0, $panggilan['simpan']);
    }

    // WB-02: Path 2 (1-2-4-13) Pernyataan kebenaran belum dicentang (langkah 7).
    public function testWB02PernyataanBelumDicentang(): void
    {
        $panggilan = [];
        $service = $this->buatService([], $panggilan);

        $hasil = $service->daftar(10, 20, ['CV' => 1], false);

        $this->assertSame('pernyataan_belum_dicentang', $hasil['status']);
        $this->assertSame(0, $panggilan['simpan']);
    }

    // WB-03: Path 3 (1-2-4-5-6-7-13) Alt Flow 2, berkas wajib belum lengkap.
    public function testWB03ValidasiLamaranGagal(): void
    {
        $panggilan = [];
        $errors = ['CV' => 'Dokumen wajib belum lengkap'];
        $service = $this->buatService(['errors' => $errors], $panggilan);

        $hasil = $service->daftar(10, 20, ['CV' => 1], true);

        $this->assertSame('validasi_gagal', $hasil['status']);
        $this->assertSame($errors, $hasil['errors']);
        $this->assertSame(0, $panggilan['simpan']);
    }

    // WB-04: Path 4 (1-2-4-5-6-8-9-10-11-13) Main Flow, lamaran tersimpan.
    public function testWB04PendaftaranBerhasil(): void
    {
        $panggilan = [];
        $service = $this->buatService([], $panggilan);

        $hasil = $service->daftar(10, 20, ['CV' => 1], true);

        $this->assertSame('berhasil', $hasil['status']);
        $this->assertSame(99, $hasil['idLamaran']);
        $this->assertSame(1, $panggilan['simpan']);
    }

    // WB-05: Path 5 (1-2-4-5-6-8-9-10-12-13) Alt Flow 3, penyimpanan gagal.
    public function testWB05PenyimpananLamaranGagal(): void
    {
        $panggilan = [];
        $service = $this->buatService(['simpanGagal' => true], $panggilan);

        try {
            $service->daftar(10, 20, ['CV' => 1], true);
            $this->fail('Seharusnya terjadi RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertSame('Penyimpanan lamaran gagal.', $e->getMessage());
        }

        $this->assertSame(1, $panggilan['simpan']);
    }
}