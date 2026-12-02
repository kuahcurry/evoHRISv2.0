<?php

namespace App\Controllers;

use App\Models\MAbsensi;

class Absensi extends BaseController
{
    protected $mAbsensi;

    public function __construct()
    {
        $this->mAbsensi = new MAbsensi();
    }

    /**
     * Master data for Absensi filters (shifts, bagian)
     */
    public function getMaster()
    {
        $shifts = $this->mAbsensi->getMasterShift();
        $bagian = $this->mAbsensi->getBagianList();

        return sendResponse(200, [
            'shifts' => $shifts,
            'bagian' => $bagian
        ]);
    }

    /**
     * Monthly attendance recap matrix
     * GET /api/absensi/rekap-bulanan?bulan=YYYY-MM&kd_bagian=...&id_pegawai=...
     */
    public function getRekapBulanan()
    {
        $bulan = $this->request->getGet('bulan') ?? date('Y-m');
        $kdBagian = $this->request->getGet('kd_bagian');
        $idPegawai = $this->request->getGet('id_pegawai');

        $result = $this->mAbsensi->getRekapBulanan($bulan, $kdBagian, $idPegawai);
        return sendResponse(200, $result);
    }

    /**
     * Attendance status daily/range list
     * GET /api/absensi/status?tgl_mulai=...&tgl_sampai=...&kd_bagian=...&status=...&search=...&limit=50&offset=0
     */
    public function getStatus()
    {
        $tglMulai = $this->request->getGet('tgl_mulai') ?? date('Y-m-01');
        $tglSampai = $this->request->getGet('tgl_sampai') ?? date('Y-m-d');
        $kdBagian = $this->request->getGet('kd_bagian');
        $status = $this->request->getGet('status');
        $search = $this->request->getGet('search') ?? $this->request->getGet('keyword');
        $limit = (int) ($this->request->getGet('limit') ?? 50);
        $offset = (int) ($this->request->getGet('offset') ?? 0);

        $result = $this->mAbsensi->getStatusRekap($tglMulai, $tglSampai, $kdBagian, $status, $search, $limit, $offset);
        return sendResponse(200, $result);
    }

    /**
     * Attendance status counter summary
     * GET /api/absensi/status-summary?tgl_mulai=...&tgl_sampai=...&kd_bagian=...
     */
    public function getStatusSummary()
    {
        $tglMulai = $this->request->getGet('tgl_mulai') ?? date('Y-m-01');
        $tglSampai = $this->request->getGet('tgl_sampai') ?? date('Y-m-d');
        $kdBagian = $this->request->getGet('kd_bagian');

        $result = $this->mAbsensi->getStatusSummary($tglMulai, $tglSampai, $kdBagian);
        return sendResponse(200, $result);
    }

    /**
     * Scheduling progress by department
     * GET /api/absensi/jadwal-monitoring?bulan=YYYY-MM
     */
    public function getJadwalMonitoring()
    {
        $bulan = $this->request->getGet('bulan') ?? date('Y-m');
        $result = $this->mAbsensi->getJadwalMonitoring($bulan);
        return sendResponse(200, $result);
    }

    /**
     * Shift swap applications
     * GET /api/absensi/tukar-shift?kd_bagian=...&status=...&limit=50&offset=0
     */
    /**
     * Helper to read JSON / POST payload
     */
    private function getPayload()
    {
        $json = $this->request->getJSON(true);
        if (!empty($json)) return $json;
        $post = $this->request->getPost();
        if (!empty($post)) return $post;
        return $this->request->getRawInput() ?? [];
    }

    /**
     * Shift swap applications & approval status
     * GET /api/absensi/tukar-shift
     */
    public function getTukarShift($id = null)
    {
        $idApproval = $id ?? $this->request->getGet('id_approval');
        if (!empty($idApproval)) {
            $row = $this->mAbsensi->getTukarShiftById($idApproval);
            return sendResponse(200, $row);
        }

        $params = [
            'cari' => $this->request->getGet('cari') ?? ($this->request->getGet('search') ?? $this->request->getGet('filter')),
            'kd_bagian' => $this->request->getGet('kd_bagian'),
            'status' => $this->request->getGet('status'),
            'status_pengganti' => $this->request->getGet('status_pengganti'),
            'nip' => $this->request->getGet('nip'),
            'nip_pengganti' => $this->request->getGet('nip_pengganti'),
            'tahun' => $this->request->getGet('tahun'),
            'bulan' => $this->request->getGet('bulan'),
            'limit' => (int) ($this->request->getGet('limit') ?? 50),
            'offset' => (int) ($this->request->getGet('offset') ?? 0)
        ];

        $result = $this->mAbsensi->getTukarShift($params);
        return sendResponse(200, $result);
    }

    /**
     * Simpan Pengajuan Tukar Shift
     * POST /api/absensi/tukar-shift/save
     */
    public function simpanTukarShift()
    {
        $payload = $this->getPayload();
        $hasPegawai = !empty($payload['nip']) || !empty($payload['id_pegawai']) || !empty($payload['cmb_namaPeg_tukarshift']) || !empty($payload['txt_nip_tukarshift']);
        $hasPengganti = !empty($payload['nip_pengganti']) || !empty($payload['id_pegawai_pengganti']) || !empty($payload['cmb_pegpengganti']) || !empty($payload['txt_nip_pengganti']);

        if (!$hasPegawai) {
            return sendResponse(400, ['message' => 'Data pegawai/NIP wajib diisi']);
        }
        if (!$hasPengganti) {
            return sendResponse(400, ['message' => 'Data pegawai pengganti/NIP pengganti wajib diisi']);
        }

        try {
            $id = $this->mAbsensi->simpanTukarShift($payload);
            return sendResponse(200, ['id_approval' => $id, 'message' => 'Pengajuan tukar shift berhasil disimpan']);
        } catch (\Exception $e) {
            return sendResponse(500, ['message' => $e->getMessage()]);
        }
    }

    /**
     * Hapus Pengajuan Tukar Shift
     * POST /api/absensi/tukar-shift/delete
     */
    public function hapusTukarShift($id = null)
    {
        $payload = $this->getPayload();
        $idApproval = $id ?? ($payload['id_approval'] ?? ($payload['kd_tukarshift'] ?? $this->request->getGet('id_approval')));
        if (empty($idApproval)) {
            return sendResponse(400, ['message' => 'ID Approval tidak ditemukan']);
        }
        $existing = $this->mAbsensi->getTukarShiftById($idApproval);
        if (!$existing) {
            return sendResponse(404, ['message' => 'Data tukar shift tidak ditemukan']);
        }

        $this->mAbsensi->hapusTukarShift($idApproval);
        return sendResponse(200, ['message' => 'Data tukar shift berhasil dihapus']);
    }

    /**
     * Daftar Approval Tukar Shift (oleh Approver)
     * GET /api/absensi/tukar-shift/approval
     */
    public function getApprovalTukarShift()
    {
        $params = [
            'cari' => $this->request->getGet('cari') ?? ($this->request->getGet('search') ?? $this->request->getGet('filter')),
            'kd_bagian' => $this->request->getGet('kd_bagian'),
            'status' => $this->request->getGet('status'),
            'tahun' => $this->request->getGet('tahun'),
            'bulan' => $this->request->getGet('bulan'),
            'limit' => (int) ($this->request->getGet('limit') ?? 50),
            'offset' => (int) ($this->request->getGet('offset') ?? 0)
        ];

        $result = $this->mAbsensi->getTukarShift($params);
        return sendResponse(200, $result);
    }

    /**
     * Proses Persetujuan Tukar Shift oleh Approver
     * POST /api/absensi/tukar-shift/approve
     */
    public function approveTukarShift()
    {
        $payload = $this->getPayload();
        $idApproval = $payload['id_approval'] ?? null;
        $status = $payload['status'] ?? null;
        $keterangan = $payload['keterangan'] ?? null;

        if ((empty($idApproval) || $status === null) && !empty($payload['id_data']) && strpos($payload['id_data'], '#') !== false) {
            [$idApproval, $status] = explode('#', $payload['id_data'], 2);
        }

        if (empty($idApproval) || $status === null || $status === '') {
            return sendResponse(400, ['message' => 'ID Approval dan status persetujuan wajib diisi']);
        }

        if (!in_array((int)$status, [0, 1, 2], true)) {
            return sendResponse(400, ['message' => 'Status persetujuan tidak valid']);
        }

        $existing = $this->mAbsensi->getTukarShiftById($idApproval);
        if (!$existing) {
            return sendResponse(404, ['message' => 'Data tukar shift tidak ditemukan']);
        }

        $this->mAbsensi->updateStatusTukarShift($idApproval, $status, $keterangan);
        $statusText = ((int)$status === 1) ? 'disetujui' : (((int)$status === 2) ? 'ditolak' : 'dibatalkan');
        return sendResponse(200, ['message' => "Pengajuan tukar shift berhasil {$statusText} oleh Approver"]);
    }

    /**
     * Daftar Approval Tukar Shift oleh Rekan Pengganti
     * GET /api/absensi/tukar-shift/approval-pengganti
     */
    public function getApprovalTukarShiftPengganti()
    {
        $params = [
            'cari' => $this->request->getGet('cari') ?? ($this->request->getGet('search') ?? $this->request->getGet('filter')),
            'kd_bagian' => $this->request->getGet('kd_bagian'),
            'nip_pengganti' => $this->request->getGet('nip_pengganti'),
            'status_pengganti' => $this->request->getGet('status_pengganti'),
            'tahun' => $this->request->getGet('tahun'),
            'bulan' => $this->request->getGet('bulan'),
            'limit' => (int) ($this->request->getGet('limit') ?? 50),
            'offset' => (int) ($this->request->getGet('offset') ?? 0)
        ];

        $result = $this->mAbsensi->getTukarShift($params);
        return sendResponse(200, $result);
    }

    /**
     * Proses Persetujuan Tukar Shift oleh Rekan Pengganti
     * POST /api/absensi/tukar-shift/approve-pengganti
     */
    public function approveTukarShiftPengganti()
    {
        $payload = $this->getPayload();
        $idApproval = $payload['id_approval'] ?? null;
        $status = $payload['status'] ?? ($payload['status_pengganti'] ?? null);
        $keterangan = $payload['keterangan'] ?? null;

        if ((empty($idApproval) || $status === null) && !empty($payload['id_data']) && strpos($payload['id_data'], '#') !== false) {
            [$idApproval, $status] = explode('#', $payload['id_data'], 2);
        }

        if (empty($idApproval) || $status === null || $status === '') {
            return sendResponse(400, ['message' => 'ID Approval dan status persetujuan wajib diisi']);
        }

        if (!in_array((int)$status, [0, 1, 2], true)) {
            return sendResponse(400, ['message' => 'Status persetujuan tidak valid']);
        }

        $existing = $this->mAbsensi->getTukarShiftById($idApproval);
        if (!$existing) {
            return sendResponse(404, ['message' => 'Data tukar shift tidak ditemukan']);
        }

        $this->mAbsensi->updateStatusPenggantiTukarShift($idApproval, $status, $keterangan);
        $statusText = ((int)$status === 1) ? 'disetujui' : (((int)$status === 2) ? 'ditolak' : 'dibatalkan');
        return sendResponse(200, ['message' => "Pengajuan tukar shift berhasil {$statusText} oleh Pengganti"]);
    }

