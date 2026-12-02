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
     * Daftar Potongan Gaji per Pegawai
     * GET /api/payroll/potongan-gaji
     */
    public function potonganGaji()
    {
        $filters = [
            'kd_bagian'  => trim((string) ($this->request->getGet('kd_bagian') ?? '')),
            'id_pegawai' => trim((string) ($this->request->getGet('id_pegawai') ?? '')),
            'search'     => trim((string) ($this->request->getGet('search') ?? '')),
        ];

        $rows = $this->mPayroll->getPotonganGajiList($filters);
        return sendResponse(200, [
            'total' => count($rows),
            'data'  => $rows,
        ]);
    }

    /**
     * Save Potongan Gaji (Create / Update)
     * POST /api/payroll/potongan-gaji/save
     */
    public function savePotonganGaji()
    {
        $raw = $this->request->getJSON(true) ?: $this->request->getPost();
        $id = (int) ($raw['id'] ?? 0);
        $kdBagian = trim((string) ($raw['kd_bagian'] ?? ''));
        $idPegawai = trim((string) ($raw['id_pegawai'] ?? ''));

        if ($idPegawai === '') {
            return sendResponse(400, ['message' => 'Pegawai wajib dipilih']);
        }

        $fields = [
            'keterlambatan'     => 'Keterlambatan',
            'asuransi'          => 'Asuransi',
            'ikamada'           => 'Ikamada',
            'koperasi'          => 'Koperasi',
            'bpjs_kesehatan'    => 'BPJS Kesehatan',
            'bpjs_tenaga_kerja' => 'BPJS Tenaga Kerja',
            'pajak'             => 'Pajak',
            'potongan_khusus'   => 'Potongan diluar sistem (inputan khusus)',
        ];

        $cleanValues = [];
        foreach ($fields as $key => $label) {
            $val = trim((string) ($raw[$key] ?? ''));
            if ($val === '') {
                $cleanValues[$key] = '0';
                continue;
            }
            if (strpos($val, '.') === false && substr_count($val, ',') === 1) {
                $val = str_replace(',', '.', $val);
            }
            if (!is_numeric($val) || !is_finite((float) $val)) {
                return sendResponse(400, ['message' => "{$label} harus berupa angka yang valid"]);
            }
            $cleanValues[$key] = $val;
        }

        $saved = $this->mPayroll->savePotonganGaji(array_merge([
            'id'         => $id,
            'kd_bagian'  => $kdBagian,
            'id_pegawai' => $idPegawai,
        ], $cleanValues));

        if ($saved === null) {
            return sendResponse(404, ['message' => 'Data potongan gaji tidak ditemukan']);
        }

        return sendResponse(200, [
            'message' => $id > 0
                ? 'Potongan gaji berhasil diperbarui'
                : 'Potongan gaji berhasil ditambahkan',
            'data'    => $saved,
        ]);
    }

    /**
     * Delete Potongan Gaji
     * POST /api/payroll/potongan-gaji/delete/(:num)
     */
    public function deletePotonganGaji($id = null)
    {
        if (empty($id)) {
            $raw = $this->request->getJSON(true) ?: $this->request->getPost();
            $id = $raw['id'] ?? $this->request->getGet('id');
        }

        $numId = (int) $id;
        if ($numId <= 0) {
            return sendResponse(400, ['message' => 'ID Potongan Gaji tidak valid']);
        }

        $deleted = $this->mPayroll->deletePotonganGaji($numId);
        if (!$deleted) {
            return sendResponse(404, ['message' => 'Data potongan gaji tidak ditemukan']);
        }

        return sendResponse(200, ['message' => 'Potongan gaji berhasil dihapus']);
    }

    /**
     * Daftar Tunjangan Gaji per Pegawai
     * GET /api/payroll/tunjangan-gaji
     */
    public function tunjanganGaji()
    {
        $filters = [
            'kd_bagian'  => trim((string) ($this->request->getGet('kd_bagian') ?? '')),
            'id_pegawai' => trim((string) ($this->request->getGet('id_pegawai') ?? '')),
            'search'     => trim((string) ($this->request->getGet('search') ?? '')),
        ];

        $rows = $this->mPayroll->getTunjanganGajiList($filters);
        return sendResponse(200, [
            'total' => count($rows),
            'data'  => $rows,
        ]);
    }

    /**
     * Save Tunjangan Gaji (Create / Update)
     * POST /api/payroll/tunjangan-gaji/save
     */
    public function saveTunjanganGaji()
    {
        $raw = $this->request->getJSON(true) ?: $this->request->getPost();
        $id = (int) ($raw['id'] ?? 0);
        $kdBagian = trim((string) ($raw['kd_bagian'] ?? ''));
        $idPegawai = trim((string) ($raw['id_pegawai'] ?? ''));

        if ($idPegawai === '') {
            return sendResponse(400, ['message' => 'Pegawai wajib dipilih']);
        }

        $fields = [
            'jabatan'           => 'Jabatan',
            'bpjs_kesehatan'    => 'BPJS Kesehatan',
            'bpjs_tenaga_kerja' => 'BPJS Tenaga Kerja',
            'kinerja'           => 'Kinerja',
            'insentif'          => 'Insentif',
        ];

        $cleanValues = [];
        foreach ($fields as $key => $label) {
            $val = trim((string) ($raw[$key] ?? ''));
            if ($val === '') {
                $cleanValues[$key] = '0';
                continue;
            }
            if (strpos($val, '.') === false && substr_count($val, ',') === 1) {
                $val = str_replace(',', '.', $val);
            }
            if (!is_numeric($val) || !is_finite((float) $val)) {
                return sendResponse(400, ['message' => "{$label} harus berupa angka yang valid"]);
            }
            $cleanValues[$key] = $val;
        }

        $saved = $this->mPayroll->saveTunjanganGaji(array_merge([
            'id'         => $id,
            'kd_bagian'  => $kdBagian,
            'id_pegawai' => $idPegawai,
        ], $cleanValues));

        if ($saved === null) {
            return sendResponse(404, ['message' => 'Data tunjangan gaji tidak ditemukan']);
        }

        return sendResponse(200, [
            'message' => $id > 0
                ? 'Tunjangan gaji berhasil diperbarui'
                : 'Tunjangan gaji berhasil ditambahkan',
            'data'    => $saved,
        ]);
    }

    /**
     * Delete Tunjangan Gaji
     * POST /api/payroll/tunjangan-gaji/delete/(:num)
     */
    public function deleteTunjanganGaji($id = null)
    {
        if (empty($id)) {
            $raw = $this->request->getJSON(true) ?: $this->request->getPost();
            $id = $raw['id'] ?? $this->request->getGet('id');
        }

        $numId = (int) $id;
        if ($numId <= 0) {
            return sendResponse(400, ['message' => 'ID Tunjangan Gaji tidak valid']);
        }

        $deleted = $this->mPayroll->deleteTunjanganGaji($numId);
        if (!$deleted) {
            return sendResponse(404, ['message' => 'Data tunjangan gaji tidak ditemukan']);
        }

        return sendResponse(200, ['message' => 'Tunjangan gaji berhasil dihapus']);
    }

    /**
     * Resume Payroll Data per Periode
     * GET /api/payroll/resume-payroll
     */
    public function resumePayroll()
    {
        $tahunRaw = (int) ($this->request->getGet('tahun') ?? 0);
        $bulanRaw = (int) ($this->request->getGet('bulan') ?? 0);

        $tahun = $tahunRaw > 0 ? $tahunRaw : null;
        $bulan = ($bulanRaw >= 1 && $bulanRaw <= 12) ? $bulanRaw : null;

        $data = $this->mPayroll->getResumePayroll($tahun, $bulan);
        return sendResponse(200, $data);
    }

    /**
     * Cetak Resume Payroll (HTML Landscape A4)
     * GET/POST /api/payroll/resume-payroll/cetak
     */
    public function cetakResumePayroll()
    {
        helper(['common']);

        $tahun = (int) ($this->request->getVar('tahun') ?? 0);
        $bulan = (int) ($this->request->getVar('bulan') ?? 0);

        if ($tahun < 2000 || $tahun > 2100 || $bulan < 1 || $bulan > 12) {
            return sendResponse(400, ['message' => 'Tahun dan Bulan wajib dipilih']);
        }

        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $bulanLabel = strtoupper($namaBulan[$bulan] ?? (string) $bulan);

        $data = $this->mPayroll->getResumePayroll($tahun, $bulan);
        $rekap = $data['rekap'] ?? [];
        $grand = $data['grand_total'] ?? [];

        $namaRsPemerintah = env('app.nama_rs_pemerintah') ?: 'PEMERINTAH KABUPATEN PULAU TALIABU';
        $namaRs = env('app.nama_rs') ?: 'UOBK RUMAH SAKIT UMUM DAERAH';
        $alamatRs = env('app.alamat_rs') ?: 'Jl. Lintas Selatan, Desa Ratahaya, Kecamatan Taliabu Barat, Kabupaten Pulau Taliabu, Maluku Utara';
        $kotaRs = env('app.kota_rs') ?: 'Pulau Taliabu';

        $logoHtml = '';
        $logoPath = ROOTPATH . 'assets/logo_bobong.png';
        if (file_exists($logoPath)) {
            $logoSrc = 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath));
            $logoHtml = '<td style="width:72px;text-align:left;vertical-align:middle;"><img src="' . $logoSrc . '" alt="Logo" style="height:56px;width:auto;"></td>';
        }

        $rowsHtml = '';
        if (empty($rekap)) {
            $rowsHtml = '<tr><td colspan="10" style="text-align:center;padding:14px;font-style:italic;">Tidak ada data payroll pada periode ini.</td></tr>';
        } else {
            $no = 1;
            foreach ($rekap as $row) {
                $rowsHtml .= '<tr>'
                    . '<td class="c">' . $no++ . '.</td>'
                    . '<td>' . htmlspecialchars((string) ($row['nama_bagian'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</td>'
                    . '<td class="c">' . number_format((int) ($row['jml_pegawai'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($row['gaji_pokok'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($row['tunjangan_bpjs'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($row['tunjangan_tambahan'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($row['lembur_honor'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($row['total_bruto'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($row['total_potongan'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r"><strong>' . number_format((float) ($row['total_dibayarkan'] ?? 0), 0, ',', '.') . '</strong></td>'
                    . '</tr>';
            }
        }

        $tglCetak = function_exists('tgl_indo') ? tgl_indo(date('Y-m-d')) : date('d-m-Y');

        $html = '<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"/>
  <title>Resume Payroll ' . htmlspecialchars($bulanLabel . ' ' . $tahun, ENT_QUOTES, 'UTF-8') . '</title>
  <style>
    @page { size: A4 landscape; margin: 14mm 12mm; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #000; margin: 0; padding: 16px; }
    .no-print { margin-bottom: 12px; text-align: right; }
    @media print { .no-print { display: none; } body { padding: 0; } }
    .kop-wrap { width: 100%; border-collapse: collapse; border-bottom: 2px solid #000; margin-bottom: 12px; }
    .kop-wrap td { padding-bottom: 6px; }
    .kop-center { text-align: center; }
    .kop-instansi { font-size: 14px; font-weight: bold; text-transform: uppercase; }
    .kop-sub { font-size: 13px; font-weight: bold; text-transform: uppercase; }
    .kop-alamat { font-size: 10.5px; }
    .judul { text-align: center; font-size: 13px; font-weight: bold; text-transform: uppercase; margin: 10px 0 3px; }
    .subjudul { text-align: center; font-size: 11px; font-weight: bold; margin-bottom: 12px; }
    table.grid { width: 100%; border-collapse: collapse; font-size: 10.5px; }
    table.grid th, table.grid td { border: 1px solid #000; padding: 5px 6px; vertical-align: middle; }
    table.grid thead th { background-color: #f1f5f9; font-weight: bold; text-align: center; }
    .c { text-align: center; }
    .r { text-align: right; white-space: nowrap; }
    tr.total-row td { background-color: #f8fafc; font-weight: bold; }
    .ttd-wrap { width: 100%; margin-top: 24px; border-collapse: collapse; }
    .ttd-wrap td { text-align: center; vertical-align: top; }
  </style>
</head>
<body>
  <div class="no-print">
    <button onclick="window.print()" style="padding:6px 14px;cursor:pointer;font-weight:bold;">Cetak / Simpan PDF</button>
  </div>

  <table class="kop-wrap">
    <tr>
      ' . $logoHtml . '
      <td class="kop-center">
        <div class="kop-instansi">' . htmlspecialchars($namaRsPemerintah, ENT_QUOTES, 'UTF-8') . '</div>
        <div class="kop-sub">' . htmlspecialchars($namaRs, ENT_QUOTES, 'UTF-8') . '</div>
        <div class="kop-alamat">' . htmlspecialchars($alamatRs, ENT_QUOTES, 'UTF-8') . '</div>
      </td>
    </tr>
  </table>

  <div class="judul">RESUME PAYROLL PEGAWAI</div>
  <div class="subjudul">PERIODE : ' . htmlspecialchars($bulanLabel . ' ' . $tahun, ENT_QUOTES, 'UTF-8') . '</div>

  <table class="grid">
    <thead>
      <tr>
        <th style="width:36px;">No</th>
        <th>Unit Kerja / Bagian</th>
        <th style="width:72px;">Jml Pegawai</th>
        <th>Gaji Pokok</th>
        <th>Tunjangan BPJS/JHT/JKK/JKM</th>
        <th>Tunjangan Lain</th>
        <th>Lembur &amp; Honor</th>
        <th>Total Bruto</th>
        <th>Total Potongan</th>
        <th>Jumlah Dibayarkan</th>
      </tr>
    </thead>
    <tbody>
      ' . $rowsHtml . '
      <tr class="total-row">
        <td colspan="2" class="c">TOTAL KESELURUHAN</td>
        <td class="c">' . number_format((int) ($grand['total_pegawai'] ?? 0), 0, ',', '.') . '</td>
        <td class="r">' . number_format((float) ($grand['total_gapok'] ?? 0), 0, ',', '.') . '</td>
        <td class="r">' . number_format((float) ($grand['total_tunjangan_bpjs'] ?? 0), 0, ',', '.') . '</td>
        <td class="r">' . number_format((float) ($grand['total_tunjangan_tambahan'] ?? 0), 0, ',', '.') . '</td>
        <td class="r">' . number_format((float) ($grand['total_lembur_honor'] ?? 0), 0, ',', '.') . '</td>
        <td class="r">' . number_format((float) ($grand['total_bruto'] ?? 0), 0, ',', '.') . '</td>
        <td class="r">' . number_format((float) ($grand['total_potongan'] ?? 0), 0, ',', '.') . '</td>
        <td class="r">' . number_format((float) ($grand['total_dibayarkan'] ?? 0), 0, ',', '.') . '</td>
      </tr>
    </tbody>
  </table>

  <table class="ttd-wrap">
    <tr>
      <td style="width:65%;"></td>
      <td style="width:35%;">
        <div>' . htmlspecialchars($kotaRs, ENT_QUOTES, 'UTF-8') . ', ' . htmlspecialchars($tglCetak, ENT_QUOTES, 'UTF-8') . '</div>
        <div style="margin-top:4px;">Mengetahui,</div>
        <div style="height:58px;"></div>
        <div style="font-weight:bold;text-decoration:underline;">Bagian Keuangan / SDM</div>
      </td>
    </tr>
  </table>

  <script>window.onload = function() { setTimeout(function() { window.print(); }, 300); };</script>
</body>
</html>';

        return $this->response
            ->setHeader('Content-Type', 'text/html; charset=utf-8')
            ->setBody($html);
    }

    /**
     * Daftar Remunerasi Insentif / Component Index
     * GET /api/payroll/remunerasi-index
     */
    public function remunerasiIndex()
    {
        $filters = [
            'kd_bagian'  => trim((string) ($this->request->getGet('kd_bagian') ?? '')),
            'id_pegawai' => trim((string) ($this->request->getGet('id_pegawai') ?? '')),
            'search'     => trim((string) ($this->request->getGet('search') ?? '')),
        ];

        $rows = $this->mPayroll->getRemunerasiIndexList($filters);
        return sendResponse(200, [
            'total' => count($rows),
            'data'  => $rows,
        ]);
    }

    /**
     * Save Remunerasi Insentif / Component Index (Create / Update)
     * POST /api/payroll/remunerasi-index/save
     */
    public function saveRemunerasiIndex()
    {
        $raw = $this->request->getJSON(true) ?: $this->request->getPost();
        $id = (int) ($raw['id'] ?? 0);
        $kdBagian = trim((string) ($raw['kd_bagian'] ?? ''));
        $idPegawai = trim((string) ($raw['id_pegawai'] ?? ''));
        $indexKomponen = trim((string) ($raw['index_komponen'] ?? ''));
        $jenisIndex = trim((string) ($raw['jenis_index'] ?? ''));
        $nilai = trim((string) ($raw['nilai'] ?? ''));

        $allowedIndex = ['Basic Index', 'Comp', 'Risk', 'Emerge', 'Position', 'Revenu&Cost', 'Perf'];
        $allowedJenis = ['IDK', 'RAT', 'SC'];

        if ($idPegawai === '') {
            return sendResponse(400, ['message' => 'Pegawai wajib dipilih']);
        }
        if (!in_array($indexKomponen, $allowedIndex, true)) {
            return sendResponse(400, ['message' => 'INDEX wajib dipilih dengan opsi yang valid']);
        }
        if (!in_array($jenisIndex, $allowedJenis, true)) {
            return sendResponse(400, ['message' => 'JENIS INDEX wajib dipilih dengan opsi yang valid']);
        }
        if ($nilai === '') {
            return sendResponse(400, ['message' => 'Nilai wajib diisi']);
        }
        if (mb_strlen($nilai, 'UTF-8') > 255) {
            return sendResponse(400, ['message' => 'Nilai maksimal 255 karakter']);
        }

        $saved = $this->mPayroll->saveRemunerasiIndex([
            'id'             => $id,
            'kd_bagian'      => $kdBagian,
            'id_pegawai'     => $idPegawai,
            'index_komponen' => $indexKomponen,
            'jenis_index'    => $jenisIndex,
            'nilai'          => $nilai,
        ]);

        if ($saved === null) {
            return sendResponse(404, ['message' => 'Data remunerasi index tidak ditemukan']);
        }

        return sendResponse(200, [
            'message' => $id > 0
                ? 'Data remunerasi index berhasil diperbarui'
                : 'Data remunerasi index berhasil ditambahkan',
            'data'    => $saved,
        ]);
    }

    /**
     * Delete Remunerasi Insentif / Component Index
     * POST /api/payroll/remunerasi-index/delete/(:num)
     */
    public function deleteRemunerasiIndex($id = null)
    {
        if (empty($id)) {
            $raw = $this->request->getJSON(true) ?: $this->request->getPost();
            $id = $raw['id'] ?? $this->request->getGet('id');
        }

        $numId = (int) $id;
        if ($numId <= 0) {
            return sendResponse(400, ['message' => 'ID Remunerasi Index tidak valid']);
        }

        $deleted = $this->mPayroll->deleteRemunerasiIndex($numId);
        if (!$deleted) {
            return sendResponse(404, ['message' => 'Data remunerasi index tidak ditemukan']);
        }

        return sendResponse(200, ['message' => 'Data remunerasi index berhasil dihapus']);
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

        helper('printing');
        $root = getenv('app.root');
        if (empty($root) || !is_dir($root)) {
            $root = realpath(dirname(__DIR__, 2));
        }
        $cetakDir = rtrim((string)$root, '/\\') . '/cetak';
        if (!is_dir($cetakDir)) {
            @mkdir($cetakDir, 0777, true);
        }
        $filename = 'rekap_gaji_pegawai_' . date('Ymd_His') . '.html';
        file_put_contents($cetakDir . '/' . $filename, $html);

        $fileUrl = resolve_api_base_url($root) . '/cetak/' . $filename;
        return sendResponse(200, [['file' => $fileUrl]]);
    }

    /**
     * Master data for Slip Gaji (years, months)
     * GET /api/payroll/slip-gaji
     */
    public function slipGaji()
    {
        $data = $this->mPayroll->getSlipGajiMaster();
        return sendResponse(200, $data);
    }

    /**
     * Cetak Slip Gaji Pegawai (HTML Portrait A4)
     * GET/POST /api/payroll/slip-gaji/cetak
     */
    public function cetakSlipGaji()
    {
        helper(['common']);

        $idPegawai = trim((string) ($this->request->getVar('id_pegawai') ?? ''));
        $tahun = (int) ($this->request->getVar('tahun') ?? 0);
        $bulan = (int) ($this->request->getVar('bulan') ?? 0);

        if ($idPegawai === '' || $tahun < 2000 || $tahun > 2100 || $bulan < 1 || $bulan > 12) {
            return sendResponse(400, ['message' => 'Pegawai, Tahun, dan Bulan wajib dipilih']);
        }

        $slip = $this->mPayroll->getSlipGaji($idPegawai, $tahun, $bulan);
        if (!$slip) {
            return sendResponse(404, ['message' => 'Data pegawai / penggajian tidak ditemukan']);
        }

        $namaRsPemerintah = env('app.nama_rs_pemerintah') ?: 'PEMERINTAH KABUPATEN PULAU TALIABU';
        $namaRs = env('app.nama_rs') ?: 'UOBK RUMAH SAKIT UMUM DAERAH';
        $alamatRs = env('app.alamat_rs') ?: 'Jl. Lintas Selatan, Desa Ratahaya, Kecamatan Taliabu Barat, Kabupaten Pulau Taliabu, Maluku Utara';
        $kotaRs = env('app.kota_rs') ?: 'Pulau Taliabu';

        $logoHtml = '';
        $logoPath = ROOTPATH . 'assets/logo_bobong.png';
        if (file_exists($logoPath)) {
            $logoSrc = 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath));
            $logoHtml = '<td style="width:70px;text-align:left;vertical-align:middle;"><img src="' . $logoSrc . '" alt="Logo" style="height:54px;width:auto;"></td>';
        }

        $penerimaanRows = '';
        foreach ($slip['penerimaan'] as $item) {
            $penerimaanRows .= '<tr>'
                . '<td style="padding:4px 6px;">' . htmlspecialchars($item['nama'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td style="width:20px;text-align:right;padding:4px 2px;">Rp</td>'
                . '<td style="width:110px;text-align:right;padding:4px 6px;">' . number_format((float) $item['nominal'], 0, ',', '.') . '</td>'
                . '</tr>';
        }

        $potonganRows = '';
        foreach ($slip['potongan'] as $item) {
            $potonganRows .= '<tr>'
                . '<td style="padding:4px 6px;">' . htmlspecialchars($item['nama'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td style="width:20px;text-align:right;padding:4px 2px;">Rp</td>'
                . '<td style="width:110px;text-align:right;padding:4px 6px;">' . number_format((float) $item['nominal'], 0, ',', '.') . '</td>'
                . '</tr>';
        }

        $tglCetak = function_exists('tgl_indo') ? tgl_indo(date('Y-m-d')) : date('d-m-Y');

        $html = '<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"/>
  <title>Slip Gaji - ' . htmlspecialchars($slip['nama_pegawai'], ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars($slip['bulan_label'] . ' ' . $slip['tahun'], ENT_QUOTES, 'UTF-8') . ')</title>
  <style>
    @page { size: A4 portrait; margin: 12mm 15mm; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #111; margin: 0; padding: 18px; }
    .no-print { margin-bottom: 14px; text-align: right; }
    .no-print button { padding: 6px 14px; cursor: pointer; font-weight: bold; border-radius: 4px; border: 1px solid #777; background: #2f3542; color: #fff; }
    .no-print button:hover { background: #1e222a; }
    @media print { .no-print { display: none; } body { padding: 0; } }
    .kop-wrap { width: 100%; border-collapse: collapse; border-bottom: 2px solid #000; margin-bottom: 12px; }
    .kop-wrap td { padding-bottom: 6px; }
    .kop-center { text-align: center; }
    .kop-instansi { font-size: 13.5px; font-weight: bold; text-transform: uppercase; }
    .kop-sub { font-size: 12.5px; font-weight: bold; text-transform: uppercase; }
    .kop-alamat { font-size: 10px; color: #333; }
    .title-box { text-align: center; margin: 10px 0 14px; }
    .title-box .title { font-size: 14px; font-weight: bold; text-transform: uppercase; text-decoration: underline; letter-spacing: 0.5px; }
    .title-box .period { font-size: 11.5px; font-weight: bold; margin-top: 3px; }
    .info-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 11px; }
    .info-table td { padding: 3px 4px; vertical-align: top; }
    .section-wrap { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
    .section-wrap > tbody > tr > td { width: 50%; vertical-align: top; }
    .table-slip { width: 100%; border-collapse: collapse; font-size: 10.5px; border: 1px solid #444; }
    .table-slip th { background-color: #f1f5f9; border: 1px solid #444; padding: 6px; text-align: left; font-weight: bold; }
    .table-slip td { border: 1px solid #ddd; }
    .table-slip tfoot td { font-weight: bold; background-color: #f8fafc; border-top: 2px solid #444; padding: 6px; }
    .thp-box { border: 2px solid #222; background-color: #f9fbfd; padding: 10px 14px; margin-top: 14px; border-radius: 4px; }
    .terbilang-text { font-style: italic; font-size: 11px; color: #2d3436; margin-top: 4px; border-top: 1px dashed #bbb; padding-top: 4px; }
    .ttd-table { width: 100%; margin-top: 26px; border-collapse: collapse; font-size: 11px; }
    .ttd-table td { text-align: center; vertical-align: top; width: 50%; }
  </style>
</head>
<body>
  <div class="no-print">
    <button onclick="window.print()">Cetak Slip Gaji</button>
  </div>

  <table class="kop-wrap">
    <tr>
      ' . $logoHtml . '
      <td class="kop-center">
        <div class="kop-instansi">' . htmlspecialchars($namaRsPemerintah, ENT_QUOTES, 'UTF-8') . '</div>
        <div class="kop-sub">' . htmlspecialchars($namaRs, ENT_QUOTES, 'UTF-8') . '</div>
        <div class="kop-alamat">' . htmlspecialchars($alamatRs, ENT_QUOTES, 'UTF-8') . '</div>
      </td>
    </tr>
  </table>

  <div class="title-box">
    <div class="title">SLIP PEMBAYARAN GAJI PEGAWAI</div>
    <div class="period">Periode: ' . htmlspecialchars($slip['bulan_label'] . ' ' . $slip['tahun'], ENT_QUOTES, 'UTF-8') . '</div>
  </div>

  <table class="info-table">
    <tr>
      <td style="width:15%;font-weight:bold;">NIP</td>
      <td style="width:35%;">: ' . htmlspecialchars($slip['nip'], ENT_QUOTES, 'UTF-8') . '</td>
      <td style="width:18%;font-weight:bold;">Jabatan</td>
      <td style="width:32%;">: ' . htmlspecialchars($slip['nama_jabatan'], ENT_QUOTES, 'UTF-8') . '</td>
    </tr>
    <tr>
      <td style="font-weight:bold;">Nama Pegawai</td>
      <td>: <strong>' . htmlspecialchars($slip['nama_pegawai'], ENT_QUOTES, 'UTF-8') . '</strong></td>
      <td style="font-weight:bold;">Bagian / Unit</td>
      <td>: ' . htmlspecialchars($slip['nama_bagian'], ENT_QUOTES, 'UTF-8') . '</td>
    </tr>
  </table>

  <table class="section-wrap" style="table-layout:fixed;">
    <tr>
      <td style="padding-right:8px;">
        <table class="table-slip">
          <thead>
            <tr>
              <th colspan="3">A. PENERIMAAN / PENGHASILAN</th>
            </tr>
          </thead>
          <tbody>
            ' . $penerimaanRows . '
          </tbody>
          <tfoot>
            <tr>
              <td>TOTAL PENERIMAAN</td>
              <td style="text-align:right;">Rp</td>
              <td style="text-align:right;">' . number_format((float) $slip['total_penerimaan'], 0, ',', '.') . '</td>
            </tr>
          </tfoot>
        </table>
      </td>
      <td style="padding-left:8px;">
        <table class="table-slip">
          <thead>
            <tr>
              <th colspan="3">B. POTONGAN</th>
            </tr>
          </thead>
          <tbody>
            ' . $potonganRows . '
          </tbody>
          <tfoot>
            <tr>
              <td>TOTAL POTONGAN</td>
              <td style="text-align:right;">Rp</td>
              <td style="text-align:right;">' . number_format((float) $slip['total_potongan'], 0, ',', '.') . '</td>
            </tr>
          </tfoot>
        </table>
      </td>
    </tr>
  </table>

  <div class="thp-box">
    <div style="width:100%;overflow:hidden;">
      <span style="float:left;font-size:12.5px;font-weight:bold;">PENGHASILAN BERSIH (TAKE HOME PAY)</span>
      <span style="float:right;font-size:14.5px;font-weight:bold;color:#1e3799;">Rp ' . number_format((float) $slip['take_home_pay'], 0, ',', '.') . '</span>
    </div>
    <div style="clear:both;"></div>
    <div class="terbilang-text">
      Terbilang: <strong># ' . htmlspecialchars($slip['terbilang'], ENT_QUOTES, 'UTF-8') . ' #</strong>
    </div>
  </div>

  <table class="ttd-table">
    <tr>
      <td>
        <div>Pegawai Yang Menerima,</div>
        <div style="height:60px;"></div>
        <div style="font-weight:bold;text-decoration:underline;">' . htmlspecialchars($slip['nama_pegawai'], ENT_QUOTES, 'UTF-8') . '</div>
        <div>NIP. ' . htmlspecialchars($slip['nip'], ENT_QUOTES, 'UTF-8') . '</div>
      </td>
      <td>
        <div>' . htmlspecialchars($kotaRs, ENT_QUOTES, 'UTF-8') . ', ' . htmlspecialchars($tglCetak, ENT_QUOTES, 'UTF-8') . '</div>
        <div>Bendahara Pengeluaran,</div>
        <div style="height:60px;"></div>
        <div style="font-weight:bold;text-decoration:underline;">Bagian Keuangan RSUD</div>
        <div>NIP. -</div>
      </td>
    </tr>
  </table>

  <script>window.onload = function() { setTimeout(function() { window.print(); }, 300); };</script>
</body>
</html>';

        return $this->response
            ->setHeader('Content-Type', 'text/html; charset=utf-8')
            ->setBody($html);
    }
}
