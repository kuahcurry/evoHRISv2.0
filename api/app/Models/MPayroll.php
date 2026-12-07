<?php

namespace App\Models;

use CodeIgniter\Model;

class MPayroll extends Model
{
    private const KOEF_DASAR_GAJI_KEY = 'PAYROLL_KOEFISIEN_DASAR_GAJI';
    private const KENAIKAN_GOLONGAN_KEY = 'PAYROLL_KENAIKAN_GOLONGAN';
    private const POTONGAN_GAJI_KEY = 'PAYROLL_POTONGAN_GAJI';
    private const TUNJANGAN_GAJI_KEY = 'PAYROLL_TUNJANGAN_GAJI';
    private const REMUNERASI_INDEX_KEY = 'PAYROLL_REMUNERASI_INDEX';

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
            ->where('STATUS_AKTIF', '1')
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
            ->orderBy('KD_JABATAN', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Get Pegawai list
     */
    public function getPegawaiList(?string $kdBagian = null)
    {
        $resolvedBagian = "COALESCE(NULLIF(NULLIF(dp.KD_BAGIAN, ''), '0'), NULLIF(NULLIF(jp.kd_bagian, ''), '0'), NULLIF(NULLIF(NULLIF(dg_map.kd_bagian, ''), 'null'), '0'))";
        $resolvedJabatan = "COALESCE(NULLIF(NULLIF(dp.KD_JABATAN, ''), '0'), NULLIF(NULLIF(NULLIF(dg_map.kd_jabatan, ''), 'null'), '0'))";

        $fromJoins = "
            FROM pegawai p
            LEFT JOIN (
                SELECT dp1.ID_PEGAWAI, dp1.KD_BAGIAN, dp1.KD_JABATAN
                FROM detail_penempatan_pegawai dp1
                INNER JOIN (
                    SELECT ID_PEGAWAI, MAX(KD_PENEMPATAN) AS max_kp
                    FROM detail_penempatan_pegawai
                    GROUP BY ID_PEGAWAI
                ) dp2 ON dp1.ID_PEGAWAI = dp2.ID_PEGAWAI AND dp1.KD_PENEMPATAN = dp2.max_kp
            ) dp ON p.ID_PEGAWAI = dp.ID_PEGAWAI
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
            ) jp ON p.ID_PEGAWAI = jp.id_pegawai
            LEFT JOIN (
                SELECT dg1.id_pegawai, dg1.kd_bagian, dg1.kd_jabatan
                FROM detail_gaji dg1
                INNER JOIN (
                    SELECT id_pegawai, MAX(id_gaji) AS max_id_gaji
                    FROM detail_gaji
                    GROUP BY id_pegawai
                ) dg2 ON dg1.id_gaji = dg2.max_id_gaji
            ) dg_map ON p.ID_PEGAWAI = dg_map.id_pegawai
            LEFT JOIN bagian b ON {$resolvedBagian} = b.KD_BAGIAN
            LEFT JOIN jabatan j ON {$resolvedJabatan} = j.KD_JABATAN
            WHERE p.status_aktif = 1
        ";

        $baseSql = "
            SELECT p.ID_PEGAWAI, p.NIP, p.NAMA,
                   {$resolvedBagian} AS KD_BAGIAN,
                   {$resolvedJabatan} AS KD_JABATAN,
                   b.BAGIAN, j.JABATAN,
                   0 AS is_fallback
            {$fromJoins}
        ";

        if (!empty($kdBagian) && $kdBagian !== '-' && $kdBagian !== 'all') {
            $filteredSql = $baseSql . " AND {$resolvedBagian} = ? ORDER BY p.NAMA ASC";
            $rows = $this->db->query($filteredSql, [$kdBagian])->getResultArray();

            if (empty($rows)) {
                $fallbackSql = "
                    SELECT p.ID_PEGAWAI, p.NIP, p.NAMA,
                           {$resolvedBagian} AS KD_BAGIAN,
                           {$resolvedJabatan} AS KD_JABATAN,
                           b.BAGIAN, j.JABATAN,
                           1 AS is_fallback
                    {$fromJoins}
                    ORDER BY p.NAMA ASC
                ";
                $rows = $this->db->query($fallbackSql)->getResultArray();
            }

            return $rows;
        }

        return $this->db->query($baseSql . " ORDER BY p.NAMA ASC")->getResultArray();
    }

    /**
     * 1. GET PAYROLL LIST with filters, pagination, and KPI totals
     */
    public function getPayrollList(array $filters = [], int $limit = 50, int $offset = 0)
    {
        $baseBuilder = $this->db->table('detail_gaji dg')
            ->join('pegawai p', 'dg.id_pegawai = p.ID_PEGAWAI', 'left')
            ->join('bagian b', 'dg.kd_bagian = b.KD_BAGIAN', 'left')
            ->join('jabatan j', 'dg.kd_jabatan = j.KD_JABATAN', 'left');

        if (!empty($filters['kd_bagian']) && $filters['kd_bagian'] !== 'all' && $filters['kd_bagian'] !== '-') {
            $baseBuilder->where('dg.kd_bagian', $filters['kd_bagian']);
        }
        if (!empty($filters['id_pegawai']) && $filters['id_pegawai'] !== 'all' && $filters['id_pegawai'] !== '-') {
            $baseBuilder->where('dg.id_pegawai', $filters['id_pegawai']);
        }
        if (isset($filters['status_approve']) && $filters['status_approve'] !== '' && $filters['status_approve'] !== 'all') {
            $baseBuilder->where('dg.status_approve', (int)$filters['status_approve']);
        }
        if (!empty($filters['periode']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $filters['periode'])) {
            $pStart = $filters['periode'] . '-01 00:00:00';
            $pEnd = date('Y-m-t', strtotime($filters['periode'] . '-01')) . ' 23:59:59';
            $baseBuilder->where('dg.tgl_gaji_mulai >=', $pStart)
                ->where('dg.tgl_gaji_mulai <=', $pEnd);
        } else {
            if (!empty($filters['tgl_mulai'])) {
                $baseBuilder->where('dg.tgl_gaji_mulai >=', $filters['tgl_mulai'] . ' 00:00:00');
            }
            if (!empty($filters['tgl_sampai'])) {
                $baseBuilder->where('dg.tgl_gaji_mulai <=', $filters['tgl_sampai'] . ' 23:59:59');
            }
        }
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $baseBuilder->groupStart()
                ->like('p.NAMA', $search)
                ->orLike('p.NIP', $search)
                ->orLike('b.BAGIAN', $search)
                ->orLike('j.JABATAN', $search)
                ->groupEnd();
        }

        $totalBuilder = clone $baseBuilder;
        $totalCount = $totalBuilder->countAllResults();

        $aggBuilder = clone $baseBuilder;
        $aggRow = $aggBuilder->select('
            COUNT(dg.id_gaji) as total_pegawai,
            SUM(COALESCE(dg.gaji_pokok, 0)) as sum_gapok,
            SUM(COALESCE(dg.tunjangan_bpjs, 0) + COALESCE(dg.tunjangan_jht, 0) + COALESCE(dg.tunjangan_jkk, 0) + COALESCE(dg.tunjangan_jkm, 0)) as sum_tunjangan,
            SUM(COALESCE(dg.potongan_bpjs, 0) + COALESCE(dg.potongan_jht, 0)) as sum_potongan,
            SUM((COALESCE(dg.gaji_pokok, 0) + COALESCE(dg.lembur, 0) + COALESCE(dg.honor, 0)) - (COALESCE(dg.potongan_bpjs, 0) + COALESCE(dg.potongan_jht, 0))) as sum_gaji_bersih,
            SUM(CASE WHEN dg.status_approve = 1 THEN 1 ELSE 0 END) as total_approved
        ')->get()->getRowArray();

        $listBuilder = clone $baseBuilder;
        $rows = $listBuilder->select('dg.*, p.NAMA as nama_pegawai, p.NIP, b.BAGIAN as nama_bagian, j.JABATAN as nama_jabatan,
                      (COALESCE(dg.gaji_pokok, 0) + COALESCE(dg.tunjangan_bpjs, 0) + COALESCE(dg.tunjangan_jht, 0) + COALESCE(dg.tunjangan_jkk, 0) + COALESCE(dg.tunjangan_jkm, 0) + COALESCE(dg.lembur, 0) + COALESCE(dg.honor, 0)) as total_bruto,
                      (COALESCE(dg.potongan_bpjs, 0) + COALESCE(dg.potongan_jht, 0)) as total_potongan,
                      ((COALESCE(dg.gaji_pokok, 0) + COALESCE(dg.lembur, 0) + COALESCE(dg.honor, 0)) - (COALESCE(dg.potongan_bpjs, 0) + COALESCE(dg.potongan_jht, 0))) as gaji_bersih')
            ->orderBy('dg.tgl_input', 'DESC')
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
        $ts = strtotime($periode . '-01');
        $tglGajiMulai = date('Y-m-01', $ts);
        $tglGajiSampai = date('Y-m-t', $ts);
        $tahun = date('Y', $ts);
        $pStart = $tglGajiMulai . ' 00:00:00';
        $pEnd = $tglGajiSampai . ' 23:59:59';

        $gapokSql = sprintf('%.2F', max(0.0, $defaultGapok));
        $umkSql = sprintf('%.2F', max(0.0, $defaultUmk));

        $builder = $this->db->table('pegawai pg')
            ->select('pg.ID_PEGAWAI, pg.NIP, pg.NAMA, dp.KD_JABATAN, dp.KD_BAGIAN,
                      COALESCE(tg.gaji_pokok, ' . $gapokSql . ') as gaji_pokok,
                      COALESCE(tu.umk, ' . $umkSql . ') as umk', false)
            ->join('(SELECT dp1.ID_PEGAWAI, dp1.KD_JABATAN, dp1.KD_BAGIAN
                    FROM detail_penempatan_pegawai dp1
                    INNER JOIN (SELECT ID_PEGAWAI, MAX(KD_PENEMPATAN) AS max_kp FROM detail_penempatan_pegawai GROUP BY ID_PEGAWAI) dp2
                      ON dp1.ID_PEGAWAI = dp2.ID_PEGAWAI AND dp1.KD_PENEMPATAN = dp2.max_kp) dp',
                'pg.ID_PEGAWAI = dp.ID_PEGAWAI', 'left')
            ->join('(SELECT t1.kd_jabatan, t1.gaji_pokok
                    FROM tb_gaji t1
                    INNER JOIN (SELECT kd_jabatan, MAX(id_gaji) AS max_id FROM tb_gaji GROUP BY kd_jabatan) t2
                      ON t1.id_gaji = t2.max_id) tg',
                'tg.kd_jabatan = dp.KD_JABATAN', 'left')
            ->join('(SELECT u1.kd_jabatan, u1.umk
                    FROM tb_umk u1
                    INNER JOIN (SELECT kd_jabatan, MAX(id_umk) AS max_id FROM tb_umk WHERE tahun_umk = ' . $this->db->escape((int)$tahun) . ' GROUP BY kd_jabatan) u2
                      ON u1.id_umk = u2.max_id) tu',
                'tu.kd_jabatan = dp.KD_JABATAN', 'left')
            ->where('pg.status_aktif', 1);

