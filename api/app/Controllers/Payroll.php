<?php

namespace App\Controllers;

use App\Models\MPayroll;

class Payroll extends BaseController
{
    protected $mPayroll;

    public function __construct()
    {
        $this->mPayroll = new MPayroll();
    }

    /**
     * Master dropdowns & filters
     * GET /api/payroll/master
     */
    public function getMaster()
    {
        $kdBagian = $this->request->getGet('kd_bagian');

        $bagian  = $this->mPayroll->getBagianList();
        $jabatan = $this->mPayroll->getJabatanList();
        $pegawai = $this->mPayroll->getPegawaiList($kdBagian);

        return sendResponse(200, [
            'bagian'  => $bagian,
            'jabatan' => $jabatan,
            'pegawai' => $pegawai
        ]);
    }

    /**
     * List payroll records with filters & summary
     * GET /api/payroll/list
     */
    public function list()
    {
        $filters = [
            'kd_bagian'      => $this->request->getGet('kd_bagian'),
            'id_pegawai'     => $this->request->getGet('id_pegawai'),
            'status_approve' => $this->request->getGet('status_approve'),
            'periode'        => $this->request->getGet('periode'),
            'tgl_mulai'      => $this->request->getGet('tgl_mulai'),
            'tgl_sampai'     => $this->request->getGet('tgl_sampai'),
            'search'         => $this->request->getGet('search'),
        ];

        $limit  = (int) ($this->request->getGet('limit') ?? 50);
        $offset = (int) ($this->request->getGet('offset') ?? 0);

        $result = $this->mPayroll->getPayrollList($filters, $limit, $offset);
        return sendResponse(200, $result);
    }

    /**
     * Get single payroll detail
     * GET /api/payroll/detail/(:num)
     */
    public function detail($idGaji = null)
    {
        if (empty($idGaji)) {
            return sendResponse(400, ['message' => 'Parameter id_gaji diperlukan']);
        }

        $detail = $this->mPayroll->getPayrollDetail((int)$idGaji);
        if (!$detail) {
            return sendResponse(204, ['message' => 'Data penggajian tidak ditemukan']);
        }

        return sendResponse(200, $detail);
    }

    /**
     * Batch generate payroll for period
     * POST /api/payroll/generate
     */
    public function generate()
    {
        $raw = $this->request->getJSON(true) ?? $this->request->getPost();

        $periode      = $raw['periode'] ?? date('Y-m');
        $kdBagian     = !empty($raw['kd_bagian']) ? $raw['kd_bagian'] : null;
        $defaultGapok = !empty($raw['default_gapok']) ? (float)$raw['default_gapok'] : 3500000;
        $defaultUmk   = !empty($raw['default_umk']) ? (float)$raw['default_umk'] : 3000000;
        $nipFilter    = $raw['nip_filter'] ?? 'all';

        $res = $this->mPayroll->generatePayrollBatch($periode, $kdBagian, $defaultGapok, $defaultUmk, $nipFilter);
        return sendResponse(200, [
            'message' => "Penggajian periode {$periode} berhasil diproses",
            'result'  => $res
        ]);
    }

    /**
     * Save/update single payroll record
     * POST /api/payroll/save
     */
    public function save()
    {
        $raw = $this->request->getJSON(true) ?? $this->request->getPost();

        if (empty($raw['id_pegawai'])) {
            return sendResponse(400, ['message' => 'ID Pegawai wajib diisi']);
        }

        $res = $this->mPayroll->savePayrollItem($raw);
        return sendResponse(200, [
            'message' => 'Data penggajian berhasil disimpan',
            'result'  => $res
        ]);
    }

    /**
     * Delete payroll record
     * POST /api/payroll/delete/(:num) or DELETE
     */
    public function delete($idGaji = null)
    {
        if (empty($idGaji)) {
            $raw = $this->request->getJSON(true) ?? $this->request->getPost();
            $idGaji = $raw['id_gaji'] ?? null;
        }

        if (empty($idGaji)) {
            return sendResponse(400, ['message' => 'ID Gaji diperlukan']);
        }

        $this->mPayroll->deletePayrollItem((int)$idGaji);
        return sendResponse(200, ['message' => 'Data penggajian berhasil dihapus']);
    }