    /**
     * Lanjut Shift List (Nerus/Ubah)
     * GET /api/absensi/lanjut-shift
     */
    public function getLanjutShift()
    {
        $params = [
            'cari' => $this->request->getGet('cari') ?? ($this->request->getGet('search') ?? $this->request->getGet('filter')),
            'kd_bagian' => $this->request->getGet('kd_bagian'),
            'id_pegawai' => $this->request->getGet('id_pegawai'),
            'tanggal' => $this->request->getGet('tanggal'),
            'tahun' => $this->request->getGet('tahun'),
            'bulan' => $this->request->getGet('bulan'),
            'limit' => (int) ($this->request->getGet('limit') ?? 50),
            'offset' => (int) ($this->request->getGet('offset') ?? 0)
        ];

        $result = $this->mAbsensi->getLanjutShift($params);
        return sendResponse(200, $result);
    }

    /**
     * Simpan Lanjut Shift (Nerus/Ubah)
     * POST /api/absensi/lanjut-shift/save
     */
    public function simpanLanjutShift()
    {
        $payload = $this->getPayload();
        $hasPeg = !empty($payload['nip']) || !empty($payload['id_pegawai']) || !empty($payload['cmb_namaPeg_nerusshift']) || !empty($payload['txt_nip_nerusshift']);
        $hasBag = !empty($payload['kd_bagian']) || !empty($payload['cmb_bagian_nerusshift']);
        $hasShift = !empty($payload['shift']) || !empty($payload['kd_standarisasi']) || !empty($payload['cmb_shift_nerusshift']);
        $hasTim = !empty($payload['tim']) || !empty($payload['kd_tim']) || !empty($payload['cmb_tim_nerusshift']);

        if (!$hasPeg) {
            return sendResponse(400, ['message' => 'Pilih Pegawai atau NIP terlebih dahulu']);
        }
        if (!$hasBag) {
            return sendResponse(400, ['message' => 'Pilih Bagian terlebih dahulu']);
        }
        if (!$hasShift) {
            return sendResponse(400, ['message' => 'Pilih Shift terlebih dahulu']);
        }
        if (!$hasTim) {
            return sendResponse(400, ['message' => 'Pilih Tim terlebih dahulu']);
        }

        try {
            $id = $this->mAbsensi->simpanLanjutShift($payload);
            return sendResponse(200, ['kd_jadwal' => $id, 'message' => 'Data lanjut shift berhasil disimpan']);
        } catch (\Exception $e) {
            return sendResponse(500, ['message' => $e->getMessage()]);
        }
    }

    /**
     * Hapus Lanjut Shift
     * POST /api/absensi/lanjut-shift/delete
     */
    public function hapusLanjutShift($id = null)
    {
        $payload = $this->getPayload();
        $kdJadwal = $id ?? ($payload['kd_jadwal'] ?? ($payload['id_perencanaan'] ?? $this->request->getGet('kd_jadwal') ?? $this->request->getGet('id_perencanaan')));
        if (empty($kdJadwal)) {
            return sendResponse(400, ['message' => 'Kode jadwal tidak ditemukan']);
        }

        $deleted = $this->mAbsensi->hapusLanjutShift($kdJadwal);
        if (!$deleted) {
            return sendResponse(404, ['message' => 'Data lanjut shift tidak ditemukan']);
        }
        return sendResponse(200, ['message' => 'Data lanjut shift berhasil dihapus']);
    }

    /**
     * Monitoring Tukar Shift
     * GET /api/absensi/monitoring-tukar-shift
     */
    public function getMonitoringTukarShift()
    {
        $tahun = $this->request->getGet('tahun') ?? $this->request->getPost('tahun');
        $bulan = $this->request->getGet('bulan') ?? $this->request->getPost('bulan');
        $kdBagian = $this->request->getGet('kd_bagian') ?? $this->request->getPost('kd_bagian');
        $detail = $this->request->getGet('detail') ?? $this->request->getPost('detail');

        if (!empty($detail)) {
            $rows = $this->mAbsensi->getDetailMonitoringTukarShift($kdBagian, $tahun, $bulan);
            return sendResponse(200, ['data' => $rows]);
        }

        $result = $this->mAbsensi->getMonitoringTukarShift($tahun, $bulan, $kdBagian);
        return sendResponse(200, $result);
    }

    public function tampilDetailMonitoring()
    {
        $tahun = $this->request->getGet('tahun') ?? $this->request->getPost('tahun');
        $bulan = $this->request->getGet('bulan') ?? $this->request->getPost('bulan');
        $kdBagian = $this->request->getGet('kd_bagian') ?? $this->request->getPost('kd_bagian');
        $rows = $this->mAbsensi->getDetailMonitoringTukarShift($kdBagian, $tahun, $bulan);
        return sendResponse(200, ['data' => $rows]);
    }

    /**
     * Master Data untuk Modul Perubahan Shift
     * GET /api/absensi/perubahan-shift/master
     */
    public function getMasterPerubahanShift()
    {
        $result = $this->mAbsensi->getMasterPerubahanShift();
        return sendResponse(200, $result);
    }

    public function ambilShiftPegawai()
    {
        $idPegawai = $this->request->getGet('id_pegawai') ?: $this->request->getPost('id_pegawai');
        $tanggal = $this->request->getGet('tanggal') ?: $this->request->getPost('tanggal');
        $row = $this->mAbsensi->getShiftPegawaiByTanggal($idPegawai, $tanggal);
        return sendResponse(200, $row);
    }

    /**
     * Ambil Daftar Shift per Bagian
     * GET|POST /api/absensi/perubahan-shift/shift-bagian?kd_bagian=...
     */
    public function ambilShiftBagian()
    {
        $kdBagian = $this->request->getGet('kd_bagian') ?? $this->request->getPost('kd_bagian');
        $rows = $this->mAbsensi->getShiftPerBagian($kdBagian);
        return sendResponse(200, $rows);
    }

    /**
     * Ambil Tim Pegawai berdasarkan ID Pegawai & Tanggal
     * GET|POST /api/absensi/perubahan-shift/tim-pegawai?id_pegawai=...&tanggal=...
     */
    public function ambilTimPegawai()
    {
        $idPegawai = $this->request->getGet('id_pegawai') ?? $this->request->getPost('id_pegawai');
        $tanggal = $this->request->getGet('tanggal') ?? $this->request->getPost('tanggal');
        $row = $this->mAbsensi->getTimPegawai($idPegawai, $tanggal);
        return sendResponse(200, $row);
    }

    /**
     * Get Pegawai Per Bagian
     * GET /api/absensi/perubahan-shift/pegawai-bagian?kd_bagian=...
     */
    public function getPegawaiPerBagian($kdBagian = null)
    {
        $bagian = $kdBagian ?? ($this->request->getGet('kd_bagian') ?? $this->request->getPost('kd_bagian'));
        $rows = $this->mAbsensi->getPegawaiPerBagian($bagian);
        return sendResponse(200, $rows);
    }

    /**
     * Get Single Pegawai Detail
     * GET /api/absensi/perubahan-shift/pegawai-detail?id_pegawai=...
     */
    public function getPegawaiDetail($idPegawai = null)
    {
        $id = $idPegawai ?? $this->request->getGet('id_pegawai');
        $row = $this->mAbsensi->getPegawaiDetail($id);
        return sendResponse(200, $row);
    }

    /**
     * Overtime requests
     * GET /api/absensi/lembur?bulan=YYYY-MM&kd_bagian=...&status=...&limit=50&offset=0
     */
    public function getLembur()
    {
        $bulan = $this->request->getGet('bulan');
        $kdBagian = $this->request->getGet('kd_bagian');
        $status = $this->request->getGet('status');
        $limit = (int) ($this->request->getGet('limit') ?? 50);
        $offset = (int) ($this->request->getGet('offset') ?? 0);

        $result = $this->mAbsensi->getLembur($bulan, $kdBagian, $status, $limit, $offset);
        return sendResponse(200, $result);
    }

    /**
     * Morning assembly attendance events
     * GET /api/absensi/apel?tgl_mulai=...&tgl_sampai=...
     */
    public function getApel()
    {
        $tglMulai = $this->request->getGet('tgl_mulai');
        $tglSampai = $this->request->getGet('tgl_sampai');

        $result = $this->mAbsensi->getApel($tglMulai, $tglSampai);
        return sendResponse(200, $result);
    }

    /**
     * Raw biometric punch logs from machines
     * GET /api/absensi/log-mesin?tanggal=YYYY-MM-DD&pin=...&sn=...&limit=50&offset=0
     */
    public function getLogMesin()
    {
        $tanggal = $this->request->getGet('tanggal');
        $pin = $this->request->getGet('pin');
        $sn = $this->request->getGet('sn');
        $limit = (int) ($this->request->getGet('limit') ?? 50);
        $offset = (int) ($this->request->getGet('offset') ?? 0);

        $result = $this->mAbsensi->getLogMesin($tanggal, $pin, $sn, $limit, $offset);
        return sendResponse(200, $result);
    }

    /**
     * Detailed punch scans for an employee on a specific date
     * GET /api/absensi/log-detail?pin=...&tanggal=YYYY-MM-DD
     */
    public function getLogDetail()
    {
        $pin = $this->request->getGet('pin');
        $tanggal = $this->request->getGet('tanggal') ?? date('Y-m-d');

        if (empty($pin)) {
            return sendResponse(400, null, 'Parameter pin wajib disertakan');
        }

        $result = $this->mAbsensi->getLogDetail($pin, $tanggal);
        return sendResponse(200, $result);
    }

    /**
     * Preview tabular data for Rekap Laporan
     * GET /api/absensi/rekap-data?type=...&tahun=...&bulan=...&kd_bagian=...
     */
    public function getRekapData()
    {
        $type = $this->request->getGet('type') ?? 'cuti_tahun';
        $tahun = $this->request->getGet('tahun') ?? date('Y');
        $bulan = $this->request->getGet('bulan');
        $kdBagian = $this->request->getGet('kd_bagian');

        $data = [];
        switch ($type) {
            case 'cuti_tahun':
                $data = $this->mAbsensi->getRekapCuti($tahun, null, $kdBagian);
                break;
            case 'cuti_bulan':
                $data = $this->mAbsensi->getRekapCuti($tahun, $bulan, $kdBagian);
                break;
            case 'ijin_tahun':
                $data = $this->mAbsensi->getRekapIjin($tahun, null, $kdBagian);
                break;
            case 'ijin_bulan':
                $data = $this->mAbsensi->getRekapIjin($tahun, $bulan, $kdBagian);
                break;
            case 'lembur':
                $data = $this->mAbsensi->getRekapLembur($tahun, $bulan, $kdBagian);
                break;
            default:
                return sendResponse(400, null, 'Tipe rekap tidak valid');
        }

        return sendResponse(200, $data);
    }

    /**
     * Handler Utama Cetak Laporan Rekapitulasi HTML A4
     */
    public function cetakRekap($overrideType = null)
    {
        helper(['printing', 'common']);

        $type = $overrideType ?? $this->request->getVar('type') ?? 'cuti_tahun';
        $tahun = $this->request->getVar('tahun') ?? date('Y');
        $bulan = $this->request->getVar('bulan');
        $kdBagian = $this->request->getVar('kd_bagian');

        $namaBulanIndo = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];

