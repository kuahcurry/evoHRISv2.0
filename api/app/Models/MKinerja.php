<?php

namespace App\Models;

use CodeIgniter\Model;

class MKinerja extends Model
{
    private function cleanId($val): ?string
    {
        if ($val === null) return null;
        $str = trim((string) $val);
        if ($str === '' || in_array(strtolower($str), ['null', 'undefined', '0'], true)) {
            return null;
        }
        return $str;
    }

    /**
     * Get units / departments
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
     * Get jabatan list
     */
    public function getJabatanList()
    {
        return $this->db->table('jabatan')
            ->select('KD_JABATAN, JABATAN')
            ->orderBy('KD_JABATAN', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Get instansi / cabang list
     */
    public function getInstansiList()
    {
        return $this->db->table('cabang')
            ->select('cab_id_auto, cab_name')
            ->orderBy('cab_id_auto', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Get master units of output & time
     */
    public function getMasterSatuan()
    {
        $output = $this->db->table('m_satuan_output')
            ->orderBy('id_output', 'ASC')
            ->get()->getResultArray();

        $waktu = $this->db->table('m_satuan_waktu')
            ->orderBy('id_waktu', 'ASC')
            ->get()->getResultArray();

        return [
            'output' => $output,
            'waktu'  => $waktu
        ];
    }

    /**
     * Get master perilaku categories
     */
    public function getMasterPerilaku()
    {
        return $this->db->table('ekinerja_master_perilaku')
            ->orderBy('id_perilaku', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Get master standard evaluation benchmarks
     */
    public function getMasterStandarPenilaian(?int $kdJabatan = null)
    {
        $builder = $this->db->table('master_standar_penilaian')
            ->orderBy('id_standar_penilaian', 'ASC');

        if ($kdJabatan !== null) {
            $builder->where('kd_jabatan', $kdJabatan);
        }

        return $builder->get()->getResultArray();
    }

    /**
     * 1. PROGRAM KERJA / KEGIATAN
     */
    public function getProgramKerja(array $filters = [], int $limit = 50, int $offset = 0)
    {
        $builder = $this->db->table('ekinerja_program_kerja x')
            ->select('x.ID_KGT, x.DESC_KGT, x.KD_BAGIAN, x.ID_PEGAWAI, x.IS_DELL, x.ID_INSTANSI,
                      b.BAGIAN as nama_bagian, p.NAMA as nama_pegawai, p.NIP')
            ->join('bagian b', 'x.KD_BAGIAN = b.KD_BAGIAN', 'left')
            ->join('pegawai p', 'x.ID_PEGAWAI = CAST(p.ID_PEGAWAI AS CHAR) OR x.ID_PEGAWAI = p.NIP', 'left')
            ->where('x.IS_DELL', 0);

        if (!empty($filters['kd_bagian'])) {
            $builder->where('x.KD_BAGIAN', $filters['kd_bagian']);
        }

        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $builder->groupStart()
                ->like('x.DESC_KGT', $s)
                ->orLike('b.BAGIAN', $s)
                ->orLike('p.NAMA', $s)
                ->orLike('p.NIP', $s)
                ->groupEnd();
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults(false);

        $data = $builder->orderBy('x.ID_KGT', 'ASC')
            ->limit($limit, $offset)
            ->get()->getResultArray();

        return [
            'total' => $total,
            'data'  => $data
        ];
    }

    public function saveProgramKerja(array $data)
    {
        $id = $this->cleanId($data['ID_KGT'] ?? null);
        $kdBagian = $this->cleanId($data['KD_BAGIAN'] ?? null);
        $idPegawai = $this->cleanId($data['ID_PEGAWAI'] ?? null);
        $idInstansi = $this->cleanId($data['ID_INSTANSI'] ?? null);

        $payload = [
            'DESC_KGT'    => $data['DESC_KGT'] ?? '',
            'KD_BAGIAN'   => $kdBagian !== null ? (int) $kdBagian : null,
            'ID_PEGAWAI'  => $idPegawai,
            'IS_DELL'     => 0,
            'ID_INSTANSI' => $idInstansi ?? '0'
        ];

        if ($id !== null) {
            $exists = $this->db->table('ekinerja_program_kerja')
                ->where('ID_KGT', (int) $id)
                ->groupStart()
                    ->where('IS_DELL', 0)
                    ->orWhere('IS_DELL IS NULL', null, false)
                ->groupEnd()
                ->countAllResults();
            if (!$exists) return 0;

            $this->db->table('ekinerja_program_kerja')->where('ID_KGT', (int) $id)->update($payload);
            return (int) $id;
        }

        $this->db->table('ekinerja_program_kerja')->insert($payload);
        return $this->db->insertID();
    }

    public function deleteProgramKerja(int $id): bool
    {
        $exists = $this->db->table('ekinerja_program_kerja')
            ->where('ID_KGT', $id)
            ->groupStart()
                ->where('IS_DELL', 0)
                ->orWhere('IS_DELL IS NULL', null, false)
            ->groupEnd()
            ->countAllResults();
        if (!$exists) return false;

        $this->db->table('ekinerja_program_kerja')
            ->where('ID_KGT', $id)
            ->update(['IS_DELL' => 1]);
        return $this->db->affectedRows() > 0;
    }

    /**
     * 2. TARGET SKP
     */
    public function getTargetSkp(array $filters = [], int $limit = 50, int $offset = 0)
    {
        $builder = $this->db->table('ekinerja_target_skp ts')
            ->select('ts.id_targetskp, ts.uraian, ts.ak, ts.output, ts.kd_jabatan,
                      COALESCE(NULLIF(NULLIF(NULLIF(ts.output_satuan, ""), "0"), "null"), b.nama_output) as output_satuan,
                      ts.mutu, ts.waktu,
                      COALESCE(NULLIF(NULLIF(NULLIF(ts.waktu_satuan, ""), "0"), "null"), c.nama_waktu) as waktu_satuan,
                      ts.biaya, ts.status, ts.id_pegawai, ts.tgl_entri, ts.tgl_approve, ts.tgl_reject,
                      ts.status_tolak, ts.kd_programkerja, ts.id_output, ts.id_waktu,
                      pk.DESC_KGT as nama_programkerja,
                      COALESCE(p.NAMA, pim.NAMA, pg.nama, ts.id_pegawai) as nama_pegawai,
                      COALESCE(p.NIP, pim.NIP, pg.nip, ts.id_pegawai) as NIP,
                      COALESCE(bg.BAGIAN, pg.bagian, "-") as nama_bagian,
                      COALESCE(pg.jabatan, "-") as nama_jabatan')
            ->join('m_satuan_output b', 'ts.id_output = b.id_output', 'left')
            ->join('m_satuan_waktu c', 'ts.id_waktu = c.id_waktu', 'left')
            ->join('ekinerja_program_kerja pk', 'ts.kd_programkerja = pk.ID_KGT', 'left')
            ->join('pegawai p', 'ts.id_pegawai = p.NIP OR ts.id_pegawai = p.ID_PEGAWAI OR REPLACE(ts.id_pegawai, ".", "") = p.NIP', 'left')
            ->join('pegawai_id_mesin pim', 'ts.id_pegawai = pim.ID_PEGAWAI OR ts.id_pegawai = pim.NIP OR REPLACE(ts.id_pegawai, ".", "") = pim.NIP', 'left')
            ->join('pegawai_grand pg', 'ts.id_pegawai = pg.nip OR ts.id_pegawai = pg.id_pegawai', 'left')
            ->join('(SELECT * FROM detail_penempatan_pegawai WHERE KD_PENEMPATAN IN (SELECT MAX(KD_PENEMPATAN) FROM detail_penempatan_pegawai GROUP BY ID_PEGAWAI)) dpp', 'dpp.ID_PEGAWAI = p.ID_PEGAWAI', 'left')
            ->join('bagian bg', 'dpp.KD_BAGIAN = bg.KD_BAGIAN', 'left');

        if (!empty($filters['tahun'])) {
            $builder->where('YEAR(ts.tgl_entri)', (int) $filters['tahun']);
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $builder->where('ts.status', (string) $filters['status']);
        }

        if (!empty($filters['id_pegawai'])) {
            $builder->groupStart()
                ->where('ts.id_pegawai', (string) $filters['id_pegawai'])
                ->orWhere('p.ID_PEGAWAI', (string) $filters['id_pegawai'])
                ->orWhere('p.NIP', (string) $filters['id_pegawai'])
                ->groupEnd();
        }

        if (!empty($filters['kd_bagian'])) {
            $builder->where('dpp.KD_BAGIAN', $filters['kd_bagian']);
        }

        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $builder->groupStart()
                ->like('ts.uraian', $s)
                ->orLike('pk.DESC_KGT', $s)
                ->orLike('p.NAMA', $s)
                ->orLike('p.NIP', $s)
                ->groupEnd();
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults(false);

        // Stats summary for target
        $statsBuilder = $this->db->table('ekinerja_target_skp ts')
            ->select('COUNT(*) as total_targets,
                      SUM(CASE WHEN ts.status = "1" THEN 1 ELSE 0 END) as approved,
                      SUM(CASE WHEN ts.status = "0" OR ts.status IS NULL THEN 1 ELSE 0 END) as pending,
                      SUM(CASE WHEN ts.status = "2" THEN 1 ELSE 0 END) as rejected');
        if (!empty($filters['tahun'])) {
            $statsBuilder->where('YEAR(ts.tgl_entri)', (int) $filters['tahun']);
        }
        $summary = $statsBuilder->get()->getRowArray() ?? [
            'total_targets' => 0, 'approved' => 0, 'pending' => 0, 'rejected' => 0
        ];

        $data = $builder->orderBy('ts.id_targetskp', 'DESC')
            ->limit($limit, $offset)
            ->get()->getResultArray();

        // Join fan-out can produce duplicate targets when legacy identifiers match multiple employees.
        $seen = [];
        $data = array_values(array_filter($data, static function ($row) use (&$seen) {
            $key = (string) ($row['id_targetskp'] ?? '');
            if ($key === '' || isset($seen[$key])) return false;
            $seen[$key] = true;
            return true;
        }));

        if ($offset === 0 && count($data) < $limit) {
            $total = count($data);
        }

        return [
            'total'   => $total,
            'summary' => $summary,
            'data'    => $data
        ];
    }

    public function saveTargetSkp(array $data)
    {
        $id = $this->cleanId($data['id_targetskp'] ?? null);
        $kdProgram = $this->cleanId($data['kd_programkerja'] ?? null);
        $idOutput = $this->cleanId($data['id_output'] ?? null);
        $idWaktu = $this->cleanId($data['id_waktu'] ?? null);
        $kdJabatan = $this->cleanId($data['kd_jabatan'] ?? null);
        $idPegawai = $this->cleanId($data['id_pegawai'] ?? null);

        $cleanSatuan = static function ($v): ?string {
            if ($v === null) return null;
            $s = trim((string) $v);
            if ($s === '' || in_array(strtolower($s), ['null', 'undefined', '0'], true)) {
                return null;
            }
            return $s;
        };

        $outputSatuan = $cleanSatuan($data['output_satuan'] ?? null);
        $waktuSatuan = $cleanSatuan($data['waktu_satuan'] ?? null) ?? 'Bulan';
        $mutu = (isset($data['mutu']) && trim((string) $data['mutu']) !== '') ? trim((string) $data['mutu']) : '100';

        $payload = [
            'uraian'          => $data['uraian'] ?? '',
            'ak'              => (isset($data['ak']) && $data['ak'] !== '') ? (float) $data['ak'] : 0,
            'output'          => (isset($data['output']) && $data['output'] !== '') ? (int) $data['output'] : 0,
            'output_satuan'   => $outputSatuan,
            'mutu'            => $mutu,
            'waktu'           => (isset($data['waktu']) && $data['waktu'] !== '') ? (int) $data['waktu'] : 1,
            'waktu_satuan'    => $waktuSatuan,
            'biaya'           => (isset($data['biaya']) && $data['biaya'] !== '') ? (float) $data['biaya'] : 0,
            'kd_programkerja' => $kdProgram,
            'id_output'       => $idOutput !== null ? (int) $idOutput : null,
            'id_waktu'        => $idWaktu !== null ? (int) $idWaktu : null,
            'kd_jabatan'      => $kdJabatan,
        ];

        if ($id !== null) {
            $exists = $this->db->table('ekinerja_target_skp')
                ->where('id_targetskp', (int) $id)
                ->countAllResults();
            if (!$exists) return 0;

            if ($idPegawai !== null) {
                $payload['id_pegawai'] = $idPegawai;
            }
            if (isset($data['status']) && $data['status'] !== '') {
                $payload['status'] = (string) $data['status'];
            }
            $this->db->table('ekinerja_target_skp')->where('id_targetskp', (int) $id)->update($payload);
            return (int) $id;
        }

        $payload['id_pegawai'] = $idPegawai;
        $payload['status'] = (isset($data['status']) && $data['status'] !== '') ? (string) $data['status'] : '0';
        $payload['tgl_entri'] = date('Y-m-d H:i:s');
        $this->db->table('ekinerja_target_skp')->insert($payload);
        return $this->db->insertID();
    }

    public function deleteTargetSkp(int $id): string
    {
        $row = $this->db->table('ekinerja_target_skp')
            ->select('id_targetskp, status')
            ->where('id_targetskp', $id)
            ->get()->getRowArray();
        if (!$row) {
            return 'not_found';
        }
        if ((string) ($row['status'] ?? '') === '1') {
            return 'approved';
        }

        $this->db->table('ekinerja_target_skp')
            ->where('id_targetskp', $id)
            ->delete();
        return 'deleted';
    }

    public function approveTargetSkp(array $ids, string $status = '1', ?string $catatan = null): int
    {
        $update = [
            'status' => $status
        ];

        if ($status === '1') {
            $update['tgl_approve'] = date('Y-m-d H:i:s');
            $update['tgl_reject'] = null;
            $update['status_tolak'] = null;
        } else {
            $update['tgl_reject'] = date('Y-m-d H:i:s');
            $update['status_tolak'] = $catatan ?? 'Ditolak oleh atasan';
        }

        $this->db->table('ekinerja_target_skp')
            ->whereIn('id_targetskp', $ids)
            ->groupStart()
                ->where('status', '0')
                ->orWhere('status', null)
            ->groupEnd()
            ->update($update);
        return (int) $this->db->affectedRows();
    }

    /**
     * 3. AKTIFITAS HARIAN (LOGBOOK)
     */
    public function getAktifitas(array $filters = [], int $limit = 50, int $offset = 0)
    {
        $builder = $this->db->table('ekinerja_aktifitas ea')
            ->select('ea.id_aktifitas, ea.aktifitas, ea.aktifitas_output,
                      COALESCE(NULLIF(NULLIF(NULLIF(ea.aktifitas_output_satuan, ""), "0"), "null"), b.nama_output) as aktifitas_output_satuan,
                      ea.jam_mulai, ea.jam_selesai, ea.id_target, ea.id_pegawai,
                      ea.aktifitas_status, ea.aktifitas_approve, ea.tgl_aktifitas,
                      ea.tgl_aktifitas_approve, ea.catatan, ea.id_output,
                      ts.uraian as nama_target_skp,
                      COALESCE(p.NAMA, pim.NAMA, pg.nama, ea.id_pegawai) as nama_pegawai,
                      COALESCE(p.NIP, pim.NIP, pg.nip, ea.id_pegawai) as NIP,
                      COALESCE(bg.BAGIAN, pg.bagian, "-") as nama_bagian,
                      COALESCE(pg.jabatan, "-") as nama_jabatan')
            ->join('m_satuan_output b', 'ea.id_output = b.id_output', 'left')
            ->join('ekinerja_target_skp ts', 'ea.id_target = ts.id_targetskp', 'left')
            ->join('pegawai p', 'ea.id_pegawai = p.NIP OR ea.id_pegawai = p.ID_PEGAWAI OR REPLACE(ea.id_pegawai, ".", "") = p.NIP', 'left')
            ->join('pegawai_id_mesin pim', 'ea.id_pegawai = pim.ID_PEGAWAI OR ea.id_pegawai = pim.NIP OR REPLACE(ea.id_pegawai, ".", "") = pim.NIP', 'left')
            ->join('pegawai_grand pg', 'ea.id_pegawai = pg.nip OR ea.id_pegawai = pg.id_pegawai', 'left')
            ->join('(SELECT * FROM detail_penempatan_pegawai WHERE KD_PENEMPATAN IN (SELECT MAX(KD_PENEMPATAN) FROM detail_penempatan_pegawai GROUP BY ID_PEGAWAI)) dpp', 'dpp.ID_PEGAWAI = p.ID_PEGAWAI', 'left')
            ->join('bagian bg', 'dpp.KD_BAGIAN = bg.KD_BAGIAN', 'left');

        $applyPeriodFilter = static function ($qb) use ($filters): void {
            $bulanRaw = trim((string) ($filters['bulan'] ?? ''));
            $tahunRaw = trim((string) ($filters['tahun'] ?? ''));

            if ($bulanRaw !== '' && preg_match('/^\d{4}-\d{1,2}$/', $bulanRaw)) {
                [$y, $m] = explode('-', $bulanRaw, 2);
                $qb->where('DATE_FORMAT(ea.tgl_aktifitas, "%Y-%m")', sprintf('%04d-%02d', (int) $y, (int) $m));
            } elseif ($bulanRaw !== '' && preg_match('/^\d{1,2}$/', $bulanRaw) && (int) $bulanRaw >= 1 && (int) $bulanRaw <= 12) {
                if ($tahunRaw !== '' && preg_match('/^\d{4}$/', $tahunRaw)) {
                    $qb->where('YEAR(ea.tgl_aktifitas)', (int) $tahunRaw);
                }
                $qb->where('MONTH(ea.tgl_aktifitas)', (int) $bulanRaw);
            } elseif ($tahunRaw !== '' && preg_match('/^\d{4}$/', $tahunRaw)) {
                $qb->where('YEAR(ea.tgl_aktifitas)', (int) $tahunRaw);
            }
        };

        $applyPeriodFilter($builder);

        if (!empty($filters['tgl_mulai'])) {
            $builder->where('ea.tgl_aktifitas >=', $filters['tgl_mulai'] . ' 00:00:00');
        }
        if (!empty($filters['tgl_sampai'])) {
            $builder->where('ea.tgl_aktifitas <=', $filters['tgl_sampai'] . ' 23:59:59');
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $builder->where('ea.aktifitas_status', (string) $filters['status']);
        }

        if (!empty($filters['kd_bagian'])) {
            $builder->where('dpp.KD_BAGIAN', $filters['kd_bagian']);
        }

        if (!empty($filters['id_pegawai'])) {
            $builder->groupStart()
                ->where('ea.id_pegawai', (string) $filters['id_pegawai'])
                ->orWhere('p.ID_PEGAWAI', (string) $filters['id_pegawai'])
                ->orWhere('p.NIP', (string) $filters['id_pegawai'])
                ->groupEnd();
        }

        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $builder->groupStart()
                ->like('ea.aktifitas', $s)
                ->orLike('ea.catatan', $s)
                ->orLike('ts.uraian', $s)
                ->orLike('p.NAMA', $s)
                ->orLike('p.NIP', $s)
                ->groupEnd();
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults(false);

        // Calculate summary for activities
        $statsBuilder = $this->db->table('ekinerja_aktifitas ea')
            ->select('COUNT(*) as total_aktifitas,
                      SUM(CASE WHEN ea.aktifitas_status = "1" THEN 1 ELSE 0 END) as approved,
                      SUM(CASE WHEN ea.aktifitas_status = "0" OR ea.aktifitas_status IS NULL THEN 1 ELSE 0 END) as pending,
                      SUM(CASE WHEN ea.aktifitas_status = "2" THEN 1 ELSE 0 END) as rejected');
        $applyPeriodFilter($statsBuilder);
        $summary = $statsBuilder->get()->getRowArray() ?? [
            'total_aktifitas' => 0, 'approved' => 0, 'pending' => 0, 'rejected' => 0
        ];

        $data = $builder->orderBy('ea.id_aktifitas', 'DESC')
            ->limit($limit, $offset)
            ->get()->getResultArray();

        // Join fan-out can produce duplicate activities when legacy identifiers match multiple employees.
        $seen = [];
        $data = array_values(array_filter($data, static function ($row) use (&$seen) {
            $key = (string) ($row['id_aktifitas'] ?? '');
            if ($key === '' || isset($seen[$key])) return false;
            $seen[$key] = true;
            return true;
        }));

        if ($offset === 0 && count($data) < $limit) {
            $total = count($data);
        }

        // Calculate duration for each record
        foreach ($data as &$row) {
            $jm = trim((string) ($row['jam_mulai'] ?? ''));
            $js = trim((string) ($row['jam_selesai'] ?? ''));
            if ($jm !== '' && $js !== '' && !str_starts_with($jm, '0000') && !str_starts_with($js, '0000')) {
                $t1 = strtotime($jm);
                $t2 = strtotime($js);
                $row['durasi_menit'] = ($t1 !== false && $t2 !== false && $t1 > 0 && $t2 > $t1)
                    ? round(($t2 - $t1) / 60)
                    : 0;
            } else {
                $row['durasi_menit'] = 0;
            }
        }

        return [
            'total'   => $total,
            'summary' => $summary,
            'data'    => $data
        ];
    }

    public function saveAktifitas(array $data)
    {
        $id = $this->cleanId($data['id_aktifitas'] ?? null);
        $idTarget = $this->cleanId($data['id_target'] ?? null);
        $idPegawai = $this->cleanId($data['id_pegawai'] ?? null);
        $idOutput = $this->cleanId($data['id_output'] ?? null);

        $satuan = isset($data['aktifitas_output_satuan']) ? trim((string) $data['aktifitas_output_satuan']) : null;
        if ($satuan === '' || in_array(strtolower((string) $satuan), ['null', 'undefined', '0'], true)) {
            $satuan = null;
        }

        $tgl = trim((string) ($data['tgl_aktifitas'] ?? '')) ?: date('Y-m-d H:i:s');
        $jamMulai = trim((string) ($data['jam_mulai'] ?? '')) ?: date('Y-m-d H:i:s');
        $jamSelesai = trim((string) ($data['jam_selesai'] ?? '')) ?: date('Y-m-d H:i:s');

        $payload = [
            'aktifitas'               => $data['aktifitas'] ?? '',
            'aktifitas_output'        => (isset($data['aktifitas_output']) && trim((string) $data['aktifitas_output']) !== '') ? (string) $data['aktifitas_output'] : '1',
            'aktifitas_output_satuan' => $satuan,
            'jam_mulai'               => $jamMulai,
            'jam_selesai'             => $jamSelesai,
            'id_target'               => $idTarget !== null ? (int) $idTarget : null,
            'tgl_aktifitas'           => $tgl,
            'catatan'                 => $data['catatan'] ?? null,
            'id_output'               => $idOutput !== null ? (int) $idOutput : null
        ];

        if ($id !== null) {
            $exists = $this->db->table('ekinerja_aktifitas')
                ->where('id_aktifitas', (int) $id)
                ->countAllResults();
            if (!$exists) return 0;

            if ($idPegawai !== null) {
                $payload['id_pegawai'] = $idPegawai;
            }
            if (isset($data['aktifitas_status']) && $data['aktifitas_status'] !== '') {
                $payload['aktifitas_status'] = (string) $data['aktifitas_status'];
            }
            $this->db->table('ekinerja_aktifitas')->where('id_aktifitas', (int) $id)->update($payload);
            return (int) $id;
        }

        $payload['id_pegawai'] = $idPegawai;
        $payload['aktifitas_status'] = (isset($data['aktifitas_status']) && $data['aktifitas_status'] !== '') ? (string) $data['aktifitas_status'] : '0';
        $this->db->table('ekinerja_aktifitas')->insert($payload);
        return $this->db->insertID();
    }

    public function approveAktifitas(int $idAktifitas, string $status = '1', ?string $catatan = null): string
    {
        $existing = $this->db->table('ekinerja_aktifitas')
            ->select('id_aktifitas, aktifitas_status')
            ->where('id_aktifitas', $idAktifitas)
            ->get()->getRowArray();
        if (!$existing) {
            return 'not_found';
        }
        $cur = trim((string) ($existing['aktifitas_status'] ?? '0'));
        if ($cur !== '' && $cur !== '0') {
            return 'already_processed';
        }

        $update = [
            'aktifitas_status'      => $status,
            'aktifitas_approve'     => ($status === '1') ? '1' : '0',
            'tgl_aktifitas_approve' => ($status === '1') ? date('Y-m-d H:i:s') : null
        ];

        if ($catatan !== null) {
            $update['catatan'] = $catatan;
        }

        $this->db->table('ekinerja_aktifitas')
            ->where('id_aktifitas', $idAktifitas)
            ->update($update);
        return 'updated';
    }

    public function getLaporanAktifitas(array $filters = []): array
    {
        $tahun = trim((string) ($filters['tahun'] ?? ''));
        $bulan = (int) ($filters['bulan'] ?? 0);
        $idPegawai = trim((string) ($filters['id_pegawai'] ?? ''));

        $aktFilters = [];
        if (preg_match('/^\d{4}$/', $tahun) && $bulan >= 1 && $bulan <= 12) {
            $aktFilters['bulan'] = sprintf('%04d-%02d', (int) $tahun, $bulan);
        } elseif (preg_match('/^\d{4}$/', $tahun)) {
            $aktFilters['tahun'] = (int) $tahun;
        }
        if ($idPegawai !== '') {
            $aktFilters['id_pegawai'] = $idPegawai;
        }

        $res = $this->getAktifitas($aktFilters, 1000, 0);
        $rows = $res['data'] ?? [];

        if (!preg_match('/^\d{4}$/', $tahun) && $bulan >= 1 && $bulan <= 12) {
            $rows = array_values(array_filter($rows, static function ($r) use ($bulan) {
                $tgl = (string) ($r['tgl_aktifitas'] ?? '');
                if (strlen($tgl) < 7) return false;
                return (int) substr($tgl, 5, 2) === $bulan;
            }));
        }

        $totalDurasi = 0;
        foreach ($rows as $r) {
            $totalDurasi += (int) ($r['durasi_menit'] ?? 0);
        }

        $pegawai = $idPegawai !== ''
            ? $this->resolveProfilLengkap($idPegawai)
            : [
                'id_pegawai'  => '',
                'nama'        => '-',
                'nip'         => '-',
                'pangkat_gol' => '-',
                'jabatan'     => '-',
                'unit_kerja'  => '-',
            ];

        $penilai = $this->resolvePejabatPenilai($idPegawai !== '' ? $pegawai : null);

        return [
            'penilai'         => $penilai,
            'pegawai'         => $pegawai,
            'total_aktifitas' => count($rows),
            'total_durasi'    => $totalDurasi,
            'data'            => array_values($rows),
        ];
    }

    private function resolveProfilLengkap(string $key): array
    {
        $key = trim($key);
        $empty = [
            'id_pegawai'  => $key,
            'nama'        => '-',
            'nip'         => '-',
            'pangkat_gol' => '-',
            'jabatan'     => '-',
            'unit_kerja'  => '-',
        ];
        if ($key === '') return $empty;

        $stripped = str_replace('.', '', $key);
        $row = $this->db->query(
            "SELECT p.ID_PEGAWAI, p.NIP, p.NAMA,
                    pkt.PANGKAT, g.GOLONGAN, j.JABATAN, b.BAGIAN
             FROM pegawai p
             LEFT JOIN detail_penempatan_pegawai dp ON dp.ID_PEGAWAI = p.ID_PEGAWAI
             LEFT JOIN jabatan j ON j.KD_JABATAN = dp.KD_JABATAN
             LEFT JOIN pangkat pkt ON pkt.KD_PANGKAT = dp.KD_PANGKAT
             LEFT JOIN golongan g ON g.KD_GOLONGAN = dp.KD_GOLONGAN
             LEFT JOIN bagian b ON b.KD_BAGIAN = dp.KD_BAGIAN
             WHERE p.ID_PEGAWAI = ? OR p.NIP = ? OR REPLACE(p.NIP, '.', '') = ?
             ORDER BY dp.TANGGAL_MULAI DESC, dp.KD_PENEMPATAN DESC
             LIMIT 1",
            [$key, $key, $stripped]
        )->getRowArray();

        if ($row) {
            $pangkat = trim((string) ($row['PANGKAT'] ?? ''));
            $golongan = trim((string) ($row['GOLONGAN'] ?? ''));
            $parts = array_values(array_filter([$pangkat, $golongan], static fn($v) => $v !== '' && $v !== '-'));
            $pangkatGol = $parts ? implode(' / ', $parts) : '-';

            return [
                'id_pegawai'  => (string) ($row['ID_PEGAWAI'] ?? $key),
                'nama'        => trim((string) ($row['NAMA'] ?? '')) ?: '-',
                'nip'         => trim((string) ($row['NIP'] ?? '')) ?: '-',
                'pangkat_gol' => $pangkatGol,
                'jabatan'     => trim((string) ($row['JABATAN'] ?? '')) ?: '-',
                'unit_kerja'  => trim((string) ($row['BAGIAN'] ?? '')) ?: '-',
            ];
        }

        $legacy = $this->db->table('pegawai_id_mesin')
            ->select('ID_PEGAWAI, NIP, NAMA')
            ->groupStart()
                ->where('ID_PEGAWAI', $key)
                ->orWhere('NIP', $key)
                ->orWhere('NIP', $stripped)
            ->groupEnd()
            ->get()->getRowArray();

        $grand = $this->db->table('pegawai_grand')
            ->select('id_pegawai, nip, nama, bagian, jabatan')
            ->groupStart()
                ->where('id_pegawai', $key)
                ->orWhere('nip', $key)
                ->orWhere('nip', $stripped)
            ->groupEnd()
            ->get()->getRowArray();

        if ($legacy || $grand) {
            return [
                'id_pegawai'  => (string) ($legacy['ID_PEGAWAI'] ?? $grand['id_pegawai'] ?? $key),
                'nama'        => trim((string) ($legacy['NAMA'] ?? $grand['nama'] ?? '')) ?: $key,
                'nip'         => trim((string) ($legacy['NIP'] ?? $grand['nip'] ?? '')) ?: $key,
                'pangkat_gol' => '-',
                'jabatan'     => trim((string) ($grand['jabatan'] ?? '')) ?: '-',
                'unit_kerja'  => trim((string) ($grand['bagian'] ?? '')) ?: '-',
            ];
        }

        return [
            'id_pegawai'  => $key,
            'nama'        => $key,
            'nip'         => $key,
            'pangkat_gol' => '-',
            'jabatan'     => '-',
            'unit_kerja'  => '-',
        ];
    }

    private function resolvePejabatPenilai(?array $pegawaiProfile = null): array
    {
        if ($pegawaiProfile && !empty($pegawaiProfile['nip']) && $pegawaiProfile['nip'] !== '-') {
            $nip = trim((string) $pegawaiProfile['nip']);
            $stripped = str_replace('.', '', $nip);
            $route = $this->db->query(
                "SELECT nip_atasan
                 FROM ekinerja_route_approval
                 WHERE nip = ? OR REPLACE(nip, '.', '') = ?
                 ORDER BY level_atasan ASC
                 LIMIT 1",
                [$nip, $stripped]
            )->getRowArray();

            $nipAtasan = trim((string) ($route['nip_atasan'] ?? ''));
            if ($nipAtasan !== '') {
                $resolved = $this->resolveProfilLengkap($nipAtasan);
                if ($resolved['nip'] === '-') $resolved['nip'] = $nipAtasan;
                return $resolved;
            }
        }

        $setting = $this->db->query(
            "SELECT setting, setting2
             FROM setting
             WHERE komponen = 'PEJABAT_PENILAI'
             ORDER BY aktif DESC, id DESC
             LIMIT 1"
        )->getRowArray();

        if ($setting) {
            $settingNama = trim((string) ($setting['setting'] ?? ''));
            $settingNip = trim((string) ($setting['setting2'] ?? ''));
            $resolved = $settingNip !== '' ? $this->resolveProfilLengkap($settingNip) : [
                'id_pegawai'  => '',
                'nama'        => '-',
                'nip'         => '-',
                'pangkat_gol' => '-',
                'jabatan'     => '-',
                'unit_kerja'  => '-',
            ];
            if ($settingNama !== '' && ($resolved['nama'] === '-' || $resolved['nama'] === $settingNip)) {
                $resolved['nama'] = $settingNama;
            }
            if ($settingNip !== '' && $resolved['nip'] === '-') {
                $resolved['nip'] = $settingNip;
            }
            return $resolved;
        }

        return [
            'id_pegawai'  => '',
            'nama'        => '-',
            'nip'         => '-',
            'pangkat_gol' => '-',
            'jabatan'     => '-',
            'unit_kerja'  => '-',
        ];
    }

    /**
     * 4. REALISASI SKP & PERHITUNGAN CAPAIAN
     */
    public function getRealisasiSkp(array $filters = [], int $limit = 50, int $offset = 0)
    {
        $builder = $this->db->table('ekinerja_realisasi_skp r')
            ->select('r.id_realisasiskp, r.id_target, r.ak as realisasi_ak, r.output as realisasi_output,
                      COALESCE(NULLIF(NULLIF(NULLIF(r.output_satuan, ""), "0"), "null"), b.nama_output) as output_satuan,
                      r.mutu as realisasi_mutu, r.waktu as realisasi_waktu,
                      COALESCE(NULLIF(NULLIF(NULLIF(r.waktu_satuan, ""), "0"), "null"), c.nama_waktu) as waktu_satuan,
                      r.biaya as realisasi_biaya, r.status as realisasi_status, r.tgl_entri,
                      r.tgl_approve, r.status_tolak, r.id_pegawai,
                      ts.uraian as nama_target_skp, ts.output as target_output,
                      ts.mutu as target_mutu, ts.waktu as target_waktu, ts.biaya as target_biaya,
                      ts.ak as target_ak,
                      COALESCE(NULLIF(NULLIF(NULLIF(ts.output_satuan, ""), "0"), "null"), bo.nama_output) as target_output_satuan,
                      COALESCE(NULLIF(NULLIF(NULLIF(ts.waktu_satuan, ""), "0"), "null"), cw.nama_waktu) as target_waktu_satuan,
                      COALESCE(p.NAMA, pim.NAMA, pg.nama, r.id_pegawai) as nama_pegawai,
                      COALESCE(p.NIP, pim.NIP, pg.nip, r.id_pegawai) as NIP,
                      COALESCE(bg.BAGIAN, pg.bagian, "-") as nama_bagian,
                      COALESCE(pg.jabatan, "-") as nama_jabatan')
            ->join('ekinerja_target_skp ts', 'r.id_target = ts.id_targetskp', 'left')
            ->join('m_satuan_output b', 'r.id_output = b.id_output', 'left')
            ->join('m_satuan_waktu c', 'r.id_waktu = c.id_waktu', 'left')
            ->join('m_satuan_output bo', 'ts.id_output = bo.id_output', 'left')
            ->join('m_satuan_waktu cw', 'ts.id_waktu = cw.id_waktu', 'left')
            ->join('pegawai p', 'r.id_pegawai = p.NIP OR r.id_pegawai = p.ID_PEGAWAI OR REPLACE(r.id_pegawai, ".", "") = p.NIP', 'left')
            ->join('pegawai_id_mesin pim', 'r.id_pegawai = pim.ID_PEGAWAI OR r.id_pegawai = pim.NIP OR REPLACE(r.id_pegawai, ".", "") = pim.NIP', 'left')
            ->join('pegawai_grand pg', 'r.id_pegawai = pg.nip OR r.id_pegawai = pg.id_pegawai', 'left')
            ->join('(SELECT * FROM detail_penempatan_pegawai WHERE KD_PENEMPATAN IN (SELECT MAX(KD_PENEMPATAN) FROM detail_penempatan_pegawai GROUP BY ID_PEGAWAI)) dpp', 'dpp.ID_PEGAWAI = p.ID_PEGAWAI', 'left')
            ->join('bagian bg', 'dpp.KD_BAGIAN = bg.KD_BAGIAN', 'left');

        if (!empty($filters['tahun'])) {
            $builder->where('YEAR(r.tgl_entri)', (int) $filters['tahun']);
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $st = (string) $filters['status'];
            if ($st === '2') {
                $builder->where('r.status_tolak', '1');
            } elseif ($st === '0') {
                $builder->groupStart()
                    ->where('r.status', '0')
                    ->orWhere('r.status IS NULL', null, false)
                    ->groupEnd()
                    ->groupStart()
                        ->where('r.status_tolak IS NULL', null, false)
                        ->orWhere('r.status_tolak !=', '1')
                    ->groupEnd();
            } else {
                $builder->where('r.status', $st);
            }
        }

        if (!empty($filters['kd_bagian'])) {
            $builder->where('dpp.KD_BAGIAN', $filters['kd_bagian']);
        }

        if (!empty($filters['id_pegawai'])) {
            $builder->groupStart()
                ->where('r.id_pegawai', (string) $filters['id_pegawai'])
                ->orWhere('p.ID_PEGAWAI', (string) $filters['id_pegawai'])
                ->orWhere('p.NIP', (string) $filters['id_pegawai'])
                ->groupEnd();
        }

        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $builder->groupStart()
                ->like('ts.uraian', $s)
                ->orLike('p.NAMA', $s)
                ->orLike('p.NIP', $s)
                ->groupEnd();
        }

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults(false);

        $data = $builder->orderBy('r.id_realisasiskp', 'DESC')
            ->limit($limit, $offset)
            ->get()->getResultArray();

        // Join fan-out can produce duplicate realisasi when legacy identifiers match multiple employees.
        $seen = [];
        $data = array_values(array_filter($data, static function ($row) use (&$seen) {
            $key = (string) ($row['id_realisasiskp'] ?? '');
            if ($key === '' || isset($seen[$key])) return false;
            $seen[$key] = true;
            return true;
        }));

        if ($offset === 0 && count($data) < $limit) {
            $total = count($data);
        }

        $sumCapaian = 0;
        $countEvaluated = 0;

        foreach ($data as &$row) {
            $tgtOut = (float) ($row['target_output'] ?? 1);
            if ($tgtOut <= 0) $tgtOut = 1;
            $relOut = max(0.0, (float) ($row['realisasi_output'] ?? 0));
            $hitungOut = max(0.0, round(($relOut / $tgtOut) * 100, 2));

            $tgtMutu = (float) ($row['target_mutu'] ?? 100);
            if ($tgtMutu <= 0) $tgtMutu = 100;
            $relMutu = max(0.0, (float) ($row['realisasi_mutu'] ?? 0));
            $hitungMutu = max(0.0, round(($relMutu / $tgtMutu) * 100, 2));

            $tgtWkt = (float) ($row['target_waktu'] ?? 1);
            if ($tgtWkt <= 0) $tgtWkt = 1;
            $relWkt = ($row['realisasi_waktu'] !== null && $row['realisasi_waktu'] !== '') ? (float) $row['realisasi_waktu'] : 0.0;
            $hitungWkt = ($relWkt <= 0.0)
                ? 0.0
                : max(0.0, round((((1.76 * $tgtWkt) - $relWkt) / $tgtWkt) * 100, 2));

            $penghitungan = round($hitungOut + $hitungMutu + $hitungWkt, 2);
            $capaian = round($penghitungan / 3, 2);

            $row['hitung_output'] = $hitungOut;
            $row['hitung_mutu']   = $hitungMutu;
            $row['hitung_waktu']  = $hitungWkt;
            $row['penghitungan']  = $penghitungan;
            $row['capaian_skp']   = $capaian;

            if ($capaian >= 91) {
                $row['kategori_capaian'] = 'Sangat Baik';
                $row['badge_class'] = 'bg-success';
            } elseif ($capaian >= 76) {
                $row['kategori_capaian'] = 'Baik';
                $row['badge_class'] = 'bg-primary';
            } elseif ($capaian >= 61) {
                $row['kategori_capaian'] = 'Cukup';
                $row['badge_class'] = 'bg-info';
            } elseif ($capaian >= 51) {
                $row['kategori_capaian'] = 'Kurang';
                $row['badge_class'] = 'bg-warning';
            } else {
                $row['kategori_capaian'] = 'Buruk';
                $row['badge_class'] = 'bg-danger';
            }

            $sumCapaian += $capaian;
            $countEvaluated++;
        }

        $avgCapaian = ($countEvaluated > 0) ? round($sumCapaian / $countEvaluated, 2) : 0;

        return [
            'total'   => $total,
            'summary' => [
                'total_realisasi' => $total,
                'avg_capaian'     => $avgCapaian,
                'evaluated_count' => $countEvaluated
            ],
            'data'    => $data
        ];
    }

    /**
     * Batch update realisasi rows (inline "Proses" on the Tugas Pokok table).
     * Only drafts (status not approved) are updated, matching legacy behaviour.
     */
    public function saveRealisasiSkpBatch(array $rows): int
    {
        $updated = 0;

        foreach ($rows as $row) {
            $id = (int) ($row['id_realisasiskp'] ?? 0);
            if ($id <= 0) continue;

            $exists = $this->db->table('ekinerja_realisasi_skp')
                ->where('id_realisasiskp', $id)
                ->groupStart()
                    ->where('status IS NULL')
                    ->orWhere('status !=', '1')
                ->groupEnd()
                ->groupStart()
                    ->where('status_tolak IS NULL')
                    ->orWhere('status_tolak !=', '1')
                ->groupEnd()
                ->countAllResults();
            if (!$exists) continue;

            $mutuVal = (isset($row['mutu']) && $row['mutu'] !== '' && is_numeric($row['mutu']))
                ? (string) round(max(0.0, min(100.0, (float) $row['mutu'])), 2)
                : '0';

            $this->db->table('ekinerja_realisasi_skp')->where('id_realisasiskp', $id)->update([
                'output' => max(0, (int) ($row['output'] ?? 0)),
                'mutu'   => $mutuVal,
                'waktu'  => max(0, (int) ($row['waktu'] ?? 0)),
                'biaya'  => max(0.0, (float) ($row['biaya'] ?? 0)),
            ]);
            $updated++;
        }

        return $updated;
    }

    public function saveRealisasiSkp(array $data)
    {
        $id = $this->cleanId($data['id_realisasiskp'] ?? null);
        $idTarget = $this->cleanId($data['id_target'] ?? null);
        $idPegawai = $this->cleanId($data['id_pegawai'] ?? null);
        $mutuVal = (isset($data['mutu']) && trim((string) $data['mutu']) !== '')
            ? (string) round(max(0.0, min(100.0, (float) $data['mutu'])), 2)
            : '100';
        $waktuSatuan = (isset($data['waktu_satuan']) && trim((string) $data['waktu_satuan']) !== '' && !in_array(strtolower(trim((string) $data['waktu_satuan'])), ['null', 'undefined', '0'], true))
            ? trim((string) $data['waktu_satuan'])
            : 'Bulan';

        $payload = [
            'id_target'     => $idTarget !== null ? (int) $idTarget : null,
            'ak'            => (isset($data['ak']) && $data['ak'] !== '') ? max(0.0, (float) $data['ak']) : null,
            'output'        => (isset($data['output']) && $data['output'] !== '') ? max(0, (int) $data['output']) : 0,
            'output_satuan' => $data['output_satuan'] ?? null,
            'mutu'          => $mutuVal,
            'waktu'         => (isset($data['waktu']) && $data['waktu'] !== '') ? max(0, (int) $data['waktu']) : 1,
            'waktu_satuan'  => $waktuSatuan,
            'biaya'         => (isset($data['biaya']) && $data['biaya'] !== '') ? max(0.0, (float) $data['biaya']) : 0,
        ];

        if ($id !== null) {
            $exists = $this->db->table('ekinerja_realisasi_skp')
                ->where('id_realisasiskp', (int) $id)
                ->countAllResults();
            if (!$exists) return 0;

            if ($idPegawai !== null) {
                $payload['id_pegawai'] = $idPegawai;
            }
            if (isset($data['status']) && $data['status'] !== '') {
                $payload['status'] = (string) $data['status'];
            }
            $this->db->table('ekinerja_realisasi_skp')->where('id_realisasiskp', (int) $id)->update($payload);
            return (int) $id;
        }

        $payload['id_pegawai'] = $idPegawai;
        $payload['status'] = (isset($data['status']) && $data['status'] !== '') ? (string) $data['status'] : '0';
        $payload['tgl_entri'] = date('Y-m-d H:i:s');
        $this->db->table('ekinerja_realisasi_skp')->insert($payload);
        return $this->db->insertID();
    }

    public function approveRealisasiSkp(array $ids, string $status = '1'): int
    {
        if ($status === '1') {
            $update = [
                'status'       => '1',
                'tgl_approve'  => date('Y-m-d H:i:s'),
                'status_tolak' => null
            ];
        } else {
            $update = [
                'status'       => '0',
                'tgl_approve'  => null,
                'status_tolak' => '1'
            ];
        }

        $this->db->table('ekinerja_realisasi_skp')
            ->whereIn('id_realisasiskp', $ids)
            ->groupStart()
                ->where('status IS NULL')
                ->orWhere('status !=', '1')
            ->groupEnd()
            ->groupStart()
                ->where('status_tolak IS NULL')
                ->orWhere('status_tolak !=', '1')
            ->groupEnd()
            ->update($update);
        return (int) $this->db->affectedRows();
    }

    public function getLaporanSkp(array $filters = []): array
    {
        $tahun = trim((string) ($filters['tahun'] ?? ''));
        $idPegawai = trim((string) ($filters['id_pegawai'] ?? ''));

        $realFilters = [];
        if (preg_match('/^\d{4}$/', $tahun)) {
            $realFilters['tahun'] = (int) $tahun;
        }
        if ($idPegawai !== '') {
            $realFilters['id_pegawai'] = $idPegawai;
        }

        $res = $this->getRealisasiSkp($realFilters, 1000, 0);
        $rows = $res['data'] ?? [];
        $count = count($rows);

        $sum = 0.0;
        foreach ($rows as $r) {
            $sum += (float) ($r['capaian_skp'] ?? 0);
        }

        $nilaiCapaian = $count > 0 ? round($sum / $count, 2) : 0.0;
        $predikat = $count > 0 ? $this->ekinerjaPredikat($nilaiCapaian) : '-';

        $pegawai = $idPegawai !== ''
            ? $this->resolveProfilLengkap($idPegawai)
            : [
                'id_pegawai'  => '',
                'nama'        => '-',
                'nip'         => '-',
                'pangkat_gol' => '-',
                'jabatan'     => '-',
                'unit_kerja'  => '-',
            ];

        $penilai = $this->resolvePejabatPenilai($idPegawai !== '' ? $pegawai : null);

        return [
            'penilai'           => $penilai,
            'pegawai'           => $pegawai,
            'total'             => $count,
            'nilai_capaian_skp' => $nilaiCapaian,
            'predikat'          => $predikat,
            'data'              => array_values($rows),
        ];
    }

    /**
     * 5. PENILAIAN PERILAKU & PRESTASI KERJA
     */
    public function getPenilaian(array $filters = [], int $limit = 50, int $offset = 0)
    public function getPenilaian(array $filters = [], int $limit = 50, int $offset = 0)
    {
        $mode = $filters['mode'] ?? 'rekap';

        $latestDppJoin = '(SELECT d1.ID_PEGAWAI, d1.KD_BAGIAN
                          FROM detail_penempatan_pegawai d1
                          INNER JOIN (
                              SELECT ID_PEGAWAI, MAX(KD_PENEMPATAN) AS max_kp
                              FROM detail_penempatan_pegawai
                              GROUP BY ID_PEGAWAI
                          ) d2 ON d1.ID_PEGAWAI = d2.ID_PEGAWAI AND d1.KD_PENEMPATAN = d2.max_kp) dpp';

        if ($mode === 'detail') {
            $builder = $this->db->table('penilaian_ekinerja pe')
                ->select('pe.id_penilaian, pe.id_standar_penilaian, pe.nilai, pe.skor,
                          pe.id_pegawai, pe.periode,
                          COALESCE(p.NAMA, pim.NAMA, pg.nama, pe.id_pegawai) as nama_pegawai,
                          COALESCE(p.NIP, pim.NIP, pg.nip, pe.id_pegawai) as NIP,
                          COALESCE(bg.BAGIAN, pg.bagian, "-") as nama_bagian,
                          sp.standar_penilaian, sp.bobot')
                ->join('master_standar_penilaian sp', 'pe.id_standar_penilaian = sp.id_standar_penilaian', 'left')
                ->join('pegawai p', 'CONVERT(pe.id_pegawai USING latin1) = p.NIP OR CONVERT(pe.id_pegawai USING latin1) = CAST(p.ID_PEGAWAI AS CHAR) OR REPLACE(CONVERT(pe.id_pegawai USING latin1), ".", "") = p.NIP', 'left')
                ->join('pegawai_id_mesin pim', 'CONVERT(pe.id_pegawai USING latin1) = CAST(pim.ID_PEGAWAI AS CHAR) OR CONVERT(pe.id_pegawai USING latin1) = pim.NIP OR REPLACE(CONVERT(pe.id_pegawai USING latin1), ".", "") = pim.NIP', 'left')
                ->join('pegawai_grand pg', 'CONVERT(pe.id_pegawai USING latin1) = pg.nip OR CONVERT(pe.id_pegawai USING latin1) = pg.id_pegawai', 'left')
                ->join($latestDppJoin, 'dpp.ID_PEGAWAI = p.ID_PEGAWAI', 'left')
                ->join('bagian bg', 'dpp.KD_BAGIAN = bg.KD_BAGIAN', 'left')
                ->where('pe.id_standar_penilaian >', 0);

            if (!empty($filters['periode'])) {
                $builder->where('pe.periode', $filters['periode']);
            }
            if (!empty($filters['kd_bagian'])) {
                $builder->where('dpp.KD_BAGIAN', $filters['kd_bagian']);
            }
            if (!empty($filters['id_pegawai'])) {
                $builder->where('pe.id_pegawai', $filters['id_pegawai']);
            }

            $countBuilder = clone $builder;
            $total = $countBuilder->countAllResults(false);
            $data = $builder->orderBy('pe.id_penilaian', 'DESC')->limit($limit, $offset)->get()->getResultArray();

            return ['total' => $total, 'data' => $data];
        }

        // Mode: Rekap (Aggregated per employee per period)
        $builder = $this->db->table('penilaian_ekinerja pe')
            ->select('pe.id_pegawai, pe.periode,
                      ROUND(AVG(pe.nilai), 2) as rata_nilai,
                      ROUND(SUM(pe.skor), 2) as total_skor,
                      COUNT(pe.id_standar_penilaian) as jml_kriteria,
                      MAX(COALESCE(p.NAMA, pim.NAMA, pg.nama, pe.id_pegawai)) as nama_pegawai,
                      MAX(COALESCE(p.NIP, pim.NIP, pg.nip, pe.id_pegawai)) as NIP,
                      MAX(COALESCE(bg.BAGIAN, pg.bagian, "-")) as nama_bagian,
                      MAX(COALESCE(pg.jabatan, "-")) as nama_jabatan')
            ->join('pegawai p', 'CONVERT(pe.id_pegawai USING latin1) = p.NIP OR CONVERT(pe.id_pegawai USING latin1) = CAST(p.ID_PEGAWAI AS CHAR) OR REPLACE(CONVERT(pe.id_pegawai USING latin1), ".", "") = p.NIP', 'left')
            ->join('pegawai_id_mesin pim', 'CONVERT(pe.id_pegawai USING latin1) = CAST(pim.ID_PEGAWAI AS CHAR) OR CONVERT(pe.id_pegawai USING latin1) = pim.NIP OR REPLACE(CONVERT(pe.id_pegawai USING latin1), ".", "") = pim.NIP', 'left')
            ->join('pegawai_grand pg', 'CONVERT(pe.id_pegawai USING latin1) = pg.nip OR CONVERT(pe.id_pegawai USING latin1) = pg.id_pegawai', 'left')
            ->join($latestDppJoin, 'dpp.ID_PEGAWAI = p.ID_PEGAWAI', 'left')
            ->join('bagian bg', 'dpp.KD_BAGIAN = bg.KD_BAGIAN', 'left')
            ->where('pe.periode !=', '')
            ->where('pe.id_standar_penilaian >', 0);

        if (!empty($filters['periode'])) {
            $builder->where('pe.periode', $filters['periode']);
        }

        if (!empty($filters['kd_bagian'])) {
            $builder->where('dpp.KD_BAGIAN', $filters['kd_bagian']);
        }

        if (!empty($filters['id_pegawai'])) {
            $builder->where('pe.id_pegawai', (string) $filters['id_pegawai']);
        }

        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $builder->groupStart()
                ->like('p.NAMA', $s)
                ->orLike('pim.NAMA', $s)
                ->orLike('pg.nama', $s)
                ->orLike('pe.id_pegawai', $s)
                ->orLike('pe.periode', $s)
                ->groupEnd();
        }

        $builder->groupBy('pe.id_pegawai, pe.periode');

        $countBuilder = clone $builder;
        $total = $countBuilder->countAllResults(false);

        $data = $builder->orderBy('pe.periode', 'DESC')
            ->orderBy('total_skor', 'DESC')
            ->limit($limit, $offset)
            ->get()->getResultArray();

        // Map evaluation score label using 0-100 scale (total_skor / 5)
        foreach ($data as &$row) {
            $score = round(((float) ($row['total_skor'] ?? 0)) / 5, 2);
            if ($score >= 91) {
                $row['predikat'] = 'Sangat Baik';
                $row['predikat_class'] = 'bg-success';
            } elseif ($score >= 76) {
                $row['predikat'] = 'Baik';
                $row['predikat_class'] = 'bg-primary';
            } elseif ($score >= 61) {
                $row['predikat'] = 'Cukup';
                $row['predikat_class'] = 'bg-info';
            } elseif ($score >= 51) {
                $row['predikat'] = 'Kurang';
                $row['predikat_class'] = 'bg-warning';
            } else {
                $row['predikat'] = 'Buruk';
                $row['predikat_class'] = 'bg-danger';
            }
        }

        return [
            'total' => $total,
            'data'  => $data
        ];
    }

    public function getDetailPerilaku(string $idPegawai, string $tahun)
    {
        return $this->db->table('ekinerja_detail_perilaku dp')
            ->select('dp.id_detperilaku_peg, dp.id_perilaku, dp.id_pegawai, dp.tahun,
                      dp.nilai, dp.status, mp.perilaku as nama_perilaku')
            ->join('ekinerja_master_perilaku mp', 'dp.id_perilaku = mp.id_perilaku', 'left')
            ->where('dp.id_pegawai', $idPegawai)
            ->where('dp.tahun', $tahun)
            ->orderBy('dp.id_perilaku', 'ASC')
            ->get()->getResultArray();
    }

    public function saveDetailPerilaku(array $data): int
    {
        $idPegawai = (string) $data['id_pegawai'];
        $tahun = (string) ($data['tahun'] ?? date('Y'));
        $scores = $data['perilaku_scores'] ?? [];
        if (is_string($scores)) {
            $decoded = json_decode($scores, true);
            $scores = is_array($decoded) ? $decoded : [];
        }
        $saved = 0;

        foreach ($scores as $item) {
            if (!is_array($item)) continue;
            $idPerilaku = (int) ($item['id_perilaku'] ?? 0);
            if ($idPerilaku <= 0 || !isset($item['nilai']) || $item['nilai'] === '') continue;

            $nilai = max(0, min(100, (float) $item['nilai']));

            $existing = $this->db->table('ekinerja_detail_perilaku')
                ->where('id_pegawai', $idPegawai)
                ->where('tahun', $tahun)
                ->where('id_perilaku', $idPerilaku)
                ->get()->getRowArray();

            if ($existing) {
                $this->db->table('ekinerja_detail_perilaku')
                    ->where('id_detperilaku_peg', $existing['id_detperilaku_peg'])
                    ->update([
                        'nilai'     => $nilai,
                        'tgl_entri' => date('Y-m-d H:i:s')
                    ]);
            } else {
                $this->db->table('ekinerja_detail_perilaku')->insert([
                    'id_perilaku' => $idPerilaku,
                    'id_pegawai'  => $idPegawai,
                    'tahun'       => $tahun,
                    'tgl_entri'   => date('Y-m-d H:i:s'),
                    'nilai'       => $nilai
                ]);
            }
            $saved++;
        }

        return $saved;
    }

    /**
     * 7. DATA eKINERJA (import / simpan / cetak / rekap)
     */
    public function getEkinerjaMaster()
    {
        $standar = $this->db->table('master_standar_penilaian')
            ->orderBy('kd_jabatan', 'ASC')
            ->orderBy('id_standar_penilaian', 'ASC')
            ->get()->getResultArray();

        $tahun = $this->db->query(
            "SELECT DISTINCT CAST(SUBSTRING_INDEX(REPLACE(periode, ' ', ''), '-', -1) AS UNSIGNED) tahun
             FROM penilaian_ekinerja
             WHERE periode LIKE '%-%'
             ORDER BY tahun DESC"
        )->getResultArray();

        $tahunList = [];
        foreach ($tahun as $row) {
            $t = (int) ($row['tahun'] ?? 0);
            if ($t >= 2000 && $t <= 2200) $tahunList[] = $t;
        }
        if (!in_array((int) date('Y'), $tahunList, true)) {
            array_unshift($tahunList, (int) date('Y'));
        }
        $tahunList = array_values(array_unique($tahunList));
        rsort($tahunList);

        return [
            'bagian'            => $this->getBagianList(),
            'standar_penilaian' => $standar,
            'tahun'             => $tahunList
        ];
    }

    /**
     * Detail nilai eKinerja satu pegawai pada bulan/tahun tertentu
     */
    public function getEkinerjaDetail($idPegawai, $bulan, $tahun)
    {
        $bulan = (int) $bulan;
        $tahun = (int) $tahun;

        if ($bulan < 1 || $bulan > 12 || $tahun < 2000) {
            return ['pegawai' => null, 'rows' => [], 'total_skor' => 0, 'nilai_akhir' => 0, 'predikat' => '-'];
        }

        $periode = $bulan . '-' . $tahun;
        $paddedPeriode = sprintf('%02d-%04d', $bulan, $tahun);
        $identitas = $this->resolveEkinerjaPegawai((string) $idPegawai);
        $candidates = array_values(array_unique(array_filter([
            (string) $idPegawai,
            $identitas['id_pegawai'] ?? null,
            $identitas['nip'] ?? null,
            isset($identitas['nip']) ? str_replace('.', '', (string) $identitas['nip']) : null
        ], static fn($v) => $v !== null && $v !== '')));

        $in = implode(',', array_fill(0, count($candidates), '?'));
        $sql = "SELECT pe.id_standar_penilaian, pe.nilai, pe.skor,
                       sp.standar_penilaian, sp.bobot
                FROM penilaian_ekinerja pe
                LEFT JOIN master_standar_penilaian sp
                       ON sp.id_standar_penilaian = pe.id_standar_penilaian
                WHERE REPLACE(pe.periode, ' ', '') IN (?, ?)
                  AND pe.id_standar_penilaian > 0
                  AND pe.id_pegawai IN ($in)
                ORDER BY pe.id_standar_penilaian ASC";

        $rows = $this->db->query($sql, array_merge([$periode, $paddedPeriode], $candidates))->getResultArray();

        $total = 0.0;
        foreach ($rows as &$row) {
            $total += (float) ($row['skor'] ?? 0);
        }
        unset($row);

        $nilaiAkhir = round($total / 5, 2);

        return [
            'pegawai'     => $identitas,
            'rows'        => $rows,
            'total_skor'  => round($total, 2),
            'nilai_akhir' => $nilaiAkhir,
            'predikat'    => $this->ekinerjaPredikat($nilaiAkhir)
        ];
    }

    /**
     * Rekap nilai eKinerja per pegawai per bulan dalam satu tahun
     */
    public function getEkinerjaRekap($tahun, $kdBagian = null)
    {
        $tahun = (int) $tahun;
        if ($tahun < 2000) {
            return ['tahun' => $tahun, 'rows' => [], 'total' => 0, 'bagian' => '-'];
        }

        $bagianMap = [];
        foreach ($this->getBagianList() as $b) {
            $bagianMap[(string) $b['KD_BAGIAN']] = $b['BAGIAN'];
        }

        $bagianFilter = null;
        if (!empty($kdBagian) && $kdBagian !== 'all' && $kdBagian !== '-') {
            $bagianFilter = $bagianMap[(string) $kdBagian] ?? null;
            if ($bagianFilter === null) {
                return ['tahun' => $tahun, 'bagian' => '-', 'rows' => [], 'total' => 0];
            }
        }

        $sql = "SELECT id_pegawai,
                       CAST(SUBSTRING_INDEX(REPLACE(periode, ' ', ''), '-', 1) AS UNSIGNED) bulan,
                       ROUND(SUM(skor), 2) total_skor
                FROM penilaian_ekinerja
                WHERE id_standar_penilaian > 0
                  AND CAST(SUBSTRING_INDEX(REPLACE(periode, ' ', ''), '-', -1) AS UNSIGNED) = ?
                GROUP BY id_pegawai, bulan
                ORDER BY id_pegawai ASC";
        $records = $this->db->query($sql, [$tahun])->getResultArray();

        $identitasCache = [];
        $rows = [];
        foreach ($records as $r) {
            $id = trim((string) $r['id_pegawai']);
            if ($id === '' || $id === '0') continue;

            if (!isset($identitasCache[$id])) {
                $identitasCache[$id] = $this->resolveEkinerjaPegawai($id);
            }
            $identitas = $identitasCache[$id];
            $unit = $identitas['bagian'] ?? '-';
            if ($bagianFilter !== null && strcasecmp((string) $unit, (string) $bagianFilter) !== 0) {
                continue;
            }

            $canonicalId = trim((string) ($identitas['id_pegawai'] ?? $id));
            if ($canonicalId === '') $canonicalId = $id;

            if (!isset($rows[$canonicalId])) {
                $rows[$canonicalId] = [
                    'id_pegawai' => $canonicalId,
                    'nip'        => $identitas['nip'] ?? $canonicalId,
                    'nama'       => $identitas['nama'] ?? $canonicalId,
                    'bagian'     => $unit,
                    'bulan'      => array_fill(1, 12, null)
                ];
            }

            $bulan = (int) $r['bulan'];
            if ($bulan >= 1 && $bulan <= 12) {
                $val = round(((float) $r['total_skor']) / 5, 2);
                $rows[$canonicalId]['bulan'][$bulan] = $rows[$canonicalId]['bulan'][$bulan] === null
                    ? $val
                    : round($rows[$canonicalId]['bulan'][$bulan] + $val, 2);
            }
        }

        foreach ($rows as &$row) {
            $nilai = array_values(array_filter($row['bulan'], static fn($v) => $v !== null));
            $row['jumlah_bulan'] = count($nilai);
            $row['rata_rata'] = count($nilai) ? round(array_sum($nilai) / count($nilai), 2) : 0;
            $row['predikat'] = $this->ekinerjaPredikat($row['rata_rata']);
        }
        unset($row);

        usort($rows, static fn($a, $b) => strcmp($a['nama'], $b['nama']));

        return [
            'tahun'  => $tahun,
            'bagian' => $bagianFilter ?? 'Semua Unit',
            'rows'   => $rows,
            'total'  => count($rows)
        ];
    }

    /**
     * Baca berkas import eKinerja menjadi baris pratinjau.
     *
     * Mendukung dua format:
     * 1. Matriks : NIP | (NAMA) | (BULAN) | (TAHUN) | <nama standar penilaian> ...
     * 2. Panjang : NIP | BULAN | TAHUN | ID_STANDAR_PENILAIAN | NILAI
     */
    public function previewEkinerjaImport(string $filePath, string $originalName, $bulan = null, $tahun = null, $idPegawai = null): array
    {
        helper('spreadsheet');

        $table = spreadsheet_parse_file($filePath, $originalName);
        if (count($table) < 2) {
            throw new \RuntimeException('Berkas kosong atau tidak memiliki baris data.');
        }

        $rawHeaders = array_shift($table);
        $map = [];
        foreach ($rawHeaders as $idx => $header) {
            $key = spreadsheet_normalize_header($header);
            if ($key !== '' && !isset($map[$key])) $map[$key] = $idx;
        }
        if (!isset($map['nip']) && !isset($map['id_pegawai'])) {
            throw new \RuntimeException('Kolom NIP wajib ada pada berkas.');
        }

        $standar = $this->db->table('master_standar_penilaian')
            ->orderBy('kd_jabatan', 'ASC')
            ->orderBy('id_standar_penilaian', 'ASC')
            ->get()->getResultArray();

        $standarById = [];
        $standarByName = [];
        foreach ($standar as $s) {
            $sid = (int) $s['id_standar_penilaian'];
            $standarById[$sid] = $s;
            $normName = spreadsheet_normalize_header($s['standar_penilaian']);
            if ($normName !== '' && !isset($standarByName[$normName])) {
                $standarByName[$normName] = $s;
            }
        }

        $isLong = isset($map['id_standar_penilaian']) && isset($map['nilai']);

        $preview = [];
        $warnings = [];
        $namaBulan = $this->namaBulanMap();

        foreach ($table as $index => $row) {
            $line = $index + 2;
            $pick = function (array $keys) use ($row, $map) {
                foreach ($keys as $key) {
                    if (isset($map[$key]) && isset($row[$map[$key]])) {
                        $val = trim((string) $row[$map[$key]]);
                        if ($val !== '') return $val;
                    }
                }
                return '';
            };

            $rawNip = $pick(['nip', 'id_pegawai', 'nik']);
            if ($rawNip === '') continue;

            $rowBulan = $this->normalizeBulan($pick(['bulan', 'month']), $namaBulan);
            $rowTahun = (int) $pick(['tahun', 'year']);
            if ($rowBulan < 1 || $rowBulan > 12) $rowBulan = (int) $bulan;
            if ($rowTahun < 2000) $rowTahun = (int) $tahun;

            if ($rowBulan < 1 || $rowBulan > 12 || $rowTahun < 2000) {
                if (count($warnings) < 20) $warnings[] = "Baris {$line}: Bulan/Tahun tidak valid.";
                continue;
            }

            $identitas = $this->resolveEkinerjaPegawai($rawNip);
            $storeId = (string) ($identitas['id_pegawai'] ?? $rawNip);

            if (!empty($idPegawai) && $idPegawai !== 'all' && $idPegawai !== '-') {
                $cocok = $storeId === (string) $idPegawai
                    || $rawNip === (string) $idPegawai
                    || (($identitas['nip'] ?? null) === (string) $idPegawai);
                if (!$cocok) continue;
            }

            if ($isLong) {
                $sid = (int) $pick(['id_standar_penilaian']);
                $nilai = (int) round(max(0.0, min(5.0, (float) str_replace(',', '.', $pick(['nilai'])))));
                if (!isset($standarById[$sid])) {
                    if (count($warnings) < 20) $warnings[] = "Baris {$line}: ID standar penilaian {$sid} tidak dikenal.";
                    continue;
                }
                $key = $storeId . '|' . $rowBulan . '|' . $rowTahun;
                if (!isset($preview[$key])) {
                    $preview[$key] = $this->newEkinerjaPreviewRow($identitas, $storeId, $rowBulan, $rowTahun);
                }
                $preview[$key]['nilai'][(string) $sid] = $nilai;
                continue;
            }

            $nilaiMap = [];
            foreach ($map as $header => $idx) {
                if (!isset($standarByName[$header])) continue;
                $raw = trim((string) ($row[$idx] ?? ''));
                if ($raw === '') continue;
                $sid = (int) $standarByName[$header]['id_standar_penilaian'];
                $nilaiMap[(string) $sid] = (int) round(max(0.0, min(5.0, (float) str_replace(',', '.', $raw))));
            }
            if (empty($nilaiMap)) {
                if (count($warnings) < 20) $warnings[] = "Baris {$line}: tidak ada kolom standar penilaian yang cocok.";
                continue;
            }

            $key = $storeId . '|' . $rowBulan . '|' . $rowTahun;
            if (!isset($preview[$key])) {
                $preview[$key] = $this->newEkinerjaPreviewRow($identitas, $storeId, $rowBulan, $rowTahun);
            }
            foreach ($nilaiMap as $sid => $nilai) {
                $preview[$key]['nilai'][$sid] = $nilai;
            }
        }

        foreach ($preview as &$item) {
            $total = 0.0;
            foreach ($item['nilai'] as $sid => $nilai) {
                $bobot = (float) ($standarById[(int) $sid]['bobot'] ?? 0);
                $total += $nilai * $bobot;
            }
            $item['total_skor'] = round($total, 2);
            $item['nilai_akhir'] = round($total / 5, 2);
        }
        unset($item);

        return [
            'rows'     => array_values($preview),
            'total'    => count($preview),
            'warnings' => $warnings
        ];
    }

    /**
     * Simpan hasil import / input eKinerja ke penilaian_ekinerja
     */
    public function simpanEkinerja(array $rows, $bulan, $tahun): array
    {
        $standar = $this->db->table('master_standar_penilaian')
            ->select('id_standar_penilaian, bobot')
            ->get()->getResultArray();
        $bobotMap = [];
        foreach ($standar as $s) {
            $bobotMap[(int) $s['id_standar_penilaian']] = (float) $s['bobot'];
        }

        $savedPegawai = 0;
        $savedBaris = 0;

        foreach ($rows as $row) {
            $id = trim((string) ($row['id_pegawai'] ?? $row['nip'] ?? ''));
            $rowBulan = (int) ($row['bulan'] ?? $bulan);
            $rowTahun = (int) ($row['tahun'] ?? $tahun);
            $nilai = $row['nilai'] ?? [];

            if ($id === '' || !is_array($nilai)) continue;
            if ($rowBulan < 1 || $rowBulan > 12 || $rowTahun < 2000) continue;

            $validItems = [];
            foreach ($nilai as $sid => $val) {
                $sid = (int) $sid;
                if (!isset($bobotMap[$sid]) || $val === '' || $val === null) continue;
                $nilaiInt = (int) round(max(0.0, min(5.0, (float) $val)));
                $validItems[] = [
                    'sid'   => $sid,
                    'nilai' => $nilaiInt,
                    'skor'  => round($nilaiInt * $bobotMap[$sid], 2)
                ];
            }
            if (empty($validItems)) continue;

            $identitas = $this->resolveEkinerjaPegawai($id);
            $storeId = (string) ($identitas['id_pegawai'] ?? $id);
            $periode = $rowBulan . '-' . $rowTahun;
            $paddedPeriode = sprintf('%02d-%04d', $rowBulan, $rowTahun);
            $idPenilaian = $storeId . '-' . $periode;
            $candidates = array_values(array_unique(array_filter([
                $id,
                $storeId,
                $identitas['nip'] ?? null,
                isset($identitas['nip']) ? str_replace('.', '', (string) $identitas['nip']) : null
            ], static fn($v) => $v !== null && $v !== '')));

            $this->db->transStart();
            $this->db->table('penilaian_ekinerja')
                ->whereIn('id_pegawai', $candidates)
                ->whereIn('periode', [$periode, $paddedPeriode])
                ->where('id_standar_penilaian >', 0)
                ->delete();

            foreach ($validItems as $item) {
                $this->db->table('penilaian_ekinerja')->insert([
                    'id_penilaian'         => $idPenilaian,
                    'id_standar_penilaian' => $item['sid'],
                    'nilai'                => $item['nilai'],
                    'skor'                 => $item['skor'],
                    'id_pegawai'           => $storeId,
                    'periode'              => $periode
                ]);
            }

            $this->db->table('history_penilaian_ekinerja')->insert([
                'id_penilaian' => $idPenilaian,
                'waktu_input'  => date('Y-m-d H:i:s'),
                'keterangan'   => 'SIMPAN',
                'nip'          => $identitas['nip'] ?? $storeId
            ]);
            $this->db->transComplete();

            if ($this->db->transStatus() !== false) {
                $savedPegawai++;
                $savedBaris += count($validItems);
            }
        }

        return ['pegawai' => $savedPegawai, 'baris' => $savedBaris];
    }

    /**
     * Template CSV import eKinerja
     */
    public function ekinerjaTemplateCsv($bulan, $tahun, $kdBagian = null): string
    {
        $builder = $this->db->table('pegawai')->select('NIP, NAMA')->orderBy('NAMA', 'ASC');
        $pegawai = $builder->limit(25)->get()->getResultArray();

        $standar = $this->db->table('master_standar_penilaian')
            ->where('kd_jabatan', 1)
            ->orderBy('id_standar_penilaian', 'ASC')
            ->get()->getResultArray();

        $headers = ['NIP', 'NAMA', 'BULAN', 'TAHUN'];
        foreach ($standar as $s) {
            $headers[] = $s['standar_penilaian'];
        }

        $out = implode(';', array_map([$this, 'csvCell'], $headers)) . "\n";
        foreach ($pegawai as $p) {
            $line = [$p['NIP'], $p['NAMA'], (int) $bulan, (int) $tahun];
            foreach ($standar as $s) $line[] = '';
            $out .= implode(';', array_map([$this, 'csvCell'], $line)) . "\n";
        }
        return $out;
    }

    private function csvCell($value): string
    {
        $value = (string) $value;
        return '"' . str_replace('"', '""', $value) . '"';
    }

    private function newEkinerjaPreviewRow(array $identitas, string $storeId, int $bulan, int $tahun): array
    {
        return [
            'id_pegawai' => $storeId,
            'nip'        => $identitas['nip'] ?? $storeId,
            'nama'       => $identitas['nama'] ?? $storeId,
            'bagian'     => $identitas['bagian'] ?? '-',
            'bulan'      => $bulan,
            'tahun'      => $tahun,
            'nilai'      => [],
            'total_skor' => 0,
            'nilai_akhir' => 0
        ];
    }

    /**
     * Resolusi identitas pegawai dari ID baru / NIP / data mesin lama
     */
    public function resolveEkinerjaPegawai(string $key): array
    {
        $key = trim($key);
        if ($key === '') return [];

        $row = $this->db->table('pegawai')
            ->select('ID_PEGAWAI, NIP, NAMA')
            ->groupStart()
                ->where('ID_PEGAWAI', $key)
                ->orWhere('NIP', $key)
                ->orWhere('NIP', str_replace('.', '', $key))
            ->groupEnd()
            ->get()->getRowArray();

        if ($row) {
            return [
                'id_pegawai' => $row['ID_PEGAWAI'],
                'nip'        => $row['NIP'],
                'nama'       => $row['NAMA'],
                'bagian'     => $this->ekinerjaUnitPegawai((string) $row['ID_PEGAWAI'])
            ];
        }

        $legacy = $this->db->table('pegawai_id_mesin')
            ->select('ID_PEGAWAI, NIP, NAMA')
            ->groupStart()
                ->where('ID_PEGAWAI', $key)
                ->orWhere('NIP', $key)
            ->groupEnd()
            ->get()->getRowArray();

        if ($legacy) {
            $grand = $this->db->table('pegawai_grand')
                ->select('bagian')
                ->groupStart()
                    ->where('id_pegawai', $legacy['ID_PEGAWAI'])
                    ->orWhere('nip', $legacy['NIP'])
                ->groupEnd()
                ->get()->getRowArray();

            return [
                'id_pegawai' => $legacy['ID_PEGAWAI'],
                'nip'        => $legacy['NIP'],
                'nama'       => $legacy['NAMA'],
                'bagian'     => trim((string) ($grand['bagian'] ?? '-'))
            ];
        }

        return ['id_pegawai' => $key, 'nip' => $key, 'nama' => $key, 'bagian' => '-'];
    }

    /**
     * Unit aktif pegawai dari penempatan terakhir
     */
    private function ekinerjaUnitPegawai(string $idPegawai): string
    {
        $row = $this->db->query(
            "SELECT b.BAGIAN
             FROM detail_penempatan_pegawai dpp
             LEFT JOIN bagian b ON b.KD_BAGIAN = dpp.KD_BAGIAN
             WHERE dpp.ID_PEGAWAI = ?
             ORDER BY dpp.TANGGAL_MULAI DESC, dpp.KD_PENEMPATAN DESC
             LIMIT 1",
            [$idPegawai]
        )->getRowArray();

        return $row['BAGIAN'] ?? '-';
    }

    private function ekinerjaPredikat(float $nilai): string
    {
        if ($nilai >= 91) return 'Sangat Baik';
        if ($nilai >= 76) return 'Baik';
        if ($nilai >= 61) return 'Cukup';
        if ($nilai >= 51) return 'Kurang';
        return 'Buruk';
    }

    private function normalizeBulan($raw, array $namaBulan): int
    {
        $raw = strtolower(trim((string) $raw));
        if ($raw === '') return 0;
        if (is_numeric($raw)) return (int) $raw;
        return (int) ($namaBulan[$raw] ?? 0);
    }

    private function namaBulanMap(): array
    {
        return [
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
    }

    /**
     * 6. KINERJA OVERVIEW DASHBOARD SUMMARY
     */
    public function getKinerjaSummary()
    {
        $totalProgram = $this->db->table('ekinerja_program_kerja')->where('IS_DELL', 0)->countAllResults();
        $totalTarget  = $this->db->table('ekinerja_target_skp')->countAllResults();
        $targetApproved = $this->db->table('ekinerja_target_skp')->where('status', '1')->countAllResults();
        $targetPending  = $this->db->table('ekinerja_target_skp')->groupStart()->where('status', '0')->orWhere('status IS NULL')->groupEnd()->countAllResults();
        
        $totalAktifitas = $this->db->table('ekinerja_aktifitas')->countAllResults();
        $totalRealisasi = $this->db->table('ekinerja_realisasi_skp')->countAllResults();
        $totalPenilaian = $this->db->table('penilaian_ekinerja')->countAllResults();

        $bulan = (int) date('n');
        $tahun = (int) date('Y');
        $namaBulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$bulan] ?? '';

        $aktifitasBulan = $this->db->table('ekinerja_aktifitas')
            ->where('YEAR(tgl_aktifitas)', $tahun)
            ->where('MONTH(tgl_aktifitas)', $bulan)
            ->countAllResults();

        $capaianTarget = $totalTarget > 0
            ? round(($totalRealisasi / $totalTarget) * 100, 1)
            : 0;

        return [
            'total_program'    => $totalProgram,
            'total_target'     => $totalTarget,
            'target_approved'  => $targetApproved,
            'target_pending'   => $targetPending,
            'total_aktifitas'  => $totalAktifitas,
            'total_realisasi'  => $totalRealisasi,
            'total_penilaian'  => $totalPenilaian,
            'capaian_target'   => $capaianTarget,
            'aktifitas_bulan'  => $aktifitasBulan,
            'bulan'            => $bulan,
            'nama_bulan'       => $namaBulan,
            'tahun'            => $tahun,
        ];
    }

    /**
     * 7. LAPORAN BUKU TANAH (PROFIL)
     */
    public function getLaporanBukuTanah(): array
    {
        $hakList = [];
        if ($this->db->tableExists('tb_hak_milik')) {
            $hakRows = $this->db->table('tb_hak_milik')
                ->select('id_hak, jenis_hak, slug_jenis_hak')
                ->orderBy('id_hak', 'ASC')
                ->get()
                ->getResultArray();
            foreach ($hakRows as $h) {
                $hakList[] = [
                    'id_hak'    => (int) ($h['id_hak'] ?? 0),
                    'jenis_hak' => (string) ($h['jenis_hak'] ?? ''),
                ];
            }
        }

        $years = [];
        $groupedMap = [];

        if ($this->db->tableExists('tb_buku_tanah')) {
            $yearRows = $this->db->table('tb_buku_tanah')
                ->select('tahun')
                ->distinct()
                ->where('tahun IS NOT NULL')
                ->where('tahun >', 0)
                ->orderBy('tahun', 'ASC')
                ->get()
                ->getResultArray();

            foreach ($yearRows as $yr) {
                $y = (int) ($yr['tahun'] ?? 0);
                if ($y > 0) {
                    $years[] = $y;
                }
            }

            if (!empty($hakList)) {
                $hasNilai = $this->db->fieldExists('nilai', 'tb_buku_tanah');
                $nilaiExpr = $hasNilai ? 'COALESCE(SUM(nilai), 0)' : '0';

                $aggRows = $this->db->table('tb_buku_tanah')
                    ->select(
                        "tahun, id_hak, "
                        . "SUM(CASE WHEN UPPER(COALESCE(status_buku, '')) = 'Y' THEN 1 ELSE 0 END) AS aktif, "
                        . "SUM(CASE WHEN UPPER(COALESCE(status_buku, '')) = 'N' THEN 1 ELSE 0 END) AS mati, "
                        . "COALESCE(SUM(luas), 0) AS luas, "
                        . "{$nilaiExpr} AS nilai",
                        false
                    )
                    ->where('tahun IS NOT NULL')
                    ->where('tahun >', 0)
                    ->groupBy('tahun, id_hak')
                    ->get()
                    ->getResultArray();

                foreach ($aggRows as $agg) {
                    $y = (int) ($agg['tahun'] ?? 0);
                    $idHak = (int) ($agg['id_hak'] ?? 0);
                    if ($y <= 0 || $idHak <= 0) {
                        continue;
                    }
                    $groupedMap[$y][$idHak] = [
                        'aktif' => (int) ($agg['aktif'] ?? 0),
                        'mati'  => (int) ($agg['mati'] ?? 0),
                        'luas'  => (float) ($agg['luas'] ?? 0),
                        'nilai' => (float) ($agg['nilai'] ?? 0),
                    ];
                }
            }
        }

        if (empty($years)) {
            $years = [(int) date('Y')];
        }

        $totalsMap = [];
        foreach ($hakList as $h) {
            $totalsMap[$h['id_hak']] = [
                'id_hak' => $h['id_hak'],
                'aktif'  => 0,
                'mati'   => 0,
                'luas'   => 0.0,
                'nilai'  => 0.0,
            ];
        }

        $rows = [];
        foreach ($years as $y) {
            $cells = [];
            foreach ($hakList as $h) {
                $idHak = $h['id_hak'];
                $entry = $groupedMap[$y][$idHak] ?? [
                    'aktif' => 0,
                    'mati'  => 0,
                    'luas'  => 0.0,
                    'nilai' => 0.0,
                ];
                $cells[] = [
                    'id_hak' => $idHak,
                    'aktif'  => $entry['aktif'],
                    'mati'   => $entry['mati'],
                    'luas'   => $entry['luas'],
                    'nilai'  => $entry['nilai'],
                ];
                $totalsMap[$idHak]['aktif'] += $entry['aktif'];
                $totalsMap[$idHak]['mati']  += $entry['mati'];
                $totalsMap[$idHak]['luas']  += $entry['luas'];
                $totalsMap[$idHak]['nilai'] += $entry['nilai'];
            }
            $rows[] = [
                'tahun' => $y,
                'cells' => $cells,
            ];
        }

        return [
            'hak_list'     => $hakList,
            'rows'         => $rows,
            'totals'       => array_values($totalsMap),
            'keterangan'   => [
                ['kode' => 'A', 'label' => 'Aktif'],
                ['kode' => 'M', 'label' => 'Mati'],
                ['kode' => 'L', 'label' => 'Luas'],
                ['kode' => 'N', 'label' => 'Nilai'],
            ],
            'generated_at' => date('Y-m-d H:i:s'),
        ];
    }
}