    /**
     * Batch approve payroll records
     * POST /api/payroll/approve
     */
    public function approve()
    {
        $raw = $this->request->getJSON(true) ?? $this->request->getPost();
        $ids = $raw['ids'] ?? [];
        $status = isset($raw['status']) ? (int)$raw['status'] : 1;

        if (empty($ids) || !is_array($ids)) {
            return sendResponse(400, ['message' => 'Pilih data gaji yang akan diapprove']);
        }

        $affected = $this->mPayroll->approvePayroll($ids, $status);
        return sendResponse(200, [
            'message' => "Sebanyak {$affected} data gaji berhasil diperbarui statusnya",
            'affected' => $affected
        ]);
    }

    /**
     * Rekapitulasi Gaji per Bagian
     * GET /api/payroll/rekap
     */
    public function rekap()
    {
        $periode  = $this->request->getGet('periode') ?? date('Y-m');
        $kdBagian = $this->request->getGet('kd_bagian');

        $result = $this->mPayroll->getRekapGaji($periode, $kdBagian);
        return sendResponse(200, $result);
    }

    /**
     * Rekap Potongan Absensi & Keterlambatan
     * GET /api/payroll/potongan-absensi
     */
    public function potonganAbsensi()
    {
        $startDate = $this->request->getGet('start_date') ?? date('Y-m-01');
        $endDate   = $this->request->getGet('end_date') ?? date('Y-m-t');
        $kdBagian  = $this->request->getGet('kd_bagian');

        $result = $this->mPayroll->getPotonganAbsensi($startDate, $endDate, $kdBagian);
        return sendResponse(200, $result);
    }

    /**
     * Rekap Potongan Gaji Pegawai (detail per hari)
     * GET /api/absensi/gaji/rekap-potongan-gaji
     * GET /api/payroll/rekap-potongan-gaji
     */
    public function rekapPotonganGaji()
    {
        $filters = [
            'kd_bagian'  => $this->request->getGet('kd_bagian') ?? $this->request->getGet('bagian'),
            'id_pegawai' => $this->request->getGet('id_pegawai') ?? $this->request->getGet('pegawai'),
            'tgl_mulai'  => $this->request->getGet('tgl_mulai'),
            'tgl_sampai' => $this->request->getGet('tgl_sampai'),
        ];

        $result = $this->mPayroll->getRekapPotonganGaji($filters);
        return sendResponse(200, $result);
    }

    /**
     * Master Tarif & Komponen
     * GET /api/payroll/master-tarif
     */
    public function masterTarif()
    {
        $data = $this->mPayroll->getMasterTarif();
        return sendResponse(200, $data);
    }

    /**
     * Save Master Gaji Pokok
     * POST /api/payroll/master-tarif/gaji
     */
    public function saveTarifGaji()
    {
        $raw = $this->request->getJSON(true) ?? $this->request->getPost();
        if (empty($raw['kd_jabatan']) || !isset($raw['gaji_pokok'])) {
            return sendResponse(400, ['message' => 'Jabatan dan Gaji Pokok wajib diisi']);
        }

        $res = $this->mPayroll->saveMasterTarifGaji($raw);
        return sendResponse(200, ['message' => 'Tarif gaji pokok berhasil disimpan', 'data' => $res]);
    }

    /**
     * Save Master UMK
     * POST /api/payroll/master-tarif/umk
     */
    public function saveTarifUmk()
    {
        $raw = $this->request->getJSON(true) ?? $this->request->getPost();
        if (empty($raw['kd_jabatan']) || empty($raw['tahun_umk']) || !isset($raw['umk'])) {
            return sendResponse(400, ['message' => 'Jabatan, Tahun, dan Nominal UMK wajib diisi']);
        }

        $res = $this->mPayroll->saveMasterTarifUmk($raw);
        return sendResponse(200, ['message' => 'Data UMK berhasil disimpan', 'data' => $res]);
    }

    /**
     * Save Master Potongan
     * POST /api/payroll/master-tarif/potongan
     */
    public function saveTarifPotongan()
    {
        $raw = $this->request->getJSON(true) ?? $this->request->getPost();
        if (!isset($raw['menit_awal']) || !isset($raw['menit_akhir']) || empty($raw['Jenis_potongan']) || !isset($raw['presentase_pot'])) {
            return sendResponse(400, ['message' => 'Parameter aturan potongan tidak lengkap']);
        }

        $res = $this->mPayroll->saveMasterPotongan($raw);
        return sendResponse(200, ['message' => 'Aturan potongan absensi berhasil disimpan', 'data' => $res]);
    }

