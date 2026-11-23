<?php

namespace App\Models;

use CodeIgniter\Model;

class MPayroll extends Model
{
    private const KOEF_DASAR_GAJI_KEY = 'PAYROLL_KOEFISIEN_DASAR_GAJI';
    private const KENAIKAN_GOLONGAN_KEY = 'PAYROLL_KENAIKAN_GOLONGAN';

    protected $db;

    public function __construct()
    {
        parent::__construct();
        $this->db = \Config\Database::connect();
    }

    /**
     * Get Bagian list for dropdowns
     */
    public function getBagianList()
    {
        return $this->db->table('bagian')
            ->select('KD_BAGIAN, BAGIAN')
            ->orderBy('BAGIAN', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Get Jabatan list for dropdowns
     */
    public function getJabatanList()
    {
        return $this->db->table('jabatan')
            ->select('KD_JABATAN, JABATAN')
            ->orderBy('JABATAN', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Get Pegawai list
     */
    public function getPegawaiList(?string $kdBagian = null)
    {
        $sql = "
            SELECT p.ID_PEGAWAI, p.NIP, p.NAMA,
                   COALESCE(NULLIF(dp.KD_BAGIAN, ''), NULLIF(NULLIF(dg_map.kd_bagian, ''), 'null')) AS KD_BAGIAN,
                   COALESCE(NULLIF(dp.KD_JABATAN, ''), NULLIF(NULLIF(dg_map.kd_jabatan, ''), 'null')) AS KD_JABATAN,
                   b.BAGIAN, j.JABATAN
            FROM pegawai p
            LEFT JOIN (
                SELECT * FROM detail_penempatan_pegawai
                WHERE KD_PENEMPATAN IN (
                    SELECT MAX(KD_PENEMPATAN) FROM detail_penempatan_pegawai GROUP BY ID_PEGAWAI
                )
            ) dp ON p.ID_PEGAWAI = dp.ID_PEGAWAI
            LEFT JOIN (
                SELECT dg1.id_pegawai, dg1.kd_bagian, dg1.kd_jabatan
                FROM detail_gaji dg1
                INNER JOIN (
                    SELECT id_pegawai, MAX(id_gaji) AS max_id_gaji
                    FROM detail_gaji
                    GROUP BY id_pegawai
                ) dg2 ON dg1.id_gaji = dg2.max_id_gaji
            ) dg_map ON p.ID_PEGAWAI = dg_map.id_pegawai
            LEFT JOIN bagian b ON COALESCE(NULLIF(dp.KD_BAGIAN, ''), NULLIF(NULLIF(dg_map.kd_bagian, ''), 'null')) = b.KD_BAGIAN
            LEFT JOIN jabatan j ON COALESCE(NULLIF(dp.KD_JABATAN, ''), NULLIF(NULLIF(dg_map.kd_jabatan, ''), 'null')) = j.KD_JABATAN
            WHERE 1=1
        ";

        $params = [];
        if (!empty($kdBagian) && $kdBagian !== '-' && $kdBagian !== 'all') {
            $sql .= " AND (dp.KD_BAGIAN = ? OR dg_map.kd_bagian = ?)";
            $params[] = $kdBagian;
            $params[] = $kdBagian;
        }

        $sql .= " ORDER BY p.NAMA ASC";

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * 1. GET PAYROLL LIST with filters, pagination, and KPI totals
     */
    public function getPayrollList(array $filters = [], int $limit = 50, int $offset = 0)
    {
        $builder = $this->db->table('detail_gaji dg')
            ->select('dg.*, p.NAMA as nama_pegawai, p.NIP, b.BAGIAN as nama_bagian, j.JABATAN as nama_jabatan,
                      (COALESCE(dg.gaji_pokok, 0) + COALESCE(dg.tunjangan_bpjs, 0) + COALESCE(dg.tunjangan_jht, 0) + COALESCE(dg.tunjangan_jkk, 0) + COALESCE(dg.tunjangan_jkm, 0) + COALESCE(dg.lembur, 0) + COALESCE(dg.honor, 0)) as total_bruto,
                      (COALESCE(dg.potongan_bpjs, 0) + COALESCE(dg.potongan_jht, 0)) as total_potongan,
                      ((COALESCE(dg.gaji_pokok, 0) + COALESCE(dg.lembur, 0) + COALESCE(dg.honor, 0)) - (COALESCE(dg.potongan_bpjs, 0) + COALESCE(dg.potongan_jht, 0))) as gaji_bersih')
            ->join('pegawai p', 'dg.id_pegawai = p.ID_PEGAWAI', 'left')
            ->join('bagian b', 'dg.kd_bagian = b.KD_BAGIAN', 'left')
            ->join('jabatan j', 'dg.kd_jabatan = j.KD_JABATAN', 'left');

        // Apply filters
        if (!empty($filters['kd_bagian'])) {
            $builder->where('dg.kd_bagian', $filters['kd_bagian']);
        }
        if (!empty($filters['id_pegawai'])) {
            $builder->where('dg.id_pegawai', $filters['id_pegawai']);
        }
        if (isset($filters['status_approve']) && $filters['status_approve'] !== '') {
            $builder->where('dg.status_approve', (int)$filters['status_approve']);
        }
        if (!empty($filters['periode'])) {
            // format YYYY-MM
            $builder->like('dg.tgl_gaji_mulai', $filters['periode'], 'after');
        } elseif (!empty($filters['tgl_mulai']) && !empty($filters['tgl_sampai'])) {
            $builder->where('dg.tgl_gaji_mulai >=', $filters['tgl_mulai']);
            $builder->where('dg.tgl_gaji_mulai <=', $filters['tgl_sampai']);
        }
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $builder->groupStart()
                ->like('p.NAMA', $search)
                ->orLike('p.NIP', $search)
                ->orLike('b.BAGIAN', $search)
                ->orLike('j.JABATAN', $search)
                ->groupEnd();
        }

        // Clone for counting & summary totals
        $totalBuilder = clone $builder;
        $totalCount = $totalBuilder->countAllResults();

        // Calculate aggregates for current filter
        $aggBuilder = clone $builder;
        $aggRow = $aggBuilder->select('
            COUNT(dg.id_gaji) as total_pegawai,
            SUM(COALESCE(dg.gaji_pokok, 0)) as sum_gapok,
            SUM(COALESCE(dg.tunjangan_bpjs, 0) + COALESCE(dg.tunjangan_jht, 0) + COALESCE(dg.tunjangan_jkk, 0) + COALESCE(dg.tunjangan_jkm, 0)) as sum_tunjangan,
            SUM(COALESCE(dg.potongan_bpjs, 0) + COALESCE(dg.potongan_jht, 0)) as sum_potongan,
            SUM((COALESCE(dg.gaji_pokok, 0) + COALESCE(dg.lembur, 0) + COALESCE(dg.honor, 0)) - (COALESCE(dg.potongan_bpjs, 0) + COALESCE(dg.potongan_jht, 0))) as sum_gaji_bersih,
            SUM(CASE WHEN dg.status_approve = 1 THEN 1 ELSE 0 END) as total_approved
        ')->get()->getRowArray();

        $rows = $builder->orderBy('dg.tgl_input', 'DESC')
            ->orderBy('dg.id_gaji', 'DESC')
            ->limit($limit, $offset)
            ->get()->getResultArray();

        return [
            'rows'    => $rows,
            'total'   => $totalCount,
            'summary' => [
                'total_pegawai'   => (int) ($aggRow['total_pegawai'] ?? 0),
                'sum_gapok'       => (float) ($aggRow['sum_gapok'] ?? 0),
                'sum_tunjangan'   => (float) ($aggRow['sum_tunjangan'] ?? 0),
                'sum_potongan'    => (float) ($aggRow['sum_potongan'] ?? 0),
                'sum_gaji_bersih' => (float) ($aggRow['sum_gaji_bersih'] ?? 0),
                'total_approved'  => (int) ($aggRow['total_approved'] ?? 0),
            ]
        ];
    }

    /**
     * 2. GET PAYROLL DETAIL by id_gaji
     */
    public function getPayrollDetail(int $idGaji)
    {
        $row = $this->db->table('detail_gaji dg')
            ->select('dg.*, p.NAMA as nama_pegawai, p.NIP, b.BAGIAN as nama_bagian, j.JABATAN as nama_jabatan,
                      p.EMAIL')
            ->join('pegawai p', 'dg.id_pegawai = p.ID_PEGAWAI', 'left')
            ->join('bagian b', 'dg.kd_bagian = b.KD_BAGIAN', 'left')
            ->join('jabatan j', 'dg.kd_jabatan = j.KD_JABATAN', 'left')
            ->where('dg.id_gaji', $idGaji)
            ->get()->getRowArray();

        if (!$row) {
            return null;
        }

        // Calculate totals
        $gapok = (float) ($row['gaji_pokok'] ?? 0);
        $tunjBpjs = (float) ($row['tunjangan_bpjs'] ?? 0);
        $tunjJht = (float) ($row['tunjangan_jht'] ?? 0);
        $tunjJkk = (float) ($row['tunjangan_jkk'] ?? 0);
        $tunjJkm = (float) ($row['tunjangan_jkm'] ?? 0);
        $lembur = (float) ($row['lembur'] ?? 0);
        $honor = (float) ($row['honor'] ?? 0);

        $potBpjs = (float) ($row['potongan_bpjs'] ?? 0);
        $potJht = (float) ($row['potongan_jht'] ?? 0);

        $totalPenghasilan = $gapok + $tunjBpjs + $tunjJht + $tunjJkk + $tunjJkm + $lembur + $honor;
        $totalPotongan = $potBpjs + $potJht;
        $gajiBersih = ($gapok + $lembur + $honor) - $totalPotongan;

        $row['total_bruto'] = $totalPenghasilan;
        $row['total_potongan'] = $totalPotongan;
        $row['gaji_bersih'] = $gajiBersih;

        return $row;
    }

    /**
     * 3. BATCH GENERATE PAYROLL for a period
     */
    public function generatePayrollBatch(string $periode, ?string $kdBagian = null, float $defaultGapok = 3500000, float $defaultUmk = 3000000, string $nipFilter = 'all')
    {
        $tglGajiMulai = date('Y-m-01', strtotime($periode . '-01'));
        $tglGajiSampai = date('Y-m-t', strtotime($periode . '-01'));
        $tahun = date('Y', strtotime($periode . '-01'));

        // Query active employees with latest placement
        $builder = $this->db->table('pegawai pg')
            ->select('pg.ID_PEGAWAI, pg.NIP, pg.NAMA, dp.KD_JABATAN, dp.KD_BAGIAN,
                      COALESCE(tg.gaji_pokok, ' . $defaultGapok . ') as gaji_pokok,
                      COALESCE(tu.umk, ' . $defaultUmk . ') as umk')
            ->join('(SELECT * FROM detail_penempatan_pegawai WHERE KD_PENEMPATAN IN (SELECT MAX(KD_PENEMPATAN) FROM detail_penempatan_pegawai GROUP BY ID_PEGAWAI)) dp', 'pg.ID_PEGAWAI = dp.ID_PEGAWAI', 'left')
            ->join('tb_gaji tg', 'tg.kd_jabatan = dp.KD_JABATAN', 'left')
            ->join('tb_umk tu', 'tu.kd_jabatan = dp.KD_JABATAN AND tu.tahun_umk = ' . $this->db->escape($tahun), 'left');

        if (!empty($kdBagian)) {
            $builder->where('dp.KD_BAGIAN', $kdBagian);
        }
        if ($nipFilter === 'non_pns') {
            $builder->where("SUBSTR(pg.NIP, 1, 1) != '1'");
        } elseif ($nipFilter === 'pns') {
            $builder->where("SUBSTR(pg.NIP, 1, 1) = '1'");
        }

        $employees = $builder->groupBy('pg.ID_PEGAWAI')->get()->getResultArray();

        $insertedCount = 0;
        $updatedCount = 0;

        foreach ($employees as $emp) {
            $idPeg = $emp['ID_PEGAWAI'];
            $gapok = (float) $emp['gaji_pokok'];
            $umk = (float) $emp['umk'];

            // Official statutory formulas (from legacy cgaji.php):
            // Tunjangan BPJS Kesehatan Pemberi Kerja = 3% UMK
            // Tunjangan BPJS Ketenagakerjaan (JHT) = 3.7% UMK
            // Tunjangan JKK = 0.24% UMK
            // Tunjangan JKM = 0.30% UMK
            // Potongan BPJS Kesehatan Karyawan = 2% UMK
            // Potongan BPJS TK (JHT) Karyawan = 2% UMK
            $tunjBpjs = round($umk * 0.03, 2);
            $tunjJht  = round($umk * 0.037, 2);
            $tunjJkk  = round($umk * 0.0024, 2);
            $tunjJkm  = round($umk * 0.0030, 2);
            $potBpjs  = round($umk * 0.02, 2);
            $potJht   = round($umk * 0.02, 2);

            // Check if record already exists for this employee and period
            $existing = $this->db->table('detail_gaji')
                ->where('id_pegawai', $idPeg)
                ->like('tgl_gaji_mulai', $periode, 'after')
                ->get()->getRowArray();

            $payload = [
                'tgl_input'       => date('Y-m-d H:i:s'),
                'id_pegawai'      => $idPeg,
                'gaji_pokok'      => $gapok,
                'tunjangan_bpjs'  => $tunjBpjs,
                'tunjangan_jht'   => $tunjJht,
                'tunjangan_jkk'   => $tunjJkk,
                'tunjangan_jkm'   => $tunjJkm,
                'potongan_bpjs'   => $potBpjs,
                'potongan_jht'    => $potJht,
                'lembur'          => 0,
                'honor'           => 0,
                'tgl_gaji_mulai'  => $tglGajiMulai . ' 00:00:00',
                'tgl_gaji_sampai' => $tglGajiSampai . ' 23:59:59',
                'status_approve'  => 0,
                'kd_bagian'       => $emp['KD_BAGIAN'] ?? null,
                'kd_jabatan'      => $emp['KD_JABATAN'] ?? null
            ];

            if ($existing) {
                // If not yet approved, update values
                if ((int)$existing['status_approve'] === 0) {
                    $this->db->table('detail_gaji')->where('id_gaji', $existing['id_gaji'])->update($payload);
                    $updatedCount++;
                }
            } else {
                $this->db->table('detail_gaji')->insert($payload);
                $insertedCount++;
            }
        }

        return [
            'inserted' => $insertedCount,
            'updated'  => $updatedCount,
            'total'    => count($employees),
            'periode'  => $periode
        ];
    }

    /**
     * 4. SAVE / UPDATE SINGLE PAYROLL RECORD
     */
    public function savePayrollItem(array $data)
    {
        $idGaji = !empty($data['id_gaji']) ? (int)$data['id_gaji'] : null;

        $record = [
            'id_pegawai'      => $data['id_pegawai'],
            'kd_bagian'       => $data['kd_bagian'] ?? null,
            'kd_jabatan'      => $data['kd_jabatan'] ?? null,
            'gaji_pokok'      => (float) ($data['gaji_pokok'] ?? 0),
            'tunjangan_bpjs'  => (float) ($data['tunjangan_bpjs'] ?? 0),
            'tunjangan_jht'   => (float) ($data['tunjangan_jht'] ?? 0),
            'tunjangan_jkk'   => (float) ($data['tunjangan_jkk'] ?? 0),
            'tunjangan_jkm'   => (float) ($data['tunjangan_jkm'] ?? 0),
            'potongan_bpjs'   => (float) ($data['potongan_bpjs'] ?? 0),
            'potongan_jht'    => (float) ($data['potongan_jht'] ?? 0),
            'lembur'          => (float) ($data['lembur'] ?? 0),
            'honor'           => (float) ($data['honor'] ?? 0),
            'tgl_gaji_mulai'  => !empty($data['tgl_gaji_mulai']) ? $data['tgl_gaji_mulai'] : date('Y-m-01 00:00:00'),
            'tgl_gaji_sampai' => !empty($data['tgl_gaji_sampai']) ? $data['tgl_gaji_sampai'] : date('Y-m-t 23:59:59'),
            'status_approve'  => isset($data['status_approve']) ? (int)$data['status_approve'] : 0,
        ];

        if ($idGaji) {
            $this->db->table('detail_gaji')->where('id_gaji', $idGaji)->update($record);
            return ['action' => 'update', 'id_gaji' => $idGaji];
        } else {
            $record['tgl_input'] = date('Y-m-d H:i:s');
            $this->db->table('detail_gaji')->insert($record);
            return ['action' => 'insert', 'id_gaji' => $this->db->insertID()];
        }
    }

    /**
     * 5. DELETE PAYROLL RECORD
     */
    public function deletePayrollItem(int $idGaji)
    {
        return $this->db->table('detail_gaji')->where('id_gaji', $idGaji)->delete();
    }

    /**
     * 6. APPROVE PAYROLL BATCH
     */
    public function approvePayroll(array $ids, int $status = 1)
    {
        if (empty($ids)) return 0;
        return $this->db->table('detail_gaji')
            ->whereIn('id_gaji', $ids)
            ->update(['status_approve' => $status]);
    }

    /**
     * 7. REKAPITULASI GAJI PER BAGIAN / UNIT KERJA
     */
    public function getRekapGaji(string $periode, ?string $kdBagian = null)
    {
        $builder = $this->db->table('detail_gaji dg')
            ->select('dg.kd_bagian, b.BAGIAN as nama_bagian,
                      COUNT(dg.id_gaji) as jml_pegawai,
                      SUM(COALESCE(dg.gaji_pokok, 0)) as total_gapok,
                      SUM(COALESCE(dg.tunjangan_bpjs, 0)) as total_tunj_bpjs,
                      SUM(COALESCE(dg.tunjangan_jht, 0)) as total_tunj_jht,
                      SUM(COALESCE(dg.tunjangan_jkk, 0)) as total_tunj_jkk,
                      SUM(COALESCE(dg.tunjangan_jkm, 0)) as total_tunj_jkm,
                      SUM(COALESCE(dg.potongan_bpjs, 0)) as total_pot_bpjs,
                      SUM(COALESCE(dg.potongan_jht, 0)) as total_pot_jht,
                      SUM(COALESCE(dg.lembur, 0)) as total_lembur,
                      SUM(COALESCE(dg.honor, 0)) as total_honor,
                      SUM((COALESCE(dg.gaji_pokok, 0) + COALESCE(dg.lembur, 0) + COALESCE(dg.honor, 0)) - (COALESCE(dg.potongan_bpjs, 0) + COALESCE(dg.potongan_jht, 0))) as total_thp')
            ->join('bagian b', 'dg.kd_bagian = b.KD_BAGIAN', 'left')
            ->like('dg.tgl_gaji_mulai', $periode, 'after')
            ->groupBy('dg.kd_bagian, b.BAGIAN');

        if (!empty($kdBagian)) {
            $builder->where('dg.kd_bagian', $kdBagian);
        }

        $rekapData = $builder->orderBy('b.BAGIAN', 'ASC')->get()->getResultArray();

        // Calculate grand totals
        $grandTotal = [
            'total_pegawai'   => 0,
            'total_gapok'     => 0,
            'total_tunj_bpjs' => 0,
            'total_tunj_jht'  => 0,
            'total_tunj_jkk'  => 0,
            'total_tunj_jkm'  => 0,
            'total_pot_bpjs'  => 0,
            'total_pot_jht'   => 0,
            'total_lembur'    => 0,
            'total_honor'     => 0,
            'total_thp'       => 0,
        ];

        foreach ($rekapData as &$row) {
            $grandTotal['total_pegawai']   += (int) $row['jml_pegawai'];
            $grandTotal['total_gapok']     += (float) $row['total_gapok'];
            $grandTotal['total_tunj_bpjs'] += (float) $row['total_tunj_bpjs'];
            $grandTotal['total_tunj_jht']  += (float) $row['total_tunj_jht'];
            $grandTotal['total_tunj_jkk']  += (float) $row['total_tunj_jkk'];
            $grandTotal['total_tunj_jkm']  += (float) $row['total_tunj_jkm'];
            $grandTotal['total_pot_bpjs']  += (float) $row['total_pot_bpjs'];
            $grandTotal['total_pot_jht']   += (float) $row['total_pot_jht'];
            $grandTotal['total_lembur']    += (float) $row['total_lembur'];
            $grandTotal['total_honor']     += (float) $row['total_honor'];
            $grandTotal['total_thp']       += (float) $row['total_thp'];
        }

        return [
            'periode'     => $periode,
            'rekap'       => $rekapData,
            'grand_total' => $grandTotal
        ];
    }

    /**
     * 8. REKAP POTONGAN ABSENSI & KETERLAMBATAN
     * Match attendance tardiness (THPJK) and early departure (PSW) with tb_potongan brackets
     */
    public function getPotonganAbsensi(string $startDate, string $endDate, ?string $kdBagian = null)
    {
        // 1. Fetch deduction brackets from tb_potongan
        $rules = $this->db->table('tb_potongan')->orderBy('menit_awal', 'ASC')->get()->getResultArray();
        $thpjkRules = array_filter($rules, function($r) { return (int)$r['Jenis_potongan'] === 1; });
        $pswRules   = array_filter($rules, function($r) { return (int)$r['Jenis_potongan'] === 2; });

        // 2. Fetch attendance logs from t_perencanaan_harikerja
        $builder = $this->db->table('t_perencanaan_harikerja tph')
            ->select('p.ID_PEGAWAI, p.NIP, p.NAMA, b.KD_BAGIAN, b.BAGIAN,
                      tph.tanggal_jadwal, s.JAM_MASUK, s.JAM_PULANG, s.TOLERANSI,
                      tph.jam_datang, tph.jam_keluar')
            ->join('pegawai p', 'tph.id_pegawai = p.ID_PEGAWAI', 'inner')
            ->join('bagian b', 'tph.kd_bagian = b.KD_BAGIAN', 'left')
            ->join('standarisasi s', 'tph.kd_standarisasi = s.KD_STANDARISASI', 'left')
            ->where('tph.tanggal_jadwal >=', $startDate)
            ->where('tph.tanggal_jadwal <=', $endDate)
            ->where('tph.jam_datang IS NOT NULL')
            ->where('tph.jam_datang >', '2000-01-01');

        if (!empty($kdBagian)) {
            $builder->where('tph.kd_bagian', $kdBagian);
        }

        $records = $builder->get()->getResultArray();

        // 3. Aggregate per employee
        $pegawaiDeductions = [];

        foreach ($records as $rec) {
            $idPeg = $rec['ID_PEGAWAI'];
            if (!isset($pegawaiDeductions[$idPeg])) {
                $pegawaiDeductions[$idPeg] = [
                    'id_pegawai'       => $idPeg,
                    'nip'              => $rec['NIP'],
                    'nama'             => $rec['NAMA'],
                    'kd_bagian'        => $rec['KD_BAGIAN'],
                    'bagian'           => $rec['BAGIAN'] ?? '-',
                    'frek_terlambat'   => 0,
                    'menit_terlambat'  => 0,
                    'nominal_thpjk'    => 0,
                    'frek_psw'         => 0,
                    'menit_psw'        => 0,
                    'nominal_psw'      => 0,
                    'total_denda'      => 0,
                ];
            }

            // A. Check Late Arrival (THPJK)
            $scanIn = date('H:i:s', strtotime($rec['jam_datang']));
            $scheduledIn = $rec['JAM_MASUK'];
            $tolerance = $rec['TOLERANSI'] ?? '00:00:00';
            $toleratedTime = date('H:i:s', strtotime($scheduledIn) + strtotime($tolerance) - strtotime('00:00:00'));

            if ($scanIn > $toleratedTime && $scheduledIn != '00:00:00') {
                $diffSec = strtotime($scanIn) - strtotime($scheduledIn);
                $menitLate = max(0, (int) round($diffSec / 60));

                $pegawaiDeductions[$idPeg]['frek_terlambat']++;
                $pegawaiDeductions[$idPeg]['menit_terlambat'] += $menitLate;

                // Match with tb_potongan THPJK rules
                foreach ($thpjkRules as $rule) {
                    if ($menitLate >= (float)$rule['menit_awal'] && $menitLate <= (float)$rule['menit_akhir']) {
                        $pegawaiDeductions[$idPeg]['nominal_thpjk'] += (float)$rule['presentase_pot'];
                        break;
                    }
                }
            }

            // B. Check Early Departure (PSW)
            if (!empty($rec['jam_keluar']) && $rec['jam_keluar'] > '2000-01-01') {
                $scanOut = date('H:i:s', strtotime($rec['jam_keluar']));
                $scheduledOut = $rec['JAM_PULANG'];

                if ($scanOut < $scheduledOut && $scheduledOut != '00:00:00') {
                    $diffSecOut = strtotime($scheduledOut) - strtotime($scanOut);
                    $menitEarly = max(0, (int) round($diffSecOut / 60));

                    $pegawaiDeductions[$idPeg]['frek_psw']++;
                    $pegawaiDeductions[$idPeg]['menit_psw'] += $menitEarly;

                    // Match with tb_potongan PSW rules
                    foreach ($pswRules as $rule) {
                        if ($menitEarly >= (float)$rule['menit_awal'] && $menitEarly <= (float)$rule['menit_akhir']) {
                            $pegawaiDeductions[$idPeg]['nominal_psw'] += (float)$rule['presentase_pot'];
                            break;
                        }
                    }
                }
            }
        }

        // Calculate total denda
        $summary = [
            'total_pegawai_terdenda' => 0,
            'total_denda_thpjk'      => 0,
            'total_denda_psw'        => 0,
            'total_seluruh_denda'    => 0,
            'total_frek_terlambat'   => 0
        ];

        foreach ($pegawaiDeductions as &$p) {
            $p['total_denda'] = $p['nominal_thpjk'] + $p['nominal_psw'];
            if ($p['total_denda'] > 0 || $p['frek_terlambat'] > 0) {
                $summary['total_pegawai_terdenda']++;
            }
            $summary['total_denda_thpjk']   += $p['nominal_thpjk'];
            $summary['total_denda_psw']     += $p['nominal_psw'];
            $summary['total_seluruh_denda'] += $p['total_denda'];
            $summary['total_frek_terlambat'] += $p['frek_terlambat'];
        }

        return [
            'periode' => ['start' => $startDate, 'end' => $endDate],
            'rows'    => array_values($pegawaiDeductions),
            'rules'   => array_values($rules),
            'summary' => $summary
        ];
    }

    /**
     * Rekap Potongan Gaji Pegawai (detail per hari)
     * Sumber: t_perencanaan_harikerja + standarisasi + tb_potongan
     * GET /api/absensi/gaji/rekap-potongan-gaji
     */
    public function getRekapPotonganGaji(array $filters = [])
    {
        $tglMulai  = !empty($filters['tgl_mulai']) ? trim((string)$filters['tgl_mulai']) : date('Y-m-01');
        $tglSampai = !empty($filters['tgl_sampai']) ? trim((string)$filters['tgl_sampai']) : date('Y-m-t');
        $kdBagian  = trim((string)($filters['kd_bagian'] ?? ''));
        $idPegawai = trim((string)($filters['id_pegawai'] ?? ''));

        if ($kdBagian === '-' || $kdBagian === 'all') {
            $kdBagian = '';
        }
        if ($idPegawai === '-' || $idPegawai === 'all') {
            $idPegawai = '';
        }

        // Aturan potongan: Jenis_potongan 1 = terlambat (in), 2 = pulang awal (out)
        $rules = $this->db->table('tb_potongan')
            ->orderBy('menit_awal', 'ASC')
            ->get()->getResultArray();

        $inRules  = array_values(array_filter($rules, function ($r) {
            return (int)$r['Jenis_potongan'] === 1;
        }));
        $outRules = array_values(array_filter($rules, function ($r) {
            return (int)$r['Jenis_potongan'] === 2;
        }));

        $builder = $this->db->table('t_perencanaan_harikerja tph')
            ->select('tph.kd_jadwal, tph.tanggal_jadwal, tph.id_pegawai,
                      p.NIP, p.NAMA, b.BAGIAN,
                      s.STANDARISASI, s.PENDEK, s.JAM_MASUK, s.JAM_PULANG, s.TOLERANSI,
                      tph.jam_datang, tph.jam_keluar')
            ->join('pegawai p', 'tph.id_pegawai = p.ID_PEGAWAI', 'inner')
            ->join('bagian b', 'tph.kd_bagian = b.KD_BAGIAN', 'left')
            ->join('standarisasi s', 'tph.kd_standarisasi = s.KD_STANDARISASI', 'left')
            ->where('tph.tanggal_jadwal >=', $tglMulai)
            ->where('tph.tanggal_jadwal <=', $tglSampai)
            ->where('tph.jam_datang IS NOT NULL', null, false)
            ->where('tph.jam_datang >', '2000-01-01');

        if ($kdBagian !== '') {
            $builder->where('tph.kd_bagian', $kdBagian);
        }
        if ($idPegawai !== '') {
            $builder->where('tph.id_pegawai', $idPegawai);
        }

        $records = $builder
            ->orderBy('tph.tanggal_jadwal', 'ASC')
            ->orderBy('p.NAMA', 'ASC')
            ->get()->getResultArray();

        $rows = [];
        $summary = [
            'total_pegawai'      => 0,
            'total_potongan_in'  => 0,
            'total_potongan_out' => 0,
            'total_potongan'     => 0,
        ];
        $pegawaiUnik = [];

        foreach ($records as $r) {
            $tanggal = !empty($r['tanggal_jadwal']) ? date('Y-m-d', strtotime($r['tanggal_jadwal'])) : '';
            $jamDatang = $r['jam_datang'];
            $jamKeluar = (!empty($r['jam_keluar']) && $r['jam_keluar'] > '2000-01-01') ? $r['jam_keluar'] : null;

            $jamMasukJadwal  = !empty($r['JAM_MASUK']) ? $r['JAM_MASUK'] : '00:00:00';
            $jamPulangJadwal = !empty($r['JAM_PULANG']) ? $r['JAM_PULANG'] : '00:00:00';

            $schedIn  = $tanggal . ' ' . $jamMasukJadwal;
            $schedOut = $tanggal . ' ' . $jamPulangJadwal;
            // Shift malam: jam pulang berada di hari berikutnya
            if (strtotime($schedOut) !== false && strtotime($schedIn) !== false
                && strtotime($schedOut) <= strtotime($schedIn)) {
                $schedOut = date('Y-m-d H:i:s', strtotime($schedOut . ' +1 day'));
            }

            $tolerance    = $r['TOLERANSI'] ?? '00:00:00';
            $toleranceSec = strtotime('1970-01-01 ' . $tolerance) - strtotime('1970-01-01 00:00:00');
            if ($toleranceSec < 0) {
                $toleranceSec = 0;
            }

            // Potongan In (terlambat)
            $lateSec = (strtotime($jamDatang) !== false && strtotime($schedIn) !== false)
                ? strtotime($jamDatang) - strtotime($schedIn)
                : 0;
            $lateMin = 0;
            $potIn   = 0;
            if ($jamMasukJadwal !== '00:00:00' && $lateSec > $toleranceSec) {
                $lateMin = max(0, (int)round($lateSec / 60));
                $potIn   = $this->matchPotonganRule($inRules, $lateMin);
            }

            // Potongan Out (pulang lebih awal)
            $earlyMin = 0;
            $potOut   = 0;
            $durasiSec = 0;

            if ($jamKeluar !== null) {
                $durasiSec = strtotime($jamKeluar) !== false && strtotime($jamDatang) !== false
                    ? max(0, strtotime($jamKeluar) - strtotime($jamDatang))
                    : 0;
                $earlySec  = (strtotime($schedOut) !== false) ? strtotime($schedOut) - strtotime($jamKeluar) : 0;
                if ($jamPulangJadwal !== '00:00:00' && $earlySec > 0) {
                    $earlyMin = max(0, (int)round($earlySec / 60));
                    $potOut   = $this->matchPotonganRule($outRules, $earlyMin);
                }
            }

            $totalPot = $potIn + $potOut;

            $namaShift = !empty($r['STANDARISASI'])
                ? $r['STANDARISASI']
                : (!empty($r['PENDEK']) ? $r['PENDEK'] : '-');

            $pegawaiUnik[$r['id_pegawai']] = true;
            $summary['total_potongan_in']  += $potIn;
            $summary['total_potongan_out'] += $potOut;
            $summary['total_potongan']     += $totalPot;

            $rows[] = [
                'kd_jadwal'         => $r['kd_jadwal'],
                'tanggal'           => $tanggal,
                'id_pegawai'        => $r['id_pegawai'],
                'nip'               => $r['NIP'] ?? '-',
                'nama'              => $r['NAMA'] ?? '-',
                'bagian'            => $r['BAGIAN'] ?? '-',
                'shift'             => $namaShift,
                'jadwal_masuk'      => $jamMasukJadwal,
                'jadwal_pulang'     => $jamPulangJadwal,
                'jam_masuk'         => !empty($jamDatang) ? date('H:i:s', strtotime($jamDatang)) : '-',
                'jam_pulang'        => $jamKeluar !== null ? date('H:i:s', strtotime($jamKeluar)) : '-',
                'durasi_detik'      => $durasiSec,
                'jumlah_jam_absen'  => $jamKeluar !== null ? $this->formatDurasiAbsen($durasiSec) : '-',
                'menit_terlambat'   => $lateMin,
                'menit_pulang_awal' => $earlyMin,
                'potongan_in'       => $potIn,
                'potongan_out'      => $potOut,
                'total_potongan'    => $totalPot,
            ];
        }

        $summary['total_pegawai'] = count($pegawaiUnik);

        return [
            'periode' => ['start' => $tglMulai, 'end' => $tglSampai],
            'rows'    => $rows,
            'summary' => $summary,
        ];
    }

    private function matchPotonganRule(array $rules, int $menit)
    {
        foreach ($rules as $rule) {
            if ($menit >= (float)$rule['menit_awal'] && $menit <= (float)$rule['menit_akhir']) {
                return (float)$rule['presentase_pot'];
            }
        }
        return 0;
    }

    private function formatDurasiAbsen(int $detik)
    {
        if ($detik <= 0) {
            return '00:00:00';
        }
        $jam   = (int) floor($detik / 3600);
        $menit = (int) floor(($detik % 3600) / 60);
        $sisa  = (int) ($detik % 60);
        return sprintf('%02d:%02d:%02d', $jam, $menit, $sisa);
    }

    /**
     * 9. MASTER TARIF & KOMPONEN
     */
    public function getMasterTarif()
    {
        // Gaji Pokok per Jabatan
        $gajiList = $this->db->table('tb_gaji tg')
            ->select('tg.*, j.JABATAN as nama_jabatan')
            ->join('jabatan j', 'tg.kd_jabatan = j.KD_JABATAN', 'left')
            ->orderBy('j.JABATAN', 'ASC')
            ->get()->getResultArray();

        // UMK per Jabatan
        $umkList = $this->db->table('tb_umk tu')
            ->select('tu.*, j.JABATAN as nama_jabatan')
            ->join('jabatan j', 'tu.kd_jabatan = j.KD_JABATAN', 'left')
            ->orderBy('tu.tahun_umk', 'DESC')
            ->orderBy('j.JABATAN', 'ASC')
            ->get()->getResultArray();

        // Potongan Keterlambatan
        $potonganList = $this->db->table('tb_potongan')
            ->orderBy('Jenis_potongan', 'ASC')
            ->orderBy('menit_awal', 'ASC')
            ->get()->getResultArray();

        return [
            'gaji'     => $gajiList,
            'umk'      => $umkList,
            'potongan' => $potonganList
        ];
    }

    public function saveMasterTarifGaji(array $data)
    {
        $idGaji = !empty($data['id_gaji']) ? (int)$data['id_gaji'] : null;
        $record = [
            'kd_jabatan' => $data['kd_jabatan'],
            'gaji_pokok' => (int)$data['gaji_pokok']
        ];

        if ($idGaji) {
            $this->db->table('tb_gaji')->where('id_gaji', $idGaji)->update($record);
            return ['action' => 'update', 'id_gaji' => $idGaji];
        } else {
            // Check if already exists for this kd_jabatan
            $exist = $this->db->table('tb_gaji')->where('kd_jabatan', $data['kd_jabatan'])->get()->getRowArray();
            if ($exist) {
                $this->db->table('tb_gaji')->where('id_gaji', $exist['id_gaji'])->update($record);
                return ['action' => 'update', 'id_gaji' => $exist['id_gaji']];
            } else {
                $this->db->table('tb_gaji')->insert($record);
                return ['action' => 'insert', 'id_gaji' => $this->db->insertID()];
            }
        }
    }

    public function saveMasterTarifUmk(array $data)
    {
        $idUmk = !empty($data['id_umk']) ? (int)$data['id_umk'] : null;
        $record = [
            'kd_jabatan' => $data['kd_jabatan'],
            'tahun_umk'  => (float)$data['tahun_umk'],
            'umk'        => (float)$data['umk']
        ];

        if ($idUmk) {
            $this->db->table('tb_umk')->where('id_umk', $idUmk)->update($record);
            return ['action' => 'update', 'id_umk' => $idUmk];
        } else {
            $exist = $this->db->table('tb_umk')
                ->where('kd_jabatan', $data['kd_jabatan'])
                ->where('tahun_umk', (float)$data['tahun_umk'])
                ->get()->getRowArray();
            if ($exist) {
                $this->db->table('tb_umk')->where('id_umk', $exist['id_umk'])->update($record);
                return ['action' => 'update', 'id_umk' => $exist['id_umk']];
            } else {
                $this->db->table('tb_umk')->insert($record);
                return ['action' => 'insert', 'id_umk' => $this->db->insertID()];
            }
        }
    }

    public function saveMasterPotongan(array $data)
    {
        $idPotongan = !empty($data['id_potongan']) ? (int)$data['id_potongan'] : null;
        $record = [
            'menit_awal'     => (float)$data['menit_awal'],
            'menit_akhir'    => (float)$data['menit_akhir'],
            'Jenis_potongan' => (int)$data['Jenis_potongan'],
            'keterangan'     => $data['keterangan'] ?? '',
            'presentase_pot' => (float)$data['presentase_pot']
        ];

        if ($idPotongan) {
            $this->db->table('tb_potongan')->where('id_potongan', $idPotongan)->update($record);
            return ['action' => 'update', 'id_potongan' => $idPotongan];
        } else {
            $this->db->table('tb_potongan')->insert($record);
            return ['action' => 'insert', 'id_potongan' => $this->db->insertID()];
        }
    }

    public function deleteMasterPotongan(int $idPotongan)
    {
        return $this->db->table('tb_potongan')->where('id_potongan', $idPotongan)->delete();
    }

    /**
     * REKAP GAJI PEGAWAI (13 Kolom sesuai c_rekap_gaji_pegawai / v_rekap_gaji_pegawai)
     * Mengambil data dari detail_gaji + pegawai + bagian + detail_penempatan_pegawai
     */
    public function getRekapGajiPegawai(array $filters = [])
    {
        $kdBagian  = isset($filters['kd_bagian']) ? trim((string)$filters['kd_bagian']) : '';
        $idPegawai = isset($filters['id_pegawai']) ? trim((string)$filters['id_pegawai']) : '';
        $tglMulai  = isset($filters['tgl_mulai']) ? trim((string)$filters['tgl_mulai']) : '';
        $tglSampai = isset($filters['tgl_sampai']) ? trim((string)$filters['tgl_sampai']) : '';

        if ($kdBagian === '-' || $kdBagian === 'all') {
            $kdBagian = '';
        }
        if ($idPegawai === '-' || $idPegawai === 'all') {
            $idPegawai = '';
        }

        $baseSql = "
            SELECT
                dg.id_gaji,
                dg.id_pegawai,
                pg.NAMA AS nama,
                pg.NIP AS nip,
                pg.NOMOR_REKENING AS nomor_rekening,
                pg.NAMA_BANK AS nama_bank,
                pg.TANGGAL_MASUK AS tanggal_masuk,
                dp.TANGGAL_SK_PENGANGKATAN AS tanggal_sk_pengangkatan,
                dp.TANGGAL_MULAI AS tanggal_mulai_penempatan,
                COALESCE(NULLIF(NULLIF(dg.kd_bagian, ''), 'null'), dp.KD_BAGIAN) AS kd_bagian,
                b.BAGIAN AS nama_bagian,
                COALESCE(dg.gaji_pokok, 0) AS gaji_pokok,
                COALESCE(dg.tunjangan_bpjs, 0) AS bpjs,
                COALESCE(dg.tunjangan_jht, 0) AS jht,
                COALESCE(dg.tunjangan_jkk, 0) AS jkk,
                COALESCE(dg.tunjangan_jkm, 0) AS jkm,
                COALESCE(dg.potongan_bpjs, 0) AS potongan_bpjs,
                COALESCE(dg.potongan_jht, 0) AS potongan_jht,
                (COALESCE(dg.gaji_pokok, 0) - COALESCE(dg.potongan_bpjs, 0) - COALESCE(dg.potongan_jht, 0)) AS gaji_kirim,
                dg.tgl_gaji_mulai,
                dg.tgl_gaji_sampai
            FROM detail_gaji dg
            INNER JOIN pegawai pg ON dg.id_pegawai = pg.ID_PEGAWAI
            LEFT JOIN (
                SELECT * FROM detail_penempatan_pegawai
                WHERE KD_PENEMPATAN IN (
                    SELECT MAX(KD_PENEMPATAN) FROM detail_penempatan_pegawai GROUP BY ID_PEGAWAI
                )
            ) dp ON pg.ID_PEGAWAI = dp.ID_PEGAWAI
            LEFT JOIN bagian b ON COALESCE(NULLIF(NULLIF(dg.kd_bagian, ''), 'null'), dp.KD_BAGIAN) = b.KD_BAGIAN
            WHERE 1=1
        ";

        $whereSql = "";
        $params = [];

        if ($kdBagian !== '') {
            $whereSql .= " AND (dg.kd_bagian = ? OR dp.KD_BAGIAN = ?)";
            $params[] = $kdBagian;
            $params[] = $kdBagian;
        }

        if ($idPegawai !== '') {
            $whereSql .= " AND dg.id_pegawai = ?";
            $params[] = $idPegawai;
        }

        $rows = [];
        if ($tglMulai !== '' && $tglSampai !== '') {
            $dateWhere = " AND DATE(dg.tgl_gaji_sampai) >= ? AND DATE(dg.tgl_gaji_mulai) <= ?";
            $dateParams = array_merge($params, [$tglMulai, $tglSampai]);
            $rows = $this->db->query($baseSql . $whereSql . $dateWhere . " ORDER BY pg.NAMA ASC", $dateParams)->getResultArray();
        }

        // Sesuai c_rekap_gaji_pegawai.php: jika data detail_gaji tidak terfilter tanggal (misal periode di DB historis),
        // tetap tampilkan berdasarkan filter bagian & pegawai
        if (empty($rows)) {
            $rows = $this->db->query($baseSql . $whereSql . " ORDER BY pg.NAMA ASC", $params)->getResultArray();
        }

        $summary = [
            'total_pegawai'       => 0,
            'total_gaji_pokok'    => 0,
            'total_bpjs'          => 0,
            'total_jht'           => 0,
            'total_jkk'           => 0,
            'total_jkm'           => 0,
            'total_potongan_bpjs' => 0,
            'total_potongan_jht'  => 0,
            'total_gaji_kirim'    => 0,
        ];

        $resultRows = [];
        $now = new \DateTime();

        foreach ($rows as $r) {
            // Hitung masa kerja (Tahun & Bulan) dari tanggal masuk/pengangkatan atau default sesuai v_rekap_gaji_pegawai.php (5 thn, 1 bln)
            $mkTahun = 5;
            $mkBulan = 1;
            $tglAcuan = null;
            foreach (['tanggal_masuk', 'tanggal_sk_pengangkatan', 'tanggal_mulai_penempatan'] as $field) {
                if (!empty($r[$field]) && $r[$field] !== '0000-00-00' && strpos($r[$field], '1970') === false) {
                    $tglAcuan = $r[$field];
                    break;
                }
            }
            if ($tglAcuan) {
                try {
                    $dtStart = new \DateTime($tglAcuan);
                    if ($dtStart <= $now) {
                        $diff = $now->diff($dtStart);
                        $mkTahun = (int)$diff->y;
                        $mkBulan = (int)$diff->m;
                    }
                } catch (\Throwable $e) {
                    // keep default
                }
            }

            $gajiPokok    = (float)($r['gaji_pokok'] ?? 0);
            $bpjs         = (float)($r['bpjs'] ?? 0);
            $jht          = (float)($r['jht'] ?? 0);
            $jkk          = (float)($r['jkk'] ?? 0);
            $jkm          = (float)($r['jkm'] ?? 0);
            $potBpjs      = (float)($r['potongan_bpjs'] ?? 0);
            $potJht       = (float)($r['potongan_jht'] ?? 0);
            $gajiKirim    = (float)($r['gaji_kirim'] ?? ($gajiPokok - $potBpjs - $potJht));

            $summary['total_pegawai']++;
            $summary['total_gaji_pokok']    += $gajiPokok;
            $summary['total_bpjs']          += $bpjs;
            $summary['total_jht']           += $jht;
            $summary['total_jkk']           += $jkk;
            $summary['total_jkm']           += $jkm;
            $summary['total_potongan_bpjs'] += $potBpjs;
            $summary['total_potongan_jht']  += $potJht;
            $summary['total_gaji_kirim']    += $gajiKirim;

            $resultRows[] = [
                'id_gaji'           => $r['id_gaji'],
                'id_pegawai'        => $r['id_pegawai'],
                'nama'              => $r['nama'] ?? '-',
                'nip'               => $r['nip'] ?? '-',
                'nomor_rekening'    => $r['nomor_rekening'] ?? '',
                'nama_bank'         => $r['nama_bank'] ?? '',
                'kd_bagian'         => $r['kd_bagian'] ?? '',
                'nama_bagian'       => $r['nama_bagian'] ?? '-',
                'masa_kerja_tahun'  => $mkTahun,
                'masa_kerja_bulan'  => $mkBulan,
                'gaji_pokok'        => $gajiPokok,
                'bpjs'              => $bpjs,
                'jht'               => $jht,
                'jkk'               => $jkk,
                'jkm'               => $jkm,
                'potongan_bpjs'     => $potBpjs,
                'potongan_jht'      => $potJht,
                'gaji_kirim'        => $gajiKirim,
                'tgl_gaji_mulai'    => $r['tgl_gaji_mulai'] ?? null,
                'tgl_gaji_sampai'   => $r['tgl_gaji_sampai'] ?? null,
            ];
        }

        return [
            'rows'    => $resultRows,
            'summary' => $summary,
        ];
    }

    /**
     * Normalize koefisien string to clean canonical decimal representation
     */
    private function normalizeKoefisienString($value): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return '0';
        }
        if (strpos($raw, '.') === false && substr_count($raw, ',') === 1) {
            $raw = str_replace(',', '.', $raw);
        }
        if (!is_numeric($raw) || !is_finite((float) $raw)) {
            return '0';
        }
        $formatted = rtrim(rtrim(sprintf('%.6F', (float) $raw), '0'), '.');
        return $formatted === '' || $formatted === '-0' ? '0' : $formatted;
    }

    /**
     * 5. KOEFISIEN DASAR GAJI (Disimpan pada map_konfig scope PAYROLL_KOEFISIEN_DASAR_GAJI)
     */
    public function getKoefisienDasarGajiList(string $search = ''): array
    {
        $builder = $this->db->table('map_konfig')
            ->select('no, f1, nama, f2, status')
            ->where('bagian', self::KOEF_DASAR_GAJI_KEY);

        $search = trim($search);
        if ($search !== '') {
            $builder->groupStart()
                ->like('f1', $search)
                ->orLike('nama', $search)
                ->orLike('f2', $search)
                ->groupEnd();
        }

        $rows = $builder->orderBy('no', 'ASC')->get()->getResultArray();
        $result = [];
        foreach ($rows as $r) {
            $koefRaw = $this->normalizeKoefisienString($r['f2'] ?? '0');
            $result[] = [
                'id'            => (int) ($r['no'] ?? 0),
                'kode'          => (string) ($r['f1'] ?? ''),
                'dasar_gaji'    => (string) ($r['nama'] ?? ''),
                'koefisien'     => (float) $koefRaw,
                'koefisien_raw' => $koefRaw,
            ];
        }
        return $result;
    }

    public function saveKoefisienDasarGaji(array $data): ?array
    {
        $id = (int) ($data['id'] ?? 0);
        $dasarGaji = trim((string) ($data['dasar_gaji'] ?? ''));
        $koefStr = $this->normalizeKoefisienString($data['koefisien'] ?? '0');

        if ($id > 0) {
            $existing = $this->db->table('map_konfig')
                ->where('no', $id)
                ->where('bagian', self::KOEF_DASAR_GAJI_KEY)
                ->get()
                ->getRowArray();

            if (!$existing) {
                return null;
            }

            $this->db->table('map_konfig')
                ->where('no', $id)
                ->where('bagian', self::KOEF_DASAR_GAJI_KEY)
                ->update([
                    'nama'   => $dasarGaji,
                    'f2'     => $koefStr,
                    'status' => '1',
                ]);

            return [
                'id'            => $id,
                'kode'          => (string) ($existing['f1'] ?? ''),
                'dasar_gaji'    => $dasarGaji,
                'koefisien'     => (float) $koefStr,
                'koefisien_raw' => $koefStr,
            ];
        }

        $this->db->transBegin();
        try {
            $maxRow = $this->db->table('map_konfig')
                ->selectMax('no', 'max_no')
                ->get()
                ->getRowArray();
            $nextNo = (int) ($maxRow['max_no'] ?? 0) + 1;

            $existingCodes = $this->db->table('map_konfig')
                ->select('f1')
                ->where('bagian', self::KOEF_DASAR_GAJI_KEY)
                ->get()
                ->getResultArray();

            $maxSeq = 0;
            foreach ($existingCodes as $c) {
                if (preg_match('/^KDG(\d+)$/i', trim((string) ($c['f1'] ?? '')), $m)) {
                    $seq = (int) $m[1];
                    if ($seq > $maxSeq) {
                        $maxSeq = $seq;
                    }
                }
            }
            $nextKode = 'KDG' . str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);

            $this->db->table('map_konfig')->insert([
                'no'     => $nextNo,
                'bagian' => self::KOEF_DASAR_GAJI_KEY,
                'nama'   => $dasarGaji,
                'f1'     => $nextKode,
                'f2'     => $koefStr,
                'status' => '1',
            ]);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new \RuntimeException('Gagal menyimpan koefisien dasar gaji');
            }

            $this->db->transCommit();

            return [
                'id'            => $nextNo,
                'kode'          => $nextKode,
                'dasar_gaji'    => $dasarGaji,
                'koefisien'     => (float) $koefStr,
                'koefisien_raw' => $koefStr,
            ];
        } catch (\Throwable $e) {
            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
            }
            throw $e;
        }
    }

    public function deleteKoefisienDasarGaji(int $id): bool
    {
        $this->db->table('map_konfig')
            ->where('no', $id)
            ->where('bagian', self::KOEF_DASAR_GAJI_KEY)
            ->delete();

        return $this->db->affectedRows() > 0;
    }

    /**
     * 6. KENAIKAN MASA KERJA GOLONGAN GAJI (Disimpan pada map_konfig scope PAYROLL_KENAIKAN_GOLONGAN)
     */
    public function getKenaikanGolonganMaster(): array
    {
        $golongan = $this->db->table('golongan')
            ->select('KD_GOLONGAN, GOLONGAN')
            ->orderBy('KD_GOLONGAN', 'ASC')
            ->get()
            ->getResultArray();

        $pendidikan = $this->db->table('jenjang_pendidikan')
            ->select('KD_JENJANG, JENJANG_PENDIDIKAN')
            ->orderBy('KD_JENJANG', 'ASC')
            ->get()
            ->getResultArray();

        $mkg = [];
        for ($i = 0; $i <= 33; $i++) {
            $mkg[] = [
                'value' => (string) $i,
                'label' => $i . ' Tahun',
            ];
        }

        return [
            'golongan'   => $golongan,
            'pendidikan' => $pendidikan,
            'mkg'        => $mkg,
        ];
    }

    private function fetchKenaikanGolonganRows(?int $id = null, string $search = ''): array
    {
        $builder = $this->db->table('map_konfig mk')
            ->select(
                'mk.no, mk.f1, mk.f2, mk.f3, mk.f4, mk.nama, '
                . 'g.GOLONGAN AS nama_golongan, '
                . 'jp.JENJANG_PENDIDIKAN AS nama_pendidikan',
                false
            )
            ->join('golongan g', 'CAST(g.KD_GOLONGAN AS CHAR) = mk.f2', 'left', false)
            ->join('jenjang_pendidikan jp', 'CAST(jp.KD_JENJANG AS CHAR) = mk.f3', 'left', false)
            ->where('mk.bagian', self::KENAIKAN_GOLONGAN_KEY);

        if ($id !== null && $id > 0) {
            $builder->where('mk.no', $id);
        }

        $search = trim($search);
        if ($search !== '') {
            $builder->groupStart()
                ->like('mk.f1', $search)
                ->orLike('g.GOLONGAN', $search)
                ->orLike('jp.JENJANG_PENDIDIKAN', $search)
                ->orLike('mk.f4', $search)
                ->orLike('mk.nama', $search)
                ->groupEnd();
        }

        $rows = $builder->orderBy('mk.no', 'ASC')->get()->getResultArray();
        $result = [];
        foreach ($rows as $r) {
            $nilaiRaw = $this->normalizeKoefisienString($r['nama'] ?? '0');
            $mkgVal = trim((string) ($r['f4'] ?? '0'));
            if ($mkgVal === '') {
                $mkgVal = '0';
            }
            $result[] = [
                'id'              => (int) ($r['no'] ?? 0),
                'kode'            => (string) ($r['f1'] ?? ''),
                'kd_golongan'     => (string) ($r['f2'] ?? ''),
                'nama_golongan'   => (string) ($r['nama_golongan'] ?? $r['f2'] ?? '-'),
                'kd_pendidikan'   => (string) ($r['f3'] ?? ''),
                'nama_pendidikan' => (string) ($r['nama_pendidikan'] ?? $r['f3'] ?? '-'),
                'mkg'             => $mkgVal,
                'mkg_label'       => $mkgVal . ' Tahun',
                'nilai'           => (float) $nilaiRaw,
                'nilai_raw'       => $nilaiRaw,
            ];
        }

        return $result;
    }

    public function getKenaikanGolonganList(string $search = ''): array
    {
        return $this->fetchKenaikanGolonganRows(null, $search);
    }

    public function saveKenaikanGolongan(array $data): ?array
    {
        $id = (int) ($data['id'] ?? 0);
        $kdGolongan = trim((string) ($data['kd_golongan'] ?? ''));
        $kdPendidikan = trim((string) ($data['kd_pendidikan'] ?? ''));
        $mkg = trim((string) ($data['mkg'] ?? ''));
        $nilaiStr = $this->normalizeKoefisienString($data['nilai'] ?? '0');

        if ($id > 0) {
            $existing = $this->db->table('map_konfig')
                ->where('no', $id)
                ->where('bagian', self::KENAIKAN_GOLONGAN_KEY)
                ->get()
                ->getRowArray();

            if (!$existing) {
                return null;
            }

            $this->db->table('map_konfig')
                ->where('no', $id)
                ->where('bagian', self::KENAIKAN_GOLONGAN_KEY)
                ->update([
                    'nama'   => $nilaiStr,
                    'f2'     => $kdGolongan,
                    'f3'     => $kdPendidikan,
                    'f4'     => $mkg,
                    'status' => '1',
                ]);

            $rows = $this->fetchKenaikanGolonganRows($id);
            return $rows[0] ?? null;
        }

        $this->db->transBegin();
        try {
            $maxRow = $this->db->table('map_konfig')
                ->selectMax('no', 'max_no')
                ->get()
                ->getRowArray();
            $nextNo = (int) ($maxRow['max_no'] ?? 0) + 1;

            $existingCodes = $this->db->table('map_konfig')
                ->select('f1')
                ->where('bagian', self::KENAIKAN_GOLONGAN_KEY)
                ->get()
                ->getResultArray();

            $maxSeq = 0;
            foreach ($existingCodes as $c) {
                if (preg_match('/^KMG(\d+)$/i', trim((string) ($c['f1'] ?? '')), $m)) {
                    $seq = (int) $m[1];
                    if ($seq > $maxSeq) {
                        $maxSeq = $seq;
                    }
                }
            }
            $nextKode = 'KMG' . str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);

            $this->db->table('map_konfig')->insert([
                'no'     => $nextNo,
                'bagian' => self::KENAIKAN_GOLONGAN_KEY,
                'nama'   => $nilaiStr,
                'f1'     => $nextKode,
                'f2'     => $kdGolongan,
                'f3'     => $kdPendidikan,
                'f4'     => $mkg,
                'status' => '1',
            ]);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new \RuntimeException('Gagal menyimpan kenaikan masa kerja golongan gaji');
            }

            $this->db->transCommit();

            $rows = $this->fetchKenaikanGolonganRows($nextNo);
            return $rows[0] ?? [
                'id'            => $nextNo,
                'kode'          => $nextKode,
                'kd_golongan'   => $kdGolongan,
                'kd_pendidikan' => $kdPendidikan,
                'mkg'           => $mkg,
                'mkg_label'     => $mkg . ' Tahun',
                'nilai'         => (float) $nilaiStr,
                'nilai_raw'     => $nilaiStr,
            ];
        } catch (\Throwable $e) {
            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
            }
            throw $e;
        }
    }

    public function deleteKenaikanGolongan(int $id): bool
    {
        $this->db->table('map_konfig')
            ->where('no', $id)
            ->where('bagian', self::KENAIKAN_GOLONGAN_KEY)
            ->delete();

        return $this->db->affectedRows() > 0;
    }
}
