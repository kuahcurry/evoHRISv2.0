<?php

namespace App\Models;

use CodeIgniter\Model;

class MAbsensi extends Model
{
    /**
     * Get shift configurations from standarisasi
     */
    public function getMasterShift()
    {
        return $this->db->table('standarisasi')
            ->select('KD_STANDARISASI, STANDARISASI as nama_shift, PENDEK as kode_shift, JAM_MASUK, JAM_PULANG, TOLERANSI, STATUS_LIBUR')
            ->orderBy('KD_STANDARISASI', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Get list of active departments (bagian)
     */
    public function getBagianList()
    {
        return $this->db->table('bagian')
            ->select('KD_BAGIAN, BAGIAN')
            ->where('STATUS_AKTIF', '1')
            ->orderBy('BAGIAN', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Monthly recapitulation matrix (1..31 days)
     */
    public function getRekapBulanan(string $bulan, ?string $kdBagian = null, ?string $idPegawai = null)
    {
        $daysInMonth = (int) date('t', strtotime($bulan . '-01'));
        $startDate = $bulan . '-01';
        $endDate = $bulan . '-' . str_pad((string) $daysInMonth, 2, '0', STR_PAD_LEFT);

        $builder = $this->db->table('t_perencanaan_harikerja tph')
            ->select('p.ID_PEGAWAI, p.NIP, p.NAMA, b.KD_BAGIAN, b.BAGIAN,
                     tph.tanggal_jadwal, tph.kd_standarisasi, s.PENDEK as kode_shift, s.STANDARISASI as nama_shift,
                     s.JAM_MASUK, s.JAM_PULANG, s.TOLERANSI, s.STATUS_LIBUR,
                     tph.jam_datang, tph.jam_keluar')
            ->join('pegawai p', 'tph.id_pegawai = p.ID_PEGAWAI', 'inner')
            ->join('bagian b', 'tph.kd_bagian = b.KD_BAGIAN', 'left')
            ->join('standarisasi s', 'tph.kd_standarisasi = s.KD_STANDARISASI', 'left')
            ->where('tph.tanggal_jadwal >=', $startDate)
            ->where('tph.tanggal_jadwal <=', $endDate);

        if (!empty($kdBagian)) {
            $builder->where('tph.kd_bagian', $kdBagian);
        }
        if (!empty($idPegawai)) {
            $builder->where('tph.id_pegawai', $idPegawai);
        }

        $records = $builder->orderBy('b.BAGIAN, p.NAMA, tph.tanggal_jadwal', 'ASC')->get()->getResultArray();

        $pegawaiMap = [];
        $totalHadirBulan = 0;
        $totalTerlambatBulan = 0;

        foreach ($records as $row) {
            $idPeg = $row['ID_PEGAWAI'];
            if (!isset($pegawaiMap[$idPeg])) {
                $pegawaiMap[$idPeg] = [
                    'id_pegawai' => $idPeg,
                    'nip' => $row['NIP'],
                    'nama' => $row['NAMA'],
                    'kd_bagian' => $row['KD_BAGIAN'],
                    'bagian' => $row['BAGIAN'] ?? '-',
                    'total_hadir' => 0,
                    'total_terlambat' => 0,
                    'total_libur' => 0,
                    'total_izin_cuti' => 0,
                    'total_alpa' => 0,
                    'total_menit_terlambat' => 0,
                    'hari' => []
                ];
            }

            $dayNum = (int) date('j', strtotime($row['tanggal_jadwal']));
            $isLibur = ((int) $row['STATUS_LIBUR'] === 1 || $row['kd_standarisasi'] == '20');
            $hasDatang = (!empty($row['jam_datang']) && $row['jam_datang'] > '2000-01-01');

            $status = 'Alpa';
            $badgeColor = 'danger';
            $menitTerlambat = 0;

            if ($isLibur) {
                $status = 'Libur';
                $badgeColor = 'secondary';
                $pegawaiMap[$idPeg]['total_libur']++;
            } elseif ($hasDatang) {
                $status = 'Hadir';
                $badgeColor = 'success';
                $pegawaiMap[$idPeg]['total_hadir']++;
                $totalHadirBulan++;

                // Calculate punctuality
                $scanTime = date('H:i:s', strtotime($row['jam_datang']));
                $scheduledIn = $row['JAM_MASUK'];
                $tolerance = $row['TOLERANSI'] ?? '00:00:00';
                $toleratedTime = date('H:i:s', strtotime($scheduledIn) + strtotime($tolerance) - strtotime('00:00:00'));

                if ($scanTime > $toleratedTime && $scheduledIn != '00:00:00') {
                    $diffSec = strtotime($scanTime) - strtotime($scheduledIn);
                    $menitTerlambat = max(0, (int) round($diffSec / 60));
                    $pegawaiMap[$idPeg]['total_terlambat']++;
                    $pegawaiMap[$idPeg]['total_menit_terlambat'] += $menitTerlambat;
                    $totalTerlambatBulan++;
                    $badgeColor = ($menitTerlambat > 15) ? 'danger' : 'warning';
                    $status = 'Terlambat (' . $menitTerlambat . 'm)';
                }
            } elseif (in_array($row['kd_standarisasi'], ['7', '8', '9', '10', '11', '12'])) {
                $status = $row['nama_shift'] ?? 'Izin/Cuti';
                $badgeColor = 'info';
                $pegawaiMap[$idPeg]['total_izin_cuti']++;
            } else {
                $status = 'Alpa';
                $badgeColor = 'danger';
                $pegawaiMap[$idPeg]['total_alpa']++;
            }

            $pegawaiMap[$idPeg]['hari'][$dayNum] = [
                'tanggal' => $row['tanggal_jadwal'],
                'kd_standarisasi' => $row['kd_standarisasi'],
                'kode_shift' => $row['kode_shift'] ?? $row['nama_shift'],
                'nama_shift' => $row['nama_shift'],
                'jam_masuk' => $row['JAM_MASUK'],
                'jam_pulang' => $row['JAM_PULANG'],
                'jam_datang' => $hasDatang ? date('H:i', strtotime($row['jam_datang'])) : '-',
                'jam_keluar' => (!empty($row['jam_keluar']) && $row['jam_keluar'] > '2000-01-01') ? date('H:i', strtotime($row['jam_keluar'])) : '-',
                'status' => $status,
                'badge_color' => $badgeColor,
                'menit_terlambat' => $menitTerlambat
            ];
        }

        return [
            'bulan' => $bulan,
            'days_in_month' => $daysInMonth,
            'total_pegawai' => count($pegawaiMap),
            'total_hadir' => $totalHadirBulan,
            'total_terlambat' => $totalTerlambatBulan,
            'data' => array_values($pegawaiMap)
        ];
    }

    /**
     * Daily / range attendance status detail
     */
    public function getStatusRekap(string $tglMulai, string $tglSampai, ?string $kdBagian = null, ?string $status = null, ?string $search = null, int $limit = 50, int $offset = 0)
    {
        $builder = $this->db->table('t_perencanaan_harikerja tph')
            ->select('tph.kd_jadwal, tph.tanggal_jadwal, p.ID_PEGAWAI, p.NIP, p.NAMA, b.BAGIAN,
                     s.KD_STANDARISASI, s.STANDARISASI as nama_shift, s.PENDEK as kode_shift,
                     s.JAM_MASUK, s.JAM_PULANG, s.TOLERANSI, s.STATUS_LIBUR,
                     tph.jam_datang, tph.jam_keluar')
            ->join('pegawai p', 'tph.id_pegawai = p.ID_PEGAWAI', 'inner')
            ->join('bagian b', 'tph.kd_bagian = b.KD_BAGIAN', 'left')
            ->join('standarisasi s', 'tph.kd_standarisasi = s.KD_STANDARISASI', 'left')
            ->where('tph.tanggal_jadwal >=', $tglMulai)
            ->where('tph.tanggal_jadwal <=', $tglSampai);

        if (!empty($kdBagian)) {
            $builder->where('tph.kd_bagian', $kdBagian);
        }
        if (!empty($search)) {
            $builder->groupStart()
                ->like('p.NAMA', $search)
                ->orLike('p.NIP', $search)
                ->orLike('b.BAGIAN', $search)
                ->groupEnd();
        }

        // Clone builder for total count
        $countBuilder = clone $builder;
        $totalRows = $countBuilder->countAllResults();

        $rows = $builder->orderBy('tph.tanggal_jadwal DESC, p.NAMA ASC')
            ->limit($limit, $offset)
            ->get()->getResultArray();

        $result = [];
        foreach ($rows as $r) {
            $isLibur = ((int) $r['STATUS_LIBUR'] === 1 || $r['KD_STANDARISASI'] == '20');
            $hasDatang = (!empty($r['jam_datang']) && $r['jam_datang'] > '2000-01-01');
            $hasKeluar = (!empty($r['jam_keluar']) && $r['jam_keluar'] > '2000-01-01');

            $statusText = 'Alpa';
            $badgeColor = 'danger';
            $menitTerlambat = 0;
            $durasiKerja = '-';

            if ($isLibur) {
                $statusText = 'Libur';
                $badgeColor = 'secondary';
            } elseif ($hasDatang) {
                $statusText = 'Hadir';
                $badgeColor = 'success';

                $scanTime = date('H:i:s', strtotime($r['jam_datang']));
                $schedIn = $r['JAM_MASUK'];
                $tolerance = $r['TOLERANSI'] ?? '00:00:00';
                $toleratedTime = date('H:i:s', strtotime($schedIn) + strtotime($tolerance) - strtotime('00:00:00'));

                if ($scanTime > $toleratedTime && $schedIn != '00:00:00') {
                    $diffSec = strtotime($scanTime) - strtotime($schedIn);
                    $menitTerlambat = max(0, (int) round($diffSec / 60));
                    $statusText = 'Terlambat';
                    $badgeColor = ($menitTerlambat > 15) ? 'danger' : 'warning';
                }

                if ($hasKeluar) {
                    $secDiff = strtotime($r['jam_keluar']) - strtotime($r['jam_datang']);
                    if ($secDiff > 0) {
                        $hours = floor($secDiff / 3600);
                        $mins = floor(($secDiff % 3600) / 60);
                        $durasiKerja = "{$hours}j {$mins}m";
                    }
                }
            } elseif ($r['KD_STANDARISASI'] == '7') {
                $statusText = 'Cuti';
                $badgeColor = 'info';
            } elseif ($r['KD_STANDARISASI'] == '8') {
                $statusText = 'Izin';
                $badgeColor = 'info';
            } elseif ($r['KD_STANDARISASI'] == '9') {
                $statusText = 'Sakit';
                $badgeColor = 'warning';
            } elseif ($r['KD_STANDARISASI'] == '10') {
                $statusText = 'Dinas Luar';
                $badgeColor = 'primary';
            }

            // Status filter check if passed
            if (!empty($status) && strcasecmp($statusText, $status) !== 0) {
                continue;
            }

            $result[] = [
                'kd_jadwal' => $r['kd_jadwal'],
                'tanggal' => $r['tanggal_jadwal'],
                'id_pegawai' => $r['ID_PEGAWAI'],
                'nip' => $r['NIP'],
                'nama' => $r['NAMA'],
                'bagian' => $r['BAGIAN'] ?? '-',
                'nama_shift' => $r['nama_shift'] ?? '-',
                'kode_shift' => $r['kode_shift'] ?? '-',
                'jadwal_masuk' => $r['JAM_MASUK'],
                'jadwal_pulang' => $r['JAM_PULANG'],
                'jam_datang' => $hasDatang ? date('H:i:s', strtotime($r['jam_datang'])) : '-',
                'jam_keluar' => $hasKeluar ? date('H:i:s', strtotime($r['jam_keluar'])) : '-',
                'durasi_kerja' => $durasiKerja,
                'status' => $statusText,
                'badge_color' => $badgeColor,
                'menit_terlambat' => $menitTerlambat
            ];
        }

        return [
            'total' => $totalRows,
            'limit' => $limit,
            'offset' => $offset,
            'data' => $result
        ];
    }

    /**
     * Aggregate status summary counts
     */
    public function getStatusSummary(string $tglMulai, string $tglSampai, ?string $kdBagian = null)
    {
        $builder = $this->db->table('t_perencanaan_harikerja tph')
            ->select('COUNT(tph.kd_jadwal) as total_jadwal,
                     SUM(CASE WHEN tph.jam_datang IS NOT NULL AND tph.jam_datang > "2000-01-01" THEN 1 ELSE 0 END) as total_hadir,
                     SUM(CASE WHEN s.STATUS_LIBUR = 1 OR tph.kd_standarisasi = "20" THEN 1 ELSE 0 END) as total_libur,
                     SUM(CASE WHEN tph.kd_standarisasi = "7" THEN 1 ELSE 0 END) as total_cuti,
                     SUM(CASE WHEN tph.kd_standarisasi = "8" THEN 1 ELSE 0 END) as total_izin,
                     SUM(CASE WHEN tph.kd_standarisasi = "9" THEN 1 ELSE 0 END) as total_sakit,
                     SUM(CASE WHEN tph.kd_standarisasi = "10" THEN 1 ELSE 0 END) as total_dinas_luar')
            ->join('standarisasi s', 'tph.kd_standarisasi = s.KD_STANDARISASI', 'left')
            ->where('tph.tanggal_jadwal >=', $tglMulai)
            ->where('tph.tanggal_jadwal <=', $tglSampai);

        if (!empty($kdBagian)) {
            $builder->where('tph.kd_bagian', $kdBagian);
        }

        $row = $builder->get()->getRowArray();
        $totalHadir = (int) ($row['total_hadir'] ?? 0);
        $totalLibur = (int) ($row['total_libur'] ?? 0);
        $totalCuti = (int) ($row['total_cuti'] ?? 0);
        $totalIzin = (int) ($row['total_izin'] ?? 0);
        $totalSakit = (int) ($row['total_sakit'] ?? 0);
        $totalDinasLuar = (int) ($row['total_dinas_luar'] ?? 0);
        $totalJadwal = (int) ($row['total_jadwal'] ?? 0);
        $totalAlpa = max(0, $totalJadwal - ($totalHadir + $totalLibur + $totalCuti + $totalIzin + $totalSakit + $totalDinasLuar));

        // Calculate late punches
        $lateBuilder = $this->db->table('t_perencanaan_harikerja tph')
            ->join('standarisasi s', 'tph.kd_standarisasi = s.KD_STANDARISASI', 'inner')
            ->where('tph.tanggal_jadwal >=', $tglMulai)
            ->where('tph.tanggal_jadwal <=', $tglSampai)
            ->where('tph.jam_datang IS NOT NULL')
            ->where('tph.jam_datang >', '2000-01-01')
            ->where('TIME(tph.jam_datang) > ADDTIME(s.JAM_MASUK, COALESCE(s.TOLERANSI, "00:00:00"))');

        if (!empty($kdBagian)) {
            $lateBuilder->where('tph.kd_bagian', $kdBagian);
        }
        $totalTerlambat = $lateBuilder->countAllResults();

        return [
            'total_jadwal' => $totalJadwal,
            'total_hadir' => $totalHadir,
            'total_terlambat' => $totalTerlambat,
            'total_libur' => $totalLibur,
            'total_cuti' => $totalCuti,
            'total_izin' => $totalIzin,
            'total_sakit' => $totalSakit,
            'total_dinas_luar' => $totalDinasLuar,
            'total_alpa' => $totalAlpa
        ];
    }

    /**
     * Scheduling monitor progress by department
     */
    public function getJadwalMonitoring(string $bulan)
    {
        $sql = "SELECT b.KD_BAGIAN, b.BAGIAN,
                       COUNT(DISTINCT peg_unit.ID_PEGAWAI) as total_pegawai,
                       COUNT(DISTINCT tph.id_pegawai) as pegawai_terjadwal,
                       COUNT(tph.kd_jadwal) as total_jadwal,
                       CASE
                           WHEN COUNT(DISTINCT tph.id_pegawai) = 0 THEN 'BELUM TERJADWAL'
                           WHEN COUNT(DISTINCT tph.id_pegawai) < COUNT(DISTINCT peg_unit.ID_PEGAWAI) THEN 'SEBAGIAN TERJADWAL'
                           ELSE 'TERJADWAL LENGKAP'
                       END as status_keterangan,
                       CASE
                           WHEN COUNT(DISTINCT tph.id_pegawai) = 0 THEN 'danger'
                           WHEN COUNT(DISTINCT tph.id_pegawai) < COUNT(DISTINCT peg_unit.ID_PEGAWAI) THEN 'warning'
                           ELSE 'success'
                       END as status_color
                FROM bagian b
                LEFT JOIN (
                    SELECT dpp.KD_BAGIAN, dpp.ID_PEGAWAI
                    FROM detail_penempatan_pegawai dpp
                    INNER JOIN (
                        SELECT ID_PEGAWAI, MAX(KD_PENEMPATAN) as max_penempatan
                        FROM detail_penempatan_pegawai
                        GROUP BY ID_PEGAWAI
                    ) max_dpp ON dpp.KD_PENEMPATAN = max_dpp.max_penempatan
                ) peg_unit ON b.KD_BAGIAN = peg_unit.KD_BAGIAN
                LEFT JOIN t_perencanaan_harikerja tph ON peg_unit.ID_PEGAWAI = tph.id_pegawai AND tph.tanggal_jadwal LIKE ?
                GROUP BY b.KD_BAGIAN, b.BAGIAN
                ORDER BY b.BAGIAN ASC";

        return $this->db->query($sql, [$bulan . '%'])->getResultArray();
    }

    /**
     * Shift swap applications & approval status
     */
    public function getTukarShift($kdBagian = null, ?string $status = null, int $limit = 50, int $offset = 0, $cari = null, $statusPengganti = null, $nipPengganti = null, $nip = null, $tahun = null, $bulan = null)
    {
        if (is_array($kdBagian)) {
            $params = $kdBagian;
            $kdBagian = $params['kd_bagian'] ?? null;
            $status = $params['status'] ?? null;
            $limit = (int)($params['limit'] ?? 50);
            $offset = (int)($params['offset'] ?? 0);
            $cari = $params['cari'] ?? ($params['search'] ?? ($params['filter'] ?? null));
            $statusPengganti = $params['status_pengganti'] ?? null;
            $nipPengganti = $params['nip_pengganti'] ?? null;
            $nip = $params['nip'] ?? null;
            $tahun = $params['tahun'] ?? null;
            $bulan = $params['bulan'] ?? null;
        }

        $builder = $this->db->table('approval_tukar_shift ats')
            ->select('ats.ID_APPROVAL, ats.ID_PEGAWAI, ats.ID_PEGAWAI_PENGGANTI,
                      COALESCE(NULLIF(ats.NIP, ""), p.NIP) as NIP,
                      COALESCE(NULLIF(ats.NAMA, ""), p.NAMA) as NAMA,
                      COALESCE(NULLIF(ats.NIP_PENGGANTI, ""), p2.NIP) as NIP_PENGGANTI,
                      COALESCE(NULLIF(ats.NAMA_PENGGANTI, ""), p2.NAMA) as NAMA_PENGGANTI,
                      ats.TGL_JADWAL, ats.TGL_JADWAL_PENGGANTI,
                      ats.KD_BAGIAN, b.BAGIAN as nama_bagian, b.BAGIAN as BAGIAN,
                      ats.KD_BAGIAN_PENGGANTI, bp.BAGIAN as nama_bagian_pengganti, bp.BAGIAN as BAGIAN_PENGGANTI,
                      ats.KETERANGAN, ats.STATUS, ats.STATUS_APPROVE_PENGGANTI')
            ->join('pegawai p', 'ats.ID_PEGAWAI = p.ID_PEGAWAI', 'left')
            ->join('pegawai p2', 'ats.ID_PEGAWAI_PENGGANTI = p2.ID_PEGAWAI', 'left')
            ->join('bagian b', 'ats.KD_BAGIAN = b.KD_BAGIAN', 'left')
            ->join('bagian bp', 'ats.KD_BAGIAN_PENGGANTI = bp.KD_BAGIAN', 'left');

        if (!empty($cari)) {
            $builder->groupStart()
                ->like('ats.NIP', $cari)
                ->orLike('ats.NAMA', $cari)
                ->orLike('p.NAMA', $cari)
                ->orLike('ats.NIP_PENGGANTI', $cari)
                ->orLike('ats.NAMA_PENGGANTI', $cari)
                ->orLike('p2.NAMA', $cari)
                ->orLike('ats.KETERANGAN', $cari)
                ->orLike('b.BAGIAN', $cari)
                ->orLike('bp.BAGIAN', $cari)
                ->groupEnd();
        }

        if (!empty($kdBagian)) {
            $builder->groupStart()
                ->where('ats.KD_BAGIAN', $kdBagian)
                ->orWhere('ats.KD_BAGIAN_PENGGANTI', $kdBagian)
                ->groupEnd();
        }

        if ($status !== null && $status !== '') {
            $builder->where('ats.STATUS', $status);
        }

        if ($statusPengganti !== null && $statusPengganti !== '') {
            $builder->where('ats.STATUS_APPROVE_PENGGANTI', $statusPengganti);
        }

        if (!empty($nipPengganti)) {
            $builder->where('ats.NIP_PENGGANTI', $nipPengganti);
        }

        if (!empty($nip)) {
            $builder->where('ats.NIP', $nip);
        }

        if (!empty($tahun)) {
            $builder->where('YEAR(ats.TGL_JADWAL)', $tahun);
        }

        if (!empty($bulan)) {
            $builder->where('MONTH(ats.TGL_JADWAL)', $bulan);
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults();

        $rows = $builder->orderBy('ats.ID_APPROVAL', 'DESC')
            ->limit($limit, $offset)
            ->get()->getResultArray();

        foreach ($rows as &$r) {
            // Status Approver
            if ($r['STATUS'] === '1' || $r['STATUS'] === 1) {
                $r['status_label'] = 'Sudah';
                $r['status_badge'] = 'success';
            } elseif ($r['STATUS'] === '2' || $r['STATUS'] === 2) {
                $r['status_label'] = 'DiTolak';
                $r['status_badge'] = 'danger';
            } else {
                $r['status_label'] = 'Belum';
                $r['status_badge'] = 'warning';
            }

            // Status Pengganti
            if ($r['STATUS_APPROVE_PENGGANTI'] === '1' || $r['STATUS_APPROVE_PENGGANTI'] === 1) {
                $r['status_pengganti_label'] = 'Sudah Disetujui';
                $r['status_pengganti_badge'] = 'success';
            } elseif ($r['STATUS_APPROVE_PENGGANTI'] === '2' || $r['STATUS_APPROVE_PENGGANTI'] === 2) {
                $r['status_pengganti_label'] = 'DiTolak';
                $r['status_pengganti_badge'] = 'danger';
            } else {
                $r['status_pengganti_label'] = 'Belum Disetujui';
                $r['status_pengganti_badge'] = 'warning';
            }
        }
        unset($r);

        return [
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'data' => $rows
        ];
    }

    /**
     * Get Single Tukar Shift by ID_APPROVAL (matches ctukarshift/get_tukarshift)
     */
    public function getTukarShiftById($idApproval)
    {
        return $this->db->table('approval_tukar_shift ats')
            ->select('ats.*, COALESCE(NULLIF(ats.NAMA, ""), p.NAMA) as NAMA, COALESCE(NULLIF(ats.NIP, ""), p.NIP) as NIP,
                      COALESCE(NULLIF(ats.NAMA_PENGGANTI, ""), p2.NAMA) as NAMA_PENGGANTI, COALESCE(NULLIF(ats.NIP_PENGGANTI, ""), p2.NIP) as NIP_PENGGANTI,
                      b.BAGIAN as nama_bagian, bp.BAGIAN as nama_bagian_pengganti')
            ->join('pegawai p', 'ats.ID_PEGAWAI = p.ID_PEGAWAI', 'left')
            ->join('pegawai p2', 'ats.ID_PEGAWAI_PENGGANTI = p2.ID_PEGAWAI', 'left')
            ->join('bagian b', 'ats.KD_BAGIAN = b.KD_BAGIAN', 'left')
            ->join('bagian bp', 'ats.KD_BAGIAN_PENGGANTI = bp.KD_BAGIAN', 'left')
            ->where('ats.ID_APPROVAL', $idApproval)
            ->get()->getRowArray();
    }

    /**
     * Helper to resolve Pegawai + Bagian from ID_PEGAWAI or NIP
     */
    protected function resolvePegawaiInfo($idPegawai = null, $nip = null)
    {
        $sql = "SELECT p.ID_PEGAWAI, p.NIP, p.NAMA, dpp.KD_BAGIAN, b.BAGIAN
                FROM pegawai p
                LEFT JOIN (
                    SELECT d1.ID_PEGAWAI, d1.KD_BAGIAN
                    FROM detail_penempatan_pegawai d1
                    INNER JOIN (
                        SELECT ID_PEGAWAI, MAX(KD_PENEMPATAN) as max_kp
                        FROM detail_penempatan_pegawai
                        GROUP BY ID_PEGAWAI
                    ) d2 ON d1.ID_PEGAWAI = d2.ID_PEGAWAI AND d1.KD_PENEMPATAN = d2.max_kp
                ) dpp ON dpp.ID_PEGAWAI = p.ID_PEGAWAI
                LEFT JOIN bagian b ON b.KD_BAGIAN = dpp.KD_BAGIAN
                WHERE ";
        if (!empty($idPegawai)) {
            return $this->db->query($sql . "p.ID_PEGAWAI = ?", [$idPegawai])->getRowArray();
        }
        if (!empty($nip)) {
            return $this->db->query($sql . "p.NIP = ?", [$nip])->getRowArray();
        }
        return null;
    }

    /**
     * Simpan / Update Tukar Shift (matches ctukarshift/save_tukarshift)
     */
    public function simpanTukarShift(array $data)
    {
        $idApproval = $data['id_approval'] ?? ($data['kd_tukarshift'] ?? null);

        $idPegawai = $data['id_pegawai'] ?? ($data['cmb_namaPeg_tukarshift'] ?? null);
        $nip = $data['nip'] ?? ($data['txt_nip_tukarshift'] ?? ($data['txt_nip'] ?? ''));
        $nama = $data['nama'] ?? ($data['nama_peg_tukarshift'] ?? '');
        $kdBagian = $data['kd_bagian'] ?? ($data['cmb_bagian_tukarshift'] ?? 0);

        if (!empty($idPegawai) || !empty($nip)) {
            $p = $this->resolvePegawaiInfo($idPegawai, $nip);
            if ($p) {
                $idPegawai = $p['ID_PEGAWAI'];
                $nip = !empty($nip) ? $nip : $p['NIP'];
                $nama = !empty($nama) ? $nama : $p['NAMA'];
                if (empty($kdBagian) && !empty($p['KD_BAGIAN'])) {
                    $kdBagian = $p['KD_BAGIAN'];
                }
            }
        }

        $idPegawaiPengganti = $data['id_pegawai_pengganti'] ?? ($data['cmb_pegpengganti'] ?? null);
        $nipPengganti = $data['nip_pengganti'] ?? ($data['txt_nip_pengganti'] ?? '');
        $namaPengganti = $data['nama_pengganti'] ?? ($data['nama_peg_pengganti'] ?? '');
        $kdBagianPengganti = $data['kd_bagian_pengganti'] ?? ($data['cmb_bagian_pengganti'] ?? $kdBagian);

        if (!empty($idPegawaiPengganti) || !empty($nipPengganti)) {
            $p2 = $this->resolvePegawaiInfo($idPegawaiPengganti, $nipPengganti);
            if ($p2) {
                $idPegawaiPengganti = $p2['ID_PEGAWAI'];
                $nipPengganti = !empty($nipPengganti) ? $nipPengganti : $p2['NIP'];
                $namaPengganti = !empty($namaPengganti) ? $namaPengganti : $p2['NAMA'];
                if (empty($kdBagianPengganti) && !empty($p2['KD_BAGIAN'])) {
                    $kdBagianPengganti = $p2['KD_BAGIAN'];
                }
            }
        }

        $tglJadwal = $data['tgl_jadwal'] ?? ($data['tanggal_shift'] ?? ($data['tgl_mulai'] ?? date('Y-m-d')));
        $tglJadwalPengganti = $data['tgl_jadwal_pengganti'] ?? ($data['tanggal_shift_pengganti'] ?? ($data['tgl_sampai'] ?? date('Y-m-d')));
        $keterangan = $data['keterangan'] ?? ($data['keperluan'] ?? ($data['txt_keperluan'] ?? ''));

        $saveData = [
            'ID_PEGAWAI' => (int)($idPegawai ?? 0),
            'ID_PEGAWAI_PENGGANTI' => (int)($idPegawaiPengganti ?? 0),
            'NIP' => (string)$nip,
            'NIP_PENGGANTI' => (string)$nipPengganti,
            'NAMA' => (string)$nama,
            'NAMA_PENGGANTI' => (string)$namaPengganti,
            'TGL_JADWAL' => $tglJadwal,
            'TGL_JADWAL_PENGGANTI' => $tglJadwalPengganti,
            'KD_BAGIAN' => (int)$kdBagian,
            'KD_BAGIAN_PENGGANTI' => (int)$kdBagianPengganti,
            'KETERANGAN' => (string)$keterangan,
        ];

        if (!empty($idApproval)) {
            $this->db->table('approval_tukar_shift')->where('ID_APPROVAL', $idApproval)->update($saveData);
            return $idApproval;
        } else {
            $saveData['STATUS'] = '0';
            $saveData['STATUS_APPROVE_PENGGANTI'] = '0';
            $this->db->table('approval_tukar_shift')->insert($saveData);
            return $this->db->insertID();
        }
    }

    /**
     * Hapus Tukar Shift (matches ctukarshift/delete_tukarshift)
     */
    public function hapusTukarShift($idApproval)
    {
        return $this->db->table('approval_tukar_shift')->where('ID_APPROVAL', $idApproval)->delete();
    }

    /**
     * Update Status Approval Tukar Shift & Swap Jadwal in t_perencanaan_harikerja
     * (matches capprovaltukarshift/approval_tukarshift & reject_tukarshift)
     */
    public function updateStatusTukarShift($idApproval, $status, $keterangan = null)
    {
        $statusInt = (int)$status;
        $row = $this->db->table('approval_tukar_shift')->where('ID_APPROVAL', $idApproval)->get()->getRowArray();

        if ($row && $statusInt === 1) {
            $idPegawai = $row['ID_PEGAWAI'];
            $idPegawaiPengganti = $row['ID_PEGAWAI_PENGGANTI'];
            $tglJadwal = date('Y-m-d', strtotime($row['TGL_JADWAL']));
            $tglJadwalPengganti = date('Y-m-d', strtotime($row['TGL_JADWAL_PENGGANTI']));

            if (!empty($idPegawai) && !empty($idPegawaiPengganti)) {
                $standarisasi = $this->db->query(
                    "SELECT kd_standarisasi FROM t_perencanaan_harikerja WHERE id_pegawai = ? AND DATE_FORMAT(tanggal_jadwal, '%Y-%m-%d') = ?",
                    [$idPegawai, $tglJadwal]
                )->getRowArray();

                $standarisasiPengganti = $this->db->query(
                    "SELECT kd_standarisasi FROM t_perencanaan_harikerja WHERE id_pegawai = ? AND DATE_FORMAT(tanggal_jadwal, '%Y-%m-%d') = ?",
                    [$idPegawaiPengganti, $tglJadwalPengganti]
                )->getRowArray();

                if ($standarisasi && $standarisasiPengganti) {
                    $this->db->query(
                        "UPDATE t_perencanaan_harikerja SET kd_standarisasi = ? WHERE DATE_FORMAT(tanggal_jadwal, '%Y-%m-%d') = ? AND id_pegawai = ?",
                        [$standarisasiPengganti['kd_standarisasi'], $tglJadwal, $idPegawai]
                    );
                    $this->db->query(
                        "UPDATE t_perencanaan_harikerja SET kd_standarisasi = ? WHERE DATE_FORMAT(tanggal_jadwal, '%Y-%m-%d') = ? AND id_pegawai = ?",
                        [$standarisasi['kd_standarisasi'], $tglJadwalPengganti, $idPegawaiPengganti]
                    );
                }
            }
        }

        $update = [
            'STATUS' => (string)$statusInt
        ];
        return $this->db->table('approval_tukar_shift')->where('ID_APPROVAL', $idApproval)->update($update);
    }

    /**
     * Update Status Approval Tukar Shift oleh Pengganti
     * (matches capprovaltukarshift_pengganti/approval_tukarshift & reject_tukarshift)
     */
    public function updateStatusPenggantiTukarShift($idApproval, $status, $keterangan = null)
    {
        $update = [
            'STATUS_APPROVE_PENGGANTI' => (string)(int)$status
        ];
        return $this->db->table('approval_tukar_shift')->where('ID_APPROVAL', $idApproval)->update($update);
    }

    /**
     * Monitoring Tukar Shift (matches cmonitoring_tukarshift & v_monitoring_tukarshift)
     */
    public function getMonitoringTukarShift($tahun = null, $bulan = null, $kdBagian = null)
    {
        $builder = $this->db->table('bagian b')
            ->select('b.KD_BAGIAN, b.BAGIAN as nama_bagian,
                      SUM(CASE WHEN ats.STATUS = 1 THEN 1 ELSE 0 END) as sudah,
                      SUM(CASE WHEN (ats.STATUS = 0 OR ats.STATUS IS NULL) AND ats.ID_APPROVAL IS NOT NULL THEN 1 ELSE 0 END) as belum,
                      SUM(CASE WHEN ats.STATUS = 2 THEN 1 ELSE 0 END) as ditolak,
                      COUNT(ats.ID_APPROVAL) as total');

        $joinCondition = 'ats.KD_BAGIAN = b.KD_BAGIAN';
        if (!empty($tahun)) {
            $joinCondition .= ' AND YEAR(ats.TGL_JADWAL) = ' . (int)$tahun;
        }
        if (!empty($bulan)) {
            $joinCondition .= ' AND MONTH(ats.TGL_JADWAL) = ' . (int)$bulan;
        }

        $builder->join('approval_tukar_shift ats', $joinCondition, 'left')
            ->groupBy('b.KD_BAGIAN, b.BAGIAN');

        if (!empty($kdBagian) && $kdBagian !== 'all') {
            $builder->where('b.KD_BAGIAN', $kdBagian);
        }

        $rows = $builder->orderBy('b.BAGIAN', 'ASC')->get()->getResultArray();

        $data = [];
        $no = 1;
        $totalSudah = 0;
        $totalBelum = 0;
        $totalDitolak = 0;
        $grandTotal = 0;

        foreach ($rows as $r) {
            $sudah = (int)$r['sudah'];
            $belum = (int)$r['belum'];
            $ditolak = (int)$r['ditolak'];
            $tot = (int)$r['total'];

            $totalSudah += $sudah;
            $totalBelum += $belum;
            $totalDitolak += $ditolak;
            $grandTotal += $tot;

            if ($tot === 0) {
                $ket = 'Tidak ada data';
                $badge = 'secondary';
            } elseif ($sudah === ($tot - $ditolak) && $sudah !== 0) {
                $ket = 'Semua data sudah di Approv';
                $badge = 'success';
            } elseif ($ditolak === $tot) {
                $ket = 'Semua data di tolak';
                $badge = 'warning';
            } else {
                $ket = 'Ada data yang belum di Approv';
                $badge = 'danger';
            }

            $data[] = [
                'no' => $no++,
                'kd_bagian' => $r['KD_BAGIAN'],
                'nama_bagian' => $r['nama_bagian'],
                'bagian' => $r['nama_bagian'],
                'BAGIAN' => $r['nama_bagian'],
                'sudah' => $sudah,
                'approved' => $sudah,
                'belum' => $belum,
                'ditolak' => $ditolak,
                'reject' => $ditolak,
                'total' => $tot,
                'n' => $tot,
                'keterangan' => $ket,
                'badge' => $badge
            ];
        }

        return [
            'summary' => [
                'total_pengajuan' => $grandTotal,
                'total_sudah' => $totalSudah,
                'total_belum' => $totalBelum,
                'total_ditolak' => $totalDitolak,
                'total' => $grandTotal,
                'sudah' => $totalSudah,
                'belum' => $totalBelum,
                'ditolak' => $totalDitolak
            ],
            'data' => $data
        ];
    }

    /**
     * Detail Monitoring Tukar Shift per Bagian, Tahun, Bulan
     */
    public function getDetailMonitoringTukarShift($kdBagian = null, $tahun = null, $bulan = null)
    {
        $res = $this->getTukarShift([
            'kd_bagian' => $kdBagian,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'limit' => 200,
            'offset' => 0
        ]);
        return $res['data'] ?? [];
    }

    /**
     * Lanjut Shift (Nerus/Ubah) - matches cnerusshift & t_perencanaan_harikerja
     */
    public function getLanjutShift(array $params = [])
    {
        $cari = $params['cari'] ?? ($params['search'] ?? null);
        $kdBagian = $params['kd_bagian'] ?? null;
        $idPegawai = $params['id_pegawai'] ?? null;
        $tanggal = $params['tanggal'] ?? null;
        $bulan = $params['bulan'] ?? null;
        $tahun = $params['tahun'] ?? null;
        $limit = (int)($params['limit'] ?? 50);
        $offset = (int)($params['offset'] ?? 0);

        $builder = $this->db->table('t_perencanaan_harikerja t')
            ->select('t.kd_jadwal, t.kd_jadwal as ID_PERENCANAAN, t.id_pegawai, t.id_pegawai as ID_PEGAWAI,
                      p.NIP, p.NAMA, t.kd_bagian as KD_BAGIAN, b.BAGIAN as nama_bagian, b.BAGIAN,
                      t.tanggal_jadwal as tanggal, t.tanggal_jadwal, t.tanggal_jadwal as TGL, t.tanggal_jadwal as TGL_RAW, t.tanggal_jadwal as TANGGAL,
                      t.kd_standarisasi as KD_STANDARISASI, s.STANDARISASI as nama_shift, s.STANDARISASI, s.STANDARISASI as SHIFT, s.PENDEK,
                      t.kd_tim as KD_TIM, tm.NAMA_TIM as nama_tim, tm.NAMA_TIM, tm.NAMA_TIM as TIM, t.keterangan')
            ->join('pegawai p', 'p.ID_PEGAWAI = t.id_pegawai', 'left')
            ->join('bagian b', 'b.KD_BAGIAN = t.kd_bagian', 'left')
            ->join('standarisasi s', 's.KD_STANDARISASI = t.kd_standarisasi', 'left')
            ->join('tim tm', 'tm.KD_TIM = t.kd_tim', 'left');

        if (!empty($cari)) {
            $builder->groupStart()
                ->like('p.NIP', $cari)
                ->orLike('p.NAMA', $cari)
                ->orLike('b.BAGIAN', $cari)
                ->orLike('s.STANDARISASI', $cari)
                ->orLike('tm.NAMA_TIM', $cari)
                ->orLike('t.keterangan', $cari)
                ->groupEnd();
        }

        if (!empty($kdBagian)) {
            $builder->where('t.kd_bagian', $kdBagian);
        }

        if (!empty($idPegawai)) {
            $builder->where('t.id_pegawai', $idPegawai);
        }

        if (!empty($tanggal)) {
            $builder->where('t.tanggal_jadwal', $tanggal);
        }

        if (!empty($tahun)) {
            $builder->where('YEAR(t.tanggal_jadwal)', $tahun);
        }

        if (!empty($bulan)) {
            $builder->where('MONTH(t.tanggal_jadwal)', $bulan);
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults();

        $rows = $builder
            ->orderBy("CASE WHEN t.keterangan IN ('Nerus', 'Ubah') THEN 0 ELSE 1 END", 'ASC', false)
            ->orderBy('t.kd_jadwal', 'DESC')
            ->orderBy('t.tanggal_jadwal', 'DESC')
            ->limit($limit, $offset)
            ->get()->getResultArray();

        return [
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'data' => $rows
        ];
    }

    /**
     * Simpan Lanjut Shift (matches cnerusshift/save_nerusshift)
     */
    public function simpanLanjutShift(array $data)
    {
        $nip = $data['nip'] ?? ($data['txt_nip_nerusshift'] ?? '');
        $idPegawai = $data['id_pegawai'] ?? ($data['cmb_namaPeg_nerusshift'] ?? null);
        $kdBagian = $data['kd_bagian'] ?? ($data['cmb_bagian_nerusshift'] ?? null);

        if (!empty($idPegawai) || !empty($nip)) {
            $p = $this->resolvePegawaiInfo($idPegawai, $nip);
            if ($p) {
                $idPegawai = $p['ID_PEGAWAI'];
                if (empty($kdBagian) && !empty($p['KD_BAGIAN'])) {
                    $kdBagian = $p['KD_BAGIAN'];
                }
            }
        }

        if (empty($idPegawai)) {
            throw new \Exception('Pegawai tidak ditemukan atau NIP belum diisi');
        }

        $kdBagian = !empty($kdBagian) ? (int)$kdBagian : 1;
        $tanggal = $data['tanggal'] ?? ($data['tgl_nerusshift'] ?? date('Y-m-d'));
        $idShift = $data['shift'] ?? ($data['kd_standarisasi'] ?? ($data['cmb_shift_nerusshift'] ?? '1'));
        $idTim = $data['tim'] ?? ($data['kd_tim'] ?? ($data['cmb_tim_nerusshift'] ?? 1));
        $kdJadwalEdit = $data['kd_jadwal'] ?? ($data['id_perencanaan'] ?? null);

        // Determine mode:
        // - rd_nerus: '0' = Nerus, '1' = Ubah
        // - ck_nerusshift: '1' = Nerus, '0' = Ubah
        $rdNerus = $data['rd_nerus'] ?? null;
        $ckNerus = $data['ck_nerusshift'] ?? null;
        $nerusMode = $data['nerus'] ?? 'Nerus';
        if ($rdNerus !== null && $rdNerus !== '') {
            $nerusMode = ((string)$rdNerus === '1') ? 'Ubah' : 'Nerus';
        } elseif ($ckNerus === '1') {
            $nerusMode = 'Nerus';
        } elseif ($ckNerus === '0') {
            $nerusMode = 'Ubah';
        }

        if (!empty($kdJadwalEdit)) {
            $updateData = [
                'tanggal_jadwal' => $tanggal,
                'kd_standarisasi' => $idShift,
                'kd_bagian' => (int)$kdBagian,
                'id_pegawai' => $idPegawai,
                'kd_tim' => (int)$idTim,
                'keterangan' => $nerusMode
            ];
            $this->db->table('t_perencanaan_harikerja')->where('kd_jadwal', $kdJadwalEdit)->update($updateData);
            return $kdJadwalEdit;
        }

        if (strcasecmp($nerusMode, 'Ubah') === 0) {
            $existing = $this->db->table('t_perencanaan_harikerja')
                ->where('id_pegawai', $idPegawai)
                ->where('tanggal_jadwal', $tanggal)
                ->orderBy('kd_jadwal', 'DESC')
                ->get()->getRowArray();

            if ($existing) {
                $updateData = [
                    'tanggal_jadwal' => $tanggal,
                    'kd_standarisasi' => $idShift,
                    'kd_bagian' => (int)$kdBagian,
                    'id_pegawai' => $idPegawai,
                    'kd_tim' => (int)$idTim,
                    'keterangan' => 'Ubah'
                ];
                $this->db->table('t_perencanaan_harikerja')->where('kd_jadwal', $existing['kd_jadwal'])->update($updateData);
                return $existing['kd_jadwal'];
            }
        }

        $maxRow = $this->db->query("SELECT COALESCE(MAX(kd_jadwal), 0) as max_id FROM t_perencanaan_harikerja")->getRowArray();
        $nextId = ((int)($maxRow['max_id'] ?? 0)) + 1;

        $insertData = [
            'kd_jadwal' => $nextId,
            'tanggal_jadwal' => $tanggal,
            'kd_standarisasi' => $idShift,
            'keterangan' => $nerusMode,
            'created_date' => date('Y-m-d'),
            'created_user' => 1,
            'active' => '1',
            'kd_bagian' => (int)$kdBagian,
            'id_pegawai' => $idPegawai,
            'kd_tim' => (int)$idTim
        ];

        $this->db->table('t_perencanaan_harikerja')->insert($insertData);
        return $nextId;
    }

    /**
     * Hapus Lanjut Shift (matches cnerusshift/delete_nerusshift)
     */
    public function hapusLanjutShift($kdJadwal)
    {
        return $this->db->table('t_perencanaan_harikerja')->where('kd_jadwal', $kdJadwal)->delete();
    }

    /**
     * Get Pegawai Per Bagian (matches ctambahjadwal/get_pegawai_perbagian)
     */
    public function getPegawaiPerBagian(?string $kdBagian = null)
    {
        $resolvedBagian = "COALESCE(NULLIF(NULLIF(dp.KD_BAGIAN, ''), '0'), NULLIF(NULLIF(jp.kd_bagian, ''), '0'), NULLIF(NULLIF(NULLIF(dg_map.kd_bagian, ''), 'null'), '0'))";

        $fromJoins = "
            FROM pegawai pg
            LEFT JOIN (
                SELECT d1.ID_PEGAWAI, d1.KD_BAGIAN
                FROM detail_penempatan_pegawai d1
                INNER JOIN (
                    SELECT ID_PEGAWAI, MAX(KD_PENEMPATAN) as max_kp
                    FROM detail_penempatan_pegawai
                    GROUP BY ID_PEGAWAI
                ) d2 ON d1.ID_PEGAWAI = d2.ID_PEGAWAI AND d1.KD_PENEMPATAN = d2.max_kp
            ) dp ON dp.ID_PEGAWAI = pg.ID_PEGAWAI
            LEFT JOIN (
                SELECT t1.id_pegawai, t1.kd_bagian
                FROM t_perencanaan_harikerja t1
                INNER JOIN (
                    SELECT id_pegawai, MAX(kd_jadwal) AS max_kj
                    FROM t_perencanaan_harikerja
                    WHERE (keterangan IS NULL OR keterangan <> 'JP-HAPUS')
                      AND kd_bagian IS NOT NULL AND kd_bagian <> 0
                    GROUP BY id_pegawai
                ) t2 ON t1.id_pegawai = t2.id_pegawai AND t1.kd_jadwal = t2.max_kj
                GROUP BY t1.id_pegawai, t1.kd_bagian
            ) jp ON pg.ID_PEGAWAI = jp.id_pegawai
            LEFT JOIN (
                SELECT dg1.id_pegawai, dg1.kd_bagian
                FROM detail_gaji dg1
                INNER JOIN (
                    SELECT id_pegawai, MAX(id_gaji) AS max_id_gaji
                    FROM detail_gaji
                    GROUP BY id_pegawai
                ) dg2 ON dg1.id_gaji = dg2.max_id_gaji
            ) dg_map ON pg.ID_PEGAWAI = dg_map.id_pegawai
            LEFT JOIN bagian b ON b.KD_BAGIAN = {$resolvedBagian}
            WHERE pg.status_aktif = 1
        ";

        $baseSql = "
            SELECT pg.ID_PEGAWAI, pg.NIP, pg.NAMA, {$resolvedBagian} AS KD_BAGIAN, b.BAGIAN, 0 AS is_fallback
            {$fromJoins}
        ";

        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $rows = $this->db->query($baseSql . " AND {$resolvedBagian} = ? ORDER BY pg.NAMA ASC", [$kdBagian])->getResultArray();

            // If a specific bagian has no correlated employees yet, return all active employees with their real KD_BAGIAN & BAGIAN
            if (empty($rows)) {
                $fallbackSql = "
                    SELECT pg.ID_PEGAWAI, pg.NIP, pg.NAMA, {$resolvedBagian} AS KD_BAGIAN, b.BAGIAN, 1 AS is_fallback
                    {$fromJoins}
                    ORDER BY pg.NAMA ASC
                ";
                $rows = $this->db->query($fallbackSql)->getResultArray();
            }

            return $rows;
        }

        return $this->db->query($baseSql . " ORDER BY pg.NAMA ASC")->getResultArray();
    }

    /**
     * Get Single Pegawai Detail (matches ctukarshift/get_pegawai & cnerusshift/get_pegawai)
     */
    public function getPegawaiDetail($idPegawai)
    {
        return $this->resolvePegawaiInfo($idPegawai, null);
    }

    /**
     * Get Shift & Tim Pegawai berdasarkan Tanggal dari t_perencanaan_harikerja
     */
    public function getShiftPegawaiByTanggal($idPegawai, $tanggal)
    {
        if (empty($idPegawai) || empty($tanggal)) {
            return null;
        }
        return $this->db->table('t_perencanaan_harikerja t')
            ->select('t.kd_jadwal, t.id_pegawai, t.tanggal_jadwal, t.kd_standarisasi as KD_STANDARISASI,
                      s.STANDARISASI as nama_shift, s.STANDARISASI, s.PENDEK, s.JAM_MASUK, s.JAM_PULANG,
                      t.kd_tim as KD_TIM, tm.NAMA_TIM as nama_tim, tm.NAMA_TIM,
                      t.kd_bagian as KD_BAGIAN, b.BAGIAN as nama_bagian, t.keterangan')
            ->join('standarisasi s', 's.KD_STANDARISASI = t.kd_standarisasi', 'left')
            ->join('tim tm', 'tm.KD_TIM = t.kd_tim', 'left')
            ->join('bagian b', 'b.KD_BAGIAN = t.kd_bagian', 'left')
            ->where('t.id_pegawai', $idPegawai)
            ->where('t.tanggal_jadwal', $tanggal)
            ->orderBy('t.kd_jadwal', 'DESC')
            ->get()->getRowArray();
    }

    /**
     * Get Daftar Shift untuk Bagian tertentu (atau seluruh standarisasi)
     */
    public function getShiftPerBagian($kdBagian = null)
    {
        return $this->db->table('standarisasi')
            ->select('KD_STANDARISASI, STANDARISASI, PENDEK, JAM_MASUK, JAM_PULANG, TOTAL_JAM')
            ->orderBy('KD_STANDARISASI', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Get Tim Pegawai berdasarkan Jadwal atau Master Tim
     */
    public function getTimPegawai($idPegawai = null, $tanggal = null)
    {
        if (!empty($idPegawai)) {
            $builder = $this->db->table('t_perencanaan_harikerja t')
                ->select('t.kd_tim as KD_TIM, tm.NAMA_TIM, tm.NAMA_TIM as nama_tim')
                ->join('tim tm', 'tm.KD_TIM = t.kd_tim', 'left')
                ->where('t.id_pegawai', $idPegawai)
                ->where('t.kd_tim IS NOT NULL', null, false);
            if (!empty($tanggal)) {
                $builder->where('t.tanggal_jadwal <=', $tanggal);
            }
            $row = $builder->orderBy('t.tanggal_jadwal', 'DESC')->orderBy('t.kd_jadwal', 'DESC')->get()->getRowArray();
            if ($row && !empty($row['KD_TIM'])) {
                return $row;
            }
        }
        return $this->db->table('tim')
            ->select('KD_TIM, NAMA_TIM, NAMA_TIM as nama_tim')
            ->where('AKTIF', 1)
            ->orderBy('KD_TIM', 'ASC')
            ->get()->getRowArray();
    }

    /**
     * Master Data untuk Perubahan Shift (Bagian, Shift, Tim, Pegawai dengan Bagian)
     */
    public function getMasterPerubahanShift()
    {
        $bagian = $this->getBagianList();
        $shift = $this->db->table('standarisasi')
            ->select('KD_STANDARISASI, STANDARISASI, PENDEK, JAM_MASUK, JAM_PULANG, TOTAL_JAM')
            ->orderBy('KD_STANDARISASI', 'ASC')
            ->get()->getResultArray();
        $tim = $this->db->table('tim')
            ->select('KD_TIM, NAMA_TIM')
            ->where('AKTIF', 1)
            ->orderBy('KD_TIM', 'ASC')
            ->get()->getResultArray();
        $pegawai = $this->getPegawaiPerBagian(null);

        return [
            'bagian' => $bagian,
            'shift' => $shift,
            'tim' => $tim,
            'pegawai' => $pegawai
        ];
    }

    /**
     * Overtime requests & status
     */
    public function getLembur(?string $bulan = null, ?string $kdBagian = null, ?string $status = null, int $limit = 50, int $offset = 0)
    {
        $builder = $this->db->table('t_lembur tl')
            ->select('tl.id_lembur, tl.id_pegawai, COALESCE(NULLIF(tl.nama, ""), p.NAMA) as nama, p.NIP,
                     tl.tanggal_lembur, tl.jam_mulai, tl.jam_selesai, tl.keterangan, tl.status,
                     tl.progress_approval, tl.max_approval, tl.file_berkas, tl.jenis_hari,
                     COALESCE(b.BAGIAN, b_sub.BAGIAN) as nama_bagian')
            ->join('pegawai p', 'tl.id_pegawai = p.ID_PEGAWAI', 'left')
            ->join('bagian b', 'tl.kd_bagian = b.KD_BAGIAN', 'left')
            ->join('bagian b_sub', 'tl.kd_subbagian = b_sub.KD_BAGIAN', 'left');

        if (!empty($bulan)) {
            $builder->like('tl.tanggal_lembur', $bulan, 'after');
        }
        if (!empty($kdBagian)) {
            $builder->groupStart()
                ->where('tl.kd_bagian', $kdBagian)
                ->orWhere('tl.kd_subbagian', $kdBagian)
                ->groupEnd();
        }
        if ($status !== null && $status !== '') {
            $builder->where('tl.status', $status);
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults();

        $rows = $builder->orderBy('tl.id_lembur', 'DESC')
            ->limit($limit, $offset)
            ->get()->getResultArray();

        return [
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'data' => $rows
        ];
    }

    /**
     * Morning assembly attendance events
     */
    public function getApel(?string $tglMulai = null, ?string $tglSampai = null)
    {
        $builder = $this->db->table('tb_jenis_apel tja')
            ->select('tja.*');

        if (!empty($tglMulai)) {
            $builder->where('tja.tgl_apel >=', $tglMulai);
        }
        if (!empty($tglSampai)) {
            $builder->where('tja.tgl_apel <=', $tglSampai . ' 23:59:59');
        }

        return $builder->orderBy('tja.tgl_apel', 'DESC')->get()->getResultArray();
    }

    /**
     * Raw biometric audit logs from att_log
     */
    public function getLogMesin(?string $tanggal = null, ?string $pin = null, ?string $sn = null, int $limit = 50, int $offset = 0)
    {
        $builder = $this->db->table('att_log att')
            ->select('att.att_id, att.sn, att.scan_date, att.pin, att.verify_mode, att.io_mode,
                     p.NIP, p.NAMA')
            ->join('pegawai p', 'att.pin = p.ID_PEGAWAI', 'left');

        if (!empty($tanggal)) {
            $builder->like('att.scan_date', $tanggal, 'after');
        }
        if (!empty($pin)) {
            $builder->where('att.pin', $pin);
        }
        if (!empty($sn)) {
            $builder->where('att.sn', $sn);
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults();

        $rows = $builder->orderBy('att.scan_date', 'DESC')
            ->limit($limit, $offset)
            ->get()->getResultArray();

        return [
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'data' => $rows
        ];
    }

    /**
     * All biometric scans for one employee on a single day
     */
    public function getLogDetail(string $pin, string $tanggal)
    {
        return $this->db->table('att_log att')
            ->select('att.att_id, att.sn, att.scan_date, att.pin, att.verify_mode, att.io_mode')
            ->where('att.pin', $pin)
            ->like('att.scan_date', $tanggal, 'after')
            ->orderBy('att.scan_date', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Rekapitulasi Data Cuti Pegawai (Tahunan / Bulanan)
     */
    public function getRekapCuti($tahun, $bulan = null, $kdBagian = null)
    {
        $builder = $this->db->table('detail_cuti_pegawai d')
            ->select('d.KD_CUTI, d.NIP, d.NAMA, d.KD_BAGIAN, COALESCE(b.BAGIAN, "-") AS BAGIAN, jc.JENIS_CUTI, d.TANGGAL_MULAI, d.TANGGAL_SAMPAI, d.KEPERLUAN, d.STATUS')
            ->join('jenis_cuti jc', 'jc.KD_JENIS_CUTI = d.KD_JENIS_CUTI', 'left')
            ->join('bagian b', 'b.KD_BAGIAN = d.KD_BAGIAN', 'left')
            ->where('jc.KELOMPOK_IJIN', 0)
            ->groupStart()
                ->where('d.STATUS_BATAL', 0)
                ->orWhere('d.STATUS_BATAL IS NULL', null, false)
            ->groupEnd();

        if (!empty($tahun)) {
            $builder->where('YEAR(d.TANGGAL_MULAI)', (int)$tahun);
        }
        if (!empty($bulan) && $bulan !== 'all' && $bulan !== '-') {
            $builder->where('MONTH(d.TANGGAL_MULAI)', (int)$bulan);
        }
        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $builder->where('d.KD_BAGIAN', $kdBagian);
        }

        $rows = $builder->orderBy('d.TANGGAL_MULAI', 'ASC')->get()->getResultArray();

        foreach ($rows as &$r) {
            $tglMulai = $r['TANGGAL_MULAI'];
            $tglSampai = $r['TANGGAL_SAMPAI'];
            if (empty($tglSampai) || $tglSampai === '0000-00-00' || $tglSampai === $tglMulai) {
                $r['JUMLAH_HARI'] = 1;
            } else {
                try {
                    $d1 = new \DateTime($tglMulai);
                    $d2 = new \DateTime($tglSampai);
                    $diff = $d1->diff($d2);
                    $r['JUMLAH_HARI'] = ($diff->days + 1);
                } catch (\Exception $e) {
                    $r['JUMLAH_HARI'] = 1;
                }
            }
            if ($r['STATUS'] == '1') {
                $r['STATUS_LABEL'] = 'Disetujui';
            } elseif ($r['STATUS'] == '2') {
                $r['STATUS_LABEL'] = 'Ditolak';
            } else {
                $r['STATUS_LABEL'] = 'Menunggu';
            }
        }
        unset($r);

        return $rows;
    }

    /**
     * Rekapitulasi Data Ijin Pegawai (Tahunan / Bulanan)
     */
    public function getRekapIjin($tahun, $bulan = null, $kdBagian = null)
    {
        $builder = $this->db->table('detail_cuti_pegawai d')
            ->select('d.KD_CUTI, d.NIP, d.NAMA, d.KD_BAGIAN, COALESCE(b.BAGIAN, "-") AS BAGIAN, jc.JENIS_CUTI, d.TANGGAL_MULAI, d.TANGGAL_SAMPAI, d.KEPERLUAN, d.STATUS')
            ->join('jenis_cuti jc', 'jc.KD_JENIS_CUTI = d.KD_JENIS_CUTI', 'left')
            ->join('bagian b', 'b.KD_BAGIAN = d.KD_BAGIAN', 'left')
            ->where('jc.KELOMPOK_IJIN', 1)
            ->groupStart()
                ->where('d.STATUS_BATAL', 0)
                ->orWhere('d.STATUS_BATAL IS NULL', null, false)
            ->groupEnd();

        if (!empty($tahun)) {
            $builder->where('YEAR(d.TANGGAL_MULAI)', (int)$tahun);
        }
        if (!empty($bulan) && $bulan !== 'all' && $bulan !== '-') {
            $builder->where('MONTH(d.TANGGAL_MULAI)', (int)$bulan);
        }
        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $builder->where('d.KD_BAGIAN', $kdBagian);
        }

        $rows = $builder->orderBy('d.TANGGAL_MULAI', 'ASC')->get()->getResultArray();

        foreach ($rows as &$r) {
            $tglMulai = $r['TANGGAL_MULAI'];
            $tglSampai = $r['TANGGAL_SAMPAI'];
            if (empty($tglSampai) || $tglSampai === '0000-00-00' || $tglSampai === $tglMulai) {
                $r['JUMLAH_HARI'] = 1;
            } else {
                try {
                    $d1 = new \DateTime($tglMulai);
                    $d2 = new \DateTime($tglSampai);
                    if ($d2 < $d1) {
                        $r['JUMLAH_HARI'] = 1;
                    } else {
                        $diff = $d1->diff($d2);
                        $r['JUMLAH_HARI'] = ($diff->days + 1);
                    }
                } catch (\Exception $e) {
                    $r['JUMLAH_HARI'] = 1;
                }
            }
            if ($r['STATUS'] == '1') {
                $r['STATUS_LABEL'] = 'Disetujui';
            } elseif ($r['STATUS'] == '2') {
                $r['STATUS_LABEL'] = 'Ditolak';
            } else {
                $r['STATUS_LABEL'] = 'Menunggu';
            }
        }
        unset($r);

        return $rows;
    }

    /**
     * Rekapitulasi Data Lembur Pegawai
     */
    public function getRekapLembur($tahun, $bulan = null, $kdBagian = null)
    {
        $builder = $this->db->table('t_lembur tl')
            ->select('tl.id_lembur, tl.id_pegawai, COALESCE(NULLIF(tl.nama, ""), p.NAMA, "-") AS NAMA, COALESCE(p.NIP, "-") AS NIP, tl.kd_bagian, COALESCE(b.BAGIAN, b_sub.BAGIAN, "-") AS BAGIAN, tl.tanggal_lembur, tl.jam_mulai, tl.jam_selesai, tl.keterangan, tl.status, tl.jenis_hari')
            ->join('pegawai p', 'tl.id_pegawai = p.ID_PEGAWAI', 'left')
            ->join('bagian b', 'tl.kd_bagian = b.KD_BAGIAN', 'left')
            ->join('bagian b_sub', 'tl.kd_subbagian = b_sub.KD_BAGIAN', 'left');

        if (!empty($tahun)) {
            $builder->where('YEAR(tl.tanggal_lembur)', (int)$tahun);
        }
        if (!empty($bulan) && $bulan !== 'all' && $bulan !== '-') {
            $builder->where('MONTH(tl.tanggal_lembur)', (int)$bulan);
        }
        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $builder->groupStart()
                ->where('tl.kd_bagian', $kdBagian)
                ->orWhere('tl.kd_subbagian', $kdBagian)
                ->groupEnd();
        }

        $rows = $builder->orderBy('tl.tanggal_lembur', 'ASC')->get()->getResultArray();

        foreach ($rows as &$r) {
            $mulai = $r['jam_mulai'] ?? '';
            $selesai = $r['jam_selesai'] ?? '';
            $durasiStr = '-';
            $durasiJam = 0;
            if (!empty($mulai) && !empty($selesai)) {
                $t1 = strtotime($mulai);
                $t2 = strtotime($selesai);
                if ($t1 && $t2) {
                    $diff = $t2 - $t1;
                    if ($diff < 0) $diff += 86400;
                    $h = floor($diff / 3600);
                    $m = floor(($diff % 3600) / 60);
                    $durasiStr = "{$h} Jam" . ($m > 0 ? " {$m} Mnt" : "");
                    $durasiJam = round($diff / 3600, 2);
                }
            }
            $r['DURASI'] = $durasiStr;
            $r['DURASI_JAM'] = $durasiJam;

            if ($r['jenis_hari'] == '1') {
                $r['JENIS_HARI_LABEL'] = 'Hari Kerja';
            } elseif ($r['jenis_hari'] == '2') {
                $r['JENIS_HARI_LABEL'] = 'Hari Libur';
            } elseif ($r['jenis_hari'] == '3') {
                $r['JENIS_HARI_LABEL'] = 'Hari Raya';
            } else {
                $r['JENIS_HARI_LABEL'] = '-';
            }

            if ($r['status'] == '1') {
                $r['STATUS_LABEL'] = 'Disetujui';
            } elseif ($r['status'] == '2') {
                $r['STATUS_LABEL'] = 'Ditolak';
            } else {
                $r['STATUS_LABEL'] = 'Menunggu';
            }
        }
        unset($r);

        return $rows;
    }

    // =================================================================
    // JADWAL PEGAWAI (eAbsensi > Absensi > Jadwal Pegawai)
    //
    // Catatan soft delete:
    // User database aplikasi tidak memiliki hak ALTER TABLE, sehingga
    // penanda hapus memanfaatkan kolom `keterangan` pada
    // t_perencanaan_harikerja. Baris dengan keterangan = 'JP-HAPUS'
    // dianggap TERHAPUS (status = 0), selain itu status = 1.
    // =================================================================
    const JADWAL_MARK = 'JP';
    const JADWAL_DELETED = 'JP-HAPUS';

    /**
     * Master data untuk form jadwal pegawai
     */
    public function getJadwalPegawaiMaster()
    {
        $bagian = $this->getBagianList();
        $tim = $this->db->table('tim')
            ->select('KD_TIM, NAMA_TIM')
            ->where('AKTIF', 1)
            ->orderBy('KD_TIM', 'ASC')
            ->get()->getResultArray();

        $shift = $this->db->table('standarisasi')
            ->select('KD_STANDARISASI, STANDARISASI, PENDEK, JAM_MASUK, JAM_PULANG, STATUS_LIBUR')
            ->orderBy('KD_STANDARISASI', 'ASC')
            ->get()->getResultArray();

        return [
            'bagian' => $bagian,
            'tim' => $tim,
            'shift' => $shift,
            'pegawai' => $this->getPegawaiPerBagian(null)
        ];
    }

    /**
     * Ringkasan daftar jadwal per bagian/periode
     */
    public function getJadwalPegawaiSummary(?string $cari = null, $bulan = null, $tahun = null, $status = '1', ?string $kdBagian = null)
    {
        [$where, $binds] = $this->jadwalFilter($cari, $bulan, $tahun, $status, $kdBagian);
        $sql = "SELECT COUNT(DISTINCT t.kd_bagian) AS total_bagian,
                       COUNT(DISTINCT t.id_pegawai) AS total_pegawai,
                       COUNT(*) AS total_jadwal
                FROM t_perencanaan_harikerja t
                INNER JOIN bagian b ON b.KD_BAGIAN = t.kd_bagian
                WHERE {$where}";
        $row = $this->db->query($sql, $binds)->getRowArray();
        return [
            'total_bagian' => (int)($row['total_bagian'] ?? 0),
            'total_pegawai' => (int)($row['total_pegawai'] ?? 0),
            'total_jadwal' => (int)($row['total_jadwal'] ?? 0)
        ];
    }

    /**
     * Filter dasar daftar jadwal
     */
    private function jadwalFilter(?string $cari, $bulan, $tahun, $status = '1', ?string $kdBagian = null)
    {
        $where = [];
        $binds = [];

        if ($status === '0') {
            $where[] = "t.keterangan = 'JP-HAPUS'";
        } elseif ($status !== 'all') {
            $where[] = "(t.keterangan IS NULL OR t.keterangan <> 'JP-HAPUS')";
        }

        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $where[] = "t.kd_bagian = ?";
            $binds[] = $kdBagian;
        }

        if (!empty($cari)) {
            $where[] = "(b.BAGIAN LIKE ? OR t.id_pegawai LIKE ? OR t.kd_bagian = ?)";
            $binds[] = '%' . $cari . '%';
            $binds[] = '%' . $cari . '%';
            $binds[] = is_numeric($cari) ? $cari : 0;
        }

        if (!empty($bulan) && $bulan !== 'all' && $bulan !== '-') {
            $where[] = "MONTH(t.tanggal_jadwal) = ?";
            $binds[] = (int)$bulan;
        }

        if (!empty($tahun) && $tahun !== 'all' && $tahun !== '-') {
            $where[] = "YEAR(t.tanggal_jadwal) = ?";
            $binds[] = (int)$tahun;
        }

        if (count($where) === 0) $where[] = '1=1';

        return [implode(' AND ', $where), $binds];
    }

    /**
     * Daftar jadwal pegawai dikelompokkan per Bagian + Bulan + Tahun
     */
    public function getJadwalPegawaiList(array $params = [])
    {
        $cari = $params['cari'] ?? null;
        $bulan = $params['bulan'] ?? null;
        $tahun = $params['tahun'] ?? null;
        $kdBagian = $params['kd_bagian'] ?? null;
        $status = (string)($params['status'] ?? '1');
        $limit = max(1, (int)($params['limit'] ?? 10));
        $offset = max(0, (int)($params['offset'] ?? 0));

        [$where, $binds] = $this->jadwalFilter($cari, $bulan, $tahun, $status, $kdBagian);

        $sql = "SELECT t.kd_bagian, b.BAGIAN,
                       MONTH(t.tanggal_jadwal) AS bulan,
                       YEAR(t.tanggal_jadwal) AS tahun,
                       COUNT(DISTINCT t.id_pegawai) AS total_pegawai,
                       COUNT(*) AS total_jadwal,
                       CASE WHEN SUM(CASE WHEN t.keterangan = 'JP-HAPUS' THEN 0 ELSE 1 END) > 0 THEN 1 ELSE 0 END AS status
                FROM t_perencanaan_harikerja t
                INNER JOIN bagian b ON b.KD_BAGIAN = t.kd_bagian
                WHERE {$where}
                GROUP BY t.kd_bagian, b.BAGIAN, YEAR(t.tanggal_jadwal), MONTH(t.tanggal_jadwal)
                ORDER BY YEAR(t.tanggal_jadwal) DESC, MONTH(t.tanggal_jadwal) DESC, b.BAGIAN ASC";

        $countSql = "SELECT COUNT(*) AS total FROM ({$sql}) AS jadwal_groups";
        $totalRow = $this->db->query($countSql, $binds)->getRowArray();

        $rows = $this->db->query("{$sql} LIMIT {$limit} OFFSET {$offset}", $binds)->getResultArray();

        return [
            'total' => (int)($totalRow['total'] ?? 0),
            'limit' => $limit,
            'offset' => $offset,
            'data' => $rows,
            'summary' => $this->getJadwalPegawaiSummary($cari, $bulan, $tahun, $status, $kdBagian)
        ];
    }

    /**
     * Detail jadwal per pegawai untuk monitoring & cetak
     */
    public function getJadwalPegawaiDetail(?string $kdBagian, $bulan, $tahun)
    {
        if (empty($kdBagian) || empty($bulan) || empty($tahun)) {
            return ['bagian' => null, 'bulan' => (int)$bulan, 'tahun' => (int)$tahun, 'jumlah_hari' => 0, 'pegawai' => []];
        }

        $start = sprintf('%04d-%02d-01', (int)$tahun, (int)$bulan);
        $end = date('Y-m-t', strtotime($start));
        $jumlahHari = (int)date('t', strtotime($start));

        $bagian = $this->db->table('bagian')
            ->select('KD_BAGIAN, BAGIAN')
            ->where('KD_BAGIAN', $kdBagian)
            ->get()->getRowArray();

        $sql = "SELECT t.id_pegawai, p.NIP, COALESCE(NULLIF(p.NO_IDENTITAS, ''), p.NIP) AS NIK,
                       p.NAMA, jb.JABATAN
                FROM t_perencanaan_harikerja t
                LEFT JOIN pegawai p ON p.ID_PEGAWAI = t.id_pegawai
                LEFT JOIN (
                    SELECT d1.ID_PEGAWAI, d1.KD_JABATAN
                    FROM detail_penempatan_pegawai d1
                    INNER JOIN (
                        SELECT ID_PEGAWAI, MAX(KD_PENEMPATAN) AS max_kp
                        FROM detail_penempatan_pegawai
                        GROUP BY ID_PEGAWAI
                    ) d2 ON d1.ID_PEGAWAI = d2.ID_PEGAWAI AND d1.KD_PENEMPATAN = d2.max_kp
                ) dpp ON dpp.ID_PEGAWAI = t.id_pegawai
                LEFT JOIN jabatan jb ON jb.KD_JABATAN = dpp.KD_JABATAN
                WHERE t.kd_bagian = ? AND t.tanggal_jadwal BETWEEN ? AND ? AND (t.keterangan IS NULL OR t.keterangan <> 'JP-HAPUS')
                GROUP BY t.id_pegawai, p.NIP, p.NO_IDENTITAS, p.NAMA, jb.JABATAN
                ORDER BY p.NAMA ASC";
        $pegawai = $this->db->query($sql, [$kdBagian, $start, $end])->getResultArray();

        $sqlJadwal = "SELECT t.id_pegawai, DAY(t.tanggal_jadwal) AS hari, t.kd_jadwal,
                             t.kd_standarisasi, s.STANDARISASI, s.PENDEK,
                             TIME_FORMAT(s.JAM_MASUK, '%H:%i') AS JAM_MASUK,
                             TIME_FORMAT(s.JAM_PULANG, '%H:%i') AS JAM_PULANG,
                             t.kd_tim, tm.NAMA_TIM
                      FROM t_perencanaan_harikerja t
                      LEFT JOIN standarisasi s ON s.KD_STANDARISASI = t.kd_standarisasi
                      LEFT JOIN tim tm ON tm.KD_TIM = t.kd_tim
                      WHERE t.kd_bagian = ? AND t.tanggal_jadwal BETWEEN ? AND ? AND (t.keterangan IS NULL OR t.keterangan <> 'JP-HAPUS')
                      ORDER BY t.id_pegawai ASC, t.tanggal_jadwal ASC, t.kd_jadwal ASC";
        $jadwalRows = $this->db->query($sqlJadwal, [$kdBagian, $start, $end])->getResultArray();

        $matrix = [];
        foreach ($jadwalRows as $row) {
            // Ambil baris terakhir bila ada lebih dari satu jadwal pada hari yang sama
            $matrix[$row['id_pegawai']][(int)$row['hari']] = $row;
        }

        foreach ($pegawai as &$p) {
            $id = $p['ID_PEGAWAI'] ?? $p['id_pegawai'];
            $p['shift'] = $matrix[$id] ?? [];
            $p['kode_hari'] = [];
            for ($d = 1; $d <= $jumlahHari; $d++) {
                $p['kode_hari'][$d] = isset($p['shift'][$d]) ? $this->jadwalKodeShift($p['shift'][$d]) : '';
            }
            $last = null;
            foreach ($p['shift'] as $row) { $last = $row; }
            $p['KD_TIM'] = $last['kd_tim'] ?? null;
            $p['NAMA_TIM'] = $last['NAMA_TIM'] ?? null;
        }
        unset($p);

        return [
            'bagian' => $bagian,
            'bulan' => (int)$bulan,
            'tahun' => (int)$tahun,
            'jumlah_hari' => $jumlahHari,
            'pegawai' => $pegawai
        ];
    }

    /**
     * Kode singkat shift untuk matrix/cetak
     */
    public function jadwalKodeShift(array $row)
    {
        $nama = strtoupper(trim((string)($row['STANDARISASI'] ?? '')));
        if ($nama === '') return '';
        if (strpos($nama, 'LIBUR') !== false) return 'L';
        if (strpos($nama, 'MALAM') !== false) return 'M';
        if (strpos($nama, 'SIANG') !== false || strpos($nama, 'SORE') !== false) return 'S';
        if (strpos($nama, 'PAGI') !== false) return 'P';
        if (strpos($nama, 'KANTOR') !== false) return 'K';
        if (strpos($nama, 'CUTI') !== false) return 'C';
        if (strpos($nama, 'IZIN') !== false) return 'I';
        if (strpos($nama, 'SAKIT') !== false) return 'SK';
        if (strpos($nama, 'DINAS') !== false) return 'DL';
        $pendek = trim((string)($row['PENDEK'] ?? ''));
        return $pendek !== '' ? strtoupper(substr($pendek, 0, 2)) : 'X';
    }

    /**
     * Cari id standarisasi berdasarkan nama
     */
    private function jadwalCariShiftId(array $needles, $fallback)
    {
        foreach ($needles as $needle) {
            $row = $this->db->table('standarisasi')
                ->select('KD_STANDARISASI')
                ->like('STANDARISASI', $needle)
                ->orderBy('KD_STANDARISASI', 'ASC')
                ->get()->getRowArray();
            if (!empty($row['KD_STANDARISASI'])) return $row['KD_STANDARISASI'];
        }
        return $fallback;
    }

    /**
     * Generate jadwal pegawai untuk satu periode
     */
    public function simpanJadwalPegawai(array $data)
    {
        $idPegawai = $data['id_pegawai'] ?? ($data['nip'] ?? null);
        if (empty($idPegawai)) {
            throw new \Exception('Pegawai wajib dipilih');
        }

        // ID pegawai bisa berupa ID_PEGAWAI atau NIP (mis. hasil upload berkas),
        // sehingga dicoba berurutan sebelum dinyatakan tidak ditemukan.
        $p = $this->resolvePegawaiInfo($idPegawai, null);
        if (!$p) {
            $p = $this->resolvePegawaiInfo(null, $data['nip'] ?? $idPegawai);
        }
        if (!$p) {
            throw new \Exception('Data pegawai tidak ditemukan');
        }
        $idPegawai = $p['ID_PEGAWAI'];

        $kdBagian = $data['kd_bagian'] ?? ($p['KD_BAGIAN'] ?? null);
        if (empty($kdBagian)) {
            throw new \Exception('Bagian wajib dipilih');
        }

        $bulan = (int)($data['bulan'] ?? 0);
        $tahun = (int)($data['tahun'] ?? 0);
        if ($bulan < 1 || $bulan > 12 || $tahun < 2000 || $tahun > 2100) {
            throw new \Exception('Bulan / Tahun tidak valid');
        }

        $jenisShift = strtoupper((string)($data['jenis_shift'] ?? 'NONSHIFT'));
        if ($jenisShift !== 'SHIFT') $jenisShift = 'NONSHIFT';

        $kdTim = (int)($data['kd_tim'] ?? 1);
        if ($kdTim <= 0) $kdTim = 1;

        $start = sprintf('%04d-%02d-01', $tahun, $bulan);
        $jumlahHari = (int)date('t', strtotime($start));
        $end = date('Y-m-t', strtotime($start));

        $shiftPagi = $this->jadwalCariShiftId(['SHIFT PAGI', 'PAGI'], 1);
        $shiftSiang = $this->jadwalCariShiftId(['SHIFT SIANG', 'SIANG'], 2);
        $shiftMalam = $this->jadwalCariShiftId(['SHIFT MALAM', 'MALAM'], 3);
        $shiftKantor = $this->jadwalCariShiftId(['KANTOR'], 4);
        $shiftLibur = $this->jadwalCariShiftId(['LIBUR'], 20);

        $existingRows = $this->db->table('t_perencanaan_harikerja')
            ->select('kd_jadwal, tanggal_jadwal, keterangan')
            ->where('id_pegawai', $idPegawai)
            ->where('tanggal_jadwal >=', $start)
            ->where('tanggal_jadwal <=', $end)
            ->orderBy('tanggal_jadwal', 'ASC')
            ->orderBy('kd_jadwal', 'ASC')
            ->get()->getResultArray();

        $existing = [];
        foreach ($existingRows as $row) {
            $existing[(int)date('j', strtotime($row['tanggal_jadwal']))] = $row;
        }

        $maxRow = $this->db->query("SELECT COALESCE(MAX(kd_jadwal), 0) AS max_id FROM t_perencanaan_harikerja")->getRowArray();
        $nextId = ((int)($maxRow['max_id'] ?? 0)) + 1;

        // Siklus shift: 2 hari pagi, 2 hari siang, 2 hari malam, 2 hari libur
        $cycle = [$shiftPagi, $shiftPagi, $shiftSiang, $shiftSiang, $shiftMalam, $shiftMalam, $shiftLibur, $shiftLibur];
        $phase = ((($kdTim - 1) % 4) * 2);

        $inserted = 0;
        $updated = 0;
        $skipped = 0;
        $today = date('Y-m-d');

        $this->db->transStart();
        for ($day = 1; $day <= $jumlahHari; $day++) {
            $tanggal = sprintf('%04d-%02d-%02d', $tahun, $bulan, $day);

            if ($jenisShift === 'SHIFT') {
                $shiftId = $cycle[($day - 1 + $phase) % 8];
            } else {
                $dow = (int)date('w', strtotime($tanggal));
                $shiftId = ($dow === 0 || $dow === 6) ? $shiftLibur : $shiftKantor;
            }

            if (isset($existing[$day])) {
                $row = $existing[$day];
                if (in_array(strtoupper((string)$row['keterangan']), [self::JADWAL_MARK, self::JADWAL_DELETED], true)) {
                    $this->db->table('t_perencanaan_harikerja')
                        ->where('kd_jadwal', $row['kd_jadwal'])
                        ->update([
                            'kd_standarisasi' => $shiftId,
                            'kd_bagian' => (int)$kdBagian,
                            'kd_tim' => $kdTim,
                            'keterangan' => self::JADWAL_MARK,
                            'updated_date' => $today,
                            'updated_user' => 1
                        ]);
                    $updated++;
                } else {
                    // Jangan menimpa jadwal yang dibuat manual oleh modul lain
                    $skipped++;
                }
                continue;
            }

            $this->db->table('t_perencanaan_harikerja')->insert([
                'kd_jadwal' => $nextId++,
                'tanggal_jadwal' => $tanggal,
                'kd_standarisasi' => $shiftId,
                'keterangan' => self::JADWAL_MARK,
                'created_date' => $today,
                'created_user' => 1,
                'active' => '0',
                'kd_bagian' => (int)$kdBagian,
                'id_pegawai' => $idPegawai,
                'kd_tim' => $kdTim,
                'lembur' => 0
            ]);
            $inserted++;
        }
        $this->db->transComplete();

        if ($this->db->transStatus() === false) {
            throw new \Exception('Gagal menyimpan jadwal pegawai');
        }

        return [
            'id_pegawai' => $idPegawai,
            'nama' => $p['NAMA'] ?? '',
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped
        ];
    }

    /**
     * Ubah Nama (pegawai) dan Tim jadwal pada satu periode
     */
    public function updateJadwalPegawai(array $data)
    {
        $idPegawai = $data['id_pegawai'] ?? null;
        $kdBagian = $data['kd_bagian'] ?? null;
        $bulan = (int)($data['bulan'] ?? 0);
        $tahun = (int)($data['tahun'] ?? 0);
        $kdTim = (int)($data['kd_tim'] ?? 0);

        if (empty($idPegawai) || empty($kdBagian) || $bulan < 1 || $bulan > 12 || $tahun < 2000) {
            throw new \Exception('Data jadwal yang akan diubah tidak lengkap');
        }

        $start = sprintf('%04d-%02d-01', $tahun, $bulan);
        $end = date('Y-m-t', strtotime($start));

        $update = [
            'kd_tim' => $kdTim,
            'updated_date' => date('Y-m-d'),
            'updated_user' => 1
        ];

        $newIdPegawai = $data['new_id_pegawai'] ?? null;
        if (!empty($newIdPegawai) && $newIdPegawai !== $idPegawai) {
            $target = $this->resolvePegawaiInfo($newIdPegawai, null);
            if (!$target) throw new \Exception('Pegawai pengganti tidak ditemukan');
            $update['id_pegawai'] = $target['ID_PEGAWAI'];
        }

        $this->db->table('t_perencanaan_harikerja')
            ->where('id_pegawai', $idPegawai)
            ->where('kd_bagian', $kdBagian)
            ->where('tanggal_jadwal >=', $start)
            ->where('tanggal_jadwal <=', $end)
            ->groupStart()
                ->where('keterangan IS NULL', null, false)
                ->orWhere('keterangan <>', self::JADWAL_DELETED)
            ->groupEnd()
            ->update($update);

        return ['affected' => $this->db->affectedRows()];
    }

    /**
     * Soft delete jadwal per Bagian + Periode (opsional per pegawai)
     */
    public function hapusJadwalPegawai(array $data)
    {
        $kdBagian = $data['kd_bagian'] ?? null;
        $bulan = (int)($data['bulan'] ?? 0);
        $tahun = (int)($data['tahun'] ?? 0);

        if (empty($kdBagian) || $bulan < 1 || $bulan > 12 || $tahun < 2000) {
            throw new \Exception('Data jadwal yang akan dihapus tidak lengkap');
        }

        $start = sprintf('%04d-%02d-01', $tahun, $bulan);
        $end = date('Y-m-t', strtotime($start));

        $builder = $this->db->table('t_perencanaan_harikerja')
            ->where('kd_bagian', $kdBagian)
            ->where('tanggal_jadwal >=', $start)
            ->where('tanggal_jadwal <=', $end)
            ->groupStart()
                ->where('keterangan IS NULL', null, false)
                ->orWhere('keterangan <>', self::JADWAL_DELETED)
            ->groupEnd();

        if (!empty($data['id_pegawai'])) {
            $builder->where('id_pegawai', $data['id_pegawai']);
        }

        $builder->update([
            'keterangan' => self::JADWAL_DELETED,
            'updated_date' => date('Y-m-d'),
            'updated_user' => 1
        ]);

        return ['affected' => $this->db->affectedRows()];
    }

    /**
     * Pulihkan jadwal yang di-soft delete (hanya baris tanpa jadwal aktif lain)
     */
    public function pulihkanJadwalPegawai(array $data)
    {
        $kdBagian = $data['kd_bagian'] ?? null;
        $bulan = (int)($data['bulan'] ?? 0);
        $tahun = (int)($data['tahun'] ?? 0);

        if (empty($kdBagian) || $bulan < 1 || $bulan > 12 || $tahun < 2000) {
            throw new \Exception('Data jadwal yang akan dipulihkan tidak lengkap');
        }

        $start = sprintf('%04d-%02d-01', $tahun, $bulan);
        $end = date('Y-m-t', strtotime($start));

        $deletedRows = $this->db->table('t_perencanaan_harikerja')
            ->select('kd_jadwal, id_pegawai, tanggal_jadwal')
            ->where('kd_bagian', $kdBagian)
            ->where('tanggal_jadwal >=', $start)
            ->where('tanggal_jadwal <=', $end)
            ->where('keterangan', self::JADWAL_DELETED)
            ->get()->getResultArray();

        $restored = 0;
        foreach ($deletedRows as $row) {
            $activeRow = $this->db->table('t_perencanaan_harikerja')
                ->where('id_pegawai', $row['id_pegawai'])
                ->where('tanggal_jadwal', $row['tanggal_jadwal'])
                ->groupStart()
                    ->where('keterangan IS NULL', null, false)
                    ->orWhere('keterangan <>', self::JADWAL_DELETED)
                ->groupEnd()
                ->get()->getRowArray();
            if ($activeRow) continue;

            $this->db->table('t_perencanaan_harikerja')
                ->where('kd_jadwal', $row['kd_jadwal'])
                ->update([
                    'keterangan' => self::JADWAL_MARK,
                    'updated_date' => date('Y-m-d'),
                    'updated_user' => 1
                ]);
            $restored++;
        }

        return ['restored' => $restored];
    }

    /**
     * Daftar pegawai beserta tim pada satu periode (untuk form Ubah)
     */
    public function getJadwalPegawaiPegawaiByPeriode(?string $kdBagian, $bulan, $tahun)
    {
        if (empty($kdBagian) || empty($bulan) || empty($tahun)) return [];

        $start = sprintf('%04d-%02d-01', (int)$tahun, (int)$bulan);
        $end = date('Y-m-t', strtotime($start));

        $sql = "SELECT t.id_pegawai, p.NIP, p.NAMA, t.kd_tim, tm.NAMA_TIM
                FROM t_perencanaan_harikerja t
                LEFT JOIN pegawai p ON p.ID_PEGAWAI = t.id_pegawai
                LEFT JOIN tim tm ON tm.KD_TIM = t.kd_tim
                WHERE t.kd_bagian = ? AND t.tanggal_jadwal >= ? AND t.tanggal_jadwal <= ?
                  AND (t.keterangan IS NULL OR t.keterangan <> 'JP-HAPUS')
                GROUP BY t.id_pegawai, p.NIP, p.NAMA, t.kd_tim, tm.NAMA_TIM
                ORDER BY p.NAMA ASC";
        return $this->db->query($sql, [$kdBagian, $start, $end])->getResultArray();
    }

    /**
     * Rekap absensi detail per pegawai per hari pada rentang tanggal
     *
     * Sumber: jadwal (t_perencanaan_harikerja) + jam presensi yang menempel
     * pada baris jadwal tersebut (jam_datang / jam_keluar).
     */
    public function getJadwalPegawaiRekapAbsensi(?string $kdBagian, $idPegawai, ?string $mulai, ?string $sampai)
    {
        if (empty($mulai) || empty($sampai)) {
            return ['rows' => [], 'total' => 0, 'ringkasan' => []];
        }

        $sql = "SELECT t.id_pegawai, t.tanggal_jadwal, t.kd_standarisasi,
                       t.jam_datang, t.jam_keluar,
                       p.NIP, p.NAMA, b.BAGIAN,
                       s.STANDARISASI, s.PENDEK, s.JAM_MASUK, s.JAM_PULANG,
                       s.TOLERANSI, s.STATUS_LIBUR
                FROM t_perencanaan_harikerja t
                INNER JOIN pegawai p ON p.ID_PEGAWAI = t.id_pegawai
                LEFT JOIN bagian b ON b.KD_BAGIAN = t.kd_bagian
                LEFT JOIN standarisasi s ON s.KD_STANDARISASI = t.kd_standarisasi
                WHERE t.tanggal_jadwal >= ? AND t.tanggal_jadwal <= ?
                  AND (t.keterangan IS NULL OR t.keterangan <> ?)";
        $binds = [$mulai, $sampai, self::JADWAL_DELETED];

        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $sql .= " AND t.kd_bagian = ?";
            $binds[] = $kdBagian;
        }
        if (!empty($idPegawai) && $idPegawai !== 'all' && $idPegawai !== '-') {
            $sql .= " AND t.id_pegawai = ?";
            $binds[] = $idPegawai;
        }

        $sql .= " ORDER BY t.tanggal_jadwal ASC, b.BAGIAN ASC, p.NAMA ASC LIMIT 5000";

        $records = $this->db->query($sql, $binds)->getResultArray();
        $terbatas = count($records) >= 5000;

        $namaHari = [0 => 'Minggu', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];
        $shiftCuti = [7, 8, 9, 10, 11, 12, 13];
        $today = date('Y-m-d');
        $keMenit = static function ($jam) {
            if (empty($jam)) return null;
            $bagian = explode(':', (string)$jam);
            if (count($bagian) < 2) return null;
            return ((int)$bagian[0]) * 3600 + ((int)$bagian[1]) * 60 + (int)($bagian[2] ?? 0);
        };

        $rows = [];
        $ringkasan = ['hadir' => 0, 'terlambat' => 0, 'libur' => 0, 'alpa' => 0, 'lainnya' => 0];

        foreach ($records as $r) {
            $ts = strtotime($r['tanggal_jadwal']);
            $shiftId = (int)($r['kd_standarisasi'] ?? 0);
            $namaShift = trim((string)($r['STANDARISASI'] ?? ''));
            if ($namaShift === '') $namaShift = '-';

            $jamDatang = (!empty($r['jam_datang']) && $r['jam_datang'] > '2000-01-01')
                ? date('H:i', strtotime($r['jam_datang'])) : '';
            $jamKeluar = (!empty($r['jam_keluar']) && $r['jam_keluar'] > '2000-01-01')
                ? date('H:i', strtotime($r['jam_keluar'])) : '';

            $isLibur = ((int)($r['STATUS_LIBUR'] ?? 0) === 1) || $shiftId === 20;
            $isCuti = in_array($shiftId, $shiftCuti, true);

            if ($isLibur) {
                $keterangan = 'Libur';
                $ringkasan['libur']++;
            } elseif ($isCuti) {
                $keterangan = $namaShift;
                $ringkasan['lainnya']++;
            } elseif ($jamDatang === '') {
                // Tanggal yang belum berjalan tidak ditandai alpa.
                if ($r['tanggal_jadwal'] <= $today) {
                    $keterangan = 'Alpa';
                    $ringkasan['alpa']++;
                } else {
                    $keterangan = '-';
                }
            } else {
                $keterangan = 'Hadir';
                $ringkasan['hadir']++;

                $jadwalMasuk = $keMenit($r['JAM_MASUK'] ?? null);
                $toleransi = $keMenit($r['TOLERANSI'] ?? null) ?? 0;
                $aktual = $keMenit($jamDatang . ':00');
                if ($jadwalMasuk !== null && $jadwalMasuk > 0 && $aktual !== null && $aktual > ($jadwalMasuk + $toleransi)) {
                    $menit = (int)round(($aktual - $jadwalMasuk) / 60);
                    if ($menit > 0) {
                        $keterangan = 'Terlambat ' . $menit . ' mnt';
                        $ringkasan['terlambat']++;
                    }
                }
            }

            $rows[] = [
                'id_pegawai' => $r['id_pegawai'],
                'nip' => $r['NIP'],
                'nama' => $r['NAMA'],
                'bagian' => $r['BAGIAN'] ?? '-',
                'tanggal_jadwal' => $r['tanggal_jadwal'],
                'tanggal' => date('d-m-Y', $ts),
                'hari' => $namaHari[(int)date('w', $ts)] ?? '-',
                'shift' => $namaShift,
                'jam_datang' => $jamDatang !== '' ? $jamDatang : '-',
                'jam_keluar' => $jamKeluar !== '' ? $jamKeluar : '-',
                'keterangan' => $keterangan
            ];
        }

        return [
            'rows' => $rows,
            'total' => count($rows),
            'terbatas' => $terbatas,
            'ringkasan' => $ringkasan
        ];
    }

    /**
     * Rekap kehadiran per pegawai (agregat) pada rentang tanggal
     *
     * Kolom: Terlambat (<10 menit & >10 menit + denda), Tdk Absen datang
     * (+ denda), Tdk Absen Pulang (+ denda), TA masuk + pulang (>30 menit
     * + denda), Total Denda.
     *
     * Aturan denda:
     * - Terlambat  : bracket tb_potongan Jenis_potongan = 1
     * - Pulang awal: bracket tb_potongan Jenis_potongan = 2 (dipakai saat
     *                jam pulang tidak tercatat, durasi shift dijadikan dasar
     *                dan dibatasi ke bracket tertinggi)
     * - Alpa       : gaji pokok / 22 per hari (Tdk Absen datang & TA)
     */
    public function getJadwalPegawaiRekapKehadiran(?string $kdBagian, $idPegawai, ?string $mulai, ?string $sampai)
    {
        $kosong = [
            'rows' => [],
            'total' => 0,
            'summary' => [
                'terlambat_lt10' => 0, 'terlambat_gt10' => 0, 'denda_terlambat' => 0,
                'tdk_absen_datang' => 0, 'denda_datang' => 0,
                'tdk_absen_pulang' => 0, 'denda_pulang' => 0,
                'ta' => 0, 'denda_ta' => 0, 'total_denda' => 0
            ]
        ];

        if (empty($mulai) || empty($sampai)) {
            return $kosong;
        }

        // Aturan potongan: 1 = terlambat (THPJK), 2 = pulang awal (PSW)
        $rules = $this->db->table('tb_potongan')
            ->orderBy('menit_awal', 'ASC')
            ->get()->getResultArray();
        $lateRules = array_values(array_filter($rules, static fn($r) => (int)($r['Jenis_potongan'] ?? 0) === 1));
        $outRules  = array_values(array_filter($rules, static fn($r) => (int)($r['Jenis_potongan'] ?? 0) === 2));

        $sql = "SELECT t.id_pegawai, t.tanggal_jadwal, t.kd_standarisasi,
                       t.jam_datang, t.jam_keluar,
                       p.NIP, p.NAMA, b.BAGIAN,
                       s.STANDARISASI, s.JAM_MASUK, s.JAM_PULANG,
                       s.TOLERANSI, s.STATUS_LIBUR
                FROM t_perencanaan_harikerja t
                INNER JOIN pegawai p ON p.ID_PEGAWAI = t.id_pegawai
                LEFT JOIN bagian b ON b.KD_BAGIAN = t.kd_bagian
                LEFT JOIN standarisasi s ON s.KD_STANDARISASI = t.kd_standarisasi
                WHERE t.tanggal_jadwal >= ? AND t.tanggal_jadwal <= ?
                  AND (t.keterangan IS NULL OR t.keterangan <> ?)";
        $binds = [$mulai, $sampai, self::JADWAL_DELETED];

        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $sql .= " AND t.kd_bagian = ?";
            $binds[] = $kdBagian;
        }
        if (!empty($idPegawai) && $idPegawai !== 'all' && $idPegawai !== '-') {
            $sql .= " AND t.id_pegawai = ?";
            $binds[] = $idPegawai;
        }

        $sql .= " ORDER BY b.BAGIAN ASC, p.NAMA ASC, t.tanggal_jadwal ASC";
        $records = $this->db->query($sql, $binds)->getResultArray();

        // Gaji pokok terbaru per pegawai untuk perhitungan alpa (gapok / 22)
        $gapokRows = $this->db->query(
            "SELECT d.id_pegawai, d.gaji_pokok
             FROM detail_gaji d
             INNER JOIN (
                 SELECT id_pegawai, MAX(tgl_gaji_mulai) AS mx
                 FROM detail_gaji GROUP BY id_pegawai
             ) m ON m.id_pegawai = d.id_pegawai AND m.mx = d.tgl_gaji_mulai
             GROUP BY d.id_pegawai"
        )->getResultArray();
        $gapokMap = [];
        foreach ($gapokRows as $g) {
            $gapokMap[(string)$g['id_pegawai']] = (float)$g['gaji_pokok'];
        }

        // Shift yang tidak dihitung sebagai hari kerja
        $shiftNonKerja = [7, 8, 9, 10, 11, 12, 13, 14, 20];
        $today = date('Y-m-d');

        $pegawai = [];

        foreach ($records as $r) {
            $shiftId = (int)($r['kd_standarisasi'] ?? 0);
            $statusLibur = (int)($r['STATUS_LIBUR'] ?? 0) === 1;
            if ($statusLibur || in_array($shiftId, $shiftNonKerja, true)) {
                continue;
            }

            // Hari yang belum berjalan tidak dihitung sebagai absen.
            if ($r['tanggal_jadwal'] > $today) {
                continue;
            }

            $idPeg = (string)$r['id_pegawai'];
            if (!isset($pegawai[$idPeg])) {
                $gapok = $gapokMap[$idPeg] ?? 0;
                $pegawai[$idPeg] = [
                    'id_pegawai' => $r['id_pegawai'],
                    'nip' => $r['NIP'] ?? '-',
                    'nama' => $r['NAMA'] ?? '-',
                    'unit' => $r['BAGIAN'] ?? '-',
                    'gaji_pokok' => $gapok,
                    'terlambat_lt10' => 0,
                    'terlambat_gt10' => 0,
                    'denda_terlambat' => 0,
                    'tdk_absen_datang' => 0,
                    'denda_datang' => 0,
                    'tdk_absen_pulang' => 0,
                    'denda_pulang' => 0,
                    'ta' => 0,
                    'denda_ta' => 0,
                    'total_denda' => 0
                ];
            }

            $gapok = $pegawai[$idPeg]['gaji_pokok'];
            $dendaAlpa = $gapok > 0 ? (int)round($gapok / 22) : 0;

            $hasIn  = !empty($r['jam_datang']) && $r['jam_datang'] > '2000-01-01';
            $hasOut = !empty($r['jam_keluar']) && $r['jam_keluar'] > '2000-01-01';

            $jamMasukShift  = (string)($r['JAM_MASUK'] ?? '00:00:00');
            $jamPulangShift = (string)($r['JAM_PULANG'] ?? '00:00:00');
            $menitShift = $this->hitungMenitShift($jamMasukShift, $jamPulangShift);

            // Tidak ada scan masuk & pulang sama sekali -> TA
            if (!$hasIn && !$hasOut) {
                if ($menitShift === 0 || $menitShift > 30) {
                    $pegawai[$idPeg]['ta']++;
                    $pegawai[$idPeg]['denda_ta'] += $dendaAlpa;
                }
                continue;
            }

            // Terlambat datang
            if ($hasIn && $jamMasukShift !== '00:00:00') {
                $schedTs = strtotime($r['tanggal_jadwal'] . ' ' . $jamMasukShift);
                $scanTs = strtotime((string)$r['jam_datang']);
                $toleransi = $this->jamKeDetik($r['TOLERANSI'] ?? '00:00:00');

                if ($schedTs !== false && $scanTs !== false) {
                    $lateSec = $scanTs - $schedTs;
                    if ($lateSec > $toleransi) {
                        $menitLate = max(0, (int)round($lateSec / 60));
                        if ($menitLate <= 10) {
                            $pegawai[$idPeg]['terlambat_lt10']++;
                        } else {
                            $pegawai[$idPeg]['terlambat_gt10']++;
                        }
                        $pegawai[$idPeg]['denda_terlambat'] += $this->cocokkanPotongan($lateRules, $menitLate);
                    }
                }
            }

            // Tidak absen pulang -> perlakukan sebagai pulang awal (PSW)
            if (!$hasOut) {
                $pegawai[$idPeg]['tdk_absen_pulang']++;
                $pegawai[$idPeg]['denda_pulang'] += $this->cocokkanPotongan($outRules, $menitShift, true);
            }

            // Ada scan pulang tetapi tidak ada scan datang -> alpa
            if (!$hasIn) {
                $pegawai[$idPeg]['tdk_absen_datang']++;
                $pegawai[$idPeg]['denda_datang'] += $dendaAlpa;
            }
        }

        $summary = $kosong['summary'];
        foreach ($pegawai as &$p) {
            $p['total_denda'] = $p['denda_terlambat'] + $p['denda_datang'] + $p['denda_pulang'] + $p['denda_ta'];
            foreach ($summary as $key => $_) {
                if (isset($p[$key])) {
                    $summary[$key] += $p[$key];
                }
            }
        }
        unset($p);

        return [
            'rows' => array_values($pegawai),
            'total' => count($pegawai),
            'summary' => $summary
        ];
    }

    /**
     * Rekap absensi bulanan per pegawai dalam bentuk matriks hari 1..31.
     *
     * Bentuk baris yang dikembalikan cocok dengan halaman rekap_absensi.html:
     * row.hari[day] = ['shift' => ..., 'in' => ..., 'out' => ...]
     * row.total_jam, row.total, row.terlambat, row.izin
     */
    public function getJadwalPegawaiRekapAbsensiBulanan(?string $kdBagian, $idPegawai, $tahun, $bulan)
    {
        $tahun = (int) $tahun;
        $bulan = (int) $bulan;

        if ($tahun < 2000 || $tahun > 2200 || $bulan < 1 || $bulan > 12) {
            return ['rows' => [], 'total' => 0, 'ringkasan' => []];
        }

        $start = sprintf('%04d-%02d-01', $tahun, $bulan);
        $end = date('Y-m-t', strtotime($start));

        $sql = "SELECT t.id_pegawai, t.tanggal_jadwal, t.kd_standarisasi,
                       t.jam_datang, t.jam_keluar,
                       p.NIP, p.NAMA, b.BAGIAN,
                       s.STANDARISASI, s.PENDEK, s.JAM_MASUK, s.JAM_PULANG,
                       s.TOLERANSI, s.STATUS_LIBUR
                FROM t_perencanaan_harikerja t
                INNER JOIN pegawai p ON p.ID_PEGAWAI = t.id_pegawai
                LEFT JOIN bagian b ON b.KD_BAGIAN = t.kd_bagian
                LEFT JOIN standarisasi s ON s.KD_STANDARISASI = t.kd_standarisasi
                WHERE t.tanggal_jadwal >= ? AND t.tanggal_jadwal <= ?
                  AND (t.keterangan IS NULL OR t.keterangan <> ?)";
        $binds = [$start, $end, self::JADWAL_DELETED];

        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $sql .= " AND t.kd_bagian = ?";
            $binds[] = $kdBagian;
        }
        if (!empty($idPegawai) && $idPegawai !== 'all' && $idPegawai !== '-') {
            $sql .= " AND t.id_pegawai = ?";
            $binds[] = $idPegawai;
        }

        $sql .= " ORDER BY b.BAGIAN ASC, p.NAMA ASC, t.tanggal_jadwal ASC";

        $records = $this->db->query($sql, $binds)->getResultArray();

        $shiftIzin = [7, 8, 9, 11, 12, 14];
        $today = date('Y-m-d');

        $pegawai = [];
        $ringkasan = ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'alpa' => 0, 'libur' => 0];

        foreach ($records as $r) {
            $idPeg = (string) $r['id_pegawai'];
            if (!isset($pegawai[$idPeg])) {
                $pegawai[$idPeg] = [
                    'id_pegawai' => $r['id_pegawai'],
                    'nip' => $r['NIP'] ?? '-',
                    'nama' => $r['NAMA'] ?? '-',
                    'bagian' => $r['BAGIAN'] ?? '-',
                    'hari' => [],
                    'total_hadir' => 0,
                    'terlambat' => 0,
                    'izin' => 0,
                    'alpa' => 0,
                    'libur' => 0,
                    'total_detik_realisasi' => 0
                ];
            }

            $day = (int) date('j', strtotime($r['tanggal_jadwal']));
            $shiftId = (int) ($r['kd_standarisasi'] ?? 0);

            $shiftLabel = trim((string) ($r['PENDEK'] ?? ''));
            if ($shiftLabel === '') $shiftLabel = trim((string) ($r['STANDARISASI'] ?? ''));
            if ($shiftLabel === '') $shiftLabel = '-';

            $hasIn = !empty($r['jam_datang']) && $r['jam_datang'] > '2000-01-01';
            $hasOut = !empty($r['jam_keluar']) && $r['jam_keluar'] > '2000-01-01';

            $jamDatang = $hasIn ? date('H:i:s', strtotime($r['jam_datang'])) : '-';
            $jamKeluar = $hasOut ? date('H:i:s', strtotime($r['jam_keluar'])) : '-';

            $pegawai[$idPeg]['hari'][$day] = [
                'shift' => $shiftLabel,
                'in' => $jamDatang,
                'out' => $jamKeluar
            ];

            $isLibur = ((int) ($r['STATUS_LIBUR'] ?? 0) === 1) || $shiftId === 20;
            $isIzin = in_array($shiftId, $shiftIzin, true);

            if ($isLibur) {
                $pegawai[$idPeg]['libur']++;
                $ringkasan['libur']++;
                continue;
            }

            if ($isIzin) {
                $pegawai[$idPeg]['izin']++;
                $ringkasan['izin']++;
                continue;
            }

            if ($hasIn) {
                $pegawai[$idPeg]['total_hadir']++;
                $ringkasan['hadir']++;

                if ($hasOut) {
                    $inTs = strtotime((string) $r['jam_datang']);
                    $outTs = strtotime((string) $r['jam_keluar']);
                    if ($inTs !== false && $outTs !== false) {
                        $diff = $outTs - $inTs;
                        if ($diff < 0) $diff += 86400;
                        $pegawai[$idPeg]['total_detik_realisasi'] += $diff;
                    }
                }

                $jamMasukShift = (string) ($r['JAM_MASUK'] ?? '00:00:00');
                if ($jamMasukShift !== '' && $jamMasukShift !== '00:00:00') {
                    $schedTs = strtotime($r['tanggal_jadwal'] . ' ' . $jamMasukShift);
                    $scanTs = strtotime((string) $r['jam_datang']);
                    $toleransi = $this->jamKeDetik($r['TOLERANSI'] ?? '00:00:00');

                    if ($schedTs !== false && $scanTs !== false && ($scanTs - $schedTs) > $toleransi) {
                        $pegawai[$idPeg]['terlambat']++;
                        $ringkasan['terlambat']++;
                    }
                }
            } elseif ($r['tanggal_jadwal'] <= $today) {
                $pegawai[$idPeg]['alpa']++;
                $ringkasan['alpa']++;
            }
        }

        foreach ($pegawai as &$p) {
            // Total Jam = realisasi jam kerja; Total = jumlah hari hadir.
            $p['total_jam'] = $this->formatDurasi($p['total_detik_realisasi']);
            $p['total'] = $p['total_hadir'];
            unset($p['total_detik_realisasi']);
        }
        unset($p);

        return [
            'rows' => array_values($pegawai),
            'total' => count($pegawai),
            'ringkasan' => $ringkasan
        ];
    }

    /**
     * Rekap best performance per pegawai pada rentang tanggal.
     */
    public function getJadwalPegawaiRekapBestPerformance(?string $kdBagian, $idPegawai, ?string $mulai, ?string $sampai)
    {
        if (empty($mulai) || empty($sampai)) {
            return ['rows' => [], 'total' => 0];
        }

        $sql = "SELECT t.id_pegawai, t.tanggal_jadwal, t.kd_standarisasi,
                       t.jam_datang, t.jam_keluar,
                       p.NIP, p.NAMA, b.BAGIAN,
                       s.STANDARISASI, s.JAM_MASUK, s.JAM_PULANG,
                       s.TOLERANSI, s.STATUS_LIBUR
                FROM t_perencanaan_harikerja t
                INNER JOIN pegawai p ON p.ID_PEGAWAI = t.id_pegawai
                LEFT JOIN bagian b ON b.KD_BAGIAN = t.kd_bagian
                LEFT JOIN standarisasi s ON s.KD_STANDARISASI = t.kd_standarisasi
                WHERE t.tanggal_jadwal >= ? AND t.tanggal_jadwal <= ?
                  AND (t.keterangan IS NULL OR t.keterangan <> ?)";
        $binds = [$mulai, $sampai, self::JADWAL_DELETED];

        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $sql .= " AND t.kd_bagian = ?";
            $binds[] = $kdBagian;
        }
        if (!empty($idPegawai) && $idPegawai !== 'all' && $idPegawai !== '-') {
            $sql .= " AND t.id_pegawai = ?";
            $binds[] = $idPegawai;
        }

        $sql .= " ORDER BY b.BAGIAN ASC, p.NAMA ASC, t.tanggal_jadwal ASC";

        $records = $this->db->query($sql, $binds)->getResultArray();

        $shiftNonKerja = [7, 8, 9, 10, 11, 12, 13, 14, 20];
        $today = date('Y-m-d');
        $periodeLabel = date('d-m-Y', strtotime($mulai)) . ' s/d ' . date('d-m-Y', strtotime($sampai));

        $pegawai = [];

        foreach ($records as $r) {
            $shiftId = (int) ($r['kd_standarisasi'] ?? 0);
            $statusLibur = (int) ($r['STATUS_LIBUR'] ?? 0) === 1;
            if ($statusLibur || in_array($shiftId, $shiftNonKerja, true)) {
                continue;
            }
            if ($r['tanggal_jadwal'] > $today) {
                continue;
            }

            $idPeg = (string) $r['id_pegawai'];
            if (!isset($pegawai[$idPeg])) {
                $pegawai[$idPeg] = [
                    'id_pegawai' => $r['id_pegawai'],
                    'tanggal' => $periodeLabel,
                    'nip' => $r['NIP'] ?? '-',
                    'nama' => $r['NAMA'] ?? '-',
                    'bagian' => $r['BAGIAN'] ?? '-',
                    'total_hari' => 0,
                    'terlambat' => 0,
                    'tepat_waktu' => 0,
                    'detik_standard' => 0,
                    'detik_realisasi' => 0
                ];
            }

            $menitShift = $this->hitungMenitShift(
                (string) ($r['JAM_MASUK'] ?? '00:00:00'),
                (string) ($r['JAM_PULANG'] ?? '00:00:00')
            );
            $pegawai[$idPeg]['detik_standard'] += $menitShift * 60;

            $hasIn = !empty($r['jam_datang']) && $r['jam_datang'] > '2000-01-01';
            $hasOut = !empty($r['jam_keluar']) && $r['jam_keluar'] > '2000-01-01';

            if ($hasIn || $hasOut) {
                $pegawai[$idPeg]['total_hari']++;
            }

            if ($hasIn) {
                $jamMasukShift = (string) ($r['JAM_MASUK'] ?? '00:00:00');
                $terlambat = false;

                if ($jamMasukShift !== '' && $jamMasukShift !== '00:00:00') {
                    $schedTs = strtotime($r['tanggal_jadwal'] . ' ' . $jamMasukShift);
                    $scanTs = strtotime((string) $r['jam_datang']);
                    $toleransi = $this->jamKeDetik($r['TOLERANSI'] ?? '00:00:00');

                    if ($schedTs !== false && $scanTs !== false && ($scanTs - $schedTs) > $toleransi) {
                        $terlambat = true;
                    }
                }

                if ($terlambat) {
                    $pegawai[$idPeg]['terlambat']++;
                } else {
                    $pegawai[$idPeg]['tepat_waktu']++;
                }

                if ($hasOut) {
                    $inTs = strtotime((string) $r['jam_datang']);
                    $outTs = strtotime((string) $r['jam_keluar']);
                    if ($inTs !== false && $outTs !== false) {
                        $diff = $outTs - $inTs;
                        if ($diff < 0) $diff += 86400;
                        $pegawai[$idPeg]['detik_realisasi'] += $diff;
                    }
                }
            }
        }

        $rows = [];
        foreach ($pegawai as $p) {
            $selisih = $p['detik_realisasi'] - $p['detik_standard'];
            $p['total_jam_kerja_standard'] = $this->formatDurasi($p['detik_standard']);
            $p['total_jam_kerja_realisasi'] = $this->formatDurasi($p['detik_realisasi']);
            $p['total_selisih_jam'] = $this->formatDurasiSigned($selisih);
            $p['_sort'] = $p['detik_realisasi'];
            unset($p['detik_standard'], $p['detik_realisasi']);
            $rows[] = $p;
        }

        usort($rows, static fn($a, $b) => $b['_sort'] <=> $a['_sort']);
        foreach ($rows as &$row) {
            unset($row['_sort']);
        }
        unset($row);

        return ['rows' => $rows, 'total' => count($rows)];
    }

    /**
     * Rekap grafik apel per tanggal pada rentang tanggal.
     *
     * Sumber presensi yang tersedia di database ini adalah jadwal + scan yang
     * menempel pada t_perencanaan_harikerja. Setiap pegawai dengan shift kerja
     * dihitung sebagai peserta apel yang diharapkan; jam_datang menentukan
     * hadir dan keterlambatan.
     */
    public function getJadwalPegawaiRekapAbsensiApelGrafik(?string $kdBagian, $idPegawai, ?string $mulai, ?string $sampai)
    {
        if (empty($mulai) || empty($sampai)) {
            return ['rows' => [], 'total' => 0, 'summary' => ['hadir' => 0, 'terlambat' => 0, 'tidak_apel' => 0]];
        }

        $sql = "SELECT t.tanggal_jadwal, t.id_pegawai, t.kd_standarisasi,
                       t.jam_datang, s.JAM_MASUK, s.TOLERANSI, s.STATUS_LIBUR
                FROM t_perencanaan_harikerja t
                INNER JOIN pegawai p ON p.ID_PEGAWAI = t.id_pegawai
                LEFT JOIN standarisasi s ON s.KD_STANDARISASI = t.kd_standarisasi
                WHERE t.tanggal_jadwal >= ? AND t.tanggal_jadwal <= ?
                  AND (t.keterangan IS NULL OR t.keterangan <> ?)";
        $binds = [$mulai, $sampai, self::JADWAL_DELETED];

        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $sql .= " AND t.kd_bagian = ?";
            $binds[] = $kdBagian;
        }
        if (!empty($idPegawai) && $idPegawai !== 'all' && $idPegawai !== '-') {
            $sql .= " AND t.id_pegawai = ?";
            $binds[] = $idPegawai;
        }

        $sql .= " ORDER BY t.tanggal_jadwal ASC";
        $records = $this->db->query($sql, $binds)->getResultArray();

        $shiftNonKerja = [7, 8, 9, 10, 11, 12, 13, 14, 20];
        $today = date('Y-m-d');

        $perTanggal = [];

        foreach ($records as $r) {
            $tanggal = $r['tanggal_jadwal'];
            if ($tanggal > $today) {
                continue;
            }

            $shiftId = (int) ($r['kd_standarisasi'] ?? 0);
            if ((int) ($r['STATUS_LIBUR'] ?? 0) === 1 || in_array($shiftId, $shiftNonKerja, true)) {
                continue;
            }

            if (!isset($perTanggal[$tanggal])) {
                $perTanggal[$tanggal] = [
                    'label' => date('d-m-Y', strtotime($tanggal)),
                    'tanggal' => $tanggal,
                    'hadir' => 0,
                    'terlambat' => 0,
                    'tidak_apel' => 0,
                    'expected' => 0,
                    '_pegawai' => []
                ];
            }

            $idPeg = (string) $r['id_pegawai'];
            if (isset($perTanggal[$tanggal]['_pegawai'][$idPeg])) {
                continue;
            }
            $perTanggal[$tanggal]['_pegawai'][$idPeg] = true;
            $perTanggal[$tanggal]['expected']++;

            $hasIn = !empty($r['jam_datang']) && $r['jam_datang'] > '2000-01-01';
            if (!$hasIn) {
                continue;
            }

            $perTanggal[$tanggal]['hadir']++;

            $jamMasukShift = (string) ($r['JAM_MASUK'] ?? '00:00:00');
            if ($jamMasukShift !== '' && $jamMasukShift !== '00:00:00') {
                $schedTs = strtotime($tanggal . ' ' . $jamMasukShift);
                $scanTs = strtotime((string) $r['jam_datang']);
                $toleransi = $this->jamKeDetik($r['TOLERANSI'] ?? '00:00:00');

                if ($schedTs !== false && $scanTs !== false && ($scanTs - $schedTs) > $toleransi) {
                    $perTanggal[$tanggal]['terlambat']++;
                }
            }
        }

        $rows = [];
        foreach ($perTanggal as $item) {
            $item['tidak_apel'] = max(0, $item['expected'] - $item['hadir']);
            unset($item['_pegawai'], $item['expected']);
            $rows[] = $item;
        }

        usort($rows, static fn($a, $b) => strcmp($a['tanggal'], $b['tanggal']));

        $summary = ['hadir' => 0, 'terlambat' => 0, 'tidak_apel' => 0];
        foreach ($rows as $row) {
            $summary['hadir'] += $row['hadir'];
            $summary['terlambat'] += $row['terlambat'];
            $summary['tidak_apel'] += $row['tidak_apel'];
        }

        return ['rows' => $rows, 'total' => count($rows), 'summary' => $summary];
    }

    /**
     * Rekap status absensi harian per jadwal pada rentang tanggal.
     */
    public function getJadwalPegawaiRekapStatusAbsensi(?string $kdBagian, $idPegawai, ?string $mulai, ?string $sampai)
    {
        if (empty($mulai) || empty($sampai)) {
            return ['rows' => [], 'total' => 0];
        }

        $sql = "SELECT t.id_pegawai, t.tanggal_jadwal, t.kd_standarisasi,
                       t.jam_datang, t.jam_keluar,
                       p.NIP, p.NAMA, b.BAGIAN,
                       s.STANDARISASI, s.JAM_MASUK, s.JAM_PULANG,
                       s.TOLERANSI, s.STATUS_LIBUR
                FROM t_perencanaan_harikerja t
                INNER JOIN pegawai p ON p.ID_PEGAWAI = t.id_pegawai
                LEFT JOIN bagian b ON b.KD_BAGIAN = t.kd_bagian
                LEFT JOIN standarisasi s ON s.KD_STANDARISASI = t.kd_standarisasi
                WHERE t.tanggal_jadwal >= ? AND t.tanggal_jadwal <= ?
                  AND (t.keterangan IS NULL OR t.keterangan <> ?)";
        $binds = [$mulai, $sampai, self::JADWAL_DELETED];

        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $sql .= " AND t.kd_bagian = ?";
            $binds[] = $kdBagian;
        }
        if (!empty($idPegawai) && $idPegawai !== 'all' && $idPegawai !== '-') {
            $sql .= " AND t.id_pegawai = ?";
            $binds[] = $idPegawai;
        }

        $sql .= " ORDER BY t.tanggal_jadwal ASC, b.BAGIAN ASC, p.NAMA ASC";
        $records = $this->db->query($sql, $binds)->getResultArray();

        $rows = [];
        foreach ($records as $r) {
            $hasIn = !empty($r['jam_datang']) && $r['jam_datang'] > '2000-01-01';
            $hasOut = !empty($r['jam_keluar']) && $r['jam_keluar'] > '2000-01-01';

            $detikKerja = $this->hitungMenitShift(
                (string) ($r['JAM_MASUK'] ?? '00:00:00'),
                (string) ($r['JAM_PULANG'] ?? '00:00:00')
            ) * 60;

            $detikAbsen = 0;
            if ($hasIn && $hasOut) {
                $inTs = strtotime((string) $r['jam_datang']);
                $outTs = strtotime((string) $r['jam_keluar']);
                if ($inTs !== false && $outTs !== false) {
                    $diff = $outTs - $inTs;
                    if ($diff < 0) $diff += 86400;
                    $detikAbsen = $diff;
                }
            }

            $keterlambatan = '-';
            $jamMasukShift = (string) ($r['JAM_MASUK'] ?? '00:00:00');
            $isLibur = ((int) ($r['STATUS_LIBUR'] ?? 0) === 1) || ((int) ($r['kd_standarisasi'] ?? 0) === 20);
            if (!$isLibur && $hasIn && $jamMasukShift !== '' && $jamMasukShift !== '00:00:00') {
                $schedTs = strtotime($r['tanggal_jadwal'] . ' ' . $jamMasukShift);
                $scanTs = strtotime((string) $r['jam_datang']);
                $toleransi = $this->jamKeDetik($r['TOLERANSI'] ?? '00:00:00');
                if ($schedTs !== false && $scanTs !== false && ($scanTs - $schedTs) > $toleransi) {
                    $keterlambatan = $this->formatDurasi($scanTs - $schedTs);
                }
            }

            $rows[] = [
                'tanggal' => date('d-m-Y', strtotime($r['tanggal_jadwal'])),
                'nip' => $r['NIP'] ?? '-',
                'nama' => $r['NAMA'] ?? '-',
                'bagian' => $r['BAGIAN'] ?? '-',
                'shift' => trim((string) ($r['STANDARISASI'] ?? '')) ?: '-',
                'jam_masuk' => $hasIn ? date('H:i:s', strtotime($r['jam_datang'])) : '-',
                'jam_pulang' => $hasOut ? date('H:i:s', strtotime($r['jam_keluar'])) : '-',
                'jumlah_jam_absen' => $detikAbsen > 0 ? $this->formatDurasi($detikAbsen) : '00:00',
                'jumlah_jam_kerja' => $detikKerja > 0 ? $this->formatDurasi($detikKerja) : '00:00',
                'keterlambatan' => $keterlambatan
            ];
        }

        return ['rows' => $rows, 'total' => count($rows)];
    }

    /**
     * Rekap absensi khusus pegawai struktural pada rentang tanggal.
     */
    public function getJadwalPegawaiRekapAbsensiStruktural(?string $mulai, ?string $sampai)
    {
        if (empty($mulai) || empty($sampai)) {
            return ['rows' => [], 'total' => 0];
        }

        $sql = "SELECT t.id_pegawai, t.tanggal_jadwal, t.kd_standarisasi,
                       t.jam_datang, t.jam_keluar,
                       p.NIP, p.NAMA, b.BAGIAN,
                       s.STANDARISASI, s.JAM_MASUK, s.JAM_PULANG, s.STATUS_LIBUR
                FROM t_perencanaan_harikerja t
                INNER JOIN pegawai p ON p.ID_PEGAWAI = t.id_pegawai
                LEFT JOIN (
                    SELECT d1.ID_PEGAWAI, d1.KD_EKSELON, d1.KD_JABATAN
                    FROM detail_penempatan_pegawai d1
                    INNER JOIN (
                        SELECT ID_PEGAWAI, MAX(KD_PENEMPATAN) AS max_kp
                        FROM detail_penempatan_pegawai
                        GROUP BY ID_PEGAWAI
                    ) d2 ON d1.ID_PEGAWAI = d2.ID_PEGAWAI AND d1.KD_PENEMPATAN = d2.max_kp
                ) dpp ON dpp.ID_PEGAWAI = t.id_pegawai
                LEFT JOIN ekselon ek ON ek.KD_EKSELON = dpp.KD_EKSELON
                LEFT JOIN bagian b ON b.KD_BAGIAN = t.kd_bagian
                LEFT JOIN standarisasi s ON s.KD_STANDARISASI = t.kd_standarisasi
                WHERE t.tanggal_jadwal >= ? AND t.tanggal_jadwal <= ?
                  AND (t.keterangan IS NULL OR t.keterangan <> ?)
                  AND dpp.KD_EKSELON IS NOT NULL AND dpp.KD_EKSELON > 0
                  AND LOWER(TRIM(COALESCE(ek.EKSELON, ''))) NOT IN ('', '-', 'non eselon', 'non ekselon', 'staf', 'staff')
                ORDER BY t.tanggal_jadwal ASC, b.BAGIAN ASC, p.NAMA ASC";

        $records = $this->db->query($sql, [$mulai, $sampai, self::JADWAL_DELETED])->getResultArray();

        $rows = [];
        foreach ($records as $r) {
            $hasIn = !empty($r['jam_datang']) && $r['jam_datang'] > '2000-01-01';
            $hasOut = !empty($r['jam_keluar']) && $r['jam_keluar'] > '2000-01-01';

            $detikKerja = $this->hitungMenitShift(
                (string) ($r['JAM_MASUK'] ?? '00:00:00'),
                (string) ($r['JAM_PULANG'] ?? '00:00:00')
            ) * 60;

            $detikAbsen = 0;
            if ($hasIn && $hasOut) {
                $inTs = strtotime((string) $r['jam_datang']);
                $outTs = strtotime((string) $r['jam_keluar']);
                if ($inTs !== false && $outTs !== false) {
                    $diff = $outTs - $inTs;
                    if ($diff < 0) $diff += 86400;
                    $detikAbsen = $diff;
                }
            }

            $rows[] = [
                'tanggal' => date('d-m-Y', strtotime($r['tanggal_jadwal'])),
                'nip' => $r['NIP'] ?? '-',
                'nama' => $r['NAMA'] ?? '-',
                'bagian' => $r['BAGIAN'] ?? '-',
                'shift' => trim((string) ($r['STANDARISASI'] ?? '')) ?: '-',
                'jam_masuk' => $hasIn ? date('H:i:s', strtotime($r['jam_datang'])) : '-',
                'jam_pulang' => $hasOut ? date('H:i:s', strtotime($r['jam_keluar'])) : '-',
                'jumlah_jam_absen' => $detikAbsen > 0 ? $this->formatDurasi($detikAbsen) : '00:00',
                'jumlah_jam_kerja' => $detikKerja > 0 ? $this->formatDurasi($detikKerja) : '00:00',
                'selisih_jam' => $this->formatDurasiSigned($detikAbsen - $detikKerja)
            ];
        }

        return ['rows' => $rows, 'total' => count($rows)];
    }

    /**
     * Format detik menjadi HH:MM
     */
    private function formatDurasi(int $detik): string
    {
        if ($detik < 0) $detik = 0;
        $jam = intdiv($detik, 3600);
        $menit = intdiv($detik % 3600, 60);
        return sprintf('%02d:%02d', $jam, $menit);
    }

    /**
     * Format detik menjadi HH:MM dengan tanda negatif bila perlu
     */
    private function formatDurasiSigned(int $detik): string
    {
        $tanda = $detik < 0 ? '-' : '';
        return $tanda . $this->formatDurasi(abs($detik));
    }

    /**
     * Selisih menit antara jam masuk dan jam pulang shift (mendukung shift malam)
     */
    private function hitungMenitShift(string $jamMasuk, string $jamPulang): int
    {
        if ($jamMasuk === '' || $jamMasuk === '00:00:00' || $jamPulang === '' || $jamPulang === '00:00:00') {
            return 0;
        }

        $masuk = $this->jamKeDetik($jamMasuk);
        $pulang = $this->jamKeDetik($jamPulang);
        if ($pulang <= $masuk) {
            $pulang += 86400;
        }

        return (int)round(($pulang - $masuk) / 60);
    }

    /**
     * Konversi jam (HH:MM:SS) menjadi detik
     */
    private function jamKeDetik($jam): int
    {
        $bagian = explode(':', (string)$jam);
        if (count($bagian) < 2) {
            return 0;
        }
        return ((int)$bagian[0]) * 3600 + ((int)$bagian[1]) * 60 + (int)($bagian[2] ?? 0);
    }

    /**
     * Cocokkan menit dengan bracket tb_potongan
     */
    private function cocokkanPotongan(array $rules, int $menit, bool $capKeMaksimum = false): float
    {
        if ($menit < 0 || empty($rules)) {
            return 0.0;
        }

        $maksAkhir = null;
        $nominalMaks = 0.0;

        foreach ($rules as $rule) {
            $awal = (float)$rule['menit_awal'];
            $akhir = (float)$rule['menit_akhir'];

            if ($maksAkhir === null || $akhir > $maksAkhir) {
                $maksAkhir = $akhir;
            }

            if ($menit >= $awal && $menit <= $akhir) {
                return (float)$rule['presentase_pot'];
            }
        }

        if ($capKeMaksimum) {
            foreach ($rules as $rule) {
                if ($maksAkhir !== null && (float)$rule['menit_akhir'] === $maksAkhir) {
                    $nominalMaks = (float)$rule['presentase_pot'];
                }
            }
        }

        return $nominalMaks;
    }
}
