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

    private function getRequestPayload(): array
    {
        $json = $this->request->is('json') ? $this->request->getJSON(true) : null;
        if (is_array($json) && !empty($json)) {
            $raw = $json;
        } else {
            $post = $this->request->getPost();
            $rawInput = $this->request->getRawInput();
            $raw = is_array($post) && !empty($post) ? $post : (is_array($rawInput) ? $rawInput : []);
        }

        foreach ($raw as $k => $v) {
            if (is_string($v)) {
                $trimmed = trim($v);
                $lower = strtolower($trimmed);
                if ($lower === 'null' || $lower === 'undefined') {
                    $raw[$k] = null;
                }
            }
        }
        return $raw;
    }

    private function getFilterParam(string $key, $default = null)
    {
        $val = $this->request->getGet($key);
        if ($val === null || $val === '') {
            $val = $this->request->getPost($key);
        }
        if (($val === null || $val === '') && $this->request->is('json')) {
            $json = $this->request->getJSON(true);
            if (is_array($json) && array_key_exists($key, $json)) {
                $val = $json[$key];
            }
        }
        if ($val === null) {
            return $default;
        }
        if (is_string($val)) {
            $trimmed = trim($val);
            $lower = strtolower($trimmed);
            if ($trimmed === '' || $lower === 'null' || $lower === 'undefined') {
                return $default;
            }
            return $trimmed;
        }
        return $val;
    }

    private function clampPagination(): array
    {
        $limit = max(1, min(1000, (int) ($this->request->getGet('limit') ?? 50)));
        $offset = max(0, (int) ($this->request->getGet('offset') ?? 0));
        return [$limit, $offset];
    }

    private function isValidDateYmd(?string $val): bool
    {
        if ($val === null || $val === '') {
            return false;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
            return false;
        }
        $dt = \DateTime::createFromFormat('Y-m-d', $val);
        return $dt !== false && $dt->format('Y-m-d') === $val;
    }

    private function sendPrintError(int $status, string $message)
    {
        $accept = strtolower((string) $this->request->getHeaderLine('Accept'));
        if (strpos($accept, 'text/html') !== false || strpos($accept, 'application/xhtml') !== false || $accept === '' || $accept === '*/*') {
            $safe = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
            $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Pemberitahuan</title>'
                . '<style>body{font-family:Arial,Helvetica,sans-serif;background:#f8fafc;color:#1e293b;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;}'
                . '.box{max-width:460px;background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:24px 28px;text-align:center;box-shadow:0 4px 14px rgba(15,23,42,.08);}'
                . 'h3{margin:0 0 8px;color:#b45309;}p{margin:0 0 16px;font-size:14px;color:#475569;}'
                . 'button{padding:7px 16px;border-radius:6px;border:1px solid #94a3b8;background:#fff;cursor:pointer;font-weight:600;}</style></head>'
                . '<body><div class="box"><h3>Data Tidak Dapat Dicetak</h3><p>' . $safe . '</p>'
                . '<button onclick="window.close()">Tutup</button></div></body></html>';
            return $this->response
                ->setStatusCode($status)
                ->setHeader('Content-Type', 'text/html; charset=utf-8')
                ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
                ->setHeader('X-Content-Type-Options', 'nosniff')
                ->setBody($html);
        }
        return sendResponse($status, ['message' => $message]);
    }

    /**
     * Master dropdowns & filters
     * GET /api/payroll/master
     */
    public function getMaster()
    {
        try {
            $kdBagian = $this->getFilterParam('kd_bagian');

            $bagian  = $this->mPayroll->getBagianList();
            $jabatan = $this->mPayroll->getJabatanList();
            $pegawai = $this->mPayroll->getPegawaiList($kdBagian);

            return sendResponse(200, [
                'bagian'  => $bagian,
                'jabatan' => $jabatan,
                'pegawai' => $pegawai
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::getMaster error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * List payroll records with filters & summary
     * GET /api/payroll/list
     */
    public function list()
    {
        try {
            $filters = [
                'kd_bagian'      => $this->getFilterParam('kd_bagian'),
                'id_pegawai'     => $this->getFilterParam('id_pegawai'),
                'status_approve' => $this->getFilterParam('status_approve'),
                'periode'        => $this->getFilterParam('periode'),
                'tgl_mulai'      => $this->getFilterParam('tgl_mulai'),
                'tgl_sampai'     => $this->getFilterParam('tgl_sampai'),
                'search'         => $this->getFilterParam('search'),
            ];

            [$limit, $offset] = $this->clampPagination();

            $result = $this->mPayroll->getPayrollList($filters, $limit, $offset);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::list error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Get single payroll detail
     * GET /api/payroll/detail/(:num)
     */
    public function detail($idGaji = null)
    {
        try {
            $numId = (int) $idGaji;
            if ($numId <= 0) {
                return sendResponse(400, ['message' => 'Parameter id_gaji tidak valid']);
            }

            $detail = $this->mPayroll->getPayrollDetail($numId);
            if (!$detail) {
                return sendResponse(404, ['message' => 'Data penggajian tidak ditemukan']);
            }

            return sendResponse(200, $detail);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::detail error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Batch generate payroll for period
     * POST /api/payroll/generate
     */
    public function generate()
    {
        try {
            $raw = $this->getRequestPayload();

            $periode = trim((string) ($raw['periode'] ?? date('Y-m')));
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
                return sendResponse(422, ['message' => 'Format periode wajib YYYY-MM']);
            }

            $kdBagian = !empty($raw['kd_bagian']) && $raw['kd_bagian'] !== '-' && $raw['kd_bagian'] !== 'all'
                ? trim((string) $raw['kd_bagian'])
                : null;

            $hasGapok = array_key_exists('default_gapok', $raw) && $raw['default_gapok'] !== null && $raw['default_gapok'] !== '';
            $defaultGapok = $hasGapok ? (float) $raw['default_gapok'] : 3500000.0;
            if (!is_finite($defaultGapok) || $defaultGapok < 0) {
                return sendResponse(422, ['message' => 'Default gaji pokok harus >= 0']);
            }

            $hasUmk = array_key_exists('default_umk', $raw) && $raw['default_umk'] !== null && $raw['default_umk'] !== '';
            $defaultUmk = $hasUmk ? (float) $raw['default_umk'] : 3000000.0;
            if (!is_finite($defaultUmk) || $defaultUmk < 0) {
                return sendResponse(422, ['message' => 'Default UMK harus >= 0']);
            }

            $nipFilter = trim((string) ($raw['nip_filter'] ?? 'all'));
            if (!in_array($nipFilter, ['all', 'pns', 'non_pns'], true)) {
                return sendResponse(422, ['message' => 'Filter status kepegawaian tidak valid']);
            }

            $res = $this->mPayroll->generatePayrollBatch($periode, $kdBagian, $defaultGapok, $defaultUmk, $nipFilter);
            return sendResponse(200, [
                'message' => "Penggajian periode {$periode} berhasil diproses",
                'result'  => $res
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::generate error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Save/update single payroll record
     * POST /api/payroll/save
     */
    public function save()
    {
        try {
            $raw = $this->getRequestPayload();

            if (empty($raw['id_pegawai'])) {
                return sendResponse(400, ['message' => 'ID Pegawai wajib diisi']);
            }

            $numFields = ['gaji_pokok', 'tunjangan_bpjs', 'tunjangan_jht', 'tunjangan_jkk', 'tunjangan_jkm', 'potongan_bpjs', 'potongan_jht', 'lembur', 'honor'];
            foreach ($numFields as $nf) {
                if (isset($raw[$nf]) && $raw[$nf] !== '' && (!is_numeric($raw[$nf]) || (float) $raw[$nf] < 0)) {
                    return sendResponse(422, ['message' => 'Komponen nominal penggajian harus berupa angka >= 0']);
                }
            }

            $res = $this->mPayroll->savePayrollItem($raw);
            if (($res['error'] ?? null) === 'not_found') {
                return sendResponse(404, ['message' => 'Data penggajian tidak ditemukan']);
            }
            if (($res['error'] ?? null) === 'approved') {
                return sendResponse(422, ['message' => 'Data penggajian yang sudah disetujui tidak dapat diubah']);
            }
            if (($res['error'] ?? null) === 'duplicate') {
                return sendResponse(409, ['message' => 'Data penggajian pegawai pada periode tersebut sudah ada']);
            }

            return sendResponse(200, [
                'message' => 'Data penggajian berhasil disimpan',
                'result'  => $res
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::save error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Delete payroll record
     * POST /api/payroll/delete/(:num) or DELETE
     */
    public function delete($idGaji = null)
    {
        try {
            if (empty($idGaji)) {
                $raw = $this->getRequestPayload();
                $idGaji = $raw['id_gaji'] ?? null;
            }

            $numId = (int) $idGaji;
            if ($numId <= 0) {
                return sendResponse(400, ['message' => 'ID Gaji tidak valid']);
            }

            $status = $this->mPayroll->deletePayrollItem($numId);
            if ($status === 'not_found') {
                return sendResponse(404, ['message' => 'Data penggajian tidak ditemukan']);
            }
            if ($status === 'approved') {
                return sendResponse(422, ['message' => 'Data penggajian yang sudah disetujui tidak dapat dihapus']);
            }

            return sendResponse(200, ['message' => 'Data penggajian berhasil dihapus']);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::delete error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Batch approve payroll records
     * POST /api/payroll/approve
     */
    public function approve()
    {
        try {
            $raw = $this->getRequestPayload();
            $ids = $raw['ids'] ?? [];
            if (is_string($ids)) {
                $decoded = json_decode($ids, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $ids = $decoded;
                } else {
                    $ids = array_filter(array_map('trim', explode(',', $ids)), static fn($v) => $v !== '');
                }
            }
            if (!is_array($ids)) {
                $ids = [];
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($v) => $v > 0)));

            $status = isset($raw['status']) ? (int) $raw['status'] : 1;
            if (!in_array($status, [0, 1], true)) {
                return sendResponse(422, ['message' => 'Status approval harus 0 atau 1']);
            }

            if (empty($ids)) {
                return sendResponse(400, ['message' => 'Pilih data gaji yang akan diapprove']);
            }

            $affected = $this->mPayroll->approvePayroll($ids, $status);
            if ($affected <= 0) {
                return sendResponse(404, ['message' => 'Data penggajian tidak ditemukan atau status tidak berubah']);
            }

            return sendResponse(200, [
                'message'  => "Sebanyak {$affected} data gaji berhasil diperbarui statusnya",
                'affected' => $affected
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::approve error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Rekapitulasi Gaji per Bagian
     * GET /api/payroll/rekap
     */
    public function rekap()
    {
        try {
            $periode = $this->getFilterParam('periode') ?? date('Y-m');
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
                return sendResponse(422, ['message' => 'Format periode harus YYYY-MM']);
            }
            $kdBagian = $this->getFilterParam('kd_bagian');

            $result = $this->mPayroll->getRekapGaji($periode, $kdBagian);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::rekap error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Rekap Potongan Absensi & Keterlambatan
     * GET /api/payroll/potongan-absensi
     */
    public function potonganAbsensi()
    {
        try {
            $startDate = $this->getFilterParam('start_date') ?? date('Y-m-01');
            $endDate   = $this->getFilterParam('end_date') ?? date('Y-m-t');
            if (!$this->isValidDateYmd($startDate) || !$this->isValidDateYmd($endDate)) {
                return sendResponse(422, ['message' => 'Format tanggal wajib YYYY-MM-DD']);
            }
            if ($startDate > $endDate) {
                return sendResponse(422, ['message' => 'Tanggal mulai tidak boleh lebih besar dari tanggal selesai']);
            }
            $kdBagian  = $this->getFilterParam('kd_bagian');

            $result = $this->mPayroll->getPotonganAbsensi($startDate, $endDate, $kdBagian);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::potonganAbsensi error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Rekap Potongan Gaji Pegawai (detail per hari)
     * GET /api/absensi/gaji/rekap-potongan-gaji
     * GET /api/payroll/rekap-potongan-gaji
     */
    public function rekapPotonganGaji()
    {
        try {
            $tglMulai = $this->getFilterParam('tgl_mulai');
            $tglSampai = $this->getFilterParam('tgl_sampai');
            if ($tglMulai !== null && !$this->isValidDateYmd($tglMulai)) {
                return sendResponse(422, ['message' => 'Format tgl_mulai wajib YYYY-MM-DD']);
            }
            if ($tglSampai !== null && !$this->isValidDateYmd($tglSampai)) {
                return sendResponse(422, ['message' => 'Format tgl_sampai wajib YYYY-MM-DD']);
            }
            if ($tglMulai !== null && $tglSampai !== null && $tglMulai > $tglSampai) {
                return sendResponse(422, ['message' => 'Tanggal mulai tidak boleh melebihi tanggal sampai']);
            }

            $filters = [
                'kd_bagian'  => $this->getFilterParam('kd_bagian') ?? $this->getFilterParam('bagian'),
                'id_pegawai' => $this->getFilterParam('id_pegawai') ?? $this->getFilterParam('pegawai'),
                'tgl_mulai'  => $tglMulai,
                'tgl_sampai' => $tglSampai,
            ];

            $result = $this->mPayroll->getRekapPotonganGaji($filters);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::rekapPotonganGaji error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Master Tarif & Komponen
     * GET /api/payroll/master-tarif
     */
    public function masterTarif()
    {
        try {
            $data = $this->mPayroll->getMasterTarif();
            return sendResponse(200, $data);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::masterTarif error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Save Master Gaji Pokok
     * POST /api/payroll/master-tarif/gaji
     */
    public function saveTarifGaji()
    {
        try {
            $raw = $this->getRequestPayload();
            if (empty($raw['kd_jabatan']) || !isset($raw['gaji_pokok']) || $raw['gaji_pokok'] === '') {
                return sendResponse(400, ['message' => 'Jabatan dan Gaji Pokok wajib diisi']);
            }
            if (!is_numeric($raw['gaji_pokok']) || (float) $raw['gaji_pokok'] < 0) {
                return sendResponse(422, ['message' => 'Gaji Pokok harus berupa angka >= 0']);
            }

            $res = $this->mPayroll->saveMasterTarifGaji($raw);
            if ($res === null) {
                return sendResponse(404, ['message' => 'Data tarif gaji pokok tidak ditemukan']);
            }
            return sendResponse(200, ['message' => 'Tarif gaji pokok berhasil disimpan', 'data' => $res]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::saveTarifGaji error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Save Master UMK
     * POST /api/payroll/master-tarif/umk
     */
    public function saveTarifUmk()
    {
        try {
            $raw = $this->getRequestPayload();
            if (empty($raw['kd_jabatan']) || empty($raw['tahun_umk']) || !isset($raw['umk']) || $raw['umk'] === '') {
                return sendResponse(400, ['message' => 'Jabatan, Tahun, dan Nominal UMK wajib diisi']);
            }
            $tahunUmk = (int) $raw['tahun_umk'];
            if ($tahunUmk < 2000 || $tahunUmk > 2100) {
                return sendResponse(422, ['message' => 'Tahun UMK harus valid (2000 - 2100)']);
            }
            if (!is_numeric($raw['umk']) || (float) $raw['umk'] < 0) {
                return sendResponse(422, ['message' => 'Nominal UMK harus berupa angka >= 0']);
            }

            $res = $this->mPayroll->saveMasterTarifUmk($raw);
            if ($res === null) {
                return sendResponse(404, ['message' => 'Data UMK tidak ditemukan']);
            }
            return sendResponse(200, ['message' => 'Data UMK berhasil disimpan', 'data' => $res]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::saveTarifUmk error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Save Master Potongan
     * POST /api/payroll/master-tarif/potongan
     */
    public function saveTarifPotongan()
    {
        try {
            $raw = $this->getRequestPayload();
            $jenis = $raw['Jenis_potongan'] ?? ($raw['jenis_potongan'] ?? null);
            if (!isset($raw['menit_awal']) || !isset($raw['menit_akhir']) || empty($jenis) || !isset($raw['presentase_pot'])) {
                return sendResponse(400, ['message' => 'Parameter aturan potongan tidak lengkap']);
            }
            $raw['Jenis_potongan'] = (int) $jenis;
            if (!in_array($raw['Jenis_potongan'], [1, 2], true)) {
                return sendResponse(422, ['message' => 'Jenis potongan harus 1 (Terlambat) atau 2 (Pulang Awal)']);
            }
            if (!is_numeric($raw['menit_awal']) || !is_numeric($raw['menit_akhir']) || !is_numeric($raw['presentase_pot'])) {
                return sendResponse(422, ['message' => 'Nilai menit dan potongan harus berupa angka']);
            }
            if ((float) $raw['menit_awal'] < 0 || (float) $raw['menit_akhir'] < 0 || (float) $raw['presentase_pot'] < 0) {
                return sendResponse(422, ['message' => 'Nilai menit dan potongan tidak boleh negatif']);
            }
            if ((float) $raw['menit_awal'] > (float) $raw['menit_akhir']) {
                return sendResponse(422, ['message' => 'Menit awal tidak boleh lebih besar dari menit akhir']);
            }

            $res = $this->mPayroll->saveMasterPotongan($raw);
            if ($res === null) {
                return sendResponse(404, ['message' => 'Aturan potongan absensi tidak ditemukan']);
            }
            return sendResponse(200, ['message' => 'Aturan potongan absensi berhasil disimpan', 'data' => $res]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::saveTarifPotongan error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Delete Master Potongan
     * POST /api/payroll/master-tarif/potongan/delete/(:num)
     */
    public function deleteTarifPotongan($idPotongan = null)
    {
        try {
            if (empty($idPotongan)) {
                $raw = $this->getRequestPayload();
                $idPotongan = $raw['id_potongan'] ?? null;
            }

            $numId = (int) $idPotongan;
            if ($numId <= 0) {
                return sendResponse(400, ['message' => 'ID Potongan tidak valid']);
            }

            $deleted = $this->mPayroll->deleteMasterPotongan($numId);
            if (!$deleted) {
                return sendResponse(404, ['message' => 'Aturan potongan tidak ditemukan']);
            }
            return sendResponse(200, ['message' => 'Aturan potongan berhasil dihapus']);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::deleteTarifPotongan error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Koefisien Dasar Gaji (Dasar Gaji)
     * GET /api/payroll/koefisien-dasar-gaji
     */
    public function koefisienDasarGaji()
    {
        try {
            $search = trim((string) ($this->getFilterParam('search', '') ?? ''));
            $rows = $this->mPayroll->getKoefisienDasarGajiList($search);
            return sendResponse(200, [
                'total' => count($rows),
                'data'  => $rows,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::koefisienDasarGaji error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Save Koefisien Dasar Gaji (Create / Update)
     * POST /api/payroll/koefisien-dasar-gaji/save
     */
    public function saveKoefisienDasarGaji()
    {
        try {
            $raw = $this->getRequestPayload();
            $id = (int) ($raw['id'] ?? 0);
            $dasarGaji = trim((string) ($raw['dasar_gaji'] ?? ''));

            if ($dasarGaji === '') {
                return sendResponse(400, ['message' => 'Dasar Gaji wajib diisi']);
            }
            if (mb_strlen($dasarGaji, 'UTF-8') > 255) {
                return sendResponse(422, ['message' => 'Dasar Gaji maksimal 255 karakter']);
            }

            $koefRaw = trim((string) ($raw['koefisien'] ?? ''));
            if ($koefRaw !== '' && strpos($koefRaw, '.') === false && substr_count($koefRaw, ',') === 1) {
                $koefRaw = str_replace(',', '.', $koefRaw);
            }

            if ($koefRaw === '' || !is_numeric($koefRaw) || !is_finite((float) $koefRaw) || (float) $koefRaw < 0) {
                return sendResponse(400, ['message' => 'Koefisien Dasar Gaji wajib diisi dengan angka >= 0']);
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
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::saveKoefisienDasarGaji error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Delete Koefisien Dasar Gaji
     * POST /api/payroll/koefisien-dasar-gaji/delete/(:num)
     */
    public function deleteKoefisienDasarGaji($id = null)
    {
        try {
            if (empty($id)) {
                $raw = $this->getRequestPayload();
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
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::deleteKoefisienDasarGaji error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Master dropdowns untuk Kenaikan Masa Kerja Golongan Gaji
     * GET /api/payroll/kenaikan-golongan/master
     */
    public function kenaikanGolonganMaster()
    {
        try {
            return sendResponse(200, $this->mPayroll->getKenaikanGolonganMaster());
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::kenaikanGolonganMaster error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Daftar Kenaikan Antar Golongan / MKG
     * GET /api/payroll/kenaikan-golongan
     */
    public function kenaikanGolongan()
    {
        try {
            $search = trim((string) ($this->getFilterParam('search', '') ?? ''));
            $rows = $this->mPayroll->getKenaikanGolonganList($search);
            return sendResponse(200, [
                'total' => count($rows),
                'data'  => $rows,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::kenaikanGolongan error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Save Kenaikan Antar Golongan (Create / Update)
     * POST /api/payroll/kenaikan-golongan/save
     */
    public function saveKenaikanGolongan()
    {
        try {
            $raw = $this->getRequestPayload();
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
            if ($mkg === '' || !ctype_digit($mkg) || (int) $mkg > 33) {
                return sendResponse(400, ['message' => 'MKG wajib dipilih antara 0 - 33 Tahun']);
            }

            $nilaiRaw = trim((string) ($raw['nilai'] ?? ''));
            if ($nilaiRaw !== '' && strpos($nilaiRaw, '.') === false && substr_count($nilaiRaw, ',') === 1) {
                $nilaiRaw = str_replace(',', '.', $nilaiRaw);
            }

            if ($nilaiRaw === '' || !is_numeric($nilaiRaw) || !is_finite((float) $nilaiRaw) || (float) $nilaiRaw < 0) {
                return sendResponse(400, ['message' => 'Nilai wajib diisi dengan angka >= 0']);
            }

            $saved = $this->mPayroll->saveKenaikanGolongan([
                'id'            => $id,
                'kd_golongan'   => $kdGolongan,
                'kd_pendidikan' => $kdPendidikan,
                'mkg'           => (string) ((int) $mkg),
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
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::saveKenaikanGolongan error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Delete Kenaikan Antar Golongan
     * POST /api/payroll/kenaikan-golongan/delete/(:num)
     */
    public function deleteKenaikanGolongan($id = null)
    {
        try {
            if (empty($id)) {
                $raw = $this->getRequestPayload();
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
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::deleteKenaikanGolongan error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Daftar Potongan Gaji per Pegawai
     * GET /api/payroll/potongan-gaji
     */
    public function potonganGaji()
    {
        try {
            $filters = [
                'kd_bagian'  => trim((string) ($this->getFilterParam('kd_bagian', '') ?? '')),
                'id_pegawai' => trim((string) ($this->getFilterParam('id_pegawai', '') ?? '')),
                'search'     => trim((string) ($this->getFilterParam('search', '') ?? '')),
            ];

            $rows = $this->mPayroll->getPotonganGajiList($filters);
            return sendResponse(200, [
                'total' => count($rows),
                'data'  => $rows,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::potonganGaji error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Save Potongan Gaji (Create / Update)
     * POST /api/payroll/potongan-gaji/save
     */
    public function savePotonganGaji()
    {
        try {
            $raw = $this->getRequestPayload();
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
                if (!is_numeric($val) || !is_finite((float) $val) || (float) $val < 0) {
                    return sendResponse(400, ['message' => "{$label} harus berupa angka >= 0"]);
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
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::savePotonganGaji error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Delete Potongan Gaji
     * POST /api/payroll/potongan-gaji/delete/(:num)
     */
    public function deletePotonganGaji($id = null)
    {
        try {
            if (empty($id)) {
                $raw = $this->getRequestPayload();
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
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::deletePotonganGaji error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Daftar Tunjangan Gaji per Pegawai
     * GET /api/payroll/tunjangan-gaji
     */
    public function tunjanganGaji()
    {
        try {
            $filters = [
                'kd_bagian'  => trim((string) ($this->getFilterParam('kd_bagian', '') ?? '')),
                'id_pegawai' => trim((string) ($this->getFilterParam('id_pegawai', '') ?? '')),
                'search'     => trim((string) ($this->getFilterParam('search', '') ?? '')),
            ];

            $rows = $this->mPayroll->getTunjanganGajiList($filters);
            return sendResponse(200, [
                'total' => count($rows),
                'data'  => $rows,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::tunjanganGaji error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Save Tunjangan Gaji (Create / Update)
     * POST /api/payroll/tunjangan-gaji/save
     */
    public function saveTunjanganGaji()
    {
        try {
            $raw = $this->getRequestPayload();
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
                if (!is_numeric($val) || !is_finite((float) $val) || (float) $val < 0) {
                    return sendResponse(400, ['message' => "{$label} harus berupa angka >= 0"]);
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
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::saveTunjanganGaji error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Delete Tunjangan Gaji
     * POST /api/payroll/tunjangan-gaji/delete/(:num)
     */
    public function deleteTunjanganGaji($id = null)
    {
        try {
            if (empty($id)) {
                $raw = $this->getRequestPayload();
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
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::deleteTunjanganGaji error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Resume Payroll Data per Periode
     * GET /api/payroll/resume-payroll
     */
    public function resumePayroll()
    {
        try {
            $metaOnly = (string) ($this->getFilterParam('meta_only', '') ?? '');
            if ($metaOnly === '1' || $metaOnly === 'true') {
                return sendResponse(200, [
                    'tahun'           => null,
                    'bulan'           => null,
                    'available_years' => $this->mPayroll->getResumePayrollYears(),
                    'rekap'           => [],
                    'grand_total'     => [],
                ]);
            }

            $tahunRaw = (int) ($this->getFilterParam('tahun', 0) ?? 0);
            $bulanRaw = (int) ($this->getFilterParam('bulan', 0) ?? 0);

            $tahun = $tahunRaw > 0 ? $tahunRaw : null;
            $bulan = ($bulanRaw >= 1 && $bulanRaw <= 12) ? $bulanRaw : null;

            $data = $this->mPayroll->getResumePayroll($tahun, $bulan);
            return sendResponse(200, $data);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::resumePayroll error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Cetak Resume Payroll (HTML Landscape A4)
     * GET/POST /api/payroll/resume-payroll/cetak
     */
    public function cetakResumePayroll()
    {
        try {
            helper(['common']);

            $tahun = (int) ($this->getFilterParam('tahun', 0) ?? 0);
            $bulan = (int) ($this->getFilterParam('bulan', 0) ?? 0);

            if ($tahun < 2000 || $tahun > 2100 || $bulan < 1 || $bulan > 12) {
                return $this->sendPrintError(400, 'Tahun dan Bulan wajib dipilih');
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
            $totalFooterHtml = '';
            $printScript = '';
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
                $totalFooterHtml = '<tr class="total-row">'
                    . '<td colspan="2" class="c">TOTAL KESELURUHAN</td>'
                    . '<td class="c">' . number_format((int) ($grand['total_pegawai'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($grand['total_gapok'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($grand['total_tunjangan_bpjs'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($grand['total_tunjangan_tambahan'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($grand['total_lembur_honor'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($grand['total_bruto'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($grand['total_potongan'] ?? 0), 0, ',', '.') . '</td>'
                    . '<td class="r">' . number_format((float) ($grand['total_dibayarkan'] ?? 0), 0, ',', '.') . '</td>'
                    . '</tr>';
                $printScript = '<script>window.onload = function() { setTimeout(function() { window.print(); }, 300); };</script>';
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
      ' . $totalFooterHtml . '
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

  ' . $printScript . '
</body>
</html>';

            return $this->response
                ->setHeader('Content-Type', 'text/html; charset=utf-8')
                ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
                ->setHeader('X-Content-Type-Options', 'nosniff')
                ->setBody($html);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::cetakResumePayroll error: ' . $e->getMessage());
            return $this->sendPrintError(500, 'Terjadi kesalahan saat membuat dokumen resume payroll.');
        }
    }

    /**
     * Daftar Remunerasi Insentif / Component Index
     * GET /api/payroll/remunerasi-index
     */
    public function remunerasiIndex()
    {
        try {
            $filters = [
                'kd_bagian'  => trim((string) ($this->getFilterParam('kd_bagian', '') ?? '')),
                'id_pegawai' => trim((string) ($this->getFilterParam('id_pegawai', '') ?? '')),
                'search'     => trim((string) ($this->getFilterParam('search', '') ?? '')),
            ];

            $rows = $this->mPayroll->getRemunerasiIndexList($filters);
            return sendResponse(200, [
                'total' => count($rows),
                'data'  => $rows,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::remunerasiIndex error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Save Remunerasi Insentif / Component Index (Create / Update)
     * POST /api/payroll/remunerasi-index/save
     */
    public function saveRemunerasiIndex()
    {
        try {
            $raw = $this->getRequestPayload();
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
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::saveRemunerasiIndex error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Delete Remunerasi Insentif / Component Index
     * POST /api/payroll/remunerasi-index/delete/(:num)
     */
    public function deleteRemunerasiIndex($id = null)
    {
        try {
            if (empty($id)) {
                $raw = $this->getRequestPayload();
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
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::deleteRemunerasiIndex error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Daftar Pegawai berdasarkan Bagian (Cascading Selector)
     * GET /api/payroll/pegawai-by-bagian
     * GET /api/absensi/gaji/pegawai-by-bagian
     */
    public function pegawaiByBagian($kdBagian = null)
    {
        try {
            if ($kdBagian === null || $kdBagian === '') {
                $kdBagian = $this->getFilterParam('kd_bagian');
            }
            $list = $this->mPayroll->getPegawaiList($kdBagian);
            return sendResponse(200, $list);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::pegawaiByBagian error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Rekap Gaji Pegawai (13 Kolom sesuai c_rekap_gaji_pegawai)
     * GET /api/payroll/rekap-gaji-pegawai
     * GET /api/absensi/gaji/rekap-gaji-pegawai
     */
    public function rekapGajiPegawai()
    {
        try {
            $tglMulai = $this->getFilterParam('tgl_mulai') ?? $this->getFilterParam('txttgl');
            $tglSampai = $this->getFilterParam('tgl_sampai') ?? $this->getFilterParam('txttgl2');
            if ($tglMulai !== null && !$this->isValidDateYmd($tglMulai)) {
                return sendResponse(422, ['message' => 'Format tanggal mulai wajib YYYY-MM-DD']);
            }
            if ($tglSampai !== null && !$this->isValidDateYmd($tglSampai)) {
                return sendResponse(422, ['message' => 'Format tanggal sampai wajib YYYY-MM-DD']);
            }
            if ($tglMulai !== null && $tglSampai !== null && $tglMulai > $tglSampai) {
                return sendResponse(422, ['message' => 'Tanggal mulai tidak boleh melebihi tanggal sampai']);
            }

            $filters = [
                'kd_bagian'  => $this->getFilterParam('kd_bagian') ?? $this->getFilterParam('list_bagian'),
                'id_pegawai' => $this->getFilterParam('id_pegawai') ?? $this->getFilterParam('list_pegawai'),
                'tgl_mulai'  => $tglMulai,
                'tgl_sampai' => $tglSampai,
            ];

            $result = $this->mPayroll->getRekapGajiPegawai($filters);
            return sendResponse(200, $result);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::rekapGajiPegawai error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Cetak Rekap Gaji Pegawai (sesuai v_rekap_gaji_pdf.php)
     * GET /api/payroll/rekap-gaji-pegawai/cetak
     * GET /api/absensi/gaji/rekap-gaji-pegawai/cetak
     */
    public function cetakRekapGajiPegawai()
    {
        try {
            $tglMulai = $this->getFilterParam('tgl_mulai') ?? $this->getFilterParam('txttgl');
            $tglSampai = $this->getFilterParam('tgl_sampai') ?? $this->getFilterParam('txttgl2');
            if ($tglMulai !== null && !$this->isValidDateYmd($tglMulai)) {
                return sendResponse(422, ['message' => 'Format tanggal mulai wajib YYYY-MM-DD']);
            }
            if ($tglSampai !== null && !$this->isValidDateYmd($tglSampai)) {
                return sendResponse(422, ['message' => 'Format tanggal sampai wajib YYYY-MM-DD']);
            }
            if ($tglMulai !== null && $tglSampai !== null && $tglMulai > $tglSampai) {
                return sendResponse(422, ['message' => 'Tanggal mulai tidak boleh melebihi tanggal sampai']);
            }

            $filters = [
                'kd_bagian'  => $this->getFilterParam('kd_bagian') ?? $this->getFilterParam('list_bagian'),
                'id_pegawai' => $this->getFilterParam('id_pegawai') ?? $this->getFilterParam('list_pegawai'),
                'tgl_mulai'  => $tglMulai,
                'tgl_sampai' => $tglSampai,
            ];

            $result = $this->mPayroll->getRekapGajiPegawai($filters);
            $rows = $result['rows'] ?? [];
            $summary = $result['summary'] ?? [];

            $namaRsPemerintah = env('app.nama_rs_pemerintah') ?: 'PEMERINTAH KABUPATEN PULAU TALIABU';
            $namaRs = env('app.nama_rs') ?: 'UOBK RUMAH SAKIT UMUM DAERAH';
            $alamatRs = env('app.alamat_rs') ?: 'Jl. Lintas Selatan, Desa Ratahaya, Kecamatan Taliabu Barat, Kabupaten Pulau Taliabu, Maluku Utara';

            $periodeText = '';
            if (!empty($filters['tgl_mulai']) && !empty($filters['tgl_sampai'])) {
                $periodeText = 'PERIODE: ' . htmlspecialchars((string) $filters['tgl_mulai'], ENT_QUOTES, 'UTF-8') . ' s/d ' . htmlspecialchars((string) $filters['tgl_sampai'], ENT_QUOTES, 'UTF-8');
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
    <tr><td class="kop-instansi">' . htmlspecialchars($namaRsPemerintah, ENT_QUOTES, 'UTF-8') . '</td></tr>
    <tr><td class="kop-sub">' . htmlspecialchars($namaRs, ENT_QUOTES, 'UTF-8') . '</td></tr>
    <tr><td class="kop-alamat">' . htmlspecialchars($alamatRs, ENT_QUOTES, 'UTF-8') . '</td></tr>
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
            $printScript = '';
            $totalFooterHtml = '';
            if (empty($rows)) {
                $html .= '<tr><td class="tdisi_" colspan="13">Tidak ada data rekap gaji pegawai</td></tr>';
            } else {
                foreach ($rows as $row) {
                    $totGaji += (float) ($row['gaji_kirim'] ?? 0);
                    $rekInfo = !empty($row['nomor_rekening']) ? '<br><small>' . htmlspecialchars((string) $row['nomor_rekening'], ENT_QUOTES, 'UTF-8') . '</small>' : '';
                    $html .= '<tr>
                    <td class="tdisi_">' . $no . '.</td>
                    <td class="tdisi"><strong>' . htmlspecialchars((string) ($row['nama'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</strong><br>' . htmlspecialchars((string) ($row['nip'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</td>
                    <td class="tdisi_">' . (int) ($row['masa_kerja_tahun'] ?? 0) . '</td>
                    <td class="tdisi_">' . (int) ($row['masa_kerja_bulan'] ?? 0) . '</td>
                    <td class="tdisi_1">' . number_format((float) ($row['gaji_pokok'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1">' . number_format((float) ($row['bpjs'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1">' . number_format((float) ($row['jht'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1">' . number_format((float) ($row['jkk'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1">' . number_format((float) ($row['jkm'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1">' . number_format((float) ($row['potongan_bpjs'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1">' . number_format((float) ($row['potongan_jht'] ?? 0), 0, ',', '.') . '</td>
                    <td class="tdisi_1"><strong>' . number_format((float) ($row['gaji_kirim'] ?? 0), 0, ',', '.') . '</strong></td>
                    <td class="tdisi">' . $no . '.' . $rekInfo . '</td>
                </tr>';
                    $no++;
                }
                $totalFooterHtml = '
      <tr>
        <td class="tdisi_" colspan="4"><strong>TOTAL BAYAR</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float) ($summary['total_gaji_pokok'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float) ($summary['total_bpjs'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float) ($summary['total_jht'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float) ($summary['total_jkk'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float) ($summary['total_jkm'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float) ($summary['total_potongan_bpjs'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format((float) ($summary['total_potongan_jht'] ?? 0), 0, ',', '.') . '</strong></td>
        <td class="tdisi_1"><strong>' . number_format($totGaji, 0, ',', '.') . '</strong></td>
        <td class="tdisi_"></td>
      </tr>';
                $printScript = '<script>window.onload = function() { setTimeout(function(){ window.print(); }, 300); };</script>';
            }

            $html .= $totalFooterHtml . '
    </tbody>
  </table>
  ' . $printScript . '
</body>
</html>';

            $direct = (string) ($this->getFilterParam('direct', '') ?? '');
            if ($direct === '1') {
                return $this->response
                    ->setHeader('Content-Type', 'text/html; charset=utf-8')
                    ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
                    ->setHeader('X-Content-Type-Options', 'nosniff')
                    ->setBody($html);
            }

            helper('printing');
            $root = getenv('app.root');
            if (empty($root) || !is_dir($root)) {
                $root = realpath(dirname(__DIR__, 2));
            }
            $cetakDir = rtrim((string) $root, '/\\') . '/cetak';
            if (!is_dir($cetakDir)) {
                @mkdir($cetakDir, 0775, true);
            }
            if (is_dir($cetakDir)) {
                $nowTs = time();
                foreach (glob($cetakDir . '/rekap_gaji_pegawai_*.html') ?: [] as $oldFile) {
                    if (@filemtime($oldFile) !== false && ($nowTs - (int) @filemtime($oldFile)) > 3600) {
                        @unlink($oldFile);
                    }
                }
            }
            $filename = 'rekap_gaji_pegawai_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.html';
            $written = @file_put_contents($cetakDir . '/' . $filename, $html);
            if ($written === false) {
                return sendResponse(500, ['message' => 'Gagal menulis file laporan cetak']);
            }

            $fileUrl = resolve_api_base_url($root) . '/cetak/' . $filename;
            return sendResponse(200, [['file' => $fileUrl]]);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::cetakRekapGajiPegawai error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Master data for Slip Gaji (years, months)
     * GET /api/payroll/slip-gaji
     */
    public function slipGaji()
    {
        try {
            $data = $this->mPayroll->getSlipGajiMaster();
            return sendResponse(200, $data);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::slipGaji error: ' . $e->getMessage());
            return sendResponse(500, ['message' => 'Terjadi kesalahan pada server']);
        }
    }

    /**
     * Cetak Slip Gaji Pegawai (HTML Portrait A4)
     * GET/POST /api/payroll/slip-gaji/cetak
     */
    public function cetakSlipGaji()
    {
        try {
            helper(['common']);

            $idPegawai = trim((string) ($this->getFilterParam('id_pegawai', '') ?? ''));
            $tahun = (int) ($this->getFilterParam('tahun', 0) ?? 0);
            $bulan = (int) ($this->getFilterParam('bulan', 0) ?? 0);

            if ($idPegawai === '' || $tahun < 2000 || $tahun > 2100 || $bulan < 1 || $bulan > 12) {
                return $this->sendPrintError(400, 'Pegawai, Tahun, dan Bulan wajib dipilih');
            }

            $slip = $this->mPayroll->getSlipGaji($idPegawai, $tahun, $bulan);
            if (!$slip) {
                return $this->sendPrintError(404, 'Data penggajian pegawai pada periode tersebut tidak ditemukan');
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
                    . '<td style="padding:4px 6px;">' . htmlspecialchars((string) $item['nama'], ENT_QUOTES, 'UTF-8') . '</td>'
                    . '<td style="width:20px;text-align:right;padding:4px 2px;">Rp</td>'
                    . '<td style="width:110px;text-align:right;padding:4px 6px;">' . number_format((float) $item['nominal'], 0, ',', '.') . '</td>'
                    . '</tr>';
            }

            $potonganRows = '';
            foreach ($slip['potongan'] as $item) {
                $potonganRows .= '<tr>'
                    . '<td style="padding:4px 6px;">' . htmlspecialchars((string) $item['nama'], ENT_QUOTES, 'UTF-8') . '</td>'
                    . '<td style="width:20px;text-align:right;padding:4px 2px;">Rp</td>'
                    . '<td style="width:110px;text-align:right;padding:4px 6px;">' . number_format((float) $item['nominal'], 0, ',', '.') . '</td>'
                    . '</tr>';
            }

            $nonCashHtml = '';
            $bpjsEmployerKes = (float) ($slip['iuran_perusahaan']['bpjs_kesehatan'] ?? 0);
            $bpjsEmployerTk = (float) ($slip['iuran_perusahaan']['bpjs_tenaga_kerja'] ?? 0);
            if ($bpjsEmployerKes > 0 || $bpjsEmployerTk > 0) {
                $nonCashHtml = '<div style="margin-top:8px;font-size:10px;color:#475569;border:1px dashed #cbd5e1;padding:6px 10px;border-radius:4px;">'
                    . '<strong>Informasi Kontribusi Pemberi Kerja (Non-Tunai):</strong> '
                    . 'BPJS Kesehatan: Rp ' . number_format($bpjsEmployerKes, 0, ',', '.')
                    . ' | BPJS Ketenagakerjaan (JHT/JKK/JKM): Rp ' . number_format($bpjsEmployerTk, 0, ',', '.')
                    . '</div>';
            }

            $tglCetak = function_exists('tgl_indo') ? tgl_indo(date('Y-m-d')) : date('d-m-Y');

            $html = '<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"/>
  <title>Slip Gaji - ' . htmlspecialchars((string) $slip['nama_pegawai'], ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars((string) ($slip['bulan_label'] . ' ' . $slip['tahun']), ENT_QUOTES, 'UTF-8') . ')</title>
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
    <div class="period">Periode: ' . htmlspecialchars((string) ($slip['bulan_label'] . ' ' . $slip['tahun']), ENT_QUOTES, 'UTF-8') . '</div>
  </div>

  <table class="info-table">
    <tr>
      <td style="width:15%;font-weight:bold;">NIP</td>
      <td style="width:35%;">: ' . htmlspecialchars((string) $slip['nip'], ENT_QUOTES, 'UTF-8') . '</td>
      <td style="width:18%;font-weight:bold;">Jabatan</td>
      <td style="width:32%;">: ' . htmlspecialchars((string) $slip['nama_jabatan'], ENT_QUOTES, 'UTF-8') . '</td>
    </tr>
    <tr>
      <td style="font-weight:bold;">Nama Pegawai</td>
      <td>: <strong>' . htmlspecialchars((string) $slip['nama_pegawai'], ENT_QUOTES, 'UTF-8') . '</strong></td>
      <td style="font-weight:bold;">Bagian / Unit</td>
      <td>: ' . htmlspecialchars((string) $slip['nama_bagian'], ENT_QUOTES, 'UTF-8') . '</td>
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
      Terbilang: <strong># ' . htmlspecialchars((string) $slip['terbilang'], ENT_QUOTES, 'UTF-8') . ' #</strong>
    </div>
  </div>
  ' . $nonCashHtml . '

  <table class="ttd-table">
    <tr>
      <td>
        <div>Pegawai Yang Menerima,</div>
        <div style="height:60px;"></div>
        <div style="font-weight:bold;text-decoration:underline;">' . htmlspecialchars((string) $slip['nama_pegawai'], ENT_QUOTES, 'UTF-8') . '</div>
        <div>NIP. ' . htmlspecialchars((string) $slip['nip'], ENT_QUOTES, 'UTF-8') . '</div>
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
                ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
                ->setHeader('X-Content-Type-Options', 'nosniff')
                ->setBody($html);
        } catch (\Throwable $e) {
            log_message('error', 'Payroll::cetakSlipGaji error: ' . $e->getMessage());
            return $this->sendPrintError(500, 'Terjadi kesalahan saat mencetak slip gaji.');
        }
    }
}
