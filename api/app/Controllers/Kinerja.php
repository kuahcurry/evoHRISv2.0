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

    /**
     * Master data for filters & modal selects
     * GET /api/kinerja/master
     */
    public function getMaster()
    {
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
    }

    /**
     * Overview stats summary
     * GET /api/kinerja/summary
     */
    public function summary()
    {
        $stats = $this->mKinerja->getKinerjaSummary();
        return sendResponse(200, $stats);
    }

    /**
     * 1. PROGRAM KERJA
     * GET /api/kinerja/program-kerja
     */
    public function programKerja()
    {
        $filters = [
            'kd_bagian' => $this->request->getGet('kd_bagian') ?? $this->request->getGet('bagian'),
            'search'    => $this->request->getGet('search')
        ];
        $limit = (int) ($this->request->getGet('limit') ?? 50);
        $offset = (int) ($this->request->getGet('offset') ?? 0);

        $result = $this->mKinerja->getProgramKerja($filters, $limit, $offset);
        return sendResponse(200, $result);
    }

    public function saveProgramKerja()
    {
        $data = $this->request->getJSON(true) ?? $this->request->getPost();
        if (empty($data['DESC_KGT'])) {
            return sendResponse(400, null, 'Uraian program kerja / kegiatan wajib diisi');
        }

        $id = $this->mKinerja->saveProgramKerja($data);
        return sendResponse(200, ['id' => $id], 'Program kerja berhasil disimpan');
    }

    public function deleteProgramKerja()
    {
        $data = $this->request->getJSON(true) ?? $this->request->getPost();
        $id = (int) ($data['ID_KGT'] ?? 0);
        if ($id <= 0) {
            return sendResponse(400, null, 'ID kegiatan tidak valid');
        }

        $this->mKinerja->deleteProgramKerja($id);
        return sendResponse(200, null, 'Program kerja berhasil dihapus');
    }

    /**
     * 2. TARGET SKP
     * GET /api/kinerja/target-skp
     */
    public function targetSkp()
    {
        $filters = [
            'tahun'      => $this->request->getGet('tahun'),
            'status'     => $this->request->getGet('status'),
            'id_pegawai' => $this->request->getGet('id_pegawai'),
            'kd_bagian'  => $this->request->getGet('kd_bagian') ?? $this->request->getGet('bagian'),
            'search'     => $this->request->getGet('search')
        ];
        $limit = (int) ($this->request->getGet('limit') ?? 50);
        $offset = (int) ($this->request->getGet('offset') ?? 0);

        $result = $this->mKinerja->getTargetSkp($filters, $limit, $offset);
        return sendResponse(200, $result);
    }

    public function saveTargetSkp()
    {
        $data = $this->request->getJSON(true) ?? $this->request->getPost();
        if (empty($data['uraian'])) {
            return sendResponse(400, null, 'Uraian target SKP wajib diisi');
        }

        $id = $this->mKinerja->saveTargetSkp($data);
        return sendResponse(200, ['id' => $id], 'Target SKP berhasil disimpan');
    }

    public function deleteTargetSkp()
    {
        $data = $this->request->getJSON(true) ?? $this->request->getPost();
        $id = (int) ($data['id_targetskp'] ?? 0);
        if ($id <= 0) {
            return sendResponse(400, null, 'ID target SKP tidak valid');
        }

        $this->mKinerja->deleteTargetSkp($id);
        return sendResponse(200, null, 'Target SKP berhasil dihapus');
    }

    public function approveTargetSkp()
    {
        $data = $this->request->getJSON(true) ?? $this->request->getPost();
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

        if (!$this->mKinerja->approveTargetSkp(array_values(array_unique($ids)), $status, $catatan)) {
            return sendResponse(500, null, 'Gagal memperbarui status target SKP');
        }

        $msg = ($status === '1') ? 'Target SKP berhasil disetujui' : 'Target SKP ditolak';
        return sendResponse(200, null, $msg);
    }

    /**
     * 3. AKTIFITAS (LOGBOOK)
     * GET /api/kinerja/aktifitas
     */
    public function aktifitas()
    {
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
        $limit = (int) ($this->request->getGet('limit') ?? 50);
        $offset = (int) ($this->request->getGet('offset') ?? 0);

        $result = $this->mKinerja->getAktifitas($filters, $limit, $offset);
        return sendResponse(200, $result);
    }

    public function saveAktifitas()
    {
        $data = $this->request->getJSON(true) ?? $this->request->getPost();
        if (empty($data['aktifitas'])) {
            return sendResponse(400, null, 'Uraian aktifitas harian wajib diisi');
        }

        $id = $this->mKinerja->saveAktifitas($data);
        return sendResponse(200, ['id' => $id], 'Aktifitas harian berhasil dicatat');
    }

    public function approveAktifitas()
    {
        $data = $this->request->getJSON(true) ?? $this->request->getPost();
        $id = (int) ($data['id_aktifitas'] ?? 0);
        $status = (string) ($data['status'] ?? '1');
        $catatan = $data['catatan'] ?? null;

        if ($id <= 0) {
            return sendResponse(400, null, 'ID aktifitas tidak valid');
        }

        if (!in_array($status, ['1', '2'], true)) {
            return sendResponse(400, null, 'Status approval tidak valid');
        }

        $this->mKinerja->approveAktifitas($id, $status, $catatan);
        $msg = ($status === '1') ? 'Aktifitas berhasil disetujui' : 'Aktifitas ditolak';
        return sendResponse(200, null, $msg);
    }

    /**
     * 4. REALISASI SKP
     * GET /api/kinerja/realisasi-skp
     */
    public function realisasiSkp()
    {
        $filters = [
            'tahun'      => $this->request->getGet('tahun'),
            'kd_bagian'  => $this->request->getGet('kd_bagian') ?? $this->request->getGet('bagian'),
            'status'     => $this->request->getGet('status'),
            'id_pegawai' => $this->request->getGet('id_pegawai'),
            'search'     => $this->request->getGet('search')
        ];
        $limit = (int) ($this->request->getGet('limit') ?? 50);
        $offset = (int) ($this->request->getGet('offset') ?? 0);

        $result = $this->mKinerja->getRealisasiSkp($filters, $limit, $offset);
        return sendResponse(200, $result);
    }

    public function saveRealisasiSkp()
    {
        $data = $this->request->getJSON(true) ?? $this->request->getPost();

        // Batch mode: inline "Proses" from the Tugas Pokok table.
        $rows = $data['rows'] ?? null;
        if (is_string($rows)) {
            $rows = json_decode($rows, true);
        }
        if (is_array($rows)) {
            $updated = $this->mKinerja->saveRealisasiSkpBatch($rows);
            return sendResponse(200, ['updated' => $updated], 'Realisasi SKP berhasil diproses');
        }

        if (empty($data['id_target'])) {
            return sendResponse(400, null, 'Target SKP rujukan wajib dipilih');
        }

        $id = $this->mKinerja->saveRealisasiSkp($data);
        return sendResponse(200, ['id' => $id], 'Realisasi SKP berhasil disimpan');
    }

    public function approveRealisasiSkp()
    {
        $data = $this->request->getJSON(true) ?? $this->request->getPost();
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

        if (!$this->mKinerja->approveRealisasiSkp(array_values(array_unique($ids)), $status)) {
            return sendResponse(500, null, 'Gagal memperbarui status realisasi SKP');
        }

        $msg = ($status === '1') ? 'Realisasi SKP berhasil dikonfirmasi' : 'Realisasi SKP berhasil dibatalkan';
        return sendResponse(200, null, $msg);
    }

    /**
     * 5. PENILAIAN & EVALUASI KINERJA
     * GET /api/kinerja/penilaian
     */
    public function penilaian()
    {
        $filters = [
            'periode'    => $this->request->getGet('periode'),
            'id_pegawai' => $this->request->getGet('id_pegawai'),
            'search'     => $this->request->getGet('search')
        ];
        $limit = (int) ($this->request->getGet('limit') ?? 50);
        $offset = (int) ($this->request->getGet('offset') ?? 0);

        $result = $this->mKinerja->getPenilaian($filters, $limit, $offset);
        return sendResponse(200, $result);
    }

    public function detailPerilaku()
    {
        $idPegawai = trim((string) ($this->request->getGet('id_pegawai') ?? ''));
        $tahun = trim((string) ($this->request->getGet('tahun') ?? date('Y')));

        if ($idPegawai === '') {
            return sendResponse(200, []);
        }

        $result = $this->mKinerja->getDetailPerilaku($idPegawai, $tahun);
        return sendResponse(200, $result);
    }

    public function saveDetailPerilaku()
    {
        $data = $this->request->getJSON(true) ?? $this->request->getPost();
        $idPegawai = trim((string) ($data['id_pegawai'] ?? ''));
        if ($idPegawai === '') {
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
    }

    /**
     * Master data halaman Data eKinerja
     * GET /api/kinerja/ekinerja/master
     */
    public function ekinerjaMaster()
    {
        return sendResponse(200, $this->mKinerja->getEkinerjaMaster());
    }

    /**
     * Detail nilai eKinerja pegawai
     * GET /api/kinerja/ekinerja/data?tahun=&bulan=&id_pegawai=
     */
    public function ekinerjaData()
    {
        $tahun = (string) ($this->request->getGet('tahun') ?? '');
        $bulan = (string) ($this->request->getGet('bulan') ?? '');
        $idPegawai = (string) ($this->request->getGet('id_pegawai') ?? '');

        if (!preg_match('/^\d{4}$/', $tahun)) {
            return sendResponse(400, null, 'Tahun wajib dipilih');
        }
        if ((int) $bulan < 1 || (int) $bulan > 12) {
            return sendResponse(400, null, 'Bulan wajib dipilih');
        }
        if ($idPegawai === '' || $idPegawai === '-' || $idPegawai === 'all') {
            return sendResponse(400, null, 'Pegawai wajib dipilih');
        }

        return sendResponse(200, $this->mKinerja->getEkinerjaDetail($idPegawai, (int) $bulan, (int) $tahun));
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
        $raw = $this->request->getVar('rows');
        $rows = null;
        if (is_string($raw)) {
            $rows = json_decode($raw, true);
        } elseif (is_array($raw)) {
            $rows = $raw;
        }
        if (!is_array($rows) && $this->request->getJSON(true)) {
            $json = $this->request->getJSON(true);
            $rows = $json['rows'] ?? null;
        }

        if (empty($rows) || !is_array($rows)) {
            return sendResponse(400, null, 'Tidak ada data eKinerja untuk disimpan.');
        }

        $bulan = (int) ($this->request->getVar('bulan') ?? 0);
        $tahun = (int) ($this->request->getVar('tahun') ?? 0);

        $result = $this->mKinerja->simpanEkinerja($rows, $bulan, $tahun);
        if (empty($result['pegawai'])) {
            return sendResponse(400, $result, 'Data eKinerja gagal disimpan. Periksa bulan/tahun dan nilai.');
        }

        return sendResponse(200, $result, "Data eKinerja berhasil disimpan ({$result['pegawai']} pegawai).");
    }

    /**
     * Template CSV import eKinerja
     * GET /api/kinerja/ekinerja/template
     */
    public function ekinerjaTemplate()
    {
        $bulan = (int) ($this->request->getGet('bulan') ?? date('n'));
        $tahun = (int) ($this->request->getGet('tahun') ?? date('Y'));
        $csv = $this->mKinerja->ekinerjaTemplateCsv($bulan, $tahun);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="template_import_ekinerja.csv"')
            ->setBody("\xEF\xBB\xBF" . $csv);
    }

    /**
     * Cetak data eKinerja per pegawai
     * GET/POST /api/kinerja/ekinerja/cetak
     */
    public function ekinerjaCetak()
    {
        helper(['printing']);

        $tahun = (string) ($this->request->getVar('tahun') ?? '');
        $bulan = (string) ($this->request->getVar('bulan') ?? '');
        $idPegawai = (string) ($this->request->getVar('id_pegawai') ?? '');

        if (!preg_match('/^\d{4}$/', $tahun)) {
            return sendResponse(400, ['message' => 'Tahun wajib dipilih']);
        }
        if ((int) $bulan < 1 || (int) $bulan > 12) {
            return sendResponse(400, ['message' => 'Bulan wajib dipilih']);
        }
        if ($idPegawai === '' || $idPegawai === '-' || $idPegawai === 'all') {
            return sendResponse(400, ['message' => 'Pegawai wajib dipilih']);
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
    }

    /**
     * Rekap tahunan eKinerja per unit
     * GET /api/kinerja/ekinerja/rekap?tahun=&kd_bagian=
     */
    public function ekinerjaRekap()
    {
        $tahun = (string) ($this->request->getGet('tahun') ?? '');
        if (!preg_match('/^\d{4}$/', $tahun)) {
            return sendResponse(400, null, 'Tahun wajib dipilih');
        }

        return sendResponse(200, $this->mKinerja->getEkinerjaRekap((int) $tahun, $this->request->getGet('kd_bagian')));
    }

    /**
     * Cetak rekap tahunan eKinerja
     * GET/POST /api/kinerja/ekinerja/rekap/cetak
     */
    public function ekinerjaRekapCetak()
    {
        helper(['printing']);

        $tahun = (string) ($this->request->getVar('tahun') ?? '');
        if (!preg_match('/^\d{4}$/', $tahun)) {
            return sendResponse(400, ['message' => 'Tahun wajib dipilih']);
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
            'UNIT : ' . strtoupper((string) ($data['bagian'] ?? 'Semua Unit')),
            $headers, $rowsHtml,
            $kotaRs, tgl_indo(date('Y-m-d'))
        ];

        $outputName = 'rekap_ekinerja_' . preg_replace('/[^A-Za-z0-9]+/', '_', (string) ($data['bagian'] ?? 'semua')) . '_' . date('Ymd_His');
        $printed = printing('ekinerja/cetak_rekap_ekinerja', $tags, $inputData, $outputName, 'pdf', 'landscape', 'html', 'A4');

        return $this->ekinerjaPrintResponse($printed);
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
            $host = $_SERVER['HTTP_HOST'] ?? $uri->getHost();
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $fileName = basename((string) parse_url($results[0]['file'], PHP_URL_PATH));
            if ($fileName !== '') {
                $results[0]['file'] = $scheme . '://' . $host . $apiPath . '/cetak/' . $fileName;
            }
        }

        $isJson = $this->request->isAJAX() || strpos($this->request->getHeaderLine('Accept'), 'application/json') !== false || $this->request->getMethod() === 'post';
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
