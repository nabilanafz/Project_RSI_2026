<?php

final class PendaftaranLamaranService
{
    private array $dep;

    public function __construct(array $dependencies)
    {
        $required = [
            'cekSudahMelamar',
            'unggahanSementara',
            'validasiLamaran',
            'transaction',
            'kunciLowongan',
            'tersedia',
            'getTahap',
            'drafLama',
            'simpanLamaran',
            'kirimNotifikasi',
        ];

        foreach ($required as $name) {
            if (!isset($dependencies[$name]) || !is_callable($dependencies[$name])) {
                throw new InvalidArgumentException(
                    "Dependensi {$name} belum tersedia."
                );
            }
        }

        $this->dep = $dependencies;
    }

    public function daftar(
        int $idMahasiswa,
        int $idLowongan,
        array $dokumen,
        bool $pernyataanKebenaran
    ): array {
        // UC-08 Alt Flow 1: mahasiswa sudah pernah melamar.
        if (($this->dep['cekSudahMelamar'])($idMahasiswa, $idLowongan)) {
            return ['status' => 'sudah_melamar'];
        }

        // UC-08 langkah 7: pernyataan kebenaran harus dicentang.
        if (!$pernyataanKebenaran) {
            return ['status' => 'pernyataan_belum_dicentang'];
        }

        $state = ($this->dep['unggahanSementara'])($idLowongan);

        if ($dokumen !== $state['dokumenPersyaratan']) {
            throw new DomainException(
                'Gunakan dokumen yang diunggah pada formulir lamaran ini.'
            );
        }

        // UC-08 Alt Flow 2: berkas wajib belum lengkap.
        $errors = ($this->dep['validasiLamaran'])(
            $idMahasiswa,
            $idLowongan,
            $dokumen
        );

        if ($errors) {
            return [
                'status' => 'validasi_gagal',
                'errors' => $errors,
            ];
        }

        // UC-08 Main Flow langkah 9 dan Alt Flow 3 (penyimpanan gagal
        // melempar exception dan membatalkan transaksi).
        $id = ($this->dep['transaction'])(function () use (
            $idMahasiswa,
            $idLowongan,
            $dokumen
        ) {
            ($this->dep['kunciLowongan'])($idLowongan);

            $lowongan = ($this->dep['tersedia'])($idLowongan);

            if (($this->dep['cekSudahMelamar'])($idMahasiswa, $idLowongan)) {
                throw new DomainException(
                    'Anda sudah mendaftar pada lowongan ini.'
                );
            }

            $state = ($this->dep['unggahanSementara'])($idLowongan);
            $tahap = ($this->dep['getTahap'])($idLowongan);

            if (!$tahap) {
                throw new DomainException(
                    'Roadmap seleksi belum tersedia.'
                );
            }

            $data = [
                'portofolio' => $state['portofolio'],
                'suratPengantar' => $state['suratPengantar'],
            ];

            $legacy = ($this->dep['drafLama'])(
                $idMahasiswa,
                $idLowongan
            );

            if ($legacy) {
                $data['idLamaran'] = (int) $legacy;
            }

            $data = array_replace($data, [
                'idMahasiswa' => $idMahasiswa,
                'idLowongan' => $idLowongan,
                'dokumenPersyaratan' => $dokumen,
                'statusLamaran' => 'Lamaran Terkirim',
                'tanggalMelamar' => date('Y-m-d H:i:s'),
                'idTahapSaatIni' => $tahap[0]['idTahap'],
            ]);

            $idLamaran = ($this->dep['simpanLamaran'])($data);

            ($this->dep['kirimNotifikasi'])(
                $idLamaran,
                $idMahasiswa,
                $lowongan
            );

            return $idLamaran;
        });

        return [
            'status' => 'berhasil',
            'idLamaran' => $id,
        ];
    }
}