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

        if (empty($idApproval) || $status === null) {
            return sendResponse(400, ['message' => 'ID Approval dan status persetujuan wajib diisi']);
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

        if (empty($idApproval) || $status === null) {
            return sendResponse(400, ['message' => 'ID Approval dan status persetujuan wajib diisi']);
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

        $this->mAbsensi->hapusLanjutShift($kdJadwal);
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
}