        if (!empty($kdBagian)) {
            $builder->where('dp.KD_BAGIAN', $kdBagian);
        }
        if ($nipFilter === 'non_pns') {
            $builder->where("SUBSTR(pg.NIP, 1, 1) != '1'");
        } elseif ($nipFilter === 'pns') {
            $builder->where("SUBSTR(pg.NIP, 1, 1) = '1'");
        }

        $employees = $builder->orderBy('pg.ID_PEGAWAI', 'ASC')->get()->getResultArray();

        $insertedCount = 0;
        $updatedCount = 0;

        $this->db->transBegin();
        $committed = false;
        try {
            foreach ($employees as $emp) {
                $idPeg = $emp['ID_PEGAWAI'];
                $gapok = (float) $emp['gaji_pokok'];
                $umk = (float) $emp['umk'];

                $tunjBpjs = round($umk * 0.03, 2);
                $tunjJht  = round($umk * 0.037, 2);
                $tunjJkk  = round($umk * 0.0024, 2);
                $tunjJkm  = round($umk * 0.0030, 2);
                $potBpjs  = round($umk * 0.02, 2);
                $potJht   = round($umk * 0.02, 2);

                $existing = $this->db->table('detail_gaji')
                    ->where('id_pegawai', $idPeg)
                    ->where('tgl_gaji_mulai >=', $pStart)
                    ->where('tgl_gaji_mulai <=', $pEnd)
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
                    'tgl_gaji_mulai'  => $pStart,
                    'tgl_gaji_sampai' => $pEnd,
                    'status_approve'  => 0,
                    'kd_bagian'       => $emp['KD_BAGIAN'] ?? null,
                    'kd_jabatan'      => $emp['KD_JABATAN'] ?? null
                ];

                if ($existing) {
                    if ((int)$existing['status_approve'] === 0) {
                        $payload['lembur'] = (float) ($existing['lembur'] ?? 0);
                        $payload['honor'] = (float) ($existing['honor'] ?? 0);
                        $this->db->table('detail_gaji')->where('id_gaji', $existing['id_gaji'])->update($payload);
                        $updatedCount++;
                    }
                } else {
                    $payload['lembur'] = 0;
                    $payload['honor'] = 0;
                    $this->db->table('detail_gaji')->insert($payload);
                    $insertedCount++;
                }
            }

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new \RuntimeException('Gagal memproses generate payroll');
            }
            $this->db->transCommit();
            $committed = true;
        } catch (\Throwable $e) {
            if (!$committed) {
                $this->db->transRollback();
            }
            throw $e;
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
            'status_approve'  => isset($data['status_approve']) ? (int)$data['status_approve'] : 0,
        ];

        if ($idGaji) {
            $existing = $this->db->table('detail_gaji')->where('id_gaji', $idGaji)->get()->getRowArray();
            if (!$existing) {
                return ['error' => 'not_found'];
            }
            if ((int) ($existing['status_approve'] ?? 0) === 1) {
                return ['error' => 'approved'];
            }
            if (!empty($data['tgl_gaji_mulai'])) {
                $record['tgl_gaji_mulai'] = $data['tgl_gaji_mulai'];
            }
            if (!empty($data['tgl_gaji_sampai'])) {
                $record['tgl_gaji_sampai'] = $data['tgl_gaji_sampai'];
            }
            $this->db->table('detail_gaji')->where('id_gaji', $idGaji)->update($record);
            return ['action' => 'update', 'id_gaji' => $idGaji];
        } else {
            $tglMulai = !empty($data['tgl_gaji_mulai']) ? $data['tgl_gaji_mulai'] : date('Y-m-01 00:00:00');
            $tglSampai = !empty($data['tgl_gaji_sampai']) ? $data['tgl_gaji_sampai'] : date('Y-m-t 23:59:59');
            $record['tgl_gaji_mulai'] = $tglMulai;
            $record['tgl_gaji_sampai'] = $tglSampai;

            $periodePrefix = substr((string) $tglMulai, 0, 7);
            if (preg_match('/^\d{4}-\d{2}$/', $periodePrefix)) {
                $dup = $this->db->table('detail_gaji')
                    ->where('id_pegawai', $data['id_pegawai'])
                    ->where('tgl_gaji_mulai >=', $periodePrefix . '-01 00:00:00')
                    ->where('tgl_gaji_mulai <=', date('Y-m-t', strtotime($periodePrefix . '-01')) . ' 23:59:59')
                    ->countAllResults();
                if ($dup > 0) {
                    return ['error' => 'duplicate'];
                }
            }

            $record['tgl_input'] = date('Y-m-d H:i:s');
            $this->db->table('detail_gaji')->insert($record);
            return ['action' => 'insert', 'id_gaji' => $this->db->insertID()];
        }
    }

    /**
     * 5. DELETE PAYROLL RECORD
     */
    public function deletePayrollItem(int $idGaji): string
    {
        $existing = $this->db->table('detail_gaji')
            ->select('id_gaji, status_approve')
            ->where('id_gaji', $idGaji)
            ->get()->getRowArray();
        if (!$existing) {
            return 'not_found';
        }
        if ((int) ($existing['status_approve'] ?? 0) === 1) {
            return 'approved';
        }

        $this->db->table('detail_gaji')->where('id_gaji', $idGaji)->delete();
        return $this->db->affectedRows() > 0 ? 'deleted' : 'not_found';
    }

    /**
     * 6. APPROVE PAYROLL BATCH
     */
    public function approvePayroll(array $ids, int $status = 1): int
    {
        if (empty($ids)) return 0;
        $this->db->table('detail_gaji')
            ->whereIn('id_gaji', $ids)
            ->update(['status_approve' => $status]);
        return (int) $this->db->affectedRows();
    }

    /**
     * 7. REKAPITULASI GAJI PER BAGIAN / UNIT KERJA
     */
    public function getRekapGaji(string $periode, ?string $kdBagian = null)
    {
        $pStart = $periode . '-01 00:00:00';
        $pEnd = date('Y-m-t', strtotime($periode . '-01')) . ' 23:59:59';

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
            ->where('dg.tgl_gaji_mulai >=', $pStart)
            ->where('dg.tgl_gaji_mulai <=', $pEnd)
            ->groupBy('dg.kd_bagian, b.BAGIAN');

        if (!empty($kdBagian)) {
            $builder->where('dg.kd_bagian', $kdBagian);
        }

        $rekapData = $builder->orderBy('b.BAGIAN', 'ASC')->get()->getResultArray();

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

        foreach ($rekapData as $row) {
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
        $rules = $this->db->table('tb_potongan')->orderBy('menit_awal', 'ASC')->get()->getResultArray();
        $thpjkRules = array_values(array_filter($rules, function ($r) { return (int)$r['Jenis_potongan'] === 1; }));
        $pswRules   = array_values(array_filter($rules, function ($r) { return (int)$r['Jenis_potongan'] === 2; }));

        $builder = $this->db->table('t_perencanaan_harikerja tph')
            ->select('p.ID_PEGAWAI, p.NIP, p.NAMA, b.KD_BAGIAN, b.BAGIAN,
                      tph.tanggal_jadwal, s.JAM_MASUK, s.JAM_PULANG, s.TOLERANSI,
                      tph.jam_datang, tph.jam_keluar')
            ->join('pegawai p', 'tph.id_pegawai = p.ID_PEGAWAI', 'inner')
            ->join('bagian b', 'tph.kd_bagian = b.KD_BAGIAN', 'left')
            ->join('standarisasi s', 'tph.kd_standarisasi = s.KD_STANDARISASI', 'left')
            ->where('tph.tanggal_jadwal >=', $startDate)
            ->where('tph.tanggal_jadwal <=', $endDate)
            ->where('tph.jam_datang IS NOT NULL', null, false)
            ->where('tph.jam_datang >', '2000-01-01')
            ->groupStart()
                ->where('tph.keterangan IS NULL', null, false)
                ->orWhere('tph.keterangan <>', 'JP-HAPUS')
            ->groupEnd()
            ->groupStart()
                ->where('s.STATUS_LIBUR IS NULL', null, false)
                ->orWhere('s.STATUS_LIBUR', 0)
            ->groupEnd();

        if (!empty($kdBagian)) {
            $builder->where('tph.kd_bagian', $kdBagian);
        }

        $records = $builder->get()->getResultArray();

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

            $tanggal = !empty($rec['tanggal_jadwal']) ? date('Y-m-d', strtotime($rec['tanggal_jadwal'])) : '';
            if ($tanggal === '') {
                continue;
            }
            $scheduledIn = trim((string) ($rec['JAM_MASUK'] ?? ''));
            $scheduledOut = trim((string) ($rec['JAM_PULANG'] ?? ''));
            $jamDatang = $rec['jam_datang'];

            if ($scheduledIn !== '' && $scheduledIn !== '00:00:00') {
                $schedIn = $tanggal . ' ' . $scheduledIn;
                $tolerance = trim((string) ($rec['TOLERANSI'] ?? '00:00:00')) ?: '00:00:00';
                $tolTs = strtotime('1970-01-01 ' . $tolerance);
                $baseTs = strtotime('1970-01-01 00:00:00');
                $tolSec = ($tolTs !== false && $baseTs !== false) ? max(0, $tolTs - $baseTs) : 0;

                $inTs = strtotime($jamDatang);
                $schedInTs = strtotime($schedIn);
                if ($inTs !== false && $schedInTs !== false) {
                    $lateSec = $inTs - $schedInTs;
                    if ($lateSec > $tolSec) {
                        $menitLate = max(0, (int) round($lateSec / 60));
                        $pegawaiDeductions[$idPeg]['frek_terlambat']++;
                        $pegawaiDeductions[$idPeg]['menit_terlambat'] += $menitLate;
                        $pegawaiDeductions[$idPeg]['nominal_thpjk'] += $this->matchPotonganRule($thpjkRules, $menitLate);
                    }
                }
            }

            if (!empty($rec['jam_keluar']) && $rec['jam_keluar'] > '2000-01-01' && $scheduledOut !== '' && $scheduledOut !== '00:00:00') {
                $schedInStr = $scheduledIn !== '' ? ($tanggal . ' ' . $scheduledIn) : ($tanggal . ' 00:00:00');
                $schedOutStr = $tanggal . ' ' . $scheduledOut;
                $sInTs = strtotime($schedInStr);
                $sOutTs = strtotime($schedOutStr);
                if ($sInTs !== false && $sOutTs !== false && $sOutTs <= $sInTs) {
                    $schedOutStr = date('Y-m-d H:i:s', strtotime($schedOutStr . ' +1 day'));
                    $sOutTs = strtotime($schedOutStr);
                }
                $outTs = strtotime($rec['jam_keluar']);
                if ($outTs !== false && $sOutTs !== false && $outTs < $sOutTs) {
                    $menitEarly = max(0, (int) round(($sOutTs - $outTs) / 60));
                    $pegawaiDeductions[$idPeg]['frek_psw']++;
                    $pegawaiDeductions[$idPeg]['menit_psw'] += $menitEarly;
                    $pegawaiDeductions[$idPeg]['nominal_psw'] += $this->matchPotonganRule($pswRules, $menitEarly);
                }
            }
        }

        $summary = [
            'total_pegawai_terdenda' => 0,
            'total_denda_thpjk'      => 0,
            'total_denda_psw'        => 0,
            'total_seluruh_denda'    => 0,
            'total_frek_terlambat'   => 0
        ];

        foreach ($pegawaiDeductions as &$p) {
            $p['total_denda'] = $p['nominal_thpjk'] + $p['nominal_psw'];
            if ($p['total_denda'] > 0 || $p['frek_terlambat'] > 0 || $p['frek_psw'] > 0) {
                $summary['total_pegawai_terdenda']++;
            }
            $summary['total_denda_thpjk']   += $p['nominal_thpjk'];
            $summary['total_denda_psw']     += $p['nominal_psw'];
            $summary['total_seluruh_denda'] += $p['total_denda'];
            $summary['total_frek_terlambat'] += $p['frek_terlambat'];
        }
        unset($p);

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
            ->where('tph.jam_datang >', '2000-01-01')
            ->groupStart()
                ->where('tph.keterangan IS NULL', null, false)
                ->orWhere('tph.keterangan <>', 'JP-HAPUS')
            ->groupEnd()
            ->groupStart()
                ->where('s.STATUS_LIBUR IS NULL', null, false)
                ->orWhere('s.STATUS_LIBUR', 0)
            ->groupEnd();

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
            if ($tanggal === '') {
                continue;
            }
            $jamDatang = $r['jam_datang'];
            $jamKeluar = (!empty($r['jam_keluar']) && $r['jam_keluar'] > '2000-01-01') ? $r['jam_keluar'] : null;

            $jamMasukJadwal  = !empty($r['JAM_MASUK']) ? $r['JAM_MASUK'] : '00:00:00';
            $jamPulangJadwal = !empty($r['JAM_PULANG']) ? $r['JAM_PULANG'] : '00:00:00';

            $schedIn  = $tanggal . ' ' . $jamMasukJadwal;
            $schedOut = $tanggal . ' ' . $jamPulangJadwal;
            if (strtotime($schedOut) !== false && strtotime($schedIn) !== false
                && strtotime($schedOut) <= strtotime($schedIn)) {
                $schedOut = date('Y-m-d H:i:s', strtotime($schedOut . ' +1 day'));
            }

            $tolerance    = $r['TOLERANSI'] ?? '00:00:00';
            $toleranceSec = strtotime('1970-01-01 ' . $tolerance) - strtotime('1970-01-01 00:00:00');
            if ($toleranceSec < 0) {
                $toleranceSec = 0;
            }

            $lateSec = (strtotime($jamDatang) !== false && strtotime($schedIn) !== false)
                ? strtotime($jamDatang) - strtotime($schedIn)
                : 0;
            $lateMin = 0;
            $potIn   = 0;
            if ($jamMasukJadwal !== '00:00:00' && $lateSec > $toleranceSec) {
                $lateMin = max(0, (int)round($lateSec / 60));
                $potIn   = $this->matchPotonganRule($inRules, $lateMin);
            }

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
        $highestRule = null;
        foreach ($rules as $rule) {
            if ($menit >= (float)$rule['menit_awal'] && $menit <= (float)$rule['menit_akhir']) {
                return (float)$rule['presentase_pot'];
            }
            if ($highestRule === null || (float)$rule['menit_akhir'] >= (float)$highestRule['menit_akhir']) {
                $highestRule = $rule;
            }
        }
        if ($highestRule !== null && $menit > (float)$highestRule['menit_akhir']) {
            return (float)$highestRule['presentase_pot'];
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
        $gajiList = $this->db->table('tb_gaji tg')
            ->select('tg.*, j.JABATAN as nama_jabatan')
            ->join('jabatan j', 'tg.kd_jabatan = j.KD_JABATAN', 'left')
            ->orderBy('j.JABATAN', 'ASC')
            ->get()->getResultArray();

        $umkList = $this->db->table('tb_umk tu')
            ->select('tu.*, j.JABATAN as nama_jabatan')
            ->join('jabatan j', 'tu.kd_jabatan = j.KD_JABATAN', 'left')
            ->orderBy('tu.tahun_umk', 'DESC')
            ->orderBy('j.JABATAN', 'ASC')
            ->get()->getResultArray();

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

    public function saveMasterTarifGaji(array $data): ?array
    {
        $idGaji = !empty($data['id_gaji']) ? (int)$data['id_gaji'] : null;
        $record = [
            'kd_jabatan' => $data['kd_jabatan'],
            'gaji_pokok' => (float)$data['gaji_pokok']
        ];

        if ($idGaji) {
            $existById = $this->db->table('tb_gaji')->where('id_gaji', $idGaji)->get()->getRowArray();
            if (!$existById) {
                return null;
            }
            $this->db->table('tb_gaji')->where('id_gaji', $idGaji)->update($record);
            return ['action' => 'update', 'id_gaji' => $idGaji];
        } else {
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

    public function saveMasterTarifUmk(array $data): ?array
    {
        $idUmk = !empty($data['id_umk']) ? (int)$data['id_umk'] : null;
        $tahunUmk = (int)$data['tahun_umk'];
        $record = [
            'kd_jabatan' => $data['kd_jabatan'],
            'tahun_umk'  => $tahunUmk,
            'umk'        => (float)$data['umk']
        ];

        if ($idUmk) {
            $existById = $this->db->table('tb_umk')->where('id_umk', $idUmk)->get()->getRowArray();
            if (!$existById) {
                return null;
            }
            $this->db->table('tb_umk')->where('id_umk', $idUmk)->update($record);
            return ['action' => 'update', 'id_umk' => $idUmk];
        } else {
            $exist = $this->db->table('tb_umk')
                ->where('kd_jabatan', $data['kd_jabatan'])
                ->where('tahun_umk', $tahunUmk)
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

    public function saveMasterPotongan(array $data): ?array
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
            $exist = $this->db->table('tb_potongan')->where('id_potongan', $idPotongan)->get()->getRowArray();
            if (!$exist) {
                return null;
            }
            $this->db->table('tb_potongan')->where('id_potongan', $idPotongan)->update($record);
            return ['action' => 'update', 'id_potongan' => $idPotongan];
        } else {
            $this->db->table('tb_potongan')->insert($record);
            return ['action' => 'insert', 'id_potongan' => $this->db->insertID()];
        }
    }

    public function deleteMasterPotongan(int $idPotongan): bool
    {
        $this->db->table('tb_potongan')->where('id_potongan', $idPotongan)->delete();
        return $this->db->affectedRows() > 0;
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
                COALESCE(dg.lembur, 0) AS lembur,
                COALESCE(dg.honor, 0) AS honor,
                ((COALESCE(dg.gaji_pokok, 0) + COALESCE(dg.lembur, 0) + COALESCE(dg.honor, 0)) - COALESCE(dg.potongan_bpjs, 0) - COALESCE(dg.potongan_jht, 0)) AS gaji_kirim,
                dg.tgl_gaji_mulai,
                dg.tgl_gaji_sampai
            FROM detail_gaji dg
            INNER JOIN pegawai pg ON dg.id_pegawai = pg.ID_PEGAWAI
            LEFT JOIN (
                SELECT dp1.ID_PEGAWAI, dp1.KD_BAGIAN, dp1.TANGGAL_SK_PENGANGKATAN, dp1.TANGGAL_MULAI
                FROM detail_penempatan_pegawai dp1
                INNER JOIN (
                    SELECT ID_PEGAWAI, MAX(KD_PENEMPATAN) AS max_kp
                    FROM detail_penempatan_pegawai
                    GROUP BY ID_PEGAWAI
                ) dp2 ON dp1.ID_PEGAWAI = dp2.ID_PEGAWAI AND dp1.KD_PENEMPATAN = dp2.max_kp
            ) dp ON pg.ID_PEGAWAI = dp.ID_PEGAWAI
            LEFT JOIN bagian b ON COALESCE(NULLIF(NULLIF(dg.kd_bagian, ''), 'null'), dp.KD_BAGIAN) = b.KD_BAGIAN
            WHERE 1=1
        ";

        $whereSql = "";
        $params = [];

        if ($kdBagian !== '') {
            $whereSql .= " AND COALESCE(NULLIF(NULLIF(dg.kd_bagian, ''), 'null'), dp.KD_BAGIAN) = ?";
            $params[] = $kdBagian;
        }

        if ($idPegawai !== '') {
            $whereSql .= " AND dg.id_pegawai = ?";
            $params[] = $idPegawai;
        }

        if ($tglMulai !== '' && $tglSampai !== '') {
            $whereSql .= " AND DATE(dg.tgl_gaji_sampai) >= ? AND DATE(dg.tgl_gaji_mulai) <= ?";
            $params[] = $tglMulai;
            $params[] = $tglSampai;
        } elseif ($tglMulai !== '') {
            $whereSql .= " AND DATE(dg.tgl_gaji_sampai) >= ?";
            $params[] = $tglMulai;
        } elseif ($tglSampai !== '') {
            $whereSql .= " AND DATE(dg.tgl_gaji_mulai) <= ?";
            $params[] = $tglSampai;
        }

        $rows = $this->db->query($baseSql . $whereSql . " ORDER BY pg.NAMA ASC", $params)->getResultArray();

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
            $mkTahun = 0;
            $mkBulan = 0;
            $tglAcuan = null;
            foreach (['tanggal_masuk', 'tanggal_sk_pengangkatan', 'tanggal_mulai_penempatan'] as $field) {
                if (!empty($r[$field]) && $r[$field] !== '0000-00-00' && strpos($r[$field], '1970') === false) {
                    $tglAcuan = $r[$field];
                    break;
                }
            }
            if ($tglAcuan) {
                try {
                    $dtEnd = !empty($r['tgl_gaji_sampai']) && $r['tgl_gaji_sampai'] !== '0000-00-00'
                        ? new \DateTime($r['tgl_gaji_sampai'])
                        : $now;
                    $dtStart = new \DateTime($tglAcuan);
                    if ($dtStart <= $dtEnd) {
                        $diff = $dtEnd->diff($dtStart);
                        $mkTahun = (int)$diff->y;
                        $mkBulan = (int)$diff->m;
                    }
                } catch (\Throwable $e) {
                    // keep 0
                }
            }

            $gajiPokok    = (float)($r['gaji_pokok'] ?? 0);
            $bpjs         = (float)($r['bpjs'] ?? 0);
            $jht          = (float)($r['jht'] ?? 0);
            $jkk          = (float)($r['jkk'] ?? 0);
            $jkm          = (float)($r['jkm'] ?? 0);
            $potBpjs      = (float)($r['potongan_bpjs'] ?? 0);
            $potJht       = (float)($r['potongan_jht'] ?? 0);
            $lembur       = (float)($r['lembur'] ?? 0);
            $honor        = (float)($r['honor'] ?? 0);
            $gajiKirim    = max(0.0, (float)($r['gaji_kirim'] ?? (($gajiPokok + $lembur + $honor) - $potBpjs - $potJht)));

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
        $committed = false;
        try {
            $maxRow = $this->db->query('SELECT COALESCE(MAX(no), 0) AS max_no FROM map_konfig FOR UPDATE')->getRowArray();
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
            $committed = true;

            return [
                'id'            => $nextNo,
                'kode'          => $nextKode,
                'dasar_gaji'    => $dasarGaji,
                'koefisien'     => (float) $koefStr,
                'koefisien_raw' => $koefStr,
            ];
        } catch (\Throwable $e) {
            if (!$committed) {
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
        $committed = false;
        try {
            $maxRow = $this->db->query('SELECT COALESCE(MAX(no), 0) AS max_no FROM map_konfig FOR UPDATE')->getRowArray();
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
            $committed = true;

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
            if (!$committed) {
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

    /**
     * 7. POTONGAN GAJI PER PEGAWAI (Disimpan pada map_konfig scope PAYROLL_POTONGAN_GAJI)
     */
    private function fetchPotonganGajiRows(?int $id = null, ?string $kdBagian = null, ?string $idPegawai = null, string $search = ''): array
    {
        $builder = $this->db->table('map_konfig mk')
            ->select(
                'mk.no, mk.f1, mk.f2, mk.f3, mk.f4, mk.nama, '
                . 'p.NAMA AS nama_pegawai, p.NIP AS nip, '
                . 'b.BAGIAN AS nama_bagian',
                false
            )
            ->join('pegawai p', 'p.ID_PEGAWAI = CONVERT(mk.f3 USING latin1)', 'left', false)
            ->join('bagian b', 'CAST(b.KD_BAGIAN AS CHAR) = mk.f2', 'left', false)
            ->where('mk.bagian', self::POTONGAN_GAJI_KEY);

        if ($id !== null && $id > 0) {
            $builder->where('mk.no', $id);
        }

        $kdBagian = trim((string) $kdBagian);
        if ($kdBagian !== '' && $kdBagian !== 'all' && $kdBagian !== '-') {
            $builder->where('mk.f2', $kdBagian);
        }

        $idPegawai = trim((string) $idPegawai);
        if ($idPegawai !== '' && $idPegawai !== 'all' && $idPegawai !== '-') {
            $builder->where('mk.f3', $idPegawai);
        }

        $search = trim($search);
        if ($search !== '') {
            $builder->groupStart()
                ->like('mk.f1', $search)
                ->orLike('p.NAMA', $search)
                ->orLike('p.NIP', $search)
                ->orLike('b.BAGIAN', $search)
                ->groupEnd();
        }

        $rows = $builder->orderBy('mk.no', 'ASC')->get()->getResultArray();
        $result = [];

        foreach ($rows as $r) {
            $p1 = json_decode((string) ($r['nama'] ?? '{}'), true);
            $p2 = json_decode((string) ($r['f4'] ?? '{}'), true);
            if (!is_array($p1)) {
                $p1 = [];
            }
            if (!is_array($p2)) {
                $p2 = [];
            }

            $raw = [
                'keterlambatan'     => $this->normalizeKoefisienString($p1['k'] ?? '0'),
                'asuransi'          => $this->normalizeKoefisienString($p1['a'] ?? '0'),
                'ikamada'           => $this->normalizeKoefisienString($p1['i'] ?? '0'),
                'koperasi'          => $this->normalizeKoefisienString($p1['kp'] ?? '0'),
                'bpjs_kesehatan'    => $this->normalizeKoefisienString($p2['bk'] ?? '0'),
                'bpjs_tenaga_kerja' => $this->normalizeKoefisienString($p2['bt'] ?? '0'),
                'pajak'             => $this->normalizeKoefisienString($p2['pj'] ?? '0'),
                'potongan_khusus'   => $this->normalizeKoefisienString($p2['kh'] ?? '0'),
            ];

            $totalPotongan = (float) $raw['keterlambatan']
                + (float) $raw['asuransi']
                + (float) $raw['ikamada']
                + (float) $raw['koperasi']
                + (float) $raw['bpjs_kesehatan']
                + (float) $raw['bpjs_tenaga_kerja']
                + (float) $raw['pajak']
                + (float) $raw['potongan_khusus'];

            $result[] = [
                'id'                => (int) ($r['no'] ?? 0),
                'kode'              => (string) ($r['f1'] ?? ''),
                'kd_bagian'         => (string) ($r['f2'] ?? ''),
                'nama_bagian'       => (string) ($r['nama_bagian'] ?? '-'),
                'id_pegawai'        => (string) ($r['f3'] ?? ''),
                'nama_pegawai'      => (string) ($r['nama_pegawai'] ?? ($r['f3'] ?? '-')),
                'nip'               => (string) ($r['nip'] ?? ''),
                'keterlambatan'     => (float) $raw['keterlambatan'],
                'asuransi'          => (float) $raw['asuransi'],
                'ikamada'           => (float) $raw['ikamada'],
                'koperasi'          => (float) $raw['koperasi'],
                'bpjs_kesehatan'    => (float) $raw['bpjs_kesehatan'],
                'bpjs_tenaga_kerja' => (float) $raw['bpjs_tenaga_kerja'],
                'pajak'             => (float) $raw['pajak'],
                'potongan_khusus'   => (float) $raw['potongan_khusus'],
                'raw'               => $raw,
                'total_potongan'    => $totalPotongan,
            ];
        }

        return $result;
    }

    public function getPotonganGajiList(array $filters = []): array
    {
        return $this->fetchPotonganGajiRows(
            null,
            $filters['kd_bagian'] ?? null,
            $filters['id_pegawai'] ?? null,
            (string) ($filters['search'] ?? '')
        );
    }

    public function savePotonganGaji(array $data): ?array
    {
        $id = (int) ($data['id'] ?? 0);
        $kdBagian = trim((string) ($data['kd_bagian'] ?? ''));
        $idPegawai = trim((string) ($data['id_pegawai'] ?? ''));

        $keterlambatan = $this->normalizeKoefisienString($data['keterlambatan'] ?? '0');
        $asuransi = $this->normalizeKoefisienString($data['asuransi'] ?? '0');
        $ikamada = $this->normalizeKoefisienString($data['ikamada'] ?? '0');
        $koperasi = $this->normalizeKoefisienString($data['koperasi'] ?? '0');
        $bpjsKesehatan = $this->normalizeKoefisienString($data['bpjs_kesehatan'] ?? '0');
        $bpjsTenagaKerja = $this->normalizeKoefisienString($data['bpjs_tenaga_kerja'] ?? '0');
        $pajak = $this->normalizeKoefisienString($data['pajak'] ?? '0');
        $potonganKhusus = $this->normalizeKoefisienString($data['potongan_khusus'] ?? '0');

        $part1 = json_encode([
            'k'  => $keterlambatan,
            'a'  => $asuransi,
            'i'  => $ikamada,
            'kp' => $koperasi,
        ], JSON_UNESCAPED_UNICODE);

        $part2 = json_encode([
            'bk' => $bpjsKesehatan,
            'bt' => $bpjsTenagaKerja,
            'pj' => $pajak,
            'kh' => $potonganKhusus,
        ], JSON_UNESCAPED_UNICODE);

        if ($id > 0) {
            $existing = $this->db->table('map_konfig')
                ->where('no', $id)
                ->where('bagian', self::POTONGAN_GAJI_KEY)
                ->get()
                ->getRowArray();

            if (!$existing) {
                return null;
            }

            $this->db->table('map_konfig')
                ->where('no', $id)
                ->where('bagian', self::POTONGAN_GAJI_KEY)
                ->update([
                    'nama'   => $part1,
                    'f2'     => $kdBagian,
                    'f3'     => $idPegawai,
                    'f4'     => $part2,
                    'status' => '1',
                ]);

            $rows = $this->fetchPotonganGajiRows($id);
            return $rows[0] ?? null;
        }

        $this->db->transBegin();
        $committed = false;
        try {
            $maxRow = $this->db->query('SELECT COALESCE(MAX(no), 0) AS max_no FROM map_konfig FOR UPDATE')->getRowArray();
            $nextNo = (int) ($maxRow['max_no'] ?? 0) + 1;

            $existingCodes = $this->db->table('map_konfig')
                ->select('f1')
                ->where('bagian', self::POTONGAN_GAJI_KEY)
                ->get()
                ->getResultArray();

            $maxSeq = 0;
            foreach ($existingCodes as $c) {
                if (preg_match('/^PTG(\d+)$/i', trim((string) ($c['f1'] ?? '')), $m)) {
                    $seq = (int) $m[1];
                    if ($seq > $maxSeq) {
                        $maxSeq = $seq;
                    }
                }
            }
            $nextKode = 'PTG' . str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);

            $this->db->table('map_konfig')->insert([
                'no'     => $nextNo,
                'bagian' => self::POTONGAN_GAJI_KEY,
                'nama'   => $part1,
                'f1'     => $nextKode,
                'f2'     => $kdBagian,
                'f3'     => $idPegawai,
                'f4'     => $part2,
                'status' => '1',
            ]);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new \RuntimeException('Gagal menyimpan potongan gaji');
            }

            $this->db->transCommit();
            $committed = true;

            $rows = $this->fetchPotonganGajiRows($nextNo);
            return $rows[0] ?? null;
        } catch (\Throwable $e) {
            if (!$committed) {
                $this->db->transRollback();
            }
            throw $e;
        }
    }

    public function deletePotonganGaji(int $id): bool
    {
        $this->db->table('map_konfig')
            ->where('no', $id)
            ->where('bagian', self::POTONGAN_GAJI_KEY)
            ->delete();

        return $this->db->affectedRows() > 0;
    }

    /**
     * 8. TUNJANGAN GAJI PER PEGAWAI (Disimpan pada map_konfig scope PAYROLL_TUNJANGAN_GAJI)
     */
    private function fetchTunjanganGajiRows(?int $id = null, ?string $kdBagian = null, ?string $idPegawai = null, string $search = ''): array
    {
        $builder = $this->db->table('map_konfig mk')
            ->select(
                'mk.no, mk.f1, mk.f2, mk.f3, mk.f4, mk.nama, '
                . 'p.NAMA AS nama_pegawai, p.NIP AS nip, '
                . 'b.BAGIAN AS nama_bagian',
                false
            )
            ->join('pegawai p', 'p.ID_PEGAWAI = CONVERT(mk.f3 USING latin1)', 'left', false)
            ->join('bagian b', 'CAST(b.KD_BAGIAN AS CHAR) = mk.f2', 'left', false)
            ->where('mk.bagian', self::TUNJANGAN_GAJI_KEY);

        if ($id !== null && $id > 0) {
            $builder->where('mk.no', $id);
        }

        $kdBagian = trim((string) $kdBagian);
        if ($kdBagian !== '' && $kdBagian !== 'all' && $kdBagian !== '-') {
            $builder->where('mk.f2', $kdBagian);
        }

        $idPegawai = trim((string) $idPegawai);
        if ($idPegawai !== '' && $idPegawai !== 'all' && $idPegawai !== '-') {
            $builder->where('mk.f3', $idPegawai);
        }

        $search = trim($search);
        if ($search !== '') {
            $builder->groupStart()
                ->like('mk.f1', $search)
                ->orLike('p.NAMA', $search)
                ->orLike('p.NIP', $search)
                ->orLike('b.BAGIAN', $search)
                ->groupEnd();
        }

        $rows = $builder->orderBy('mk.no', 'ASC')->get()->getResultArray();
        $result = [];

        foreach ($rows as $r) {
            $p1 = json_decode((string) ($r['nama'] ?? '{}'), true);
            $p2 = json_decode((string) ($r['f4'] ?? '{}'), true);
            if (!is_array($p1)) {
                $p1 = [];
            }
            if (!is_array($p2)) {
                $p2 = [];
            }

            $raw = [
                'jabatan'           => $this->normalizeKoefisienString($p1['jb'] ?? '0'),
                'bpjs_kesehatan'    => $this->normalizeKoefisienString($p1['bk'] ?? '0'),
                'bpjs_tenaga_kerja' => $this->normalizeKoefisienString($p1['bt'] ?? '0'),
                'kinerja'           => $this->normalizeKoefisienString($p2['kn'] ?? '0'),
                'insentif'          => $this->normalizeKoefisienString($p2['in'] ?? '0'),
            ];

            $totalTunjangan = (float) $raw['jabatan']
                + (float) $raw['bpjs_kesehatan']
                + (float) $raw['bpjs_tenaga_kerja']
                + (float) $raw['kinerja']
                + (float) $raw['insentif'];

            $result[] = [
                'id'                => (int) ($r['no'] ?? 0),
                'kode'              => (string) ($r['f1'] ?? ''),
                'kd_bagian'         => (string) ($r['f2'] ?? ''),
                'nama_bagian'       => (string) ($r['nama_bagian'] ?? '-'),
                'id_pegawai'        => (string) ($r['f3'] ?? ''),
                'nama_pegawai'      => (string) ($r['nama_pegawai'] ?? ($r['f3'] ?? '-')),
                'nip'               => (string) ($r['nip'] ?? ''),
                'jabatan'           => (float) $raw['jabatan'],
                'bpjs_kesehatan'    => (float) $raw['bpjs_kesehatan'],
                'bpjs_tenaga_kerja' => (float) $raw['bpjs_tenaga_kerja'],
                'kinerja'           => (float) $raw['kinerja'],
                'insentif'          => (float) $raw['insentif'],
                'raw'               => $raw,
                'total_tunjangan'   => $totalTunjangan,
            ];
        }

        return $result;
    }

    public function getTunjanganGajiList(array $filters = []): array
    {
        return $this->fetchTunjanganGajiRows(
            null,
            $filters['kd_bagian'] ?? null,
            $filters['id_pegawai'] ?? null,
            (string) ($filters['search'] ?? '')
        );
    }

    public function saveTunjanganGaji(array $data): ?array
    {
        $id = (int) ($data['id'] ?? 0);
        $kdBagian = trim((string) ($data['kd_bagian'] ?? ''));
        $idPegawai = trim((string) ($data['id_pegawai'] ?? ''));

        $jabatan = $this->normalizeKoefisienString($data['jabatan'] ?? '0');
        $bpjsKesehatan = $this->normalizeKoefisienString($data['bpjs_kesehatan'] ?? '0');
        $bpjsTenagaKerja = $this->normalizeKoefisienString($data['bpjs_tenaga_kerja'] ?? '0');
        $kinerja = $this->normalizeKoefisienString($data['kinerja'] ?? '0');
        $insentif = $this->normalizeKoefisienString($data['insentif'] ?? '0');

        $part1 = json_encode([
            'jb' => $jabatan,
            'bk' => $bpjsKesehatan,
            'bt' => $bpjsTenagaKerja,
        ], JSON_UNESCAPED_UNICODE);

        $part2 = json_encode([
            'kn' => $kinerja,
            'in' => $insentif,
        ], JSON_UNESCAPED_UNICODE);

        if ($id > 0) {
            $existing = $this->db->table('map_konfig')
                ->where('no', $id)
                ->where('bagian', self::TUNJANGAN_GAJI_KEY)
                ->get()
                ->getRowArray();

            if (!$existing) {
                return null;
            }

            $this->db->table('map_konfig')
                ->where('no', $id)
                ->where('bagian', self::TUNJANGAN_GAJI_KEY)
                ->update([
                    'nama'   => $part1,
                    'f2'     => $kdBagian,
                    'f3'     => $idPegawai,
                    'f4'     => $part2,
                    'status' => '1',
                ]);

            $rows = $this->fetchTunjanganGajiRows($id);
            return $rows[0] ?? null;
        }

        $this->db->transBegin();
        $committed = false;
        try {
            $maxRow = $this->db->query('SELECT COALESCE(MAX(no), 0) AS max_no FROM map_konfig FOR UPDATE')->getRowArray();
            $nextNo = (int) ($maxRow['max_no'] ?? 0) + 1;

            $existingCodes = $this->db->table('map_konfig')
                ->select('f1')
                ->where('bagian', self::TUNJANGAN_GAJI_KEY)
                ->get()
                ->getResultArray();

            $maxSeq = 0;
            foreach ($existingCodes as $c) {
                if (preg_match('/^TJG(\d+)$/i', trim((string) ($c['f1'] ?? '')), $m)) {
                    $seq = (int) $m[1];
                    if ($seq > $maxSeq) {
                        $maxSeq = $seq;
                    }
                }
            }
            $nextKode = 'TJG' . str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);

            $this->db->table('map_konfig')->insert([
                'no'     => $nextNo,
                'bagian' => self::TUNJANGAN_GAJI_KEY,
                'nama'   => $part1,
                'f1'     => $nextKode,
                'f2'     => $kdBagian,
                'f3'     => $idPegawai,
                'f4'     => $part2,
                'status' => '1',
            ]);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new \RuntimeException('Gagal menyimpan tunjangan gaji');
            }

            $this->db->transCommit();
            $committed = true;

            $rows = $this->fetchTunjanganGajiRows($nextNo);
            return $rows[0] ?? null;
        } catch (\Throwable $e) {
            if (!$committed) {
                $this->db->transRollback();
            }
            throw $e;
        }
    }

    public function deleteTunjanganGaji(int $id): bool
    {
        $this->db->table('map_konfig')
            ->where('no', $id)
            ->where('bagian', self::TUNJANGAN_GAJI_KEY)
            ->delete();

        return $this->db->affectedRows() > 0;
    }

    public function getResumePayrollYears(): array
    {
        $yearRows = $this->db->query(
            "SELECT DISTINCT YEAR(tgl_gaji_mulai) AS thn
             FROM detail_gaji
             WHERE tgl_gaji_mulai IS NOT NULL
             ORDER BY thn DESC"
        )->getResultArray();

        $availableYears = [];
        foreach ($yearRows as $yr) {
            $y = (int) ($yr['thn'] ?? 0);
            if ($y > 0) {
                $availableYears[] = $y;
            }
        }
        return $availableYears;
    }

    /**
     * 9. RESUME PAYROLL PER UNIT KERJA & PERIODE
     */
    public function getResumePayroll(?int $tahun = null, ?int $bulan = null): array
    {
        $availableYears = $this->getResumePayrollYears();

        $sql = "
            SELECT
                dg.id_gaji,
                dg.id_pegawai,
                COALESCE(NULLIF(NULLIF(dg.kd_bagian, ''), 'null'), CAST(dp.KD_BAGIAN AS CHAR)) AS resolved_kd_bagian,
                b.BAGIAN AS nama_bagian,
                COALESCE(dg.gaji_pokok, 0) AS gaji_pokok,
                COALESCE(dg.tunjangan_bpjs, 0) AS tunjangan_bpjs,
                COALESCE(dg.tunjangan_jht, 0) AS tunjangan_jht,
                COALESCE(dg.tunjangan_jkk, 0) AS tunjangan_jkk,
                COALESCE(dg.tunjangan_jkm, 0) AS tunjangan_jkm,
                COALESCE(dg.potongan_bpjs, 0) AS potongan_bpjs,
                COALESCE(dg.potongan_jht, 0) AS potongan_jht,
                COALESCE(dg.lembur, 0) AS lembur,
                COALESCE(dg.honor, 0) AS honor
            FROM detail_gaji dg
            LEFT JOIN (
                SELECT dp1.ID_PEGAWAI, dp1.KD_BAGIAN
                FROM detail_penempatan_pegawai dp1
                INNER JOIN (
                    SELECT ID_PEGAWAI, MAX(KD_PENEMPATAN) AS max_kp
                    FROM detail_penempatan_pegawai
                    GROUP BY ID_PEGAWAI
                ) dp2 ON dp1.KD_PENEMPATAN = dp2.max_kp AND dp1.ID_PEGAWAI = dp2.ID_PEGAWAI
            ) dp ON dg.id_pegawai = dp.ID_PEGAWAI
            LEFT JOIN bagian b ON b.KD_BAGIAN = NULLIF(NULLIF(COALESCE(NULLIF(NULLIF(dg.kd_bagian, ''), 'null'), CAST(dp.KD_BAGIAN AS CHAR)), ''), '0')
            WHERE 1=1
        ";

        $params = [];
        if ($tahun !== null && $tahun > 0) {
            $sql .= " AND YEAR(dg.tgl_gaji_mulai) = ?";
            $params[] = $tahun;
        }
        if ($bulan !== null && $bulan >= 1 && $bulan <= 12) {
            $sql .= " AND MONTH(dg.tgl_gaji_mulai) = ?";
            $params[] = $bulan;
        }
        $sql .= " ORDER BY dg.id_gaji ASC";

        $rawRows = $this->db->query($sql, $params)->getResultArray();

        $tunjanganMap = [];
        foreach ($this->getTunjanganGajiList() as $tRow) {
            $pid = trim((string) ($tRow['id_pegawai'] ?? ''));
            if ($pid === '') {
                continue;
            }
            if (!isset($tunjanganMap[$pid])) {
                $tunjanganMap[$pid] = ['cash_non_bpjs' => 0.0, 'bpjs_kes' => 0.0, 'bpjs_tk' => 0.0];
            }
            $tunjanganMap[$pid]['cash_non_bpjs'] += (float) ($tRow['jabatan'] ?? 0) + (float) ($tRow['kinerja'] ?? 0) + (float) ($tRow['insentif'] ?? 0);
            $tunjanganMap[$pid]['bpjs_kes'] += (float) ($tRow['bpjs_kesehatan'] ?? 0);
            $tunjanganMap[$pid]['bpjs_tk'] += (float) ($tRow['bpjs_tenaga_kerja'] ?? 0);
        }

        $potonganMap = [];
        foreach ($this->getPotonganGajiList() as $pRow) {
            $pid = trim((string) ($pRow['id_pegawai'] ?? ''));
            if ($pid === '') {
                continue;
            }
            if (!isset($potonganMap[$pid])) {
                $potonganMap[$pid] = ['non_bpjs' => 0.0, 'bpjs_kes' => 0.0, 'bpjs_tk' => 0.0];
            }
            $potonganMap[$pid]['non_bpjs'] += (float) ($pRow['keterlambatan'] ?? 0)
                + (float) ($pRow['asuransi'] ?? 0)
                + (float) ($pRow['ikamada'] ?? 0)
                + (float) ($pRow['koperasi'] ?? 0)
                + (float) ($pRow['pajak'] ?? 0)
                + (float) ($pRow['potongan_khusus'] ?? 0);
            $potonganMap[$pid]['bpjs_kes'] += (float) ($pRow['bpjs_kesehatan'] ?? 0);
            $potonganMap[$pid]['bpjs_tk'] += (float) ($pRow['bpjs_tenaga_kerja'] ?? 0);
        }

        $units = [];
        $seenIdGaji = [];
        foreach ($rawRows as $r) {
            $idGaji = (int) ($r['id_gaji'] ?? 0);
            if ($idGaji > 0) {
                if (isset($seenIdGaji[$idGaji])) {
                    continue;
                }
                $seenIdGaji[$idGaji] = true;
            }

            $kdBagian = trim((string) ($r['resolved_kd_bagian'] ?? ''));
            $namaBagian = trim((string) ($r['nama_bagian'] ?? ''));
            if ($namaBagian === '') {
                $namaBagian = 'Tanpa Unit / Bagian';
            }
            $unitKey = ($kdBagian !== '' ? $kdBagian : '0') . '::' . $namaBagian;

            if (!isset($units[$unitKey])) {
                $units[$unitKey] = [
                    'kd_bagian'          => $kdBagian,
                    'nama_bagian'        => $namaBagian,
                    'jml_pegawai'        => 0,
                    'gaji_pokok'         => 0.0,
                    'tunjangan_bpjs'     => 0.0,
                    'tunjangan_tambahan' => 0.0,
                    'lembur_honor'       => 0.0,
                    'total_bruto'        => 0.0,
                    'potongan_bpjs'      => 0.0,
                    'potongan_tambahan'  => 0.0,
                    'total_potongan'     => 0.0,
                    'total_dibayarkan'   => 0.0,
                ];
            }

            $pid = trim((string) ($r['id_pegawai'] ?? ''));
            $gapok = (float) ($r['gaji_pokok'] ?? 0);
            $dgBpjsKes = (float) ($r['tunjangan_bpjs'] ?? 0);
            $dgBpjsTk = (float) ($r['tunjangan_jht'] ?? 0)
                + (float) ($r['tunjangan_jkk'] ?? 0)
                + (float) ($r['tunjangan_jkm'] ?? 0);
            $extraTunj = $tunjanganMap[$pid] ?? ['cash_non_bpjs' => 0.0, 'bpjs_kes' => 0.0, 'bpjs_tk' => 0.0];
            $tunjBpjs = ($dgBpjsKes > 0 ? $dgBpjsKes : $extraTunj['bpjs_kes'])
                + ($dgBpjsTk > 0 ? $dgBpjsTk : $extraTunj['bpjs_tk']);
            $tunjTambahan = $extraTunj['cash_non_bpjs'];
            $lemburHonor = (float) ($r['lembur'] ?? 0) + (float) ($r['honor'] ?? 0);
            $totalBruto = $gapok + $tunjBpjs + $tunjTambahan + $lemburHonor;

            $dgPotKes = (float) ($r['potongan_bpjs'] ?? 0);
            $dgPotTk = (float) ($r['potongan_jht'] ?? 0);
            $extraPot = $potonganMap[$pid] ?? ['non_bpjs' => 0.0, 'bpjs_kes' => 0.0, 'bpjs_tk' => 0.0];
            $potBpjs = ($extraPot['bpjs_kes'] > 0 ? $extraPot['bpjs_kes'] : $dgPotKes)
                + ($extraPot['bpjs_tk'] > 0 ? $extraPot['bpjs_tk'] : $dgPotTk);
            $potTambahan = $extraPot['non_bpjs'];
            $totalPotongan = $potBpjs + $potTambahan;
            $dibayarkan = max(0.0, ($gapok + $tunjTambahan + $lemburHonor) - $totalPotongan);

            $units[$unitKey]['jml_pegawai']++;
            $units[$unitKey]['gaji_pokok'] += $gapok;
            $units[$unitKey]['tunjangan_bpjs'] += $tunjBpjs;
            $units[$unitKey]['tunjangan_tambahan'] += $tunjTambahan;
            $units[$unitKey]['lembur_honor'] += $lemburHonor;
            $units[$unitKey]['total_bruto'] += $totalBruto;
            $units[$unitKey]['potongan_bpjs'] += $potBpjs;
            $units[$unitKey]['potongan_tambahan'] += $potTambahan;
            $units[$unitKey]['total_potongan'] += $totalPotongan;
            $units[$unitKey]['total_dibayarkan'] += $dibayarkan;
        }

        $rekap = array_values($units);
        usort($rekap, static function (array $a, array $b): int {
            return strcmp($a['nama_bagian'], $b['nama_bagian']);
        });

        $grandTotal = [
            'total_pegawai'            => 0,
            'total_gapok'              => 0.0,
            'total_tunjangan_bpjs'     => 0.0,
            'total_tunjangan_tambahan' => 0.0,
            'total_lembur_honor'       => 0.0,
            'total_bruto'              => 0.0,
            'total_potongan_bpjs'      => 0.0,
            'total_potongan_tambahan'  => 0.0,
            'total_potongan'           => 0.0,
            'total_dibayarkan'         => 0.0,
        ];

        foreach ($rekap as $u) {
            $grandTotal['total_pegawai'] += (int) $u['jml_pegawai'];
            $grandTotal['total_gapok'] += (float) $u['gaji_pokok'];
            $grandTotal['total_tunjangan_bpjs'] += (float) $u['tunjangan_bpjs'];
            $grandTotal['total_tunjangan_tambahan'] += (float) $u['tunjangan_tambahan'];
            $grandTotal['total_lembur_honor'] += (float) $u['lembur_honor'];
            $grandTotal['total_bruto'] += (float) $u['total_bruto'];
            $grandTotal['total_potongan_bpjs'] += (float) $u['potongan_bpjs'];
            $grandTotal['total_potongan_tambahan'] += (float) $u['potongan_tambahan'];
            $grandTotal['total_potongan'] += (float) $u['total_potongan'];
            $grandTotal['total_dibayarkan'] += (float) $u['total_dibayarkan'];
        }

        return [
            'tahun'           => $tahun,
            'bulan'           => $bulan,
            'available_years' => $availableYears,
            'rekap'           => $rekap,
            'grand_total'     => $grandTotal,
        ];
    }

    /**
     * 10. REMUNERASI INSENTIF / COMPONENT INDEX (Disimpan pada map_konfig scope PAYROLL_REMUNERASI_INDEX)
     */
    private function fetchRemunerasiIndexRows(?int $id = null, ?string $kdBagian = null, ?string $idPegawai = null, string $search = ''): array
    {
        $builder = $this->db->table('map_konfig mk')
            ->select(
                'mk.no, mk.f1, mk.f2, mk.f3, mk.f4, mk.nama, '
                . 'p.NAMA AS nama_pegawai, p.NIP AS nip, '
                . 'b.BAGIAN AS nama_bagian',
                false
            )
            ->join('pegawai p', 'p.ID_PEGAWAI = CONVERT(mk.f3 USING latin1)', 'left', false)
            ->join('bagian b', 'CAST(b.KD_BAGIAN AS CHAR) = mk.f2', 'left', false)
            ->where('mk.bagian', self::REMUNERASI_INDEX_KEY);

        if ($id !== null && $id > 0) {
            $builder->where('mk.no', $id);
        }

        $kdBagian = trim((string) $kdBagian);
        if ($kdBagian !== '' && $kdBagian !== 'all' && $kdBagian !== '-') {
            $builder->where('mk.f2', $kdBagian);
        }

        $idPegawai = trim((string) $idPegawai);
        if ($idPegawai !== '' && $idPegawai !== 'all' && $idPegawai !== '-') {
            $builder->where('mk.f3', $idPegawai);
        }

        $search = trim($search);
        if ($search !== '') {
            $builder->groupStart()
                ->like('mk.f1', $search)
                ->orLike('mk.f4', $search)
                ->orLike('mk.nama', $search)
                ->orLike('p.NAMA', $search)
                ->orLike('p.NIP', $search)
                ->orLike('b.BAGIAN', $search)
                ->groupEnd();
        }

        $rows = $builder->orderBy('mk.no', 'ASC')->get()->getResultArray();
        $result = [];

        foreach ($rows as $r) {
            $meta = json_decode((string) ($r['f4'] ?? '{}'), true);
            if (!is_array($meta)) {
                $meta = [];
            }

            $result[] = [
                'id'             => (int) ($r['no'] ?? 0),
                'kode'           => (string) ($r['f1'] ?? ''),
                'kd_bagian'      => (string) ($r['f2'] ?? ''),
                'nama_bagian'    => (string) ($r['nama_bagian'] ?? '-'),
                'id_pegawai'     => (string) ($r['f3'] ?? ''),
                'nama_pegawai'   => (string) ($r['nama_pegawai'] ?? ($r['f3'] ?? '-')),
                'nip'            => (string) ($r['nip'] ?? ''),
                'index_komponen' => (string) ($meta['idx'] ?? ''),
                'jenis_index'    => (string) ($meta['jns'] ?? ''),
                'nilai'          => (string) ($r['nama'] ?? ''),
            ];
        }

        return $result;
    }

    public function getRemunerasiIndexList(array $filters = []): array
    {
        return $this->fetchRemunerasiIndexRows(
            null,
            $filters['kd_bagian'] ?? null,
            $filters['id_pegawai'] ?? null,
            (string) ($filters['search'] ?? '')
        );
    }

    public function saveRemunerasiIndex(array $data): ?array
    {
        $id = (int) ($data['id'] ?? 0);
        $kdBagian = trim((string) ($data['kd_bagian'] ?? ''));
        $idPegawai = trim((string) ($data['id_pegawai'] ?? ''));
        $indexKomponen = trim((string) ($data['index_komponen'] ?? ''));
        $jenisIndex = trim((string) ($data['jenis_index'] ?? ''));
        $nilai = trim((string) ($data['nilai'] ?? ''));

        $meta = json_encode([
            'idx' => $indexKomponen,
            'jns' => $jenisIndex,
        ], JSON_UNESCAPED_UNICODE);

        if ($id > 0) {
            $existing = $this->db->table('map_konfig')
                ->where('no', $id)
                ->where('bagian', self::REMUNERASI_INDEX_KEY)
                ->get()
                ->getRowArray();

            if (!$existing) {
                return null;
            }

            $this->db->table('map_konfig')
                ->where('no', $id)
                ->where('bagian', self::REMUNERASI_INDEX_KEY)
                ->update([
                    'nama'   => $nilai,
                    'f2'     => $kdBagian,
                    'f3'     => $idPegawai,
                    'f4'     => $meta,
                    'status' => '1',
                ]);

            $rows = $this->fetchRemunerasiIndexRows($id);
            return $rows[0] ?? null;
        }

        $this->db->transBegin();
        $committed = false;
        try {
            $maxRow = $this->db->query('SELECT COALESCE(MAX(no), 0) AS max_no FROM map_konfig FOR UPDATE')->getRowArray();
            $nextNo = (int) ($maxRow['max_no'] ?? 0) + 1;

            $existingCodes = $this->db->table('map_konfig')
                ->select('f1')
                ->where('bagian', self::REMUNERASI_INDEX_KEY)
                ->get()
                ->getResultArray();

            $maxSeq = 0;
            foreach ($existingCodes as $c) {
                if (preg_match('/^RMN(\d+)$/i', trim((string) ($c['f1'] ?? '')), $m)) {
                    $seq = (int) $m[1];
                    if ($seq > $maxSeq) {
                        $maxSeq = $seq;
                    }
                }
            }
            $nextKode = 'RMN' . str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);

            $this->db->table('map_konfig')->insert([
                'no'     => $nextNo,
                'bagian' => self::REMUNERASI_INDEX_KEY,
                'nama'   => $nilai,
                'f1'     => $nextKode,
                'f2'     => $kdBagian,
                'f3'     => $idPegawai,
                'f4'     => $meta,
                'status' => '1',
            ]);

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new \RuntimeException('Gagal menyimpan remunerasi index');
            }

            $this->db->transCommit();
            $committed = true;

            $rows = $this->fetchRemunerasiIndexRows($nextNo);
            return $rows[0] ?? null;
        } catch (\Throwable $e) {
            if (!$committed) {
                $this->db->transRollback();
            }
            throw $e;
        }
    }

    public function deleteRemunerasiIndex(int $id): bool
    {
        $this->db->table('map_konfig')
            ->where('no', $id)
            ->where('bagian', self::REMUNERASI_INDEX_KEY)
            ->delete();

        return $this->db->affectedRows() > 0;
    }

    /**
     * Master metadata for Slip Gaji (years, current period)
     */
    public function getSlipGajiMaster(): array
    {
        $yearRows = $this->db->query(
            "SELECT DISTINCT YEAR(tgl_gaji_mulai) AS thn
             FROM detail_gaji
             WHERE tgl_gaji_mulai IS NOT NULL
             ORDER BY thn DESC"
        )->getResultArray();

        $availableYears = [];
        foreach ($yearRows as $yr) {
            $y = (int) ($yr['thn'] ?? 0);
            if ($y > 0 && !in_array($y, $availableYears, true)) {
                $availableYears[] = $y;
            }
        }
        $currYear = (int) date('Y');
        if (!in_array($currYear, $availableYears, true)) {
            $availableYears[] = $currYear;
        }
        rsort($availableYears);

        return [
            'available_years' => $availableYears,
            'current_year'    => $currYear,
            'current_month'   => (int) date('n'),
        ];
    }

    /**
     * Get Slip Gaji itemized data for an employee in specific year and month
     */
    public function getSlipGaji(string $idPegawai, int $tahun, int $bulan): ?array
    {
        $idPegawai = trim($idPegawai);
        if ($idPegawai === '') {
            return null;
        }

        // 1. Get employee data + placement
        $sql = "
            SELECT p.ID_PEGAWAI, p.NIP, p.NAMA,
                   COALESCE(NULLIF(dp.KD_BAGIAN, ''), NULLIF(NULLIF(dg_map.kd_bagian, ''), 'null')) AS KD_BAGIAN,
                   COALESCE(NULLIF(dp.KD_JABATAN, ''), NULLIF(NULLIF(dg_map.kd_jabatan, ''), 'null')) AS KD_JABATAN,
                   b.BAGIAN AS nama_bagian,
                   j.JABATAN AS nama_jabatan
            FROM pegawai p
            LEFT JOIN (
                SELECT dp1.ID_PEGAWAI, dp1.KD_BAGIAN, dp1.KD_JABATAN
                FROM detail_penempatan_pegawai dp1
                INNER JOIN (
                    SELECT ID_PEGAWAI, MAX(KD_PENEMPATAN) AS max_kp
                    FROM detail_penempatan_pegawai
                    GROUP BY ID_PEGAWAI
                ) dp2 ON dp1.ID_PEGAWAI = dp2.ID_PEGAWAI AND dp1.KD_PENEMPATAN = dp2.max_kp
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
            WHERE p.ID_PEGAWAI = ?
            LIMIT 1
        ";
        $pegawai = $this->db->query($sql, [$idPegawai])->getRowArray();
        if (!$pegawai) {
            return null;
        }

        $namaLengkap = trim((string) ($pegawai['NAMA'] ?? ''));

        // 2. Query detail_gaji for exact year and month (never fall back to another month)
        $sqlGaji = "
            SELECT * FROM detail_gaji
            WHERE id_pegawai = ?
              AND YEAR(tgl_gaji_mulai) = ?
              AND MONTH(tgl_gaji_mulai) = ?
            ORDER BY id_gaji DESC
            LIMIT 1
        ";
        $dg = $this->db->query($sqlGaji, [$idPegawai, $tahun, $bulan])->getRowArray();
        if (!$dg) {
            return null;
        }

        $gapok = (float) ($dg['gaji_pokok'] ?? 0);
        $tunjBpjs = (float) ($dg['tunjangan_bpjs'] ?? 0);
        $tunjJht = (float) ($dg['tunjangan_jht'] ?? 0);
        $tunjJkk = (float) ($dg['tunjangan_jkk'] ?? 0);
        $tunjJkm = (float) ($dg['tunjangan_jkm'] ?? 0);
        $potBpjs = (float) ($dg['potongan_bpjs'] ?? 0);
        $potJht = (float) ($dg['potongan_jht'] ?? 0);
        $lembur = (float) ($dg['lembur'] ?? 0);
        $honor = (float) ($dg['honor'] ?? 0);

        // 3. Query extra allowances from PAYROLL_TUNJANGAN_GAJI
        $tunjExtra = $this->fetchTunjanganGajiRows(null, null, $idPegawai, '');
        $tunjJabatan = 0.0;
        $tunjKinerja = 0.0;
        $tunjInsentif = 0.0;
        $tunjExtraBpjsKes = 0.0;
        $tunjExtraBpjsTk = 0.0;
        foreach ($tunjExtra as $te) {
            $tunjJabatan += (float) ($te['jabatan'] ?? 0);
            $tunjKinerja += (float) ($te['kinerja'] ?? 0);
            $tunjInsentif += (float) ($te['insentif'] ?? 0);
            $tunjExtraBpjsKes += (float) ($te['bpjs_kesehatan'] ?? 0);
            $tunjExtraBpjsTk += (float) ($te['bpjs_tenaga_kerja'] ?? 0);
        }

        // 4. Query extra deductions from PAYROLL_POTONGAN_GAJI
        $potExtra = $this->fetchPotonganGajiRows(null, null, $idPegawai, '');
        $potKeterlambatan = 0.0;
        $potAsuransi = 0.0;
        $potIkamada = 0.0;
        $potKoperasi = 0.0;
        $potPajak = 0.0;
        $potKhusus = 0.0;
        $potExtraBpjsKes = 0.0;
        $potExtraBpjsTk = 0.0;
        foreach ($potExtra as $pe) {
            $potKeterlambatan += (float) ($pe['keterlambatan'] ?? 0);
            $potAsuransi += (float) ($pe['asuransi'] ?? 0);
            $potIkamada += (float) ($pe['ikamada'] ?? 0);
            $potKoperasi += (float) ($pe['koperasi'] ?? 0);
            $potPajak += (float) ($pe['pajak'] ?? 0);
            $potKhusus += (float) ($pe['potongan_khusus'] ?? 0);
            $potExtraBpjsKes += (float) ($pe['bpjs_kesehatan'] ?? 0);
            $potExtraBpjsTk += (float) ($pe['bpjs_tenaga_kerja'] ?? 0);
        }

        $finalTunjBpjsKes = $tunjBpjs > 0 ? $tunjBpjs : $tunjExtraBpjsKes;
        $dgTkSum = $tunjJht + $tunjJkk + $tunjJkm;
        $finalTunjBpjsTk = $dgTkSum > 0 ? $dgTkSum : $tunjExtraBpjsTk;

        $finalPotBpjsKes = $potExtraBpjsKes > 0 ? $potExtraBpjsKes : $potBpjs;
        $finalPotBpjsTk = $potExtraBpjsTk > 0 ? $potExtraBpjsTk : $potJht;

        $penerimaan = [
            ['nama' => 'Gaji Pokok', 'nominal' => $gapok],
            ['nama' => 'Tunjangan Jabatan', 'nominal' => $tunjJabatan],
            ['nama' => 'Tunjangan Kinerja', 'nominal' => $tunjKinerja],
            ['nama' => 'Insentif', 'nominal' => $tunjInsentif],
            ['nama' => 'Lembur / Honorarium', 'nominal' => ($lembur + $honor)],
        ];

        $potongan = [
            ['nama' => 'Potongan BPJS Kesehatan', 'nominal' => $finalPotBpjsKes],
            ['nama' => 'Potongan BPJS Ketenagakerjaan', 'nominal' => $finalPotBpjsTk],
            ['nama' => 'Potongan Keterlambatan / Disiplin', 'nominal' => $potKeterlambatan],
            ['nama' => 'Potongan Asuransi', 'nominal' => $potAsuransi],
            ['nama' => 'Potongan Ikamada', 'nominal' => $potIkamada],
            ['nama' => 'Potongan Koperasi', 'nominal' => $potKoperasi],
            ['nama' => 'Pajak Penghasilan (PPh 21)', 'nominal' => $potPajak],
            ['nama' => 'Potongan Khusus / Lainnya', 'nominal' => $potKhusus],
        ];

        $totalPenerimaan = 0.0;
        foreach ($penerimaan as $item) {
            $totalPenerimaan += (float) $item['nominal'];
        }

        $totalPotongan = 0.0;
        foreach ($potongan as $item) {
            $totalPotongan += (float) $item['nominal'];
        }

        $takeHomePay = max(0.0, $totalPenerimaan - $totalPotongan);

        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return [
            'id_pegawai'       => $idPegawai,
            'nip'              => $pegawai['NIP'] ?? '-',
            'nama_pegawai'     => $namaLengkap ?: ($pegawai['NAMA'] ?? '-'),
            'kd_bagian'        => $pegawai['KD_BAGIAN'] ?? '',
            'nama_bagian'      => $pegawai['nama_bagian'] ?? '-',
            'kd_jabatan'       => $pegawai['KD_JABATAN'] ?? '',
            'nama_jabatan'     => $pegawai['nama_jabatan'] ?? '-',
            'tahun'            => $tahun,
            'bulan'            => $bulan,
            'bulan_label'      => $namaBulan[$bulan] ?? (string) $bulan,
            'penerimaan'       => $penerimaan,
            'total_penerimaan' => $totalPenerimaan,
            'potongan'         => $potongan,
            'total_potongan'   => $totalPotongan,
            'take_home_pay'    => $takeHomePay,
            'iuran_perusahaan' => [
                'bpjs_kesehatan'    => $finalTunjBpjsKes,
                'bpjs_tenaga_kerja' => $finalTunjBpjsTk,
            ],
            'terbilang'        => $this->terbilang((int) round($takeHomePay)) . ' Rupiah',
            'has_detail_gaji'  => true,
        ];
    }

    /**
     * Indonesian number to words conversion (Terbilang)
     */
    public function terbilang(int $angka): string
    {
        $angka = abs($angka);
        if ($angka === 0) {
            return 'Nol';
        }

        $baca = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
        $hasil = '';

        if ($angka < 12) {
            $hasil = ' ' . $baca[$angka];
        } elseif ($angka < 20) {
            $hasil = $this->terbilang($angka - 10) . ' Belas';
        } elseif ($angka < 100) {
            $sisa = $angka % 10;
            $hasil = $this->terbilang((int) ($angka / 10)) . ' Puluh' . ($sisa > 0 ? ' ' . $this->terbilang($sisa) : '');
        } elseif ($angka < 200) {
            $sisa = $angka - 100;
            $hasil = ' Seratus' . ($sisa > 0 ? ' ' . $this->terbilang($sisa) : '');
        } elseif ($angka < 1000) {
            $sisa = $angka % 100;
            $hasil = $this->terbilang((int) ($angka / 100)) . ' Ratus' . ($sisa > 0 ? ' ' . $this->terbilang($sisa) : '');
        } elseif ($angka < 2000) {
            $sisa = $angka - 1000;
            $hasil = ' Seribu' . ($sisa > 0 ? ' ' . $this->terbilang($sisa) : '');
        } elseif ($angka < 1000000) {
            $sisa = $angka % 1000;
            $hasil = $this->terbilang((int) ($angka / 1000)) . ' Ribu' . ($sisa > 0 ? ' ' . $this->terbilang($sisa) : '');
        } elseif ($angka < 1000000000) {
            $sisa = $angka % 1000000;
            $hasil = $this->terbilang((int) ($angka / 1000000)) . ' Juta' . ($sisa > 0 ? ' ' . $this->terbilang($sisa) : '');
        } elseif ($angka < 1000000000000) {
            $sisa = $angka % 1000000000;
            $hasil = $this->terbilang((int) ($angka / 1000000000)) . ' Miliar' . ($sisa > 0 ? ' ' . $this->terbilang($sisa) : '');
        } else {
            $sisa = $angka % 1000000000000;
            $hasil = $this->terbilang((int) ($angka / 1000000000000)) . ' Triliun' . ($sisa > 0 ? ' ' . $this->terbilang($sisa) : '');
        }

        return trim(preg_replace('/\s+/', ' ', $hasil));
    }
}