    /**
     * Delete Master Potongan
     * POST /api/payroll/master-tarif/potongan/delete/(:num)
     */
    public function deleteTarifPotongan($idPotongan = null)
    {
        if (empty($idPotongan)) {
            $raw = $this->request->getJSON(true) ?? $this->request->getPost();
            $idPotongan = $raw['id_potongan'] ?? null;
        }

        if (empty($idPotongan)) {
            return sendResponse(400, ['message' => 'ID Potongan diperlukan']);
        }

        $this->mPayroll->deleteMasterPotongan((int)$idPotongan);
        return sendResponse(200, ['message' => 'Aturan potongan berhasil dihapus']);
    }

    /**
     * Koefisien Dasar Gaji (Dasar Gaji)
     * GET /api/payroll/koefisien-dasar-gaji
     */
    public function koefisienDasarGaji()
    {
        $search = trim((string) ($this->request->getGet('search') ?? ''));
        $rows = $this->mPayroll->getKoefisienDasarGajiList($search);
        return sendResponse(200, [
            'total' => count($rows),
            'data'  => $rows,
        ]);
    }

    /**
     * Save Koefisien Dasar Gaji (Create / Update)
     * POST /api/payroll/koefisien-dasar-gaji/save
     */
    public function saveKoefisienDasarGaji()
    {
        $raw = $this->request->getJSON(true) ?: $this->request->getPost();
        $id = (int) ($raw['id'] ?? 0);
        $dasarGaji = trim((string) ($raw['dasar_gaji'] ?? ''));

        if ($dasarGaji === '') {
            return sendResponse(400, ['message' => 'Dasar Gaji wajib diisi']);
        }

        $koefRaw = trim((string) ($raw['koefisien'] ?? ''));
        if ($koefRaw !== '' && strpos($koefRaw, '.') === false && substr_count($koefRaw, ',') === 1) {
            $koefRaw = str_replace(',', '.', $koefRaw);
        }

        if ($koefRaw === '' || !is_numeric($koefRaw) || !is_finite((float) $koefRaw)) {
            return sendResponse(400, ['message' => 'Koefisien Dasar Gaji wajib diisi dengan angka yang valid']);
        }

        $saved = $this->mPayroll->saveKoefisienDasarGaji([
            'id'         => $id,
            'dasar_gaji' => $dasarGaji,
            'koefisien'  => $koefRaw,
        ]);

        if ($saved === null) {
            return sendResponse(404, ['message' => 'Data koefisien dasar gaji tidak ditemukan']);
        }

        return sendResponse(200, [
            'message' => $id > 0 ? 'Koefisien dasar gaji berhasil diperbarui' : 'Koefisien dasar gaji berhasil ditambahkan',
            'data'    => $saved,
        ]);
    }

    /**
     * Delete Koefisien Dasar Gaji
     * POST /api/payroll/koefisien-dasar-gaji/delete/(:num)
     */
    public function deleteKoefisienDasarGaji($id = null)
    {
        if (empty($id)) {
            $raw = $this->request->getJSON(true) ?: $this->request->getPost();
            $id = $raw['id'] ?? $this->request->getGet('id');
        }

        $numId = (int) $id;
        if ($numId <= 0) {
            return sendResponse(400, ['message' => 'ID Koefisien Dasar Gaji tidak valid']);
        }

        $deleted = $this->mPayroll->deleteKoefisienDasarGaji($numId);
        if (!$deleted) {
            return sendResponse(404, ['message' => 'Data koefisien dasar gaji tidak ditemukan']);
        }

        return sendResponse(200, ['message' => 'Koefisien dasar gaji berhasil dihapus']);
    }

    /**
     * Master dropdowns untuk Kenaikan Masa Kerja Golongan Gaji
     * GET /api/payroll/kenaikan-golongan/master
     */
    public function kenaikanGolonganMaster()
    {
        return sendResponse(200, $this->mPayroll->getKenaikanGolonganMaster());
    }

    /**
     * Daftar Kenaikan Antar Golongan / MKG
     * GET /api/payroll/kenaikan-golongan
     */
    public function kenaikanGolongan()
    {
        $search = trim((string) ($this->request->getGet('search') ?? ''));
        $rows = $this->mPayroll->getKenaikanGolonganList($search);
        return sendResponse(200, [
            'total' => count($rows),
            'data'  => $rows,
        ]);
    }

