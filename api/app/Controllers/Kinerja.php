<?php

namespace App\Controllers;

use App\Models\MKinerja;

class Kinerja extends BaseController
{
    protected $mKinerja;

    public function __construct()
    {
        $this->mKinerja = new MKinerja();
    }

    private function getRequestData(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && !empty($json)) {
            return $json;
        }
        $post = $this->request->getPost();
        return is_array($post) ? $post : [];
    }

    private function clampPagination(): array
    {
        $limit = max(1, min(1000, (int) ($this->request->getGet('limit') ?? 50)));
        $offset = max(0, (int) ($this->request->getGet('offset') ?? 0));
        return [$limit, $offset];
    }

    /**
     * Master data for filters & modal selects
     * GET /api/kinerja/master
     */
    public function getMaster()
    {
        try {
            $bagian = $this->mKinerja->getBagianList();
            $satuan = $this->mKinerja->getMasterSatuan();
            $perilaku = $this->mKinerja->getMasterPerilaku();
            $standar = $this->mKinerja->getMasterStandarPenilaian();

            return sendResponse(200, [
                'bagian'            => $bagian,
                'instansi'          => $this->mKinerja->getInstansiList(),
                'jabatan'           => $this->mKinerja->getJabatanList(),
                'satuan_output'     => $satuan['output'],
                'satuan_waktu'      => $satuan['waktu'],
                'master_perilaku'   => $perilaku,
                'standar_penilaian' => $standar
            ]);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * Overview stats summary
     * GET /api/kinerja/summary
     */
    public function summary()
    {
        try {
            $stats = $this->mKinerja->getKinerjaSummary();
            return sendResponse(200, $stats);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * 1. PROGRAM KERJA
     * GET /api/kinerja/program-kerja
     */
    public function programKerja()
    {
        try {
            $filters = [
                'kd_bagian' => $this->request->getGet('kd_bagian') ?? $this->request->getGet('bagian'),
                'search'    => $this->request->getGet('search')
            ];
            [$limit, $offset] = $this->clampPagination();

            $result = $this->mKinerja->getProgramKerja($filters, $limit, $offset);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    public function saveProgramKerja()
    {
        try {
            $data = $this->getRequestData();
            $desc = trim((string) ($data['DESC_KGT'] ?? ''));
            if ($desc === '') {
                return sendResponse(400, null, 'Uraian program kerja / kegiatan wajib diisi');
            }
            $data['DESC_KGT'] = $desc;

            $id = $this->mKinerja->saveProgramKerja($data);
            if ($id <= 0) {
                return sendResponse(404, null, 'Program kerja tidak ditemukan');
            }
            return sendResponse(200, ['id' => $id], 'Program kerja berhasil disimpan');
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    public function deleteProgramKerja()
    {
        try {
            $data = $this->getRequestData();
            $id = (int) ($data['ID_KGT'] ?? $data['id_kgt'] ?? $data['id'] ?? 0);
            if ($id <= 0) {
                return sendResponse(400, null, 'ID kegiatan tidak valid');
            }

            if (!$this->mKinerja->deleteProgramKerja($id)) {
                return sendResponse(404, null, 'Program kerja tidak ditemukan');
            }
            return sendResponse(200, null, 'Program kerja berhasil dihapus');
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * 2. TARGET SKP
     * GET /api/kinerja/target-skp
     */
    public function targetSkp()
    {
        try {
            $filters = [
                'tahun'      => $this->request->getGet('tahun'),
                'status'     => $this->request->getGet('status'),
                'id_pegawai' => $this->request->getGet('id_pegawai'),
                'kd_bagian'  => $this->request->getGet('kd_bagian') ?? $this->request->getGet('bagian'),
                'search'     => $this->request->getGet('search')
            ];
            [$limit, $offset] = $this->clampPagination();

            $result = $this->mKinerja->getTargetSkp($filters, $limit, $offset);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    public function saveTargetSkp()
    {
        try {
            $data = $this->getRequestData();
            $uraian = trim((string) ($data['uraian'] ?? ''));
            if ($uraian === '') {
                return sendResponse(400, null, 'Uraian target SKP wajib diisi');
            }
            $data['uraian'] = $uraian;

            $id = $this->mKinerja->saveTargetSkp($data);
            if ($id <= 0) {
                return sendResponse(404, null, 'Target SKP tidak ditemukan');
            }
            return sendResponse(200, ['id' => $id], 'Target SKP berhasil disimpan');
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    public function deleteTargetSkp()
    {
        try {
            $data = $this->getRequestData();
            $id = (int) ($data['id_targetskp'] ?? $data['id'] ?? 0);
            if ($id <= 0) {
                return sendResponse(400, null, 'ID target SKP tidak valid');
            }

            $res = $this->mKinerja->deleteTargetSkp($id);
            if ($res === 'not_found') {
                return sendResponse(404, null, 'Target SKP tidak ditemukan');
            }
            if ($res === 'approved') {
                return sendResponse(422, null, 'Target SKP yang sudah disetujui tidak dapat dihapus');
            }
            return sendResponse(200, null, 'Target SKP berhasil dihapus');
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    public function approveTargetSkp()
    {
        try {
            $data = $this->getRequestData();
            $requestedIds = $data['ids'] ?? ($data['id_targetskp'] ?? []);
            if (is_string($requestedIds)) {
                $decodedIds = json_decode($requestedIds, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decodedIds)) {
                    $requestedIds = $decodedIds;
                }
            }
            $requestedIds = is_array($requestedIds) ? $requestedIds : [$requestedIds];
            $status = (string) ($data['status'] ?? '1');
            $catatan = $data['catatan'] ?? null;
            $ids = [];

            foreach ($requestedIds as $requestedId) {
                $id = filter_var($requestedId, FILTER_VALIDATE_INT);
                if ($id === false || $id <= 0) {
                    return sendResponse(400, null, 'ID target SKP tidak valid');
                }
                $ids[] = $id;
            }

            if (empty($ids)) {
                return sendResponse(400, null, 'ID target SKP tidak valid');
            }

            if (!in_array($status, ['1', '2'], true)) {
                return sendResponse(400, null, 'Status approval tidak valid');
            }

            $affected = $this->mKinerja->approveTargetSkp(array_values(array_unique($ids)), $status, $catatan);
            if ($affected === false) {
                return sendResponse(500, null, 'Gagal memperbarui status target SKP');
            }
            if ((int) $affected === 0) {
                return sendResponse(422, null, 'Target SKP tidak ditemukan atau status sudah diproses');
            }

            $msg = ($status === '1') ? 'Target SKP berhasil disetujui' : 'Target SKP ditolak';
            return sendResponse(200, null, $msg);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * 3. AKTIFITAS (LOGBOOK)
     * GET /api/kinerja/aktifitas
     */
    public function aktifitas()
    {
        try {
            $filters = [
                'bulan'      => $this->request->getGet('bulan'),
                'tahun'      => $this->request->getGet('tahun'),
                'tgl_mulai'  => $this->request->getGet('tgl_mulai'),
                'tgl_sampai' => $this->request->getGet('tgl_sampai') ?? $this->request->getGet('tgl_selesai'),
                'kd_bagian'  => $this->request->getGet('kd_bagian') ?? $this->request->getGet('bagian'),
                'status'     => $this->request->getGet('status'),
                'id_pegawai' => $this->request->getGet('id_pegawai'),
                'search'     => $this->request->getGet('search')
            ];
            [$limit, $offset] = $this->clampPagination();

            $result = $this->mKinerja->getAktifitas($filters, $limit, $offset);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    public function saveAktifitas()
    {
        try {
            $data = $this->getRequestData();
            $aktifitas = trim((string) ($data['aktifitas'] ?? ''));
            if ($aktifitas === '') {
                return sendResponse(400, null, 'Uraian aktifitas harian wajib diisi');
            }
            $data['aktifitas'] = $aktifitas;

            $jamMulai = trim((string) ($data['jam_mulai'] ?? ''));
            $jamSelesai = trim((string) ($data['jam_selesai'] ?? ''));
            if ($jamMulai !== '' && $jamSelesai !== '') {
                $t1 = strtotime($jamMulai);
                $t2 = strtotime($jamSelesai);
                if ($t1 !== false && $t2 !== false && $t2 <= $t1) {
                    return sendResponse(422, null, 'Jam selesai harus lebih besar dari jam mulai');
                }
            }

            $id = $this->mKinerja->saveAktifitas($data);
            if ($id <= 0) {
                return sendResponse(404, null, 'Aktifitas tidak ditemukan');
            }
            return sendResponse(200, ['id' => $id], 'Aktifitas harian berhasil dicatat');
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    public function approveAktifitas()
    {
        try {
            $data = $this->getRequestData();
            $id = (int) ($data['id_aktifitas'] ?? 0);
            $status = (string) ($data['status'] ?? '1');
            $catatan = $data['catatan'] ?? null;

            if ($id <= 0) {
                return sendResponse(400, null, 'ID aktifitas tidak valid');
            }

            if (!in_array($status, ['1', '2'], true)) {
                return sendResponse(400, null, 'Status approval tidak valid');
            }

            $res = $this->mKinerja->approveAktifitas($id, $status, $catatan);
            if ($res === 'not_found') {
                return sendResponse(404, null, 'Data aktifitas tidak ditemukan');
            }
            if ($res === 'already_processed') {
                return sendResponse(422, null, 'Aktifitas sudah diproses sebelumnya');
            }
            $msg = ($status === '1') ? 'Aktifitas berhasil disetujui' : 'Aktifitas ditolak';
            return sendResponse(200, null, $msg);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * 3B. LAPORAN AKTIFITAS & CETAK
     * GET /api/kinerja/laporan-aktifitas
     */
    public function laporanAktifitas()
    {
        try {
            $filters = [
                'tahun'      => $this->request->getGet('tahun'),
                'bulan'      => $this->request->getGet('bulan'),
                'id_pegawai' => $this->request->getGet('id_pegawai')
            ];

            $result = $this->mKinerja->getLaporanAktifitas($filters);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * GET/POST /api/kinerja/laporan-aktifitas/cetak
     */
    public function laporanAktifitasCetak()
    {
        try {
            helper(['printing']);

            $tahun = trim((string) ($this->request->getVar('tahun') ?? ''));
            $bulan = trim((string) ($this->request->getVar('bulan') ?? ''));
            $idPegawai = trim((string) ($this->request->getVar('id_pegawai') ?? ''));

            $data = $this->mKinerja->getLaporanAktifitas([
                'tahun'      => $tahun,
                'bulan'      => $bulan,
                'id_pegawai' => $idPegawai,
            ]);

            $penilai = $data['penilai'] ?? [];
            $pegawai = $data['pegawai'] ?? [];
            $rows = $data['data'] ?? [];
            $totalDurasi = (int) ($data['total_durasi'] ?? 0);

            $identitasMap = [
                ['1', 'Nama', $penilai['nama'] ?? '-', '1', 'Nama', $pegawai['nama'] ?? '-'],
                ['2', 'NIP', $penilai['nip'] ?? '-', '2', 'NIP', $pegawai['nip'] ?? '-'],
                ['3', 'Pangkat / Gol. Ruang', $penilai['pangkat_gol'] ?? '-', '3', 'Pangkat / Gol. Ruang', $pegawai['pangkat_gol'] ?? '-'],
                ['4', 'Jabatan', $penilai['jabatan'] ?? '-', '4', 'Jabatan', $pegawai['jabatan'] ?? '-'],
                ['5', 'Unit Kerja', $penilai['unit_kerja'] ?? '-', '5', 'Unit Kerja', $pegawai['unit_kerja'] ?? '-'],
            ];

            $identitasRowsHtml = '';
            foreach ($identitasMap as $item) {
                $identitasRowsHtml .= '<tr>'
                    . '<td class="c">' . $item[0] . '.</td>'
                    . '<td style="width:135px;">' . htmlspecialchars($item[1]) . '</td>'
                    . '<td>' . htmlspecialchars((string) $item[2]) . '</td>'
                    . '<td class="c">' . $item[3] . '.</td>'
                    . '<td style="width:135px;">' . htmlspecialchars($item[4]) . '</td>'
                    . '<td>' . htmlspecialchars((string) $item[5]) . '</td>'
                    . '</tr>';
            }

            $rowsHtml = '';
            $no = 1;
            foreach ($rows as $r) {
                $tglRaw = (string) ($r['tgl_aktifitas'] ?? '');
                $tglFormatted = ($tglRaw !== '' && !str_starts_with($tglRaw, '0000') && strtotime($tglRaw))
                    ? date('d-m-Y', strtotime($tglRaw))
                    : '-';

                $satuan = trim((string) ($r['aktifitas_output_satuan'] ?? ''));
                if ($satuan === '0' || strtolower($satuan) === 'null') $satuan = '';
                $output = trim((string) ($r['aktifitas_output'] ?? '') . ($satuan !== '' ? ' ' . $satuan : ''));

                $jamMulai = $this->formatJamLaporan((string) ($r['jam_mulai'] ?? ''));
                $jamSelesai = $this->formatJamLaporan((string) ($r['jam_selesai'] ?? ''));
                $durasi = (int) ($r['durasi_menit'] ?? 0);

                $aktText = htmlspecialchars(trim((string) ($r['aktifitas'] ?? '-')));
                if ($idPegawai === '' && !empty($r['nama_pegawai'])) {
                    $aktText .= '<div style="font-size:8pt;color:#475569;">' . htmlspecialchars((string) $r['nama_pegawai']) . '</div>';
                }

                $rowsHtml .= '<tr>'
                    . '<td class="c">' . $no++ . '.</td>'
                    . '<td class="c">' . htmlspecialchars($tglFormatted) . '</td>'
                    . '<td>' . $aktText . '</td>'
                    . '<td class="c">' . htmlspecialchars($output !== '' ? $output : '-') . '</td>'
                    . '<td class="c">' . htmlspecialchars($jamMulai) . '</td>'
                    . '<td class="c">' . htmlspecialchars($jamSelesai) . '</td>'
                    . '<td class="c">' . $durasi . '</td>'
                    . '</tr>';
            }

            if ($rowsHtml === '') {
                $rowsHtml = '<tr><td colspan="7" class="c" style="padding:14px;font-style:italic;">Tidak ada data aktifitas pada periode ini.</td></tr>';
            }

            $totalRowHtml = '<tr class="total-row">'
                . '<td colspan="6" class="r">Total Durasi</td>'
                . '<td class="c">' . $totalDurasi . ' Menit</td>'
                . '</tr>';

            $bulanInt = (int) $bulan;
            $tahunValid = preg_match('/^\d{4}$/', $tahun) ? (int) $tahun : 0;
            if ($bulanInt >= 1 && $bulanInt <= 12 && $tahunValid > 0) {
                $periodeLabel = 'PERIODE : ' . strtoupper($this->namaBulanKinerja($bulanInt)) . ' ' . $tahunValid;
            } elseif ($tahunValid > 0) {
                $periodeLabel = 'TAHUN : ' . $tahunValid;
            } elseif ($bulanInt >= 1 && $bulanInt <= 12) {
                $periodeLabel = 'BULAN : ' . strtoupper($this->namaBulanKinerja($bulanInt));
            } else {
                $periodeLabel = 'SEMUA PERIODE';
            }

            $namaRsPemerintah = env('app.nama_rs_pemerintah') ?: 'PEMERINTAH KABUPATEN PULAU TALIABU';
            $namaRs = env('app.nama_rs') ?: 'RSUD BOBONG';
            $alamatRs = env('app.alamat_rs') ?: 'Jl. Lintas Selatan / Jl. H. M. Taher Mus, Desa Ratahaya, Kecamatan Taliabu Barat, Kabupaten Pulau Taliabu, Maluku Utara';
            $telpRs = env('app.telp_rs') ?: '(0929) 21100';
            $kotaRs = env('app.kota_rs') ?: 'Maba';

            $logoPath = ROOTPATH . 'assets/logo_bobong.png';
            $logoRs = file_exists($logoPath)
                ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
                : (env('app.logo_rs') ?: '');

            $tags = [
                '{nama_rs_pemerintah}', '{nama_rs}', '{alamat_rs}', '{telp_rs}', '{logo_rs}',
                '{periode_label}', '{identitas_rows}', '{table_rows}', '{total_row}',
                '{kota_cetak}', '{tanggal_cetak}',
                '{penilai_nama}', '{penilai_nip}', '{pegawai_nama}', '{pegawai_nip}'
            ];
            $inputData = [
                $namaRsPemerintah, $namaRs, $alamatRs, $telpRs, $logoRs,
                $periodeLabel, $identitasRowsHtml, $rowsHtml, $totalRowHtml,
                $kotaRs, tgl_indo(date('Y-m-d')),
                htmlspecialchars((string) ($penilai['nama'] ?? '-'), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($penilai['nip'] ?? '-'), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($pegawai['nama'] ?? '-'), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($pegawai['nip'] ?? '-'), ENT_QUOTES, 'UTF-8')
            ];

            $outputName = 'laporan_aktifitas_' . preg_replace('/[^A-Za-z0-9]+/', '_', $idPegawai !== '' ? $idPegawai : 'semua') . '_' . date('Ymd_His');
            $printed = printing('ekinerja/cetak_laporan_aktifitas', $tags, $inputData, $outputName, 'pdf', 'portrait', 'html', 'A4');

            return $this->ekinerjaPrintResponse($printed);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    private function formatJamLaporan(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '' || str_starts_with($raw, '0000')) return '-';
        if (str_contains($raw, ' ')) {
            $timePart = explode(' ', $raw)[1];
        } elseif (str_contains($raw, 'T')) {
            $timePart = explode('T', $raw)[1];
        } else {
            $timePart = $raw;
        }
        $timePart = trim($timePart);
        if ($timePart === '') return '-';
        return substr($timePart, 0, 5);
    }

    /**
     * 4. REALISASI SKP
     * GET /api/kinerja/realisasi-skp
     */
    public function realisasiSkp()
    {
        try {
            $filters = [
                'tahun'      => $this->request->getGet('tahun'),
                'kd_bagian'  => $this->request->getGet('kd_bagian') ?? $this->request->getGet('bagian'),
                'status'     => $this->request->getGet('status'),
                'id_pegawai' => $this->request->getGet('id_pegawai'),
                'search'     => $this->request->getGet('search')
            ];
            [$limit, $offset] = $this->clampPagination();

            $result = $this->mKinerja->getRealisasiSkp($filters, $limit, $offset);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    public function saveRealisasiSkp()
    {
        try {
            $data = $this->getRequestData();

            // Batch mode: inline "Proses" from the Tugas Pokok table.
            $rows = $data['rows'] ?? null;
            if ($rows !== null) {
                if (is_string($rows)) {
                    $decoded = json_decode($rows, true);
                    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                        return sendResponse(400, null, 'Format data rows tidak valid');
                    }
                    $rows = $decoded;
                }
                if (is_array($rows)) {
                    $updated = $this->mKinerja->saveRealisasiSkpBatch($rows);
                    return sendResponse(200, ['updated' => $updated], 'Realisasi SKP berhasil diproses');
                }
            }

            if (empty($data['id_target'])) {
                return sendResponse(400, null, 'Target SKP rujukan wajib dipilih');
            }

            $id = $this->mKinerja->saveRealisasiSkp($data);
            if ($id <= 0) {
                return sendResponse(404, null, 'Data realisasi SKP tidak ditemukan');
            }
            return sendResponse(200, ['id' => $id], 'Realisasi SKP berhasil disimpan');
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    public function approveRealisasiSkp()
    {
        try {
            $data = $this->getRequestData();
            $requestedIds = $data['ids'] ?? ($data['id_realisasiskp'] ?? []);
            if (is_string($requestedIds)) {
                $decodedIds = json_decode($requestedIds, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decodedIds)) {
                    $requestedIds = $decodedIds;
                }
            }
            $requestedIds = is_array($requestedIds) ? $requestedIds : [$requestedIds];
            $status = (string) ($data['status'] ?? '1');
            $ids = [];

            foreach ($requestedIds as $requestedId) {
                $id = filter_var($requestedId, FILTER_VALIDATE_INT);
                if ($id === false || $id <= 0) {
                    return sendResponse(400, null, 'ID realisasi SKP tidak valid');
                }
                $ids[] = $id;
            }

            if (empty($ids)) {
                return sendResponse(400, null, 'ID realisasi SKP tidak valid');
            }

            if (!in_array($status, ['1', '2'], true)) {
                return sendResponse(400, null, 'Status approval tidak valid');
            }

            $affected = $this->mKinerja->approveRealisasiSkp(array_values(array_unique($ids)), $status);
            if ($affected === false) {
                return sendResponse(500, null, 'Gagal memperbarui status realisasi SKP');
            }
            if ((int) $affected === 0) {
                return sendResponse(422, null, 'Realisasi SKP tidak ditemukan atau status sudah diproses');
            }

            $msg = ($status === '1') ? 'Realisasi SKP berhasil dikonfirmasi' : 'Realisasi SKP berhasil dibatalkan';
            return sendResponse(200, null, $msg);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * 4B. LAPORAN SKP & CETAK
     * GET /api/kinerja/laporan-skp
     */
    public function laporanSkp()
    {
        try {
            $filters = [
                'tahun'      => $this->request->getGet('tahun'),
                'id_pegawai' => $this->request->getGet('id_pegawai')
            ];

            $result = $this->mKinerja->getLaporanSkp($filters);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * GET/POST /api/kinerja/laporan-skp/cetak
     */
    public function laporanSkpCetak()
    {
        try {
            helper(['printing']);

            $tahun = trim((string) ($this->request->getVar('tahun') ?? ''));
            $idPegawai = trim((string) ($this->request->getVar('id_pegawai') ?? ''));

            $data = $this->mKinerja->getLaporanSkp([
                'tahun'      => $tahun,
                'id_pegawai' => $idPegawai,
            ]);

            $penilai = $data['penilai'] ?? [];
            $pegawai = $data['pegawai'] ?? [];
            $rows = $data['data'] ?? [];
            $total = (int) ($data['total'] ?? 0);
            $nilaiCapaian = (float) ($data['nilai_capaian_skp'] ?? 0);
            $predikat = (string) ($data['predikat'] ?? '-');

            $identitasHtml = '<div class="identitas-grid">'
                . '<div class="identitas-box">'
                . '<h4>I. Pejabat Penilai</h4>'
                . '<div class="identitas-row"><span>Nama</span><b>' . htmlspecialchars((string) ($penilai['nama'] ?? '-')) . '</b></div>'
                . '<div class="identitas-row"><span>NIP</span><b>' . htmlspecialchars((string) ($penilai['nip'] ?? '-')) . '</b></div>'
                . '<div class="identitas-row"><span>Jabatan</span><b>' . htmlspecialchars((string) ($penilai['jabatan'] ?? '-')) . '</b></div>'
                . '<div class="identitas-row"><span>Unit Kerja</span><b>' . htmlspecialchars((string) ($penilai['unit_kerja'] ?? '-')) . '</b></div>'
                . '</div>'
                . '<div class="identitas-box">'
                . '<h4>II. Pegawai Yang Dinilai</h4>'
                . '<div class="identitas-row"><span>Nama</span><b>' . htmlspecialchars((string) ($pegawai['nama'] ?? '-')) . '</b></div>'
                . '<div class="identitas-row"><span>NIP</span><b>' . htmlspecialchars((string) ($pegawai['nip'] ?? '-')) . '</b></div>'
                . '<div class="identitas-row"><span>Jabatan</span><b>' . htmlspecialchars((string) ($pegawai['jabatan'] ?? '-')) . '</b></div>'
                . '<div class="identitas-row"><span>Unit Kerja</span><b>' . htmlspecialchars((string) ($pegawai['unit_kerja'] ?? '-')) . '</b></div>'
                . '</div>'
                . '</div>';

            $cleanUnit = static function ($v): string {
                $s = trim((string) ($v ?? ''));
                return ($s === '' || $s === '0' || strtolower($s) === 'null') ? '' : $s;
            };

            $rowsHtml = '';
            $no = 1;
            foreach ($rows as $r) {
                $unitOut = $cleanUnit($r['target_output_satuan'] ?? '') ?: $cleanUnit($r['output_satuan'] ?? '');
                $unitWkt = $cleanUnit($r['target_waktu_satuan'] ?? '') ?: $cleanUnit($r['waktu_satuan'] ?? '');

                $tgtOut = trim((string) ($r['target_output'] ?? 0) . ($unitOut !== '' ? ' ' . $unitOut : ''));
                $relOut = trim((string) ($r['realisasi_output'] ?? 0) . ($unitOut !== '' ? ' ' . $unitOut : ''));
                $tgtWkt = trim((string) ($r['target_waktu'] ?? 0) . ($unitWkt !== '' ? ' ' . $unitWkt : ''));
                $relWkt = trim((string) ($r['realisasi_waktu'] ?? 0) . ($unitWkt !== '' ? ' ' . $unitWkt : ''));

                $tgtBiaya = number_format((float) ($r['target_biaya'] ?? 0), 0, ',', '.');
                $relBiaya = number_format((float) ($r['realisasi_biaya'] ?? 0), 0, ',', '.');
                $perhitungan = number_format((float) ($r['penghitungan'] ?? 0), 2, '.', '');
                $capaian = number_format((float) ($r['capaian_skp'] ?? 0), 2, '.', '');

                $kegiatanText = htmlspecialchars(trim((string) ($r['nama_target_skp'] ?? '-')) ?: '-');
                if ($idPegawai === '' && !empty($r['nama_pegawai'])) {
                    $kegiatanText .= '<div style="font-size:7.5pt;color:#475569;">' . htmlspecialchars((string) $r['nama_pegawai']) . '</div>';
                }

                $rowsHtml .= '<tr>'
                    . '<td class="c">' . $no++ . '.</td>'
                    . '<td>' . $kegiatanText . '</td>'
                    . '<td class="c">' . htmlspecialchars((string) ($r['target_ak'] ?? 0)) . '</td>'
                    . '<td class="c">' . htmlspecialchars($tgtOut) . '</td>'
                    . '<td class="c">' . htmlspecialchars((string) ($r['target_mutu'] ?? 0)) . '</td>'
                    . '<td class="c">' . htmlspecialchars($tgtWkt) . '</td>'
                    . '<td class="r">' . htmlspecialchars($tgtBiaya) . '</td>'
                    . '<td class="c">' . htmlspecialchars((string) ($r['realisasi_ak'] ?? 0)) . '</td>'
                    . '<td class="c">' . htmlspecialchars($relOut) . '</td>'
                    . '<td class="c">' . htmlspecialchars((string) ($r['realisasi_mutu'] ?? 0)) . '</td>'
                    . '<td class="c">' . htmlspecialchars($relWkt) . '</td>'
                    . '<td class="r">' . htmlspecialchars($relBiaya) . '</td>'
                    . '<td class="c">' . htmlspecialchars($perhitungan) . '</td>'
                    . '<td class="c">' . htmlspecialchars($capaian) . '</td>'
                    . '</tr>';
            }

            if ($rowsHtml === '') {
                $rowsHtml = '<tr><td colspan="14" class="c" style="padding:14px;font-style:italic;">Tidak ada data realisasi SKP pada periode ini.</td></tr>';
            }

            $capaianDisplay = number_format($nilaiCapaian, 2, '.', '');
            if ($total > 0 && $predikat !== '-') {
                $capaianDisplay .= ' (' . htmlspecialchars($predikat) . ')';
            }
            $totalRowHtml = '<tr class="total-row">'
                . '<td colspan="13" class="c">NILAI CAPAIAN SKP</td>'
                . '<td class="c">' . $capaianDisplay . '</td>'
                . '</tr>';

            $periodeLabel = preg_match('/^\d{4}$/', $tahun) ? ('TAHUN : ' . (int) $tahun) : 'SEMUA TAHUN';

            $namaRsPemerintah = env('app.nama_rs_pemerintah') ?: 'PEMERINTAH KABUPATEN PULAU TALIABU';
            $namaRs = env('app.nama_rs') ?: 'RSUD BOBONG';
            $alamatRs = env('app.alamat_rs') ?: 'Jl. Lintas Selatan / Jl. H. M. Taher Mus, Desa Ratahaya, Kecamatan Taliabu Barat, Kabupaten Pulau Taliabu, Maluku Utara';
            $telpRs = env('app.telp_rs') ?: '(0929) 21100';
            $kotaRs = env('app.kota_rs') ?: 'Maba';

            $logoPath = ROOTPATH . 'assets/logo_bobong.png';
            $logoRs = file_exists($logoPath)
                ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
                : (env('app.logo_rs') ?: '');

            $tags = [
                '{nama_rs_pemerintah}', '{nama_rs}', '{alamat_rs}', '{telp_rs}', '{logo_rs}',
                '{periode_label}', '{identitas_html}', '{table_rows}', '{total_row}',
                '{kota_cetak}', '{tanggal_cetak}',
                '{penilai_nama}', '{penilai_nip}', '{pegawai_nama}', '{pegawai_nip}'
            ];
            $inputData = [
                $namaRsPemerintah, $namaRs, $alamatRs, $telpRs, $logoRs,
                $periodeLabel, $identitasHtml, $rowsHtml, $totalRowHtml,
                $kotaRs, tgl_indo(date('Y-m-d')),
                htmlspecialchars((string) ($penilai['nama'] ?? '-'), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($penilai['nip'] ?? '-'), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($pegawai['nama'] ?? '-'), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) ($pegawai['nip'] ?? '-'), ENT_QUOTES, 'UTF-8')
            ];

            $outputName = 'laporan_skp_' . preg_replace('/[^A-Za-z0-9]+/', '_', $idPegawai !== '' ? $idPegawai : 'semua') . '_' . date('Ymd_His');
            $printed = printing('ekinerja/cetak_laporan_skp', $tags, $inputData, $outputName, 'pdf', 'landscape', 'html', 'A4');

            return $this->ekinerjaPrintResponse($printed);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * 4c. LAPORAN BUKU TANAH (PROFIL)
     * GET /api/kinerja/laporan-buku-tanah
     */
    public function laporanBukuTanah()
    {
        try {
            $data = $this->mKinerja->getLaporanBukuTanah();
            return sendResponse(200, $data);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * Export Excel Laporan Buku Tanah (Profil)
     * GET/POST /api/kinerja/laporan-buku-tanah/excel
     */
    public function laporanBukuTanahExcel()
    {
        try {
            $data = $this->mKinerja->getLaporanBukuTanah();
            $hakList = $data['hak_list'] ?? [];
            $rows = $data['rows'] ?? [];
            $totals = $data['totals'] ?? [];
            $keterangan = $data['keterangan'] ?? [
                ['kode' => 'A', 'label' => 'Aktif'],
                ['kode' => 'M', 'label' => 'Mati'],
                ['kode' => 'L', 'label' => 'Luas'],
                ['kode' => 'N', 'label' => 'Nilai'],
            ];

            $fmtNum = static function ($val): string {
                $num = (float) ($val ?? 0);
                if (fmod($num, 1.0) === 0.0) {
                    return (string) (int) round($num);
                }
                return number_format($num, 2, '.', '');
            };

            $headHtml = '';
            if (empty($hakList)) {
                $headHtml = '<tr><th style="width:140px;text-align:center;">Tahun</th></tr>';
            } else {
                $row1 = '<th rowspan="2" style="width:110px;text-align:center;vertical-align:middle;">Tahun</th>';
                $row2 = '';
                foreach ($hakList as $hak) {
                    $jenisHak = htmlspecialchars((string) ($hak['jenis_hak'] ?? '-'), ENT_QUOTES, 'UTF-8');
                    $row1 .= '<th colspan="4" style="text-align:center;">' . $jenisHak . '</th>';
                    $row2 .= '<th>A</th><th>M</th><th>L</th><th>N</th>';
                }
                $headHtml = '<tr>' . $row1 . '</tr><tr>' . $row2 . '</tr>';
            }

            $bodyHtml = '';
            foreach ($rows as $row) {
                $tahun = (int) ($row['tahun'] ?? 0);
                $bodyHtml .= '<tr><td style="text-align:left;mso-number-format:\'0\';">' . $tahun . '</td>';
                foreach (($row['cells'] ?? []) as $cell) {
                    $bodyHtml .= '<td class="num">' . (int) ($cell['aktif'] ?? 0) . '</td>'
                        . '<td class="num">' . (int) ($cell['mati'] ?? 0) . '</td>'
                        . '<td class="num">' . htmlspecialchars($fmtNum($cell['luas'] ?? 0), ENT_QUOTES, 'UTF-8') . '</td>'
                        . '<td class="num">' . htmlspecialchars($fmtNum($cell['nilai'] ?? 0), ENT_QUOTES, 'UTF-8') . '</td>';
                }
                $bodyHtml .= '</tr>';
            }

            $totalHtml = '<tr class="total-row"><td style="text-align:left;"><strong>Jumlah</strong></td>';
            foreach ($totals as $tot) {
                $totalHtml .= '<td class="num"><strong>' . (int) ($tot['aktif'] ?? 0) . '</strong></td>'
                    . '<td class="num"><strong>' . (int) ($tot['mati'] ?? 0) . '</strong></td>'
                    . '<td class="num"><strong>' . htmlspecialchars($fmtNum($tot['luas'] ?? 0), ENT_QUOTES, 'UTF-8') . '</strong></td>'
                    . '<td class="num"><strong>' . htmlspecialchars($fmtNum($tot['nilai'] ?? 0), ENT_QUOTES, 'UTF-8') . '</strong></td>';
            }
            $totalHtml .= '</tr>';

            $ketHtml = '<div><strong>Keterangan :</strong></div>';
            foreach ($keterangan as $item) {
                $kode = htmlspecialchars((string) ($item['kode'] ?? ''), ENT_QUOTES, 'UTF-8');
                $label = htmlspecialchars((string) ($item['label'] ?? ''), ENT_QUOTES, 'UTF-8');
                $ketHtml .= '<div>' . $kode . ' : ' . $label . '</div>';
            }

            $filename = 'Laporan_Buku_Tanah_' . date('Ymd_His') . '.xls';
            $html = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
  <meta http-equiv="Content-Type" content="application/vnd.ms-excel; charset=utf-8">
  <!--[if gte mso 9]>
  <xml>
    <x:ExcelWorkbook>
      <x:ExcelWorksheets>
        <x:ExcelWorksheet>
          <x:Name>Laporan Buku Tanah</x:Name>
          <x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions>
        </x:ExcelWorksheet>
      </x:ExcelWorksheets>
    </x:ExcelWorkbook>
  </xml>
  <![endif]-->
  <style>
    body { font-family: Arial, sans-serif; font-size: 11pt; color: #1e293b; }
    h3 { margin: 0 0 12px 0; font-size: 13pt; }
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #cbd5e1; padding: 6px 10px; }
    th { background-color: #f8fafc; font-weight: bold; text-align: center; }
    td.num { text-align: right; mso-number-format:"#,##0.##"; }
    tr.total-row td { background-color: #f8fafc; font-weight: bold; }
    .ket { margin-top: 16px; border-left: 4px solid #cbd5e1; padding: 6px 12px; }
  </style>
</head>
<body>
  <h3>Laporan Buku Tanah</h3>
  <table border="1">
    <thead>' . $headHtml . '</thead>
    <tbody>' . $bodyHtml . $totalHtml . '</tbody>
  </table>
  <div class="ket">' . $ketHtml . '</div>
</body>
</html>';

            return $this->response
                ->setHeader('Content-Type', 'application/vnd.ms-excel; charset=utf-8')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
                ->setHeader('Cache-Control', 'max-age=0')
                ->setBody("\xEF\xBB\xBF" . $html);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * 5. PENILAIAN & EVALUASI KINERJA
     * GET /api/kinerja/penilaian
     */
    public function penilaian()
    {
        try {
            $filters = [
                'mode'       => $this->request->getGet('mode') ?? 'rekap',
                'kd_bagian'  => $this->request->getGet('kd_bagian') ?? $this->request->getGet('bagian'),
                'periode'    => $this->request->getGet('periode'),
                'id_pegawai' => $this->request->getGet('id_pegawai'),
                'search'     => $this->request->getGet('search')
            ];
            [$limit, $offset] = $this->clampPagination();

            $result = $this->mKinerja->getPenilaian($filters, $limit, $offset);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    public function detailPerilaku()
    {
        try {
            $idPegawai = trim((string) ($this->request->getGet('id_pegawai') ?? ''));
            $tahun = trim((string) ($this->request->getGet('tahun') ?? date('Y')));

            if ($idPegawai === '' || in_array(strtolower($idPegawai), ['null', 'undefined'], true)) {
                return sendResponse(200, []);
            }

            $result = $this->mKinerja->getDetailPerilaku($idPegawai, $tahun);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    public function saveDetailPerilaku()
    {
        try {
            $data = $this->getRequestData();
            $idPegawai = trim((string) ($data['id_pegawai'] ?? ''));
            if ($idPegawai === '' || in_array(strtolower($idPegawai), ['null', 'undefined'], true)) {
                return sendResponse(400, null, 'ID Pegawai wajib diisi');
            }

            $tahun = trim((string) ($data['tahun'] ?? date('Y')));
            if (!preg_match('/^\d{4}$/', $tahun)) {
                return sendResponse(400, null, 'Tahun tidak valid');
            }

            $scores = $data['perilaku_scores'] ?? [];
            if (is_string($scores)) {
                $decoded = json_decode($scores, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $scores = $decoded;
                }
            }

            if (!is_array($scores) || empty($scores)) {
                return sendResponse(400, null, 'Nilai perilaku wajib diisi');
            }

            $data['id_pegawai'] = $idPegawai;
            $data['tahun'] = $tahun;
            $data['perilaku_scores'] = $scores;

            $saved = $this->mKinerja->saveDetailPerilaku($data);
            return sendResponse(200, ['saved' => $saved], 'Nilai perilaku pegawai berhasil disimpan');
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * Master data halaman Data eKinerja
     * GET /api/kinerja/ekinerja/master
     */
    public function ekinerjaMaster()
    {
        try {
            return sendResponse(200, $this->mKinerja->getEkinerjaMaster());
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * Detail nilai eKinerja pegawai
     * GET /api/kinerja/ekinerja/data?tahun=&bulan=&id_pegawai=
     */
    public function ekinerjaData()
    {
        try {
            $tahun = trim((string) ($this->request->getGet('tahun') ?? ''));
            $bulan = trim((string) ($this->request->getGet('bulan') ?? ''));
            $idPegawai = trim((string) ($this->request->getGet('id_pegawai') ?? ''));

            if (!preg_match('/^\d{4}$/', $tahun)) {
                return sendResponse(400, null, 'Tahun wajib dipilih');
            }
            if (!preg_match('/^\d{1,2}$/', $bulan) || (int) $bulan < 1 || (int) $bulan > 12) {
                return sendResponse(400, null, 'Bulan wajib dipilih');
            }
            if ($idPegawai === '' || $idPegawai === '-' || in_array(strtolower($idPegawai), ['all', 'null', 'undefined'], true)) {
                return sendResponse(400, null, 'Pegawai wajib dipilih');
            }

            return sendResponse(200, $this->mKinerja->getEkinerjaDetail($idPegawai, (int) $bulan, (int) $tahun));
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * Pratinjau import eKinerja dari berkas
     * POST /api/kinerja/ekinerja/import
     */
    public function ekinerjaImport()
    {
        $file = $this->request->getFile('file_excel')
            ?: $this->request->getFile('file')
            ?: $this->request->getFile('ekinerja_file');

        if (!$file || !$file->isValid()) {
            if (!empty($_FILES['file_excel']['tmp_name']) && is_uploaded_file($_FILES['file_excel']['tmp_name'])) {
                $filePath = $_FILES['file_excel']['tmp_name'];
                $origName = $_FILES['file_excel']['name'];
            } elseif (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
                $filePath = $_FILES['file']['tmp_name'];
                $origName = $_FILES['file']['name'];
            } elseif (!empty($_FILES['ekinerja_file']['tmp_name']) && is_uploaded_file($_FILES['ekinerja_file']['tmp_name'])) {
                $filePath = $_FILES['ekinerja_file']['tmp_name'];
                $origName = $_FILES['ekinerja_file']['name'];
            } else {
                return sendResponse(400, null, 'Berkas eKinerja belum dipilih atau tidak valid.');
            }
        } else {
            $filePath = $file->getTempName();
            $origName = $file->getClientName();
        }

        try {
            $result = $this->mKinerja->previewEkinerjaImport(
                $filePath,
                (string) $origName,
                $this->request->getVar('bulan'),
                $this->request->getVar('tahun'),
                $this->request->getVar('id_pegawai')
            );
        } catch (\Throwable $e) {
            return sendResponse(400, null, 'Gagal membaca berkas: ' . $e->getMessage());
        }

        if (empty($result['rows'])) {
            return sendResponse(400, $result, $result['warnings'][0] ?? 'Tidak ada data eKinerja yang dapat diimpor.');
        }

        return sendResponse(200, $result, 'Berkas berhasil dibaca. Periksa pratinjau lalu klik Simpan.');
    }

    /**
     * Simpan hasil import / input eKinerja
     * POST /api/kinerja/ekinerja/simpan
     */
    public function ekinerjaSimpan()
    {
        try {
            $json = $this->request->getJSON(true);
            $raw = $this->request->getVar('rows');
            $rows = null;
            if (is_string($raw)) {
                $rows = json_decode($raw, true);
            } elseif (is_array($raw)) {
                $rows = $raw;
            }
            if (!is_array($rows) && is_array($json)) {
                $jsonRows = $json['rows'] ?? null;
                $rows = is_string($jsonRows) ? json_decode($jsonRows, true) : $jsonRows;
            }

            if (empty($rows) || !is_array($rows)) {
                return sendResponse(400, null, 'Tidak ada data eKinerja untuk disimpan.');
            }

            $bulan = (int) ((is_array($json) && isset($json['bulan'])) ? $json['bulan'] : ($this->request->getVar('bulan') ?? 0));
            $tahun = (int) ((is_array($json) && isset($json['tahun'])) ? $json['tahun'] : ($this->request->getVar('tahun') ?? 0));

            $result = $this->mKinerja->simpanEkinerja($rows, $bulan, $tahun);
            if (empty($result['pegawai'])) {
                return sendResponse(400, $result, 'Data eKinerja gagal disimpan. Periksa bulan/tahun dan nilai.');
            }

            return sendResponse(200, $result, "Data eKinerja berhasil disimpan ({$result['pegawai']} pegawai).");
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * Template CSV import eKinerja
     * GET /api/kinerja/ekinerja/template
     */
    public function ekinerjaTemplate()
    {
        try {
            $bulan = (int) ($this->request->getGet('bulan') ?? date('n'));
            $tahun = (int) ($this->request->getGet('tahun') ?? date('Y'));
            if ($bulan < 1 || $bulan > 12) $bulan = (int) date('n');
            if ($tahun < 2000 || $tahun > 2100) $tahun = (int) date('Y');
            $csv = $this->mKinerja->ekinerjaTemplateCsv($bulan, $tahun);

            return $this->response
                ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
                ->setHeader('Content-Disposition', 'attachment; filename="template_import_ekinerja.csv"')
                ->setBody("\xEF\xBB\xBF" . $csv);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * Cetak data eKinerja per pegawai
     * GET/POST /api/kinerja/ekinerja/cetak
     */
    public function ekinerjaCetak()
    {
        try {
            helper(['printing']);

            $tahun = trim((string) ($this->request->getVar('tahun') ?? ''));
            $bulan = trim((string) ($this->request->getVar('bulan') ?? ''));
            $idPegawai = trim((string) ($this->request->getVar('id_pegawai') ?? ''));

            if (!preg_match('/^\d{4}$/', $tahun)) {
                return sendResponse(400, null, 'Tahun wajib dipilih');
            }
            if (!preg_match('/^\d{1,2}$/', $bulan) || (int) $bulan < 1 || (int) $bulan > 12) {
                return sendResponse(400, null, 'Bulan wajib dipilih');
            }
            if ($idPegawai === '' || $idPegawai === '-' || in_array(strtolower($idPegawai), ['all', 'null', 'undefined'], true)) {
                return sendResponse(400, null, 'Pegawai wajib dipilih');
            }

            $data = $this->mKinerja->getEkinerjaDetail($idPegawai, (int) $bulan, (int) $tahun);
            $identitas = $data['pegawai'] ?? [];
            $rows = $data['rows'] ?? [];

            $rowsHtml = '';
            $no = 1;
            foreach ($rows as $r) {
                $rowsHtml .= '<tr>'
                    . '<td class="c">' . $no++ . '</td>'
                    . '<td>' . htmlspecialchars((string) ($r['standar_penilaian'] ?? '-')) . '</td>'
                    . '<td class="c">' . (int) ($r['nilai'] ?? 0) . '</td>'
                    . '<td class="c">' . htmlspecialchars((string) ($r['bobot'] ?? '0')) . '</td>'
                    . '<td class="c">' . htmlspecialchars((string) ($r['skor'] ?? '0')) . '</td>'
                    . '</tr>';
            }
            if ($rowsHtml === '') {
                $rowsHtml = '<tr><td colspan="5" class="c" style="padding:16px;font-style:italic;">Belum ada nilai eKinerja pada periode ini.</td></tr>';
            }

            $identitasHtml = '<div class="identitas">'
                . '<div><span>NIP</span><b>' . htmlspecialchars((string) ($identitas['nip'] ?? '-')) . '</b></div>'
                . '<div><span>NAMA</span><b>' . htmlspecialchars((string) ($identitas['nama'] ?? '-')) . '</b></div>'
                . '<div><span>UNIT</span><b>' . htmlspecialchars((string) ($identitas['bagian'] ?? '-')) . '</b></div>'
                . '<div><span>PERIODE</span><b>' . $this->namaBulanKinerja((int) $bulan) . ' ' . (int) $tahun . '</b></div>'
                . '</div>';

            $totalHtml = '<div class="total-grid">'
                . '<div><span>TOTAL SKOR</span><b>' . htmlspecialchars((string) ($data['total_skor'] ?? 0)) . '</b></div>'
                . '<div><span>NILAI AKHIR</span><b>' . htmlspecialchars((string) ($data['nilai_akhir'] ?? 0)) . '</b></div>'
                . '<div><span>PREDIKAT</span><b>' . htmlspecialchars((string) ($data['predikat'] ?? '-')) . '</b></div>'
                . '</div>';

            $namaRsPemerintah = env('app.nama_rs_pemerintah') ?: 'PEMERINTAH KABUPATEN PULAU TALIABU';
            $namaRs = env('app.nama_rs') ?: 'RSUD BOBONG';
            $alamatRs = env('app.alamat_rs') ?: 'Jl. Lintas Selatan / Jl. H. M. Taher Mus, Desa Ratahaya, Kecamatan Taliabu Barat, Kabupaten Pulau Taliabu, Maluku Utara';
            $telpRs = env('app.telp_rs') ?: '(0929) 21100';
            $kotaRs = env('app.kota_rs') ?: 'Maba';

            $logoPath = ROOTPATH . 'assets/logo_bobong.png';
            $logoRs = file_exists($logoPath)
                ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
                : (env('app.logo_rs') ?: '');

            $tags = [
                '{nama_rs_pemerintah}', '{nama_rs}', '{alamat_rs}', '{telp_rs}', '{logo_rs}',
                '{periode_label}', '{identitas_html}', '{table_rows}', '{total_html}',
                '{kota_cetak}', '{tanggal_cetak}'
            ];
            $inputData = [
                $namaRsPemerintah, $namaRs, $alamatRs, $telpRs, $logoRs,
                'PERIODE : ' . $this->namaBulanKinerja((int) $bulan) . ' ' . (int) $tahun,
                $identitasHtml, $rowsHtml, $totalHtml,
                $kotaRs, tgl_indo(date('Y-m-d'))
            ];

            $outputName = 'ekinerja_' . preg_replace('/[^A-Za-z0-9]+/', '_', (string) ($identitas['nip'] ?? $idPegawai)) . '_' . date('Ymd_His');
            $printed = printing('ekinerja/cetak_ekinerja', $tags, $inputData, $outputName, 'pdf', 'portrait', 'html', 'A4');

            return $this->ekinerjaPrintResponse($printed);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * Rekap tahunan eKinerja per unit
     * GET /api/kinerja/ekinerja/rekap?tahun=&kd_bagian=
     */
    public function ekinerjaRekap()
    {
        try {
            $tahun = trim((string) ($this->request->getGet('tahun') ?? ''));
            if (!preg_match('/^\d{4}$/', $tahun)) {
                return sendResponse(400, null, 'Tahun wajib dipilih');
            }

            return sendResponse(200, $this->mKinerja->getEkinerjaRekap((int) $tahun, $this->request->getGet('kd_bagian')));
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    /**
     * Cetak rekap tahunan eKinerja
     * GET/POST /api/kinerja/ekinerja/rekap/cetak
     */
    public function ekinerjaRekapCetak()
    {
        try {
            helper(['printing']);

            $tahun = trim((string) ($this->request->getVar('tahun') ?? ''));
            if (!preg_match('/^\d{4}$/', $tahun)) {
                return sendResponse(400, null, 'Tahun wajib dipilih');
            }

            $data = $this->mKinerja->getEkinerjaRekap((int) $tahun, $this->request->getVar('kd_bagian'));
            $rows = $data['rows'] ?? [];

            $bulanLabels = ['JAN', 'FEB', 'MAR', 'APR', 'MEI', 'JUN', 'JUL', 'AGU', 'SEP', 'OKT', 'NOV', 'DES'];
            $headers = '<tr><th style="width:26px;">NO</th><th style="width:90px;">NIP</th><th>NAMA</th><th style="width:90px;">UNIT</th>';
            foreach ($bulanLabels as $label) {
                $headers .= '<th style="width:34px;">' . $label . '</th>';
            }
            $headers .= '<th style="width:46px;">RATA-RATA</th><th style="width:60px;">PREDIKAT</th></tr>';

            $rowsHtml = '';
            $no = 1;
            foreach ($rows as $r) {
                $rowsHtml .= '<tr>'
                    . '<td class="c">' . $no++ . '</td>'
                    . '<td class="c">' . htmlspecialchars((string) ($r['nip'] ?? '-')) . '</td>'
                    . '<td>' . htmlspecialchars((string) ($r['nama'] ?? '-')) . '</td>'
                    . '<td>' . htmlspecialchars((string) ($r['bagian'] ?? '-')) . '</td>';
                for ($i = 1; $i <= 12; $i++) {
                    $val = $r['bulan'][$i] ?? null;
                    $rowsHtml .= '<td class="c">' . ($val === null ? '-' : htmlspecialchars((string) $val)) . '</td>';
                }
                $rowsHtml .= '<td class="c fw-bold">' . htmlspecialchars((string) ($r['rata_rata'] ?? 0)) . '</td>'
                    . '<td class="c">' . htmlspecialchars((string) ($r['predikat'] ?? '-')) . '</td>'
                    . '</tr>';
            }
            if ($rowsHtml === '') {
                $rowsHtml = '<tr><td colspan="18" class="c" style="padding:16px;font-style:italic;">Belum ada data eKinerja pada tahun ini.</td></tr>';
            }

            $namaRsPemerintah = env('app.nama_rs_pemerintah') ?: 'PEMERINTAH KABUPATEN PULAU TALIABU';
            $namaRs = env('app.nama_rs') ?: 'RSUD BOBONG';
            $alamatRs = env('app.alamat_rs') ?: 'Jl. Lintas Selatan / Jl. H. M. Taher Mus, Desa Ratahaya, Kecamatan Taliabu Barat, Kabupaten Pulau Taliabu, Maluku Utara';
            $telpRs = env('app.telp_rs') ?: '(0929) 21100';
            $kotaRs = env('app.kota_rs') ?: 'Maba';

            $logoPath = ROOTPATH . 'assets/logo_bobong.png';
            $logoRs = file_exists($logoPath)
                ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
                : (env('app.logo_rs') ?: '');

            $tags = [
                '{nama_rs_pemerintah}', '{nama_rs}', '{alamat_rs}', '{telp_rs}', '{logo_rs}',
                '{tahun_label}', '{judul_bagian}', '{table_headers}', '{table_rows}',
                '{kota_cetak}', '{tanggal_cetak}'
            ];
            $inputData = [
                $namaRsPemerintah, $namaRs, $alamatRs, $telpRs, $logoRs,
                'TAHUN : ' . (int) $tahun,
                'UNIT : ' . htmlspecialchars(strtoupper((string) ($data['bagian'] ?? 'Semua Unit')), ENT_QUOTES, 'UTF-8'),
                $headers, $rowsHtml,
                $kotaRs, tgl_indo(date('Y-m-d'))
            ];

            $outputName = 'rekap_ekinerja_' . preg_replace('/[^A-Za-z0-9]+/', '_', (string) ($data['bagian'] ?? 'semua')) . '_' . date('Ymd_His');
            $printed = printing('ekinerja/cetak_rekap_ekinerja', $tags, $inputData, $outputName, 'pdf', 'landscape', 'html', 'A4');

            return $this->ekinerjaPrintResponse($printed);
        } catch (\Throwable $e) {
            return sendResponse(500, null, $e->getMessage());
        }
    }

    private function ekinerjaPrintResponse(array $printed)
    {
        $results = $printed['results'] ?? [];
        $code = $printed['code'] ?? 200;

        if (!empty($results[0]['file'])) {
            $uri = $this->request->getUri();
            $rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
            $path = !empty($rawPath) ? $rawPath : $uri->getPath();
            $pos = strpos($path, '/kinerja/');
            $apiPath = $pos !== false ? substr($path, 0, $pos) : rtrim(dirname($path), '/');
            $apiPath = preg_replace('#/index\.php$#i', '', (string) $apiPath);
            $host = $_SERVER['HTTP_HOST'] ?? $uri->getHost();
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $fileName = basename((string) parse_url($results[0]['file'], PHP_URL_PATH));
            if ($fileName !== '') {
                $results[0]['file'] = $scheme . '://' . $host . $apiPath . '/cetak/' . $fileName;
            }
        }

        $isJson = $this->request->isAJAX() || strpos($this->request->getHeaderLine('Accept'), 'application/json') !== false || strtolower($this->request->getMethod()) === 'post';
        if (!$isJson && isset($results[0]['file'])) {
            return redirect()->to($results[0]['file']);
        }

        return sendResponse($code, $results);
    }

    private function namaBulanKinerja(int $bulan): string
    {
        $nama = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        return $nama[$bulan] ?? (string) $bulan;
    }
}