        // Format nama Bagian
        $namaBagian = 'Semua Bagian / Unit Kerja';
        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $db = \Config\Database::connect();
            $bg = $db->table('bagian')->select('BAGIAN')->where('KD_BAGIAN', $kdBagian)->get()->getRowArray();
            if (!empty($bg['BAGIAN'])) {
                $namaBagian = $bg['BAGIAN'];
            }
        }

        $judulLaporan = '';
        $periodeLabel = '';
        $rows = [];
        $isLembur = false;

        switch ($type) {
            case 'cuti_tahun':
                $judulLaporan = 'LAPORAN REKAPITULASI CUTI TAHUNAN PEGAWAI';
                $periodeLabel = "Tahun {$tahun}";
                $rows = $this->mAbsensi->getRekapCuti($tahun, null, $kdBagian);
                break;

            case 'cuti_bulan':
                $judulLaporan = 'LAPORAN REKAPITULASI CUTI BULANAN PEGAWAI';
                $bulanName = $namaBulanIndo[(int)$bulan] ?? "Bulan {$bulan}";
                $periodeLabel = "{$bulanName} {$tahun}";
                $rows = $this->mAbsensi->getRekapCuti($tahun, $bulan, $kdBagian);
                break;

            case 'ijin_tahun':
                $judulLaporan = 'LAPORAN REKAPITULASI IJIN TAHUNAN PEGAWAI';
                $periodeLabel = "Tahun {$tahun}";
                $rows = $this->mAbsensi->getRekapIjin($tahun, null, $kdBagian);
                break;

            case 'ijin_bulan':
                $judulLaporan = 'LAPORAN REKAPITULASI IJIN BULANAN PEGAWAI';
                $bulanName = $namaBulanIndo[(int)$bulan] ?? "Bulan {$bulan}";
                $periodeLabel = "{$bulanName} {$tahun}";
                $rows = $this->mAbsensi->getRekapIjin($tahun, $bulan, $kdBagian);
                break;

            case 'lembur':
                $isLembur = true;
                $judulLaporan = 'LAPORAN REKAPITULASI LEMBUR PEGAWAI';
                if (!empty($bulan) && $bulan !== 'all' && $bulan !== '-') {
                    $bulanName = $namaBulanIndo[(int)$bulan] ?? "Bulan {$bulan}";
                    $periodeLabel = "{$bulanName} {$tahun}";
                } else {
                    $periodeLabel = "Tahun {$tahun}";
                }
                $rows = $this->mAbsensi->getRekapLembur($tahun, $bulan, $kdBagian);
                break;

            default:
                return sendResponse(400, null, 'Jenis laporan cetak tidak valid');
        }

        // Render Table Headers & Rows
        $tableHeaders = '';
        $tableRows = '';
        $tableFooter = '';

        if ($isLembur) {
            $tableHeaders = '<tr>
                <th style="width: 35px;">No</th>
                <th style="width: 140px;">NIP</th>
                <th>Nama Pegawai</th>
                <th>Bagian / Unit Kerja</th>
                <th style="width: 95px;">Tgl Lembur</th>
                <th style="width: 110px;">Jam</th>
                <th style="width: 75px;">Durasi</th>
                <th style="width: 85px;">Kategori Hari</th>
                <th>Uraian Tugas / Keterangan</th>
                <th style="width: 85px;">Status</th>
            </tr>';

            if (empty($rows)) {
                $tableRows = '<tr><td colspan="10" class="text-center" style="padding: 25px; font-style: italic; color: #555;">Tidak ada data lembur pada periode dan filter yang dipilih.</td></tr>';
            } else {
                $totalLemburJam = 0;
                $no = 1;
                foreach ($rows as $r) {
                    $totalLemburJam += ($r['DURASI_JAM'] ?? 0);
                    $tglLemburStr = !empty($r['tanggal_lembur']) && $r['tanggal_lembur'] !== '0000-00-00' ? tgl_indo($r['tanggal_lembur']) : '-';
                    $jamStr = (!empty($r['jam_mulai']) ? substr($r['jam_mulai'], 0, 5) : '00:00') . ' - ' . (!empty($r['jam_selesai']) ? substr($r['jam_selesai'], 0, 5) : '00:00');
                    $statusColor = ($r['status'] == '1') ? 'color: #15803d;' : (($r['status'] == '2') ? 'color: #b91c1c;' : 'color: #b45309;');

                    $tableRows .= '<tr>
                        <td class="text-center">' . $no++ . '</td>
                        <td class="text-center nowrap">' . htmlspecialchars($r['NIP'] ?? '-') . '</td>
                        <td class="font-bold">' . htmlspecialchars($r['NAMA'] ?? '-') . '</td>
                        <td>' . htmlspecialchars($r['BAGIAN'] ?? '-') . '</td>
                        <td class="text-center nowrap">' . $tglLemburStr . '</td>
                        <td class="text-center nowrap">' . $jamStr . '</td>
                        <td class="text-center font-bold">' . htmlspecialchars($r['DURASI'] ?? '-') . '</td>
                        <td class="text-center">' . htmlspecialchars($r['JENIS_HARI_LABEL'] ?? '-') . '</td>
                        <td>' . htmlspecialchars($r['keterangan'] ?? '-') . '</td>
                        <td class="text-center font-bold" style="' . $statusColor . '">' . htmlspecialchars($r['STATUS_LABEL'] ?? '-') . '</td>
                    </tr>';
                }
                $tableFooter = '<tr>
                    <td colspan="6" class="font-bold text-right" style="padding: 6px 10px;">TOTAL DATA: ' . count($rows) . ' Record &bull; TOTAL DURASI LEMBUR:</td>
                    <td class="font-bold text-center" style="background-color: #f8fafc;">' . round($totalLemburJam, 2) . ' Jam</td>
                    <td colspan="3"></td>
                </tr>';
            }
        } else {
            $isCuti = (strpos($type, 'cuti') !== false);
            $colJenis = $isCuti ? 'Jenis Cuti' : 'Jenis Ijin';
            $colKet = $isCuti ? 'Keperluan' : 'Alasan / Keperluan';

            $tableHeaders = '<tr>
                <th style="width: 35px;">No</th>
                <th style="width: 140px;">NIP</th>
                <th>Nama Pegawai</th>
                <th>Bagian / Unit Kerja</th>
                <th style="width: 140px;">' . $colJenis . '</th>
                <th style="width: 170px;">Periode Tanggal</th>
                <th style="width: 65px;">Jml Hari</th>
                <th>' . $colKet . '</th>
                <th style="width: 85px;">Status</th>
            </tr>';

            if (empty($rows)) {
                $tableRows = '<tr><td colspan="9" class="text-center" style="padding: 25px; font-style: italic; color: #555;">Tidak ada data pada periode dan filter yang dipilih.</td></tr>';
            } else {
                $totalHari = 0;
                $no = 1;
                foreach ($rows as $r) {
                    $totalHari += ($r['JUMLAH_HARI'] ?? 0);
                    $tglMulaiStr = !empty($r['TANGGAL_MULAI']) && $r['TANGGAL_MULAI'] !== '0000-00-00' ? tgl_indo($r['TANGGAL_MULAI']) : '-';
                    $tglSampaiStr = !empty($r['TANGGAL_SAMPAI']) && $r['TANGGAL_SAMPAI'] !== '0000-00-00' ? tgl_indo($r['TANGGAL_SAMPAI']) : $tglMulaiStr;
                    $periodeTanggal = ($tglMulaiStr === $tglSampaiStr) ? $tglMulaiStr : "{$tglMulaiStr} s/d {$tglSampaiStr}";
                    $statusColor = ($r['STATUS'] == '1') ? 'color: #15803d;' : (($r['STATUS'] == '2') ? 'color: #b91c1c;' : 'color: #b45309;');

                    $tableRows .= '<tr>
                        <td class="text-center">' . $no++ . '</td>
                        <td class="text-center nowrap">' . htmlspecialchars($r['NIP'] ?? '-') . '</td>
                        <td class="font-bold">' . htmlspecialchars($r['NAMA'] ?? '-') . '</td>
                        <td>' . htmlspecialchars($r['BAGIAN'] ?? '-') . '</td>
                        <td>' . htmlspecialchars($r['JENIS_CUTI'] ?? '-') . '</td>
                        <td class="text-center nowrap">' . $periodeTanggal . '</td>
                        <td class="text-center font-bold">' . ($r['JUMLAH_HARI'] ?? 1) . ' Hari</td>
                        <td>' . htmlspecialchars($r['KEPERLUAN'] ?? '-') . '</td>
                        <td class="text-center font-bold" style="' . $statusColor . '">' . htmlspecialchars($r['STATUS_LABEL'] ?? '-') . '</td>
                    </tr>';
                }
                $tableFooter = '<tr>
                    <td colspan="6" class="font-bold text-right" style="padding: 6px 10px;">TOTAL DATA: ' . count($rows) . ' Record &bull; TOTAL HARI:</td>
                    <td class="font-bold text-center" style="background-color: #f8fafc;">' . $totalHari . ' Hari</td>
                    <td colspan="2"></td>
                </tr>';
            }
        }

        // Kop & Profil RS
        $namaRsPemerintah = env('app.nama_rs_pemerintah') ?: 'PEMERINTAH KABUPATEN PULAU TALIABU';
        $namaRs = env('app.nama_rs') ?: 'UPTD RUMAH SAKIT UMUM DAERAH BOBONG';
        $alamatRs = env('app.alamat_rs') ?: 'Jl. Trans Taliabu, Desa Bobong, Kec. Taliabu Barat, Kab. Pulau Taliabu, Maluku Utara 97794';
        $telpRs = env('app.telp_rs') ?: '(0929) 21100 / 085211917591';
        $emailRs = env('app.email_rs') ?: 'rsudbobong@gmail.com';

        // Logo Base64
        $logoPath = ROOTPATH . 'assets/logo_bobong.png';
        if (file_exists($logoPath)) {
            $logoRs = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
        } else {
            $logoRs = env('app.logo_rs') ?: 'http://127.0.0.1:8099/evoHRIS_v2.1/api/assets/logo_bobong.png';
        }

        $tanggalCetak = tgl_indo(date('Y-m-d'));

        // Pejabat Tanda Tangan
        $jabatanKiri = 'Kasubag Kepegawaian & Tata Usaha';
        $pejabatKiri = 'Hasmi Gani, SKM';
        $nipKiri = '19850612 201101 1 002';

        $jabatanKanan = 'Direktur UPTD RSUD Bobong';
        $pejabatKanan = 'dr. Cecilia, Sp.A';
        $nipKanan = '19790422 200804 2 001';

        $outputName = "rekap_{$type}_" . date('Ymd_His');

        $tags = [
            '{judul_laporan}', '{periode_label}', '{nama_bagian}',
            '{nama_rs_pemerintah}', '{nama_rs}', '{alamat_rs}', '{telp_rs}', '{email_rs}', '{logo_rs}',
            '{tanggal_cetak}', '{table_headers}', '{table_rows}', '{table_footer}',
            '{jabatan_kiri}', '{pejabat_kiri}', '{nip_kiri}',
            '{jabatan_kanan}', '{pejabat_kanan}', '{nip_kanan}'
        ];

        $inputData = [
            $judulLaporan, $periodeLabel, $namaBagian,
            $namaRsPemerintah, $namaRs, $alamatRs, $telpRs, $emailRs, $logoRs,
            $tanggalCetak, $tableHeaders, $tableRows, $tableFooter,
            $jabatanKiri, $pejabatKiri, $nipKiri,
            $jabatanKanan, $pejabatKanan, $nipKanan
        ];

        $printed = printing('eabsensi/cetak_rekap_laporan', $tags, $inputData, $outputName, 'pdf', 'landscape', 'html', 'A4');

        $results = $printed['results'] ?? [];
        $code = $printed['code'] ?? 200;

        $isJson = $this->request->isAJAX() || strpos($this->request->getHeaderLine('Accept'), 'application/json') !== false || $this->request->getMethod() === 'post';
        if (!$isJson && isset($results[0]['file'])) {
            return redirect()->to($results[0]['file']);
        }

        return sendResponse($code, $results);
    }

    public function cetakCutiTahun()
    {
        return $this->cetakRekap('cuti_tahun');
    }

    public function cetakCutiBulan()
    {
        return $this->cetakRekap('cuti_bulan');
    }

    public function cetakIjinTahun()
    {
        return $this->cetakRekap('ijin_tahun');
    }

    public function cetakIjinBulan()
    {
        return $this->cetakRekap('ijin_bulan');
    }

    public function cetakLembur()
    {
        return $this->cetakRekap('lembur');
    }

    // =================================================================
    // JADWAL PEGAWAI (eAbsensi > Absensi > Jadwal Pegawai)
    // =================================================================

    /**
     * Master data form jadwal pegawai
     * GET /api/absensi/jadwal-pegawai/master
     */
    public function getJadwalPegawaiMaster()
    {
        return sendResponse(200, $this->mAbsensi->getJadwalPegawaiMaster());
    }

    /**
     * Daftar jadwal pegawai per Bagian + Bulan + Tahun
     * GET /api/absensi/jadwal-pegawai/list
     */
    public function getJadwalPegawaiList()
    {
        $params = [
            'cari' => $this->request->getGet('cari') ?? ($this->request->getGet('search') ?? null),
            'kd_bagian' => $this->request->getGet('kd_bagian'),
            'bulan' => $this->request->getGet('bulan'),
            'tahun' => $this->request->getGet('tahun'),
            'status' => $this->request->getGet('status') ?? '1',
            'limit' => $this->request->getGet('limit') ?? 10,
            'offset' => $this->request->getGet('offset') ?? 0
        ];

        return sendResponse(200, $this->mAbsensi->getJadwalPegawaiList($params));
    }

    /**
     * Detail jadwal pegawai (matrix harian) untuk monitoring & cetak
     * GET /api/absensi/jadwal-pegawai/detail
     */
    public function getJadwalPegawaiDetail()
    {
        $kdBagian = $this->request->getGet('kd_bagian') ?? $this->request->getPost('kd_bagian');
        $bulan = $this->request->getGet('bulan') ?? $this->request->getPost('bulan') ?? date('n');
        $tahun = $this->request->getGet('tahun') ?? $this->request->getPost('tahun') ?? date('Y');

        return sendResponse(200, $this->mAbsensi->getJadwalPegawaiDetail($kdBagian, $bulan, $tahun));
    }

    /**
     * Pegawai + tim pada satu periode (form Ubah Jadwal)
     * GET /api/absensi/jadwal-pegawai/pegawai
     */
    public function getJadwalPegawaiPegawai()
    {
        $kdBagian = $this->request->getGet('kd_bagian') ?? $this->request->getPost('kd_bagian');
        $bulan = $this->request->getGet('bulan') ?? $this->request->getPost('bulan');
        $tahun = $this->request->getGet('tahun') ?? $this->request->getPost('tahun');

        $terjadwal = $this->mAbsensi->getJadwalPegawaiPegawaiByPeriode($kdBagian, $bulan, $tahun);
        $semua = $this->mAbsensi->getPegawaiPerBagian($kdBagian);

        return sendResponse(200, [
            'terjadwal' => $terjadwal,
            'pegawai' => $semua,
            'tim' => $this->mAbsensi->getJadwalPegawaiMaster()['tim']
        ]);
    }

    /**
     * Simpan / generate jadwal pegawai satu periode
     * POST /api/absensi/jadwal-pegawai/save
     */
    public function simpanJadwalPegawai()
    {
        $payload = $this->getPayload();
        try {
            $result = $this->mAbsensi->simpanJadwalPegawai($payload);
            $message = 'Jadwal pegawai berhasil disimpan.';
            if (($result['skipped'] ?? 0) > 0) {
                $message .= " {$result['skipped']} tanggal dilewati karena sudah memiliki jadwal manual.";
            }
            return sendResponse(200, array_merge($result, ['message' => $message]));
        } catch (\Exception $e) {
            return sendResponse(400, ['message' => $e->getMessage()]);
        }
    }

    /**
     * Ubah Nama / Tim jadwal pegawai
     * POST /api/absensi/jadwal-pegawai/update
     */
    public function updateJadwalPegawai()
    {
        $payload = $this->getPayload();
        try {
            $result = $this->mAbsensi->updateJadwalPegawai($payload);
            return sendResponse(200, array_merge($result, ['message' => 'Jadwal pegawai berhasil diubah.']));
        } catch (\Exception $e) {
            return sendResponse(400, ['message' => $e->getMessage()]);
        }
    }

    /**
     * Soft delete jadwal pegawai
     * POST /api/absensi/jadwal-pegawai/delete
     */
    public function hapusJadwalPegawai()
    {
        $payload = $this->getPayload();
        try {
            $result = $this->mAbsensi->hapusJadwalPegawai($payload);
            return sendResponse(200, array_merge($result, ['message' => 'Jadwal pegawai berhasil dihapus (soft delete).']));
        } catch (\Exception $e) {
            return sendResponse(400, ['message' => $e->getMessage()]);
        }
    }

    /**
     * Pulihkan jadwal pegawai yang di-soft delete
     * POST /api/absensi/jadwal-pegawai/restore
     */
    public function pulihkanJadwalPegawai()
    {
        $payload = $this->getPayload();
        try {
            $result = $this->mAbsensi->pulihkanJadwalPegawai($payload);
            return sendResponse(200, array_merge($result, ['message' => 'Jadwal pegawai berhasil dipulihkan.']));
        } catch (\Exception $e) {
            return sendResponse(400, ['message' => $e->getMessage()]);
        }
    }

    /**
     * Upload jadwal pegawai (xlsx / xls / csv)
     * POST /api/absensi/jadwal-pegawai/upload
     */
    public function uploadJadwalPegawai()
    {
        helper('spreadsheet');

        $file = $this->request->getFile('file_excel')
            ?: $this->request->getFile('file')
            ?: $this->request->getFile('jadwal_file');

        if (!$file || !$file->isValid()) {
            if (!empty($_FILES['file_excel']['tmp_name']) && is_uploaded_file($_FILES['file_excel']['tmp_name'])) {
                $filePath = $_FILES['file_excel']['tmp_name'];
                $origName = $_FILES['file_excel']['name'];
            } elseif (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
                $filePath = $_FILES['file']['tmp_name'];
                $origName = $_FILES['file']['name'];
            } else {
                return sendResponse(400, ['message' => 'Berkas jadwal belum dipilih atau tidak valid.']);
            }
        } else {
            $filePath = $file->getTempName();
            $origName = $file->getClientName();
        }

        try {
            $rows = spreadsheet_parse_file($filePath, $origName);
        } catch (\Throwable $e) {
            return sendResponse(400, ['message' => 'Gagal membaca berkas: ' . $e->getMessage()]);
        }

        if (empty($rows) || count($rows) < 2) {
            return sendResponse(400, ['message' => 'Berkas kosong atau tidak memiliki baris data.']);
        }

        $rawHeaders = array_shift($rows);
        $map = [];
        foreach ($rawHeaders as $idx => $header) {
            $key = spreadsheet_normalize_header($header);
            if ($key !== '' && !isset($map[$key])) $map[$key] = $idx;
        }

        $pick = function (array $row, array $keys) use ($map) {
            foreach ($keys as $key) {
                if (isset($map[$key]) && isset($row[$map[$key]])) {
                    $val = trim((string)$row[$map[$key]]);
                    if ($val !== '') return $val;
                }
            }
            return '';
        };

        if (!isset($map['nip']) && !isset($map['id_pegawai'])) {
            return sendResponse(400, ['message' => 'Kolom NIP wajib ada pada berkas.']);
        }

        $namaBulan = [
            'januari' => 1, 'january' => 1, 'jan' => 1,
            'februari' => 2, 'february' => 2, 'feb' => 2,
            'maret' => 3, 'march' => 3, 'mar' => 3,
            'april' => 4, 'apr' => 4,
            'mei' => 5, 'may' => 5,
            'juni' => 6, 'june' => 6, 'jun' => 6,
            'juli' => 7, 'july' => 7, 'jul' => 7,
            'agustus' => 8, 'august' => 8, 'agu' => 8, 'aug' => 8,
            'september' => 9, 'sep' => 9,
            'oktober' => 10, 'october' => 10, 'okt' => 10, 'oct' => 10,
            'november' => 11, 'nov' => 11,
            'desember' => 12, 'december' => 12, 'des' => 12, 'dec' => 12
        ];

        $imported = 0;
        $failed = 0;
        $errors = [];
        $db = \Config\Database::connect();

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $nip = $pick($row, ['nip', 'id_pegawai', 'nik']);
            if ($nip === '') continue;

            $bagianRaw = $pick($row, ['bagian', 'ruang', 'unit', 'kd_bagian']);
            $kdBagian = null;
            if ($bagianRaw !== '') {
                if (is_numeric($bagianRaw)) {
                    $kdBagian = $bagianRaw;
                } else {
                    $bg = $db->table('bagian')->select('KD_BAGIAN')->like('BAGIAN', $bagianRaw)->get()->getRowArray();
                    $kdBagian = $bg['KD_BAGIAN'] ?? null;
                }
            }

            $bulanRaw = $pick($row, ['bulan', 'month']);
            $bulan = is_numeric($bulanRaw) ? (int)$bulanRaw : ($namaBulan[strtolower($bulanRaw)] ?? 0);
            $tahun = (int)$pick($row, ['tahun', 'year']);
            $timRaw = $pick($row, ['tim', 'kd_tim', 'team']);
            $shiftRaw = strtoupper($pick($row, ['shift', 'jenis_shift', 'tipe_shift']));
            $jenisShift = (strpos($shiftRaw, 'NON') !== false || $shiftRaw === 'N') ? 'NONSHIFT' : 'SHIFT';

            try {
                if ($bulan < 1 || $bulan > 12 || $tahun < 2000) {
                    throw new \Exception('Bulan/Tahun tidak valid');
                }
                $this->mAbsensi->simpanJadwalPegawai([
                    'id_pegawai' => $nip,
                    'nip' => $nip,
                    'kd_bagian' => $kdBagian,
                    'bulan' => $bulan,
                    'tahun' => $tahun,
                    'jenis_shift' => $jenisShift,
                    'kd_tim' => $timRaw !== '' ? (int)$timRaw : 1
                ]);
                $imported++;
            } catch (\Throwable $e) {
                $failed++;
                if (count($errors) < 20) $errors[] = "Baris {$line}: " . $e->getMessage();
            }
        }

        return sendResponse(200, [
            'total' => count($rows),
            'imported' => $imported,
            'failed' => $failed,
            'errors' => $errors,
            'message' => "Upload selesai. {$imported} baris diproses, {$failed} baris gagal."
        ]);
    }

    /**
     * Template CSV upload jadwal
     * GET /api/absensi/jadwal-pegawai/template
     */
    public function templateJadwalPegawai()
    {
        $csv = "NIP;NAMA;BAGIAN;BULAN;TAHUN;TIM;SHIFT\n";
        $csv .= "198001012005011001;Contoh Pegawai;IGD UMUM;11;2026;2;SHIFT\n";
        $csv .= "198001012005011002;Contoh Pegawai 2;IGD UMUM;11;2026;3;NON SHIFT\n";

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="template_jadwal_pegawai.csv"')
            ->setBody($csv);
    }

    /**
     * Cetak daftar rencana kehadiran (HTML print / PDF service)
     * GET /api/absensi/jadwal-pegawai/cetak
     */
    public function cetakJadwalPegawai()
    {
        helper(['printing', 'common']);

        $kdBagian = $this->request->getVar('kd_bagian');
        $bulan = (int)($this->request->getVar('bulan') ?? date('n'));
        $tahun = (int)($this->request->getVar('tahun') ?? date('Y'));

        if (empty($kdBagian)) {
            return sendResponse(400, ['message' => 'Bagian wajib dipilih untuk mencetak jadwal.']);
        }

        $namaBulanIndo = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];

        $detail = $this->mAbsensi->getJadwalPegawaiDetail($kdBagian, $bulan, $tahun);
        $jumlahHari = (int)($detail['jumlah_hari'] ?? 0);
        $pegawai = $detail['pegawai'] ?? [];
        $namaBagian = $detail['bagian']['BAGIAN'] ?? 'Semua Bagian';

        $tableHeaders = '<tr>'
            . '<th rowspan="2" style="width:24px;">NO</th>'
            . '<th rowspan="2" style="min-width:140px;">NAMA</th>'
            . '<th rowspan="2" style="width:105px;">NIP / NIK</th>'
            . '<th rowspan="2" style="width:80px;">JBTN</th>'
            . '<th colspan="' . max(1, $jumlahHari) . '">TANGGAL</th>'
            . '</tr><tr>';
        for ($d = 1; $d <= $jumlahHari; $d++) {
            $tableHeaders .= '<th class="day-col">' . $d . '</th>';
        }
        $tableHeaders .= '</tr>';

        $countP = array_fill(1, max(1, $jumlahHari), 0);
        $countS = array_fill(1, max(1, $jumlahHari), 0);
        $countM = array_fill(1, max(1, $jumlahHari), 0);
        $countAll = array_fill(1, max(1, $jumlahHari), 0);
        $daftarShift = [];

        $tableRows = '';
        $no = 1;
        foreach ($pegawai as $p) {
            $tableRows .= '<tr>'
                . '<td class="c">' . $no++ . '</td>'
                . '<td>' . htmlspecialchars($p['NAMA'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($p['NIP'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($p['JABATAN'] ?? '-') . '</td>';

            $kodeHari = $p['kode_hari'] ?? [];
            for ($d = 1; $d <= $jumlahHari; $d++) {
                $kode = strtoupper((string)($kodeHari[$d] ?? ''));
                $class = 'c';
                if ($kode === 'P') { $class .= ' kode-p'; $countP[$d]++; $countAll[$d]++; }
                elseif ($kode === 'S') { $class .= ' kode-s'; $countS[$d]++; $countAll[$d]++; }
                elseif ($kode === 'M') { $class .= ' kode-m'; $countM[$d]++; $countAll[$d]++; }
                elseif ($kode !== '' && $kode !== 'L') { $countAll[$d]++; }
                $tableRows .= '<td class="' . $class . '">' . htmlspecialchars($kode) . '</td>';
            }
            $tableRows .= '</tr>';

            foreach (($p['shift'] ?? []) as $s) {
                $namaShift = trim((string)($s['STANDARISASI'] ?? ''));
                if ($namaShift === '') continue;
                $jam = trim((string)($s['JAM_MASUK'] ?? '')) . ' - ' . trim((string)($s['JAM_PULANG'] ?? ''));
                $daftarShift[$namaShift] = $jam;
            }
        }

        if (empty($pegawai)) {
            $tableRows = '<tr><td colspan="' . (4 + $jumlahHari) . '" class="c" style="padding:18px;font-style:italic;">Belum ada jadwal pada periode ini.</td></tr>';
        }

        $tableFooter = '<tr class="footer-row"><td rowspan="3" colspan="4" class="left">JUMLAH<br>KARYAWAN<br>per HARI</td><td class="left">Pagi</td>';
        for ($d = 1; $d <= $jumlahHari; $d++) $tableFooter .= '<td class="c">' . $countP[$d] . '</td>';
        $tableFooter .= '</tr><tr class="footer-row"><td class="left">Sore</td>';
        for ($d = 1; $d <= $jumlahHari; $d++) $tableFooter .= '<td class="c">' . $countS[$d] . '</td>';
        $tableFooter .= '</tr><tr class="footer-row"><td class="left">Malam</td>';
        for ($d = 1; $d <= $jumlahHari; $d++) $tableFooter .= '<td class="c">' . $countM[$d] . '</td>';
        $tableFooter .= '</tr>';

        $tableFooter .= '<tr class="footer-total"><td colspan="5" class="left">JUMLAH TOTAL KARYAWAN / HARI &nbsp; Pagi/Sore/Malam</td>';
        for ($d = 1; $d <= $jumlahHari; $d++) $tableFooter .= '<td class="c">' . ($countP[$d] + $countS[$d] + $countM[$d]) . '</td>';
        $tableFooter .= '</tr>';

        ksort($daftarShift);
        $standartJam = '';
        foreach ($daftarShift as $nama => $jam) {
            $standartJam .= '<span class="standart-item"><strong>' . htmlspecialchars($nama) . '</strong> : ' . htmlspecialchars($jam) . '</span>';
        }
        if ($standartJam === '') {
            $standartJam = '<span class="standart-item">-</span>';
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
            '{judul_bagian}', '{periode_label}', '{standart_jam}',
            '{table_headers}', '{table_rows}', '{table_footer}',
            '{kota_cetak}', '{tanggal_cetak}'
        ];

        $inputData = [
            $namaRsPemerintah, $namaRs, $alamatRs, $telpRs, $logoRs,
            strtoupper($namaBagian),
            'BULAN ' . strtoupper($namaBulanIndo[$bulan] ?? $bulan) . ' TAHUN ' . $tahun,
            $standartJam,
            $tableHeaders, $tableRows, $tableFooter,
            $kotaRs, tgl_indo(date('Y-m-d'))
        ];

        $outputName = 'jadwal_pegawai_' . preg_replace('/[^A-Za-z0-9]+/', '_', $namaBagian) . '_' . $tahun . sprintf('%02d', $bulan) . '_' . date('Ymd_His');

        $printed = printing('eabsensi/cetak_jadwal_pegawai', $tags, $inputData, $outputName, 'pdf', 'landscape', 'html', 'A4');

        $results = $printed['results'] ?? [];
        $code = $printed['code'] ?? 200;

        // Sesuaikan URL berkas dengan jalur API yang benar-benar dipakai request.
        if (!empty($results[0]['file'])) {
            $uri = $this->request->getUri();
            $rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
            $path = !empty($rawPath) ? $rawPath : $uri->getPath();
            $pos = strpos($path, '/absensi/');
            $apiPath = $pos !== false ? substr($path, 0, $pos) : rtrim(dirname($path), '/');
            $host = $_SERVER['HTTP_HOST'] ?? $uri->getHost();
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $fileName = basename((string)parse_url($results[0]['file'], PHP_URL_PATH));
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

    /**
     * Parameter filter rekap absensi detail (Bagian / Pegawai / rentang tanggal)
     */
    private function rekapAbsensiRequest()
    {
        $kdBagian = $this->request->getVar('kd_bagian');
        $idPegawai = $this->request->getVar('id_pegawai');
        $mulai = (string)($this->request->getVar('mulai') ?? '');
        $sampai = (string)($this->request->getVar('sampai') ?? '');

        if ($mulai === '') $mulai = date('Y-m-01');
        if ($sampai === '') $sampai = date('Y-m-t');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $mulai) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
            return [null, 'Format tanggal harus YYYY-MM-DD'];
        }

        if ($mulai > $sampai) {
            [$mulai, $sampai] = [$sampai, $mulai];
        }

        return [[
            'kd_bagian' => $kdBagian,
            'id_pegawai' => $idPegawai,
            'mulai' => $mulai,
            'sampai' => $sampai
        ], null];
    }

    /**
     * Data rekap absensi detail
     * GET /api/absensi/jadwal-pegawai/rekap-absensi
     */
    public function getJadwalPegawaiRekapAbsensi()
    {
        $tahun = (string) ($this->request->getVar('tahun') ?? '');
        $bulan = (string) ($this->request->getVar('bulan') ?? '');

        // Halaman Rekap Absensi (matriks mingguan) mengirim tahun/bulan,
        // sedangkan halaman Rekap Absensi Detail mengirim mulai/sampai.
        if ($tahun !== '' || $bulan !== '') {
            [$params, $error] = $this->rekapAbsensiBulananRequest();
            if ($error) {
                return sendResponse(400, null, $error);
            }

            $data = $this->mAbsensi->getJadwalPegawaiRekapAbsensiBulanan(
                $params['kd_bagian'],
                $params['id_pegawai'],
                $params['tahun'],
                $params['bulan']
            );

            $data['bagian'] = $this->namaBagianFilter($params['kd_bagian']);
            $data['pegawai'] = $this->namaPegawaiFilter($params['id_pegawai']);
            $data['tahun'] = $params['tahun'];
            $data['bulan'] = $params['bulan'];
            $data['periode_label'] = $this->namaBulan((int) $params['bulan']) . ' ' . $params['tahun'];

            return sendResponse(200, $data);
        }

        [$params, $error] = $this->rekapAbsensiRequest();
        if ($error) {
            return sendResponse(400, null, $error);
        }

        $data = $this->mAbsensi->getJadwalPegawaiRekapAbsensi(
            $params['kd_bagian'],
            $params['id_pegawai'],
            $params['mulai'],
            $params['sampai']
        );

        $data['bagian'] = $this->namaBagianFilter($params['kd_bagian']);
        $data['pegawai'] = $this->namaPegawaiFilter($params['id_pegawai']);
        $data['mulai'] = $params['mulai'];
        $data['sampai'] = $params['sampai'];
        $data['periode_label'] = date('d-m-Y', strtotime($params['mulai'])) . ' s/d ' . date('d-m-Y', strtotime($params['sampai']));

        return sendResponse(200, $data);
    }

    /**
     * Cetak rekap absensi detail
     * GET/POST /api/absensi/jadwal-pegawai/rekap-absensi/cetak
     */
    public function cetakRekapAbsensiDetail()
    {
        helper(['printing']);

        $tahun = (string) ($this->request->getVar('tahun') ?? '');
        $bulan = (string) ($this->request->getVar('bulan') ?? '');
        if ($tahun !== '' || $bulan !== '') {
            return $this->cetakRekapAbsensiBulanan();
        }

        [$params, $error] = $this->rekapAbsensiRequest();
        if ($error) {
            return sendResponse(400, ['message' => $error]);
        }

        $data = $this->mAbsensi->getJadwalPegawaiRekapAbsensi(
            $params['kd_bagian'],
            $params['id_pegawai'],
            $params['mulai'],
            $params['sampai']
        );
        $rows = $data['rows'] ?? [];
        $namaBagian = $this->namaBagianFilter($params['kd_bagian']);
        $namaPegawai = $this->namaPegawaiFilter($params['id_pegawai']);
        $periodeLabel = date('d-m-Y', strtotime($params['mulai'])) . ' s/d ' . date('d-m-Y', strtotime($params['sampai']));

        $tableHeaders = '<tr>'
            . '<th style="width:28px;">NO</th>'
            . '<th style="width:62px;">HARI</th>'
            . '<th style="width:72px;">TANGGAL</th>'
            . '<th>NAMA</th>'
            . '<th style="width:110px;">BAGIAN</th>'
            . '<th style="width:105px;">SHIFT</th>'
            . '<th style="width:62px;">JAM DATANG</th>'
            . '<th style="width:62px;">JAM PULANG</th>'
            . '<th style="width:95px;">KETERANGAN</th>'
            . '</tr>';

        $tableRows = '';
        $no = 1;
        foreach ($rows as $r) {
            $tableRows .= '<tr>'
                . '<td class="c">' . $no++ . '</td>'
                . '<td class="c">' . htmlspecialchars($r['hari'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['tanggal'] ?? '-') . '</td>'
                . '<td>' . htmlspecialchars($r['nama'] ?? '-') . '</td>'
                . '<td>' . htmlspecialchars($r['bagian'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['shift'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['jam_datang'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['jam_keluar'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['keterangan'] ?? '-') . '</td>'
                . '</tr>';
        }
        if (empty($rows)) {
            $tableRows = '<tr><td colspan="9" class="c" style="padding:18px;font-style:italic;">Tidak ada data absensi pada periode ini.</td></tr>';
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
            '{periode_label}', '{judul_bagian}', '{judul_pegawai}',
            '{table_headers}', '{table_rows}',
            '{kota_cetak}', '{tanggal_cetak}'
        ];

        $inputData = [
            $namaRsPemerintah, $namaRs, $alamatRs, $telpRs, $logoRs,
            'PERIODE : ' . $periodeLabel,
            'BAGIAN : ' . strtoupper($namaBagian),
            'PEGAWAI : ' . ($namaPegawai === 'Semua Pegawai' ? $namaPegawai : strtoupper($namaPegawai)),
            $tableHeaders, $tableRows,
            $kotaRs, tgl_indo(date('Y-m-d'))
        ];

        $outputName = 'rekap_absensi_detail_' . preg_replace('/[^A-Za-z0-9]+/', '_', $namaBagian) . '_' . date('Ymd_His');

        $printed = printing('eabsensi/cetak_rekap_absensi_detail', $tags, $inputData, $outputName, 'pdf', 'landscape', 'html', 'A4');

        $results = $printed['results'] ?? [];
        $code = $printed['code'] ?? 200;

        if (!empty($results[0]['file'])) {
            $uri = $this->request->getUri();
            $rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
            $path = !empty($rawPath) ? $rawPath : $uri->getPath();
            $pos = strpos($path, '/absensi/');
            $apiPath = $pos !== false ? substr($path, 0, $pos) : rtrim(dirname($path), '/');
            $host = $_SERVER['HTTP_HOST'] ?? $uri->getHost();
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $fileName = basename((string)parse_url($results[0]['file'], PHP_URL_PATH));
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

    /**
     * Data rekap kehadiran (agregat per pegawai)
     * GET /api/absensi/jadwal-pegawai/rekap-kehadiran
     */
    public function getJadwalPegawaiRekapKehadiran()
    {
        [$params, $error] = $this->rekapAbsensiRequest();
        if ($error) {
            return sendResponse(400, null, $error);
        }

        $data = $this->mAbsensi->getJadwalPegawaiRekapKehadiran(
            $params['kd_bagian'],
            $params['id_pegawai'],
            $params['mulai'],
            $params['sampai']
        );

        $data['bagian'] = $this->namaBagianFilter($params['kd_bagian']);
        $data['pegawai'] = $this->namaPegawaiFilter($params['id_pegawai']);
        $data['mulai'] = $params['mulai'];
        $data['sampai'] = $params['sampai'];
        $data['periode_label'] = date('d-m-Y', strtotime($params['mulai'])) . ' s/d ' . date('d-m-Y', strtotime($params['sampai']));

        return sendResponse(200, $data);
    }

    /**
     * Cetak rekap kehadiran
     * GET/POST /api/absensi/jadwal-pegawai/rekap-kehadiran/cetak
     */
    public function cetakRekapKehadiran()
    {
        helper(['printing']);

        [$params, $error] = $this->rekapAbsensiRequest();
        if ($error) {
            return sendResponse(400, ['message' => $error]);
        }

        $data = $this->mAbsensi->getJadwalPegawaiRekapKehadiran(
            $params['kd_bagian'],
            $params['id_pegawai'],
            $params['mulai'],
            $params['sampai']
        );
        $rows = $data['rows'] ?? [];
        $summary = $data['summary'] ?? [];
        $namaBagian = $this->namaBagianFilter($params['kd_bagian']);
        $namaPegawai = $this->namaPegawaiFilter($params['id_pegawai']);
        $periodeLabel = date('d-m-Y', strtotime($params['mulai'])) . ' s/d ' . date('d-m-Y', strtotime($params['sampai']));

        $tableHeaders = '<tr>'
            . '<th rowspan="2" style="width:26px;">NO</th>'
            . '<th rowspan="2">NAMA</th>'
            . '<th rowspan="2" style="width:95px;">UNIT</th>'
            . '<th colspan="3">TERLAMBAT</th>'
            . '<th rowspan="2" style="width:58px;">TDK ABSEN DATANG</th>'
            . '<th rowspan="2" style="width:70px;">DENDA</th>'
            . '<th rowspan="2" style="width:58px;">TDK ABSEN PULANG</th>'
            . '<th rowspan="2" style="width:70px;">DENDA</th>'
            . '<th colspan="2">TA MASUK + PULANG</th>'
            . '<th rowspan="2" style="width:80px;">TOTAL DENDA</th>'
            . '</tr>'
            . '<tr>'
            . '<th style="width:46px;">&lt;10 MENIT</th>'
            . '<th style="width:46px;">&gt;10 MENIT</th>'
            . '<th style="width:70px;">DENDA</th>'
            . '<th style="width:46px;">&gt;30 MENIT</th>'
            . '<th style="width:70px;">DENDA</th>'
            . '</tr>';

        $rupiah = static fn($nilai) => number_format((float)$nilai, 0, ',', '.');
        $angka = static fn($nilai) => number_format((float)$nilai, 0, ',', '.');

        $tableRows = '';
        $no = 1;
        foreach ($rows as $r) {
            $tableRows .= '<tr>'
                . '<td class="c">' . $no++ . '</td>'
                . '<td>' . htmlspecialchars($r['nama'] ?? '-') . '</td>'
                . '<td>' . htmlspecialchars($r['unit'] ?? '-') . '</td>'
                . '<td class="c">' . $angka($r['terlambat_lt10'] ?? 0) . '</td>'
                . '<td class="c">' . $angka($r['terlambat_gt10'] ?? 0) . '</td>'
                . '<td class="r">' . $rupiah($r['denda_terlambat'] ?? 0) . '</td>'
                . '<td class="c">' . $angka($r['tdk_absen_datang'] ?? 0) . '</td>'
                . '<td class="r">' . $rupiah($r['denda_datang'] ?? 0) . '</td>'
                . '<td class="c">' . $angka($r['tdk_absen_pulang'] ?? 0) . '</td>'
                . '<td class="r">' . $rupiah($r['denda_pulang'] ?? 0) . '</td>'
                . '<td class="c">' . $angka($r['ta'] ?? 0) . '</td>'
                . '<td class="r">' . $rupiah($r['denda_ta'] ?? 0) . '</td>'
                . '<td class="r"><strong>' . $rupiah($r['total_denda'] ?? 0) . '</strong></td>'
                . '</tr>';
        }
        if (empty($rows)) {
            $tableRows = '<tr><td colspan="13" class="c" style="padding:18px;font-style:italic;">Tidak ada data kehadiran pada periode ini.</td></tr>';
        }

        $tableFooter = empty($rows) ? '' : '<tr>'
            . '<td colspan="3" class="c"><strong>TOTAL</strong></td>'
            . '<td class="c">' . $angka($summary['terlambat_lt10'] ?? 0) . '</td>'
            . '<td class="c">' . $angka($summary['terlambat_gt10'] ?? 0) . '</td>'
            . '<td class="r">' . $rupiah($summary['denda_terlambat'] ?? 0) . '</td>'
            . '<td class="c">' . $angka($summary['tdk_absen_datang'] ?? 0) . '</td>'
            . '<td class="r">' . $rupiah($summary['denda_datang'] ?? 0) . '</td>'
            . '<td class="c">' . $angka($summary['tdk_absen_pulang'] ?? 0) . '</td>'
            . '<td class="r">' . $rupiah($summary['denda_pulang'] ?? 0) . '</td>'
            . '<td class="c">' . $angka($summary['ta'] ?? 0) . '</td>'
            . '<td class="r">' . $rupiah($summary['denda_ta'] ?? 0) . '</td>'
            . '<td class="r"><strong>' . $rupiah($summary['total_denda'] ?? 0) . '</strong></td>'
            . '</tr>';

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
            '{periode_label}', '{judul_bagian}', '{judul_pegawai}',
            '{table_headers}', '{table_rows}', '{table_footer}',
            '{kota_cetak}', '{tanggal_cetak}'
        ];

        $inputData = [
            $namaRsPemerintah, $namaRs, $alamatRs, $telpRs, $logoRs,
            'PERIODE : ' . $periodeLabel,
            'BAGIAN : ' . strtoupper($namaBagian),
            'PEGAWAI : ' . ($namaPegawai === 'Semua Pegawai' ? $namaPegawai : strtoupper($namaPegawai)),
            $tableHeaders, $tableRows, $tableFooter,
            $kotaRs, tgl_indo(date('Y-m-d'))
        ];

        $outputName = 'rekap_kehadiran_' . preg_replace('/[^A-Za-z0-9]+/', '_', $namaBagian) . '_' . date('Ymd_His');

        $printed = printing('eabsensi/cetak_rekap_kehadiran', $tags, $inputData, $outputName, 'pdf', 'landscape', 'html', 'A4');

        $results = $printed['results'] ?? [];
        $code = $printed['code'] ?? 200;

        if (!empty($results[0]['file'])) {
            $uri = $this->request->getUri();
            $rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
            $path = !empty($rawPath) ? $rawPath : $uri->getPath();
            $pos = strpos($path, '/absensi/');
            $apiPath = $pos !== false ? substr($path, 0, $pos) : rtrim(dirname($path), '/');
            $host = $_SERVER['HTTP_HOST'] ?? $uri->getHost();
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $fileName = basename((string)parse_url($results[0]['file'], PHP_URL_PATH));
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

    /**
     * Cetak rekap absensi bulanan (matriks mingguan 1..31)
     */
    private function cetakRekapAbsensiBulanan()
    {
        [$params, $error] = $this->rekapAbsensiBulananRequest();
        if ($error) {
            return sendResponse(400, ['message' => $error]);
        }

        $data = $this->mAbsensi->getJadwalPegawaiRekapAbsensiBulanan(
            $params['kd_bagian'],
            $params['id_pegawai'],
            $params['tahun'],
            $params['bulan']
        );
        $rows = $data['rows'] ?? [];

        $namaBagian = $this->namaBagianFilter($params['kd_bagian']);
        $namaPegawai = $this->namaPegawaiFilter($params['id_pegawai']);
        $periodeLabel = $this->namaBulan((int) $params['bulan']) . ' ' . $params['tahun'];

        $start = sprintf('%04d-%02d-01', $params['tahun'], $params['bulan']);
        $jumlahHari = (int) date('t', strtotime($start));

        $halaman = [
            [range(1, 7), false],
            [range(8, 14), false],
            [range(15, 21), false],
            [range(22, 28), false],
            [[29, 30, 31], true]
        ];

        $sections = '';
        foreach ($halaman as $cfg) {
            [$days, $hasSummary] = $cfg;
            $days = array_values(array_filter($days, static fn($d) => $d <= $jumlahHari));
            if (empty($days) && !$hasSummary) {
                continue;
            }

            if (!empty($days)) {
                $judul = 'TANGGAL ' . $days[0] . ' S/D ' . $days[count($days) - 1];
                if ($hasSummary) $judul .= ' & TOTAL';
            } else {
                $judul = 'REKAP TOTAL BULANAN';
            }

            $colspan = 2 + (count($days) * 3) + ($hasSummary ? 4 : 0);

            $thead = '<tr>'
                . '<th rowspan="2" style="width:24px;">NO</th>'
                . '<th rowspan="2" style="min-width:120px;">NAMA</th>';
            foreach ($days as $d) {
                $thead .= '<th colspan="3">' . $d . '</th>';
            }
            if ($hasSummary) {
                $thead .= '<th rowspan="2" style="width:52px;">TOTAL JAM</th>'
                    . '<th rowspan="2" style="width:46px;">TOTAL</th>'
                    . '<th rowspan="2" style="width:52px;">TERLAMBAT</th>'
                    . '<th rowspan="2" style="width:40px;">IZIN</th>';
            }
            $thead .= '</tr><tr>';
            foreach ($days as $d) {
                $thead .= '<th style="width:32px;">SHIFT</th><th style="width:42px;">IN</th><th style="width:42px;">OUT</th>';
            }
            $thead .= '</tr>';

            if (empty($rows)) {
                $tbody = '<tr><td colspan="' . $colspan . '" class="c" style="padding:14px;font-style:italic;">Tidak ada data absensi pada periode ini.</td></tr>';
            } else {
                $tbody = '';
                $no = 1;
                foreach ($rows as $r) {
                    $tbody .= '<tr>'
                        . '<td class="c">' . $no++ . '</td>'
                        . '<td>' . htmlspecialchars($r['nama'] ?? '-') . '</td>';

                    foreach ($days as $d) {
                        $h = $r['hari'][$d] ?? ['shift' => '-', 'in' => '-', 'out' => '-'];
                        $tbody .= '<td class="c">' . htmlspecialchars((string) ($h['shift'] ?? '-')) . '</td>'
                            . '<td class="c">' . htmlspecialchars((string) ($h['in'] ?? '-')) . '</td>'
                            . '<td class="c">' . htmlspecialchars((string) ($h['out'] ?? '-')) . '</td>';
                    }

                    if ($hasSummary) {
                        $tbody .= '<td class="c">' . htmlspecialchars((string) ($r['total_jam'] ?? '-')) . '</td>'
                            . '<td class="c">' . htmlspecialchars((string) ($r['total'] ?? '-')) . '</td>'
                            . '<td class="c">' . htmlspecialchars((string) ($r['terlambat'] ?? '0')) . '</td>'
                            . '<td class="c">' . htmlspecialchars((string) ($r['izin'] ?? '0')) . '</td>';
                    }

                    $tbody .= '</tr>';
                }
            }

            $sections .= '<div class="section">'
                . '<div class="section-title">' . $judul . '</div>'
                . '<table class="rekap-table"><thead>' . $thead . '</thead><tbody>' . $tbody . '</tbody></table>'
                . '</div>';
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
            '{periode_label}', '{judul_bagian}', '{judul_pegawai}',
            '{table_sections}',
            '{kota_cetak}', '{tanggal_cetak}'
        ];

        $inputData = [
            $namaRsPemerintah, $namaRs, $alamatRs, $telpRs, $logoRs,
            'PERIODE : ' . $periodeLabel,
            'BAGIAN : ' . strtoupper($namaBagian),
            'PEGAWAI : ' . ($namaPegawai === 'Semua Pegawai' ? $namaPegawai : strtoupper($namaPegawai)),
            $sections,
            $kotaRs, tgl_indo(date('Y-m-d'))
        ];

        $outputName = 'rekap_absensi_' . preg_replace('/[^A-Za-z0-9]+/', '_', $namaBagian) . '_' . date('Ymd_His');

        $printed = printing('eabsensi/cetak_rekap_absensi', $tags, $inputData, $outputName, 'pdf', 'landscape', 'html', 'A4');

        $results = $printed['results'] ?? [];
        $code = $printed['code'] ?? 200;

        if (!empty($results[0]['file'])) {
            $uri = $this->request->getUri();
            $rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
            $path = !empty($rawPath) ? $rawPath : $uri->getPath();
            $pos = strpos($path, '/absensi/');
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

    /**
     * Data rekap best performance per pegawai
     * GET /api/absensi/jadwal-pegawai/rekap-best-performance
     */
    public function getJadwalPegawaiRekapBestPerformance()
    {
        [$params, $error] = $this->rekapAbsensiRequest();
        if ($error) {
            return sendResponse(400, null, $error);
        }

        $data = $this->mAbsensi->getJadwalPegawaiRekapBestPerformance(
            $params['kd_bagian'],
            $params['id_pegawai'],
            $params['mulai'],
            $params['sampai']
        );

        $data['bagian'] = $this->namaBagianFilter($params['kd_bagian']);
        $data['pegawai'] = $this->namaPegawaiFilter($params['id_pegawai']);
        $data['mulai'] = $params['mulai'];
        $data['sampai'] = $params['sampai'];
        $data['periode_label'] = date('d-m-Y', strtotime($params['mulai'])) . ' s/d ' . date('d-m-Y', strtotime($params['sampai']));

        return sendResponse(200, $data);
    }

    /**
     * Cetak rekap best performance
     * GET/POST /api/absensi/jadwal-pegawai/rekap-best-performance/cetak
     */
    public function cetakRekapBestPerformance()
    {
        helper(['printing']);

        [$params, $error] = $this->rekapAbsensiRequest();
        if ($error) {
            return sendResponse(400, ['message' => $error]);
        }

        $data = $this->mAbsensi->getJadwalPegawaiRekapBestPerformance(
            $params['kd_bagian'],
            $params['id_pegawai'],
            $params['mulai'],
            $params['sampai']
        );
        $rows = $data['rows'] ?? [];

        $namaBagian = $this->namaBagianFilter($params['kd_bagian']);
        $namaPegawai = $this->namaPegawaiFilter($params['id_pegawai']);
        $periodeLabel = date('d-m-Y', strtotime($params['mulai'])) . ' s/d ' . date('d-m-Y', strtotime($params['sampai']));

        $tableHeaders = '<tr>'
            . '<th style="width:26px;">NO</th>'
            . '<th style="width:120px;">TANGGAL</th>'
            . '<th style="width:80px;">NIP</th>'
            . '<th>NAMA</th>'
            . '<th style="width:110px;">BAGIAN</th>'
            . '<th style="width:50px;">TOTAL HARI</th>'
            . '<th style="width:58px;">TERLAMBAT</th>'
            . '<th style="width:58px;">TEPAT WAKTU</th>'
            . '<th style="width:78px;">TOTAL JAM KERJA STANDARD</th>'
            . '<th style="width:78px;">TOTAL JAM KERJA REALISASI</th>'
            . '<th style="width:70px;">TOTAL SELISIH JAM</th>'
            . '</tr>';

        $tableRows = '';
        $no = 1;
        foreach ($rows as $r) {
            $tableRows .= '<tr>'
                . '<td class="c">' . $no++ . '</td>'
                . '<td class="c">' . htmlspecialchars($r['tanggal'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['nip'] ?? '-') . '</td>'
                . '<td>' . htmlspecialchars($r['nama'] ?? '-') . '</td>'
                . '<td>' . htmlspecialchars($r['bagian'] ?? '-') . '</td>'
                . '<td class="c">' . (int) ($r['total_hari'] ?? 0) . '</td>'
                . '<td class="c">' . (int) ($r['terlambat'] ?? 0) . '</td>'
                . '<td class="c">' . (int) ($r['tepat_waktu'] ?? 0) . '</td>'
                . '<td class="c">' . htmlspecialchars($r['total_jam_kerja_standard'] ?? '00:00') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['total_jam_kerja_realisasi'] ?? '00:00') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['total_selisih_jam'] ?? '00:00') . '</td>'
                . '</tr>';
        }
        if (empty($rows)) {
            $tableRows = '<tr><td colspan="11" class="c" style="padding:18px;font-style:italic;">Tidak ada data best performance pada periode ini.</td></tr>';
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
            '{periode_label}', '{judul_bagian}', '{judul_pegawai}',
            '{table_headers}', '{table_rows}',
            '{kota_cetak}', '{tanggal_cetak}'
        ];

        $inputData = [
            $namaRsPemerintah, $namaRs, $alamatRs, $telpRs, $logoRs,
            'PERIODE : ' . $periodeLabel,
            'BAGIAN : ' . strtoupper($namaBagian),
            'PEGAWAI : ' . ($namaPegawai === 'Semua Pegawai' ? $namaPegawai : strtoupper($namaPegawai)),
            $tableHeaders, $tableRows,
            $kotaRs, tgl_indo(date('Y-m-d'))
        ];

        $outputName = 'rekap_best_performance_' . preg_replace('/[^A-Za-z0-9]+/', '_', $namaBagian) . '_' . date('Ymd_His');

        $printed = printing('eabsensi/cetak_rekap_best_performance', $tags, $inputData, $outputName, 'pdf', 'landscape', 'html', 'A4');

        $results = $printed['results'] ?? [];
        $code = $printed['code'] ?? 200;

        if (!empty($results[0]['file'])) {
            $uri = $this->request->getUri();
            $rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
            $path = !empty($rawPath) ? $rawPath : $uri->getPath();
            $pos = strpos($path, '/absensi/');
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

    /**
     * Data grafik rekap absensi apel per tanggal
     * GET /api/absensi/jadwal-pegawai/rekap-absensi-apel-grafik
     */
    public function getJadwalPegawaiRekapAbsensiApelGrafik()
    {
        [$params, $error] = $this->rekapAbsensiRequest();
        if ($error) {
            return sendResponse(400, null, $error);
        }

        $data = $this->mAbsensi->getJadwalPegawaiRekapAbsensiApelGrafik(
            $params['kd_bagian'],
            $params['id_pegawai'],
            $params['mulai'],
            $params['sampai']
        );

        $data['bagian'] = $this->namaBagianFilter($params['kd_bagian']);
        $data['pegawai'] = $this->namaPegawaiFilter($params['id_pegawai']);
        $data['mulai'] = $params['mulai'];
        $data['sampai'] = $params['sampai'];
        $data['periode_label'] = date('d-m-Y', strtotime($params['mulai'])) . ' s/d ' . date('d-m-Y', strtotime($params['sampai']));

        return sendResponse(200, $data);
    }

    /**
     * Data rekap status absensi harian per jadwal
     * GET /api/absensi/jadwal-pegawai/rekap-status-absensi
     */
    public function getJadwalPegawaiRekapStatusAbsensi()
    {
        [$params, $error] = $this->rekapAbsensiRequest();
        if ($error) {
            return sendResponse(400, null, $error);
        }

        $data = $this->mAbsensi->getJadwalPegawaiRekapStatusAbsensi(
            $params['kd_bagian'],
            $params['id_pegawai'],
            $params['mulai'],
            $params['sampai']
        );

        $data['bagian'] = $this->namaBagianFilter($params['kd_bagian']);
        $data['pegawai'] = $this->namaPegawaiFilter($params['id_pegawai']);
        $data['mulai'] = $params['mulai'];
        $data['sampai'] = $params['sampai'];
        $data['periode_label'] = date('d-m-Y', strtotime($params['mulai'])) . ' s/d ' . date('d-m-Y', strtotime($params['sampai']));

        return sendResponse(200, $data);
    }

    /**
     * Cetak rekap status absensi
     * GET/POST /api/absensi/jadwal-pegawai/rekap-status-absensi/cetak
     */
    public function cetakRekapStatusAbsensi()
    {
        helper(['printing']);

        [$params, $error] = $this->rekapAbsensiRequest();
        if ($error) {
            return sendResponse(400, ['message' => $error]);
        }

        $data = $this->mAbsensi->getJadwalPegawaiRekapStatusAbsensi(
            $params['kd_bagian'],
            $params['id_pegawai'],
            $params['mulai'],
            $params['sampai']
        );
        $rows = $data['rows'] ?? [];

        $namaBagian = $this->namaBagianFilter($params['kd_bagian']);
        $namaPegawai = $this->namaPegawaiFilter($params['id_pegawai']);
        $periodeLabel = date('d-m-Y', strtotime($params['mulai'])) . ' s/d ' . date('d-m-Y', strtotime($params['sampai']));

        $tableHeaders = '<tr>'
            . '<th style="width:26px;">NO</th>'
            . '<th style="width:68px;">TANGGAL</th>'
            . '<th style="width:82px;">NIP</th>'
            . '<th>NAMA</th>'
            . '<th style="width:100px;">BAGIAN</th>'
            . '<th style="width:82px;">SHIFT</th>'
            . '<th style="width:58px;">JAM MASUK</th>'
            . '<th style="width:58px;">JAM PULANG</th>'
            . '<th style="width:58px;">JML JAM ABSEN</th>'
            . '<th style="width:58px;">JML JAM KERJA</th>'
            . '<th style="width:64px;">KETERLAMBATAN</th>'
            . '</tr>';

        $tableRows = '';
        $no = 1;
        foreach ($rows as $r) {
            $tableRows .= '<tr>'
                . '<td class="c">' . $no++ . '</td>'
                . '<td class="c">' . htmlspecialchars($r['tanggal'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['nip'] ?? '-') . '</td>'
                . '<td>' . htmlspecialchars($r['nama'] ?? '-') . '</td>'
                . '<td>' . htmlspecialchars($r['bagian'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['shift'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['jam_masuk'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['jam_pulang'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['jumlah_jam_absen'] ?? '00:00') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['jumlah_jam_kerja'] ?? '00:00') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['keterlambatan'] ?? '-') . '</td>'
                . '</tr>';
        }
        if (empty($rows)) {
            $tableRows = '<tr><td colspan="11" class="c" style="padding:18px;font-style:italic;">Tidak ada data status absensi pada periode ini.</td></tr>';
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
            '{periode_label}', '{judul_bagian}', '{judul_pegawai}',
            '{table_headers}', '{table_rows}',
            '{kota_cetak}', '{tanggal_cetak}'
        ];

        $inputData = [
            $namaRsPemerintah, $namaRs, $alamatRs, $telpRs, $logoRs,
            'PERIODE : ' . $periodeLabel,
            'BAGIAN : ' . strtoupper($namaBagian),
            'PEGAWAI : ' . ($namaPegawai === 'Semua Pegawai' ? $namaPegawai : strtoupper($namaPegawai)),
            $tableHeaders, $tableRows,
            $kotaRs, tgl_indo(date('Y-m-d'))
        ];

        $outputName = 'rekap_status_absensi_' . preg_replace('/[^A-Za-z0-9]+/', '_', $namaBagian) . '_' . date('Ymd_His');

        $printed = printing('eabsensi/cetak_rekap_status_absensi', $tags, $inputData, $outputName, 'pdf', 'landscape', 'html', 'A4');

        $results = $printed['results'] ?? [];
        $code = $printed['code'] ?? 200;

        if (!empty($results[0]['file'])) {
            $uri = $this->request->getUri();
            $rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
            $path = !empty($rawPath) ? $rawPath : $uri->getPath();
            $pos = strpos($path, '/absensi/');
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

    /**
     * Data rekap absensi pegawai struktural
     * GET /api/absensi/jadwal-pegawai/rekap-absensi-struktural
     */
    public function getJadwalPegawaiRekapAbsensiStruktural()
    {
        [$params, $error] = $this->rekapAbsensiRequest();
        if ($error) {
            return sendResponse(400, null, $error);
        }

        $data = $this->mAbsensi->getJadwalPegawaiRekapAbsensiStruktural(
            $params['mulai'],
            $params['sampai']
        );

        $data['mulai'] = $params['mulai'];
        $data['sampai'] = $params['sampai'];
        $data['periode_label'] = date('d-m-Y', strtotime($params['mulai'])) . ' s/d ' . date('d-m-Y', strtotime($params['sampai']));

        return sendResponse(200, $data);
    }

    /**
     * Cetak rekap absensi pegawai struktural
     * GET/POST /api/absensi/jadwal-pegawai/rekap-absensi-struktural/cetak
     */
    public function cetakRekapAbsensiStruktural()
    {
        helper(['printing']);

        [$params, $error] = $this->rekapAbsensiRequest();
        if ($error) {
            return sendResponse(400, ['message' => $error]);
        }

        $data = $this->mAbsensi->getJadwalPegawaiRekapAbsensiStruktural(
            $params['mulai'],
            $params['sampai']
        );
        $rows = $data['rows'] ?? [];
        $periodeLabel = date('d-m-Y', strtotime($params['mulai'])) . ' s/d ' . date('d-m-Y', strtotime($params['sampai']));

        $tableHeaders = '<tr>'
            . '<th style="width:26px;">NO</th>'
            . '<th style="width:68px;">TANGGAL</th>'
            . '<th style="width:82px;">NIP</th>'
            . '<th>NAMA</th>'
            . '<th style="width:100px;">BAGIAN</th>'
            . '<th style="width:82px;">SHIFT</th>'
            . '<th style="width:58px;">JAM MASUK</th>'
            . '<th style="width:58px;">JAM PULANG</th>'
            . '<th style="width:58px;">JML JAM ABSEN</th>'
            . '<th style="width:58px;">JML JAM KERJA</th>'
            . '<th style="width:64px;">SELISIH JAM</th>'
            . '</tr>';

        $tableRows = '';
        $no = 1;
        foreach ($rows as $r) {
            $tableRows .= '<tr>'
                . '<td class="c">' . $no++ . '</td>'
                . '<td class="c">' . htmlspecialchars($r['tanggal'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['nip'] ?? '-') . '</td>'
                . '<td>' . htmlspecialchars($r['nama'] ?? '-') . '</td>'
                . '<td>' . htmlspecialchars($r['bagian'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['shift'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['jam_masuk'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['jam_pulang'] ?? '-') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['jumlah_jam_absen'] ?? '00:00') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['jumlah_jam_kerja'] ?? '00:00') . '</td>'
                . '<td class="c">' . htmlspecialchars($r['selisih_jam'] ?? '00:00') . '</td>'
                . '</tr>';
        }
        if (empty($rows)) {
            $tableRows = '<tr><td colspan="11" class="c" style="padding:18px;font-style:italic;">Tidak ada data absensi struktural pada periode ini.</td></tr>';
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
            '{periode_label}', '{judul_bagian}', '{judul_pegawai}',
            '{table_headers}', '{table_rows}',
            '{kota_cetak}', '{tanggal_cetak}'
        ];

        $inputData = [
            $namaRsPemerintah, $namaRs, $alamatRs, $telpRs, $logoRs,
            'PERIODE : ' . $periodeLabel,
            'KATEGORI : PEGAWAI STRUKTURAL',
            'TOTAL DATA : ' . count($rows),
            $tableHeaders, $tableRows,
            $kotaRs, tgl_indo(date('Y-m-d'))
        ];

        $outputName = 'rekap_absensi_struktural_' . date('Ymd_His');

        $printed = printing('eabsensi/cetak_rekap_absensi_struktural', $tags, $inputData, $outputName, 'pdf', 'landscape', 'html', 'A4');

        $results = $printed['results'] ?? [];
        $code = $printed['code'] ?? 200;

        if (!empty($results[0]['file'])) {
            $uri = $this->request->getUri();
            $rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
            $path = !empty($rawPath) ? $rawPath : $uri->getPath();
            $pos = strpos($path, '/absensi/');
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

    /**
     * Parameter filter rekap absensi bulanan (Bagian / Pegawai / Tahun / Bulan)
     */
    private function rekapAbsensiBulananRequest()
    {
        $kdBagian = $this->request->getVar('kd_bagian');
        $idPegawai = $this->request->getVar('id_pegawai');
        $tahun = (string) ($this->request->getVar('tahun') ?? '');
        $bulan = (string) ($this->request->getVar('bulan') ?? '');

        if (!preg_match('/^\d{4}$/', $tahun)) {
            return [null, 'Tahun wajib dipilih'];
        }
        if (!preg_match('/^\d{1,2}$/', $bulan) || (int) $bulan < 1 || (int) $bulan > 12) {
            return [null, 'Bulan wajib dipilih'];
        }

        return [[
            'kd_bagian' => $kdBagian,
            'id_pegawai' => $idPegawai,
            'tahun' => (int) $tahun,
            'bulan' => (int) $bulan
        ], null];
    }

    /**
     * Nama bulan dalam bahasa Indonesia
     */
    private function namaBulan(int $bulan): string
    {
        $nama = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        return $nama[$bulan] ?? (string) $bulan;
    }

    /**
     * Nama bagian untuk label filter rekap absensi
     */
    private function namaBagianFilter($kdBagian): string
    {
        if (empty($kdBagian) || $kdBagian === 'all' || $kdBagian === '-') {
            return 'Semua Bagian';
        }
        $row = \Config\Database::connect()
            ->table('bagian')->select('BAGIAN')->where('KD_BAGIAN', $kdBagian)->get()->getRowArray();
        return $row['BAGIAN'] ?? 'Semua Bagian';
    }

    /**
     * Nama pegawai untuk label filter rekap absensi
     */
    private function namaPegawaiFilter($idPegawai): string
    {
        if (empty($idPegawai) || $idPegawai === 'all' || $idPegawai === '-') {
            return 'Semua Pegawai';
        }
        $row = \Config\Database::connect()
            ->table('pegawai')->select('NAMA')->where('ID_PEGAWAI', $idPegawai)->get()->getRowArray();
        return $row['NAMA'] ?? 'Semua Pegawai';
    }
}