    /**
     * Save Kenaikan Antar Golongan (Create / Update)
     * POST /api/payroll/kenaikan-golongan/save
     */
    public function saveKenaikanGolongan()
    {
        $raw = $this->request->getJSON(true) ?: $this->request->getPost();
        $id = (int) ($raw['id'] ?? 0);
        $kdGolongan = trim((string) ($raw['kd_golongan'] ?? ''));
        $kdPendidikan = trim((string) ($raw['kd_pendidikan'] ?? ''));
        $mkg = trim((string) ($raw['mkg'] ?? ''));

        if ($kdGolongan === '') {
            return sendResponse(400, ['message' => 'Golongan wajib dipilih']);
        }
        if ($kdPendidikan === '') {
            return sendResponse(400, ['message' => 'Pendidikan wajib dipilih']);
        }
        if ($mkg === '') {
            return sendResponse(400, ['message' => 'MKG wajib dipilih']);
        }

        $nilaiRaw = trim((string) ($raw['nilai'] ?? ''));
        if ($nilaiRaw !== '' && strpos($nilaiRaw, '.') === false && substr_count($nilaiRaw, ',') === 1) {
            $nilaiRaw = str_replace(',', '.', $nilaiRaw);
        }

        if ($nilaiRaw === '' || !is_numeric($nilaiRaw) || !is_finite((float) $nilaiRaw)) {
            return sendResponse(400, ['message' => 'Nilai wajib diisi dengan angka yang valid']);
        }

        $saved = $this->mPayroll->saveKenaikanGolongan([
            'id'            => $id,
            'kd_golongan'   => $kdGolongan,
            'kd_pendidikan' => $kdPendidikan,
            'mkg'           => $mkg,
            'nilai'         => $nilaiRaw,
        ]);

        if ($saved === null) {
            return sendResponse(404, ['message' => 'Data kenaikan masa kerja golongan gaji tidak ditemukan']);
        }

        return sendResponse(200, [
            'message' => $id > 0
                ? 'Kenaikan masa kerja golongan gaji berhasil diperbarui'
                : 'Kenaikan masa kerja golongan gaji berhasil ditambahkan',
            'data'    => $saved,
        ]);
    }

    /**
     * Delete Kenaikan Antar Golongan
     * POST /api/payroll/kenaikan-golongan/delete/(:num)
     */
    public function deleteKenaikanGolongan($id = null)
    {
        if (empty($id)) {
            $raw = $this->request->getJSON(true) ?: $this->request->getPost();
            $id = $raw['id'] ?? $this->request->getGet('id');
        }

        $numId = (int) $id;
        if ($numId <= 0) {
            return sendResponse(400, ['message' => 'ID Kenaikan Masa Kerja Golongan Gaji tidak valid']);
        }

        $deleted = $this->mPayroll->deleteKenaikanGolongan($numId);
        if (!$deleted) {
            return sendResponse(404, ['message' => 'Data kenaikan masa kerja golongan gaji tidak ditemukan']);
        }

        return sendResponse(200, ['message' => 'Kenaikan masa kerja golongan gaji berhasil dihapus']);
    }

    /**
     * Daftar Pegawai berdasarkan Bagian (Cascading Selector)
     * GET /api/payroll/pegawai-by-bagian
     * GET /api/absensi/gaji/pegawai-by-bagian
     */
    public function pegawaiByBagian($kdBagian = null)
    {
        if ($kdBagian === null || $kdBagian === '') {
            $kdBagian = $this->request->getGet('kd_bagian');
        }
        $list = $this->mPayroll->getPegawaiList($kdBagian);
        return sendResponse(200, $list);
    }

    /**
     * Rekap Gaji Pegawai (13 Kolom sesuai c_rekap_gaji_pegawai)
     * GET /api/payroll/rekap-gaji-pegawai
     * GET /api/absensi/gaji/rekap-gaji-pegawai
     */
    public function rekapGajiPegawai()
    {
        $filters = [
            'kd_bagian'  => $this->request->getGet('kd_bagian') ?? $this->request->getGet('list_bagian'),
            'id_pegawai' => $this->request->getGet('id_pegawai') ?? $this->request->getGet('list_pegawai'),
            'tgl_mulai'  => $this->request->getGet('tgl_mulai') ?? $this->request->getGet('txttgl'),
            'tgl_sampai' => $this->request->getGet('tgl_sampai') ?? $this->request->getGet('txttgl2'),
        ];

        $result = $this->mPayroll->getRekapGajiPegawai($filters);
        return sendResponse(200, $result);
    }

    /**
     * Cetak Rekap Gaji Pegawai (sesuai v_rekap_gaji_pdf.php)
     * GET /api/payroll/rekap-gaji-pegawai/cetak
     * GET /api/absensi/gaji/rekap-gaji-pegawai/cetak
     */
    public function cetakRekapGajiPegawai()
    {
        $filters = [
            'kd_bagian'  => $this->request->getGet('kd_bagian') ?? $this->request->getGet('list_bagian'),
            'id_pegawai' => $this->request->getGet('id_pegawai') ?? $this->request->getGet('list_pegawai'),
            'tgl_mulai'  => $this->request->getGet('tgl_mulai') ?? $this->request->getGet('txttgl'),
            'tgl_sampai' => $this->request->getGet('tgl_sampai') ?? $this->request->getGet('txttgl2'),
        ];

        $result = $this->mPayroll->getRekapGajiPegawai($filters);
        $rows = $result['rows'] ?? [];
        $summary = $result['summary'] ?? [];

        $periodeText = '';
        if (!empty($filters['tgl_mulai']) && !empty($filters['tgl_sampai'])) {
            $periodeText = 'PERIODE: ' . htmlspecialchars($filters['tgl_mulai']) . ' s/d ' . htmlspecialchars($filters['tgl_sampai']);
        }

        $html = '<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"/>
  <title>Rekap Gaji Karyawan</title>
  <style>
    @page { size: A4 landscape; margin: 15mm 12mm; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #000; margin: 0; padding: 16px; }
    .kop-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; border-bottom: 2px solid #000; padding-bottom: 8px; }
    .kop-table td { text-align: center; }
    .kop-instansi { font-size: 15px; font-weight: bold; text-transform: uppercase; }
    .kop-sub { font-size: 13px; font-weight: bold; }
    .kop-alamat { font-size: 11px; padding-bottom: 6px; }
    .judul { text-align: center; font-size: 13px; font-weight: bold; margin: 10px 0 4px 0; text-transform: uppercase; }
    .subjudul { text-align: center; font-size: 11px; margin-bottom: 12px; }
    table.grid { width: 100%; border-collapse: collapse; font-size: 11px; }
    .tdisi { border: 1px solid #000; padding: 4px 5px; vertical-align: middle; }
    .tdisi_ { border: 1px solid #000; padding: 4px 5px; text-align: center; vertical-align: middle; }
    .tdisi_1 { border: 1px solid #000; padding: 4px 6px; text-align: right; vertical-align: middle; white-space: nowrap; }
    thead th, thead td { background-color: #f2f4f7; font-weight: bold; }
    .row-nomor td, .row-nomor th { background-color: #e9ecef; font-weight: bold; font-size: 10px; }
    .no-print { margin-bottom: 12px; text-align: right; }
    @media print { .no-print { display: none; } body { padding: 0; } }
  </style>
</head>
<body>
  <div class="no-print">
    <button onclick="window.print()" style="padding:6px 14px;cursor:pointer;font-weight:bold;">Cetak / Simpan PDF</button>
  </div>
  <table class="kop-table">
    <tr><td class="kop-instansi">PEMERINTAH KABUPATEN PULAU TALIABU</td></tr>
    <tr><td class="kop-sub">RUMAH SAKIT UMUM DAERAH (RSUD) BOBONG</td></tr>
    <tr><td class="kop-alamat">Jl. Lintas Barat Desa Ratahaya, Kec. Taliabu Barat, Kab. Pulau Taliabu</td></tr>
  </table>
  <div class="judul">REKAP GAJI KARYAWAN</div>
  ' . ($periodeText ? '<div class="subjudul">' . $periodeText . '</div>' : '<br>') . '
  <table class="grid">
    <thead>
      <tr>
        <th class="tdisi_" rowspan="3">No</th>
        <th class="tdisi_" rowspan="3">Nama Pegawai <br>NIK</th>
        <th class="tdisi_" colspan="2">Masa Kerja</th>
        <th class="tdisi_" colspan="5">Penghasilan</th>
        <th class="tdisi_" rowspan="2" colspan="2">Potongan</th>
        <th class="tdisi_" rowspan="3">Jumlah Dikirim</th>
        <th class="tdisi_" rowspan="3">Tanda Tangan <br>No Rekening</th>
      </tr>
      <tr>
        <th rowspan="2" class="tdisi_">Tahun</th>
        <th rowspan="2" class="tdisi_">Bulan</th>
        <th rowspan="2" class="tdisi_">Gaji Pokok</th>
        <th colspan="4" class="tdisi_">Tunjangan</th>
      </tr>
      <tr>
        <th class="tdisi_">BPJS Kesehatan</th>
        <th class="tdisi_">BPJS Ketenagakerjaan<br>(JHT)</th>
        <th class="tdisi_">JKK</th>
        <th class="tdisi_">JKM</th>
        <th class="tdisi_">BPJS Kesehatan</th>
        <th class="tdisi_">BPJS Ketenagakerjaan<br>(JHT)</th>
      </tr>
      <tr class="row-nomor">
        <th class="tdisi_">1</th>
        <th class="tdisi_">2</th>
        <th class="tdisi_">3</th>
        <th class="tdisi_">4</th>
        <th class="tdisi_">5</th>
        <th class="tdisi_">6</th>
        <th class="tdisi_">7</th>
        <th class="tdisi_">8</th>
        <th class="tdisi_">9</th>
        <th class="tdisi_">10</th>
        <th class="tdisi_">11</th>
        <th class="tdisi_">12</th>
        <th class="tdisi_">13</th>
      </tr>
    </thead>
    <tbody>';

        $no = 1;
        $totGaji = 0;
        if (empty($rows)) {
            $html .= '<tr><td class="tdisi_" colspan="13">Tidak ada data rekap gaji pegawai</td></tr>';
        } else {
            foreach ($rows as $row) {
                $totGaji += (float)($row['gaji_kirim'] ?? 0);
                $rekInfo = !empty($row['nomor_rekening']) ? '<br><small>' . htmlspecialchars($row['nomor_rekening']) . '</small>' : '';
                $html .= '<tr>
                    <td class="tdisi_">' . $no . '.</td>
                    <td class="tdisi"><strong>' . htmlspecialchars($row['nama'] ?? '-') . '</strong><br>' . htmlspecialchars($row['nip'] ?? '-') . '</td>
                    <td class="tdisi_">' . (int)($row['masa_kerja_tahun'] ?? 0) . '</td>
                    <td class="tdisi_">' . (int)($row['masa_kerja_bulan'] ?? 0) . '</td>
                    <td class="tdisi_1">' . number_format((float)($row['gaji_pokok'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1">' . number_format((float)($row['bpjs'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1">' . number_format((float)($row['jht'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1">' . number_format((float)($row['jkk'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1">' . number_format((float)($row['jkm'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1">' . number_format((float)($row['potongan_bpjs'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1">' . number_format((float)($row['potongan_jht'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1"><strong>' . number_format((float)($row['gaji_kirim'] ?? 0), 0, ',', '.') . '</strong></td>
                    <td class="tdisi">' . $no . '.' . $rekInfo . '</td>
                </tr>';
                $no++;
            }
        }

        $html .= '
      <tr>
        <td class="tdisi_" colspan="4"><strong>TOTAL BAYAR</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float)($summary['total_gaji_pokok'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float)($summary['total_bpjs'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float)($summary['total_jht'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float)($summary['total_jkk'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float)($summary['total_jkm'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float)($summary['total_potongan_bpjs'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float)($summary['total_potongan_jht'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format($totGaji, 0, ',', '.') . '</strong></td>
        <td class="tdisi_"></td>
      </tr>
    </tbody>
  </table>
  <script>window.onload = function() { setTimeout(function(){ window.print(); }, 300); };</script>
</body>
</html>';

        if ($this->request->getGet('direct') == '1') {
            return $this->response->setHeader('Content-Type', 'text/html; charset=utf-8')->setBody($html);
        }

        $uploadDir = FCPATH . 'uploads';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0777, true);
        }
        $filename = 'rekap_gaji_pegawai_' . date('Ymd_His') . '.html';
        file_put_contents($uploadDir . '/' . $filename, $html);

        $fileUrl = base_url('public/uploads/' . $filename);
        return sendResponse(200, [['file' => $fileUrl]]);
    }
}
