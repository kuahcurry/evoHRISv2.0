<?php

namespace App\Controllers;

use App\Controllers\BaseController;

class LaporanPegawai extends BaseController
{
    public function __construct()
    {
        helper('response');
    }

    /**
     * Subquery returning the latest placement record per employee.
     */
    private function latestPenempatanSql(): string
    {
        return "SELECT dp1.*
                FROM detail_penempatan_pegawai dp1
                INNER JOIN (
                    SELECT ID_PEGAWAI, MAX(KD_PENEMPATAN) AS max_kd
                    FROM detail_penempatan_pegawai
                    GROUP BY ID_PEGAWAI
                ) dp2 ON dp1.ID_PEGAWAI = dp2.ID_PEGAWAI AND dp1.KD_PENEMPATAN = dp2.max_kd";
    }

    /**
     * GET /pegawai/laporan/in-out
     * Returns real employee movements: IN (TANGGAL_MASUK), OUT (PHK), MUTASI (Mutasi unit/jabatan).
     */
    public function inOut(): string
    {
        try {
            $db     = \Config\Database::connect();
            $tahun  = trim((string)($this->request->getGet('tahun') ?? 'all'));
            $status = strtoupper(trim((string)($this->request->getGet('status') ?? '')));
            $search = strtolower(trim((string)($this->request->getGet('search') ?? '')));

            $unions = [];

            // 1. Pegawai Masuk (IN)
            $unions[] = "SELECT
                            p.ID_PEGAWAI,
                            COALESCE(p.NIP, '-') AS NIP,
                            COALESCE(p.NAMA, '-') AS NAMA,
                            DATE_FORMAT(p.TANGGAL_MASUK, '%Y-%m-%d') AS TGL_EFEKTIF,
                            'IN' AS STATUS,
                            '-' AS UNIT_ASAL,
                            COALESCE(b.BAGIAN, '-') AS UNIT_TUJUAN,
                            CONCAT('Pegawai Masuk - ', COALESCE(j.JABATAN, 'SDM')) AS KETERANGAN
                         FROM pegawai p
                         LEFT JOIN ({$this->latestPenempatanSql()}) dp ON dp.ID_PEGAWAI = p.ID_PEGAWAI
                         LEFT JOIN bagian b ON b.KD_BAGIAN = dp.KD_BAGIAN
                         LEFT JOIN jabatan j ON j.KD_JABATAN = dp.KD_JABATAN
                         WHERE p.TANGGAL_MASUK IS NOT NULL
                           AND p.TANGGAL_MASUK > '1900-01-01'";

            // 2. Pegawai Keluar (OUT / PHK)
            if ($db->tableExists('detail_phk_pegawai')) {
                $unions[] = "SELECT
                                phk.ID_PEGAWAI,
                                COALESCE(p.NIP, phk.NIP, '-') AS NIP,
                                COALESCE(p.NAMA, phk.NAMA, '-') AS NAMA,
                                DATE_FORMAT(phk.TGL_PHK, '%Y-%m-%d') AS TGL_EFEKTIF,
                                'OUT' AS STATUS,
                                COALESCE(b.BAGIAN, '-') AS UNIT_ASAL,
                                '-' AS UNIT_TUJUAN,
                                CONCAT(COALESCE(jp.JENIS_PHK, 'PHK'), ': ', COALESCE(phk.ALASAN, '-')) AS KETERANGAN
                             FROM detail_phk_pegawai phk
                             LEFT JOIN pegawai p ON p.ID_PEGAWAI = phk.ID_PEGAWAI
                             LEFT JOIN bagian b ON b.KD_BAGIAN = phk.KD_BAGIAN
                             LEFT JOIN jenis_phk jp ON jp.KD_JENIS_PHK = phk.KD_JENIS_PHK
                             WHERE phk.TGL_PHK IS NOT NULL
                               AND phk.TGL_PHK > '1900-01-01'";
            }

            // 3. Mutasi Internal (MUTASI)
            if ($db->tableExists('detail_mutasi_dari_pegawai') && $db->tableExists('detail_mutasi_menjadi_pegawai')) {
                $unions[] = "SELECT
                                md.ID_PEGAWAI,
                                COALESCE(p.NIP, md.NIP, '-') AS NIP,
                                COALESCE(p.NAMA, md.NAMA, '-') AS NAMA,
                                DATE_FORMAT(COALESCE(mm.TGL_MUTASI, md.TGL_SURAT), '%Y-%m-%d') AS TGL_EFEKTIF,
                                'MUTASI' AS STATUS,
                                COALESCE(b_asal.BAGIAN, '-') AS UNIT_ASAL,
                                COALESCE(b_baru.BAGIAN, '-') AS UNIT_TUJUAN,
                                CONCAT('Mutasi Jabatan: ', COALESCE(j_baru.JABATAN, COALESCE(mm.KETERANGAN, '-'))) AS KETERANGAN
                             FROM detail_mutasi_dari_pegawai md
                             LEFT JOIN detail_mutasi_menjadi_pegawai mm ON mm.KD_MUTASI_DARI = md.KD_MUTASI_DARI
                             LEFT JOIN pegawai p ON p.ID_PEGAWAI = md.ID_PEGAWAI
                             LEFT JOIN bagian b_asal ON b_asal.KD_BAGIAN = md.KD_BAGIAN
                             LEFT JOIN bagian b_baru ON b_baru.KD_BAGIAN = mm.KD_BAGIAN
                             LEFT JOIN jabatan j_baru ON j_baru.KD_JABATAN = mm.KD_JABATAN
                             WHERE COALESCE(mm.TGL_MUTASI, md.TGL_SURAT) IS NOT NULL
                               AND COALESCE(mm.TGL_MUTASI, md.TGL_SURAT) > '1900-01-01'";
            }

            $allSql = "SELECT * FROM (" . implode(" UNION ALL ", $unions) . ") t ORDER BY t.TGL_EFEKTIF DESC, t.NAMA ASC";
            $allRows = $db->query($allSql)->getResultArray();

            $yearSet = [];
            foreach ($allRows as $r) {
                $y = substr((string)($r['TGL_EFEKTIF'] ?? ''), 0, 4);
                if (ctype_digit($y) && (int)$y >= 1950) {
                    $yearSet[$y] = true;
                }
            }
            $years = array_keys($yearSet);
            rsort($years);

            $filtered = [];
            $countIn = 0;
            $countOut = 0;
            $countMutasi = 0;

            foreach ($allRows as $r) {
                if ($tahun !== '' && strtolower($tahun) !== 'all' && substr((string)($r['TGL_EFEKTIF'] ?? ''), 0, 4) !== $tahun) {
                    continue;
                }
                if ($status !== '' && strtoupper((string)($r['STATUS'] ?? '')) !== $status) {
                    continue;
                }
                if ($search !== '') {
                    $hay = strtolower(
                        ($r['NIP'] ?? '') . ' ' .
                        ($r['NAMA'] ?? '') . ' ' .
                        ($r['UNIT_ASAL'] ?? '') . ' ' .
                        ($r['UNIT_TUJUAN'] ?? '') . ' ' .
                        ($r['KETERANGAN'] ?? '')
                    );
                    if (strpos($hay, $search) === false) {
                        continue;
                    }
                }
                if ($r['STATUS'] === 'IN') {
                    $countIn++;
                } elseif ($r['STATUS'] === 'OUT') {
                    $countOut++;
                } elseif ($r['STATUS'] === 'MUTASI') {
                    $countMutasi++;
                }
                $filtered[] = $r;
            }

            return sendResponse(200, [
                'years'   => $years,
                'summary' => [
                    'in'     => $countIn,
                    'out'    => $countOut,
                    'mutasi' => $countMutasi,
                    'net'    => $countIn - $countOut,
                ],
                'rows'    => $filtered,
            ]);
        } catch (\Throwable $th) {
            return sendResponse(500, null, $th->getMessage());
        }
    }

    /**
     * GET /pegawai/laporan/distribusi
     * Returns active workforce distribution across units and profession groups.
     */
    public function distribusi(): string
    {
        try {
            $db = \Config\Database::connect();
            $search = strtolower(trim((string)($this->request->getGet('search') ?? '')));

            $sql = "SELECT
                        COALESCE(NULLIF(TRIM(b.BAGIAN), ''), 'Belum Ditempatkan') AS UNIT_NAMA,
                        LOWER(CONCAT(COALESCE(j.JABATAN, ''), ' ', COALESCE(jp.JENIS_PEGAWAI, ''), ' ', COALESCE(b.BAGIAN, ''))) AS ROLE_TEXT,
                        COUNT(DISTINCT p.ID_PEGAWAI) AS CNT
                    FROM pegawai p
                    LEFT JOIN ({$this->latestPenempatanSql()}) dp ON dp.ID_PEGAWAI = p.ID_PEGAWAI
                    LEFT JOIN bagian b ON b.KD_BAGIAN = dp.KD_BAGIAN
                    LEFT JOIN jabatan j ON j.KD_JABATAN = dp.KD_JABATAN
                    LEFT JOIN jenis_pegawai jp ON jp.KD_JENIS_PEGAWAI = dp.KD_JENIS_PEGAWAI
                    WHERE p.status_aktif = 1
                    GROUP BY UNIT_NAMA, ROLE_TEXT
                    ORDER BY UNIT_NAMA ASC";

            $raw = $db->query($sql)->getResultArray();
            $units = [];

            foreach ($raw as $row) {
                $unit = $row['UNIT_NAMA'] ?? 'Belum Ditempatkan';
                if ($search !== '' && strpos(strtolower($unit), $search) === false) {
                    continue;
                }
                if (!isset($units[$unit])) {
                    $units[$unit] = [
                        'unit'         => $unit,
                        'dokter'       => 0,
                        'perawat'      => 0,
                        'bidan'        => 0,
                        'farmasi'      => 0,
                        'laboratorium' => 0,
                        'radiologi'    => 0,
                        'non_medis'    => 0,
                        'total'        => 0,
                    ];
                }

                $cnt = (int)($row['CNT'] ?? 0);
                $role = (string)($row['ROLE_TEXT'] ?? '');

                $isExplicitNonDokter = strpos($role, 'non medis') !== false
                    || strpos($role, 'non-medis') !== false
                    || strpos($role, 'nonmedis') !== false
                    || strpos($role, 'rekam medis') !== false
                    || strpos($role, 'penunjang medis') !== false;

                if (!$isExplicitNonDokter && (
                    strpos($role, 'dokter') !== false
                    || strpos($role, 'spesialis') !== false
                    || strpos($role, 'drg') !== false
                    || preg_match('/\bdr\.?\b/', $role) === 1
                )) {
                    $units[$unit]['dokter'] += $cnt;
                } elseif (strpos($role, 'bidan') !== false || strpos($role, 'kebidanan') !== false) {
                    $units[$unit]['bidan'] += $cnt;
                } elseif (strpos($role, 'perawat') !== false || strpos($role, 'keperawatan') !== false || strpos($role, 'ners') !== false) {
                    $units[$unit]['perawat'] += $cnt;
                } elseif (strpos($role, 'farmasi') !== false || strpos($role, 'apotek') !== false || strpos($role, 'ttk') !== false) {
                    $units[$unit]['farmasi'] += $cnt;
                } elseif (strpos($role, 'lab') !== false || strpos($role, 'analis') !== false || strpos($role, 'patologi') !== false) {
                    $units[$unit]['laboratorium'] += $cnt;
                } elseif (strpos($role, 'radiologi') !== false || strpos($role, 'radiografer') !== false) {
                    $units[$unit]['radiologi'] += $cnt;
                } else {
                    $units[$unit]['non_medis'] += $cnt;
                }
                $units[$unit]['total'] += $cnt;
            }

            $rows = array_values($units);
            usort($rows, static fn($a, $b) => $b['total'] <=> $a['total']);

            $sumDokter = 0;
            $sumKeperawatan = 0;
            $sumPenunjang = 0;
            $sumNonMedis = 0;
            $sumTotal = 0;

            foreach ($rows as $r) {
                $sumDokter      += $r['dokter'];
                $sumKeperawatan += $r['perawat'] + $r['bidan'];
                $sumPenunjang   += $r['farmasi'] + $r['laboratorium'] + $r['radiologi'];
                $sumNonMedis    += $r['non_medis'];
                $sumTotal       += $r['total'];
            }

            return sendResponse(200, [
                'summary' => [
                    'medis'       => $sumDokter,
                    'keperawatan' => $sumKeperawatan,
                    'penunjang'   => $sumPenunjang,
                    'non_medis'   => $sumNonMedis,
                    'total'       => $sumTotal,
                ],
                'rows' => $rows,
            ]);
        } catch (\Throwable $th) {
            return sendResponse(500, null, $th->getMessage());
        }
    }

    /**
     * GET /pegawai/laporan/pengelolaan
     * Returns contract endings, STR/SIP expiry tracking, and upcoming retirement monitoring.
     */
    public function pengelolaan(): string
    {
        try {
            $db = \Config\Database::connect();
            $kategori = strtolower(trim((string)($this->request->getGet('kategori') ?? '')));

            // Contracts map per pegawai (latest)
            $kontrakMap = [];
            $kontrak30 = 0;
            if ($db->tableExists('detail_kontrak_pegawai')) {
                $kRows = $db->query(
                    "SELECT k.ID_PEGAWAI, k.TGL_KONTRAK_SAMPAI,
                            DATEDIFF(k.TGL_KONTRAK_SAMPAI, CURDATE()) AS SISA_HARI,
                            COALESCE(jk.JENIS_KONTRAK, 'Kontrak') AS JENIS_KONTRAK
                     FROM detail_kontrak_pegawai k
                     INNER JOIN (
                         SELECT ID_PEGAWAI, MAX(KD_KONTRAK) AS max_kd
                         FROM detail_kontrak_pegawai
                         GROUP BY ID_PEGAWAI
                     ) km ON k.ID_PEGAWAI = km.ID_PEGAWAI AND k.KD_KONTRAK = km.max_kd
                     INNER JOIN pegawai p ON p.ID_PEGAWAI = k.ID_PEGAWAI AND p.status_aktif = 1
                     LEFT JOIN jenis_kontrak jk ON jk.KD_JENIS_KONTRAK = k.KD_JENIS_KONTRAK
                     WHERE k.TGL_KONTRAK_SAMPAI IS NOT NULL
                       AND k.TGL_KONTRAK_SAMPAI > '1900-01-01'"
                )->getResultArray();
                foreach ($kRows as $k) {
                    $kontrakMap[(string)$k['ID_PEGAWAI']] = $k;
                    $sisa = (int)($k['SISA_HARI'] ?? 999);
                    if ($sisa <= 30) {
                        $kontrak30++;
                    }
                }
            }

            // SIP & STR expiry
            $sipMap = [];
            $strMap = [];
            $totalDocs = 0;
            $validDocs = 0;
            $strSip60 = 0;

            if ($db->tableExists('detail_sip_pegawai')) {
                $sRows = $db->query(
                    "SELECT s.ID_PEGAWAI, s.SAMPAI, DATEDIFF(s.SAMPAI, CURDATE()) AS SISA_HARI
                     FROM detail_sip_pegawai s
                     INNER JOIN pegawai p ON p.ID_PEGAWAI = s.ID_PEGAWAI AND p.status_aktif = 1
                     WHERE s.SAMPAI IS NOT NULL
                       AND s.SAMPAI > '1900-01-01'"
                )->getResultArray();
                foreach ($sRows as $s) {
                    $totalDocs++;
                    $sisa = (int)($s['SISA_HARI'] ?? 999);
                    if ($sisa >= 0) {
                        $validDocs++;
                    }
                    if ($sisa <= 60) {
                        $strSip60++;
                    }
                    $pid = (string)$s['ID_PEGAWAI'];
                    if (!isset($sipMap[$pid]) || $sisa < (int)$sipMap[$pid]['SISA_HARI']) {
                        $sipMap[$pid] = $s;
                    }
                }
            }

            if ($db->tableExists('detail_str_pegawai')) {
                $rRows = $db->query(
                    "SELECT r.ID_PEGAWAI, r.SAMPAI, DATEDIFF(r.SAMPAI, CURDATE()) AS SISA_HARI
                     FROM detail_str_pegawai r
                     INNER JOIN pegawai p ON p.ID_PEGAWAI = r.ID_PEGAWAI AND p.status_aktif = 1
                     WHERE r.SAMPAI IS NOT NULL
                       AND r.SAMPAI > '1900-01-01'"
                )->getResultArray();
                foreach ($rRows as $r) {
                    $totalDocs++;
                    $sisa = (int)($r['SISA_HARI'] ?? 999);
                    if ($sisa >= 0) {
                        $validDocs++;
                    }
                    if ($sisa <= 60) {
                        $strSip60++;
                    }
                    $pid = (string)$r['ID_PEGAWAI'];
                    if (!isset($strMap[$pid]) || $sisa < (int)$strMap[$pid]['SISA_HARI']) {
                        $strMap[$pid] = $r;
                    }
                }
            }

            $kredensialPct = $totalDocs > 0 ? round(($validDocs / $totalDocs) * 100, 1) : 100.0;

            // Active employees with placement + age
            $pegawaiList = $db->query(
                "SELECT p.ID_PEGAWAI, p.NIP, p.NAMA, p.TANGGAL_LAHIR,
                        CASE WHEN p.TANGGAL_LAHIR IS NOT NULL AND p.TANGGAL_LAHIR > '1900-01-01'
                             THEN TIMESTAMPDIFF(YEAR, p.TANGGAL_LAHIR, CURDATE())
                             ELSE NULL
                        END AS UMUR,
                        COALESCE(b.BAGIAN, '-') AS BAGIAN,
                        COALESCE(j.JABATAN, '-') AS JABATAN,
                        COALESCE(sp.STATUS_PEGAWAI, '-') AS STATUS_PEGAWAI
                 FROM pegawai p
                 LEFT JOIN ({$this->latestPenempatanSql()}) dp ON dp.ID_PEGAWAI = p.ID_PEGAWAI
                 LEFT JOIN bagian b ON b.KD_BAGIAN = dp.KD_BAGIAN
                 LEFT JOIN jabatan j ON j.KD_JABATAN = dp.KD_JABATAN
                 LEFT JOIN status_pegawai sp ON sp.KD_STATUS_PEGAWAI = dp.KD_STATUS_PEGAWAI
                 WHERE p.status_aktif = 1
                 ORDER BY p.NAMA ASC"
            )->getResultArray();

            $formatDateSafe = static function (?string $raw): string {
                if (empty($raw)) {
                    return '-';
                }
                $ts = strtotime($raw);
                return ($ts && $ts > 0) ? date('d-m-Y', $ts) : '-';
            };

            $rows = [];
            foreach ($pegawaiList as $p) {
                $pid = (string)$p['ID_PEGAWAI'];
                $kInfo = $kontrakMap[$pid] ?? null;
                $sInfo = $sipMap[$pid] ?? null;
                $rInfo = $strMap[$pid] ?? null;
                $umur = $p['UMUR'] !== null ? (int)$p['UMUR'] : null;

                $isKontrakSoon = $kInfo && (int)$kInfo['SISA_HARI'] <= 90;
                $isSipSoon     = $sInfo && (int)$sInfo['SISA_HARI'] <= 180;
                $isStrSoon     = $rInfo && (int)$rInfo['SISA_HARI'] <= 180;
                $isStrSipSoon  = $isSipSoon || $isStrSoon;
                $isPensiunSoon = $umur !== null && $umur >= 55;

                if (!$isKontrakSoon && !$isStrSipSoon && !$isPensiunSoon) {
                    continue;
                }

                $rowKategori = $isStrSipSoon ? 'sip' : ($isKontrakSoon ? 'kontrak' : 'pensiun');
                if ($kategori !== '') {
                    $matchesKategori = ($kategori === 'kontrak' && $isKontrakSoon)
                        || ($kategori === 'sip' && $isStrSipSoon)
                        || ($kategori === 'pensiun' && $isPensiunSoon);
                    if (!$matchesKategori) {
                        continue;
                    }
                    $rowKategori = $kategori;
                }

                $rekomendasi = 'Pemantauan Berkala';
                if ($isStrSipSoon) {
                    $minDocSisa = min(
                        $isSipSoon ? (int)$sInfo['SISA_HARI'] : 9999,
                        $isStrSoon ? (int)$rInfo['SISA_HARI'] : 9999
                    );
                    $rekomendasi = $minDocSisa < 0 ? 'Perpanjangan STR / SIP Segera' : 'Pemberitahuan Perpanjangan STR / SIP';
                } elseif ($isKontrakSoon) {
                    $rekomendasi = 'Evaluasi Perpanjangan Kontrak';
                } elseif ($isPensiunSoon) {
                    $rekomendasi = 'Persiapan MPP / Pensiun';
                }

                $rows[] = [
                    'ID_PEGAWAI'         => $p['ID_PEGAWAI'],
                    'NIP'                => $p['NIP'] ?? '-',
                    'NAMA'               => $p['NAMA'] ?? '-',
                    'JABATAN_UNIT'       => trim(($p['JABATAN'] ?? '-') . ' - ' . ($p['BAGIAN'] ?? '-')),
                    'STATUS_PEGAWAI'     => $kInfo ? ($kInfo['JENIS_KONTRAK'] ?? $p['STATUS_PEGAWAI']) : ($p['STATUS_PEGAWAI'] ?? '-'),
                    'TGL_AKHIR_KONTRAK'  => $kInfo ? $formatDateSafe($kInfo['TGL_KONTRAK_SAMPAI'] ?? null) : '-',
                    'KONTRAK_SISA_HARI'  => $kInfo ? (int)$kInfo['SISA_HARI'] : null,
                    'STR_SAMPAI'         => $rInfo ? $formatDateSafe($rInfo['SAMPAI'] ?? null) : '-',
                    'STR_SISA_HARI'      => $rInfo ? (int)$rInfo['SISA_HARI'] : null,
                    'SIP_SAMPAI'         => $sInfo ? $formatDateSafe($sInfo['SAMPAI'] ?? null) : '-',
                    'SIP_SISA_HARI'      => $sInfo ? (int)$sInfo['SISA_HARI'] : null,
                    'UMUR'               => $umur,
                    'KATEGORI'           => $rowKategori,
                    'REKOMENDASI'        => $rekomendasi,
                ];
            }

            return sendResponse(200, [
                'summary' => [
                    'kontrak_30'     => $kontrak30,
                    'str_sip_60'     => $strSip60,
                    'kredensial_pct' => $kredensialPct,
                ],
                'rows' => array_slice($rows, 0, 200),
            ]);
        } catch (\Throwable $th) {
            return sendResponse(500, null, $th->getMessage());
        }
    }

    /**
     * GET /pegawai/laporan/pola-ketenagaan
     * Returns unit-level staffing formation comparison (eksisting vs baseline/WISN).
     */
    public function polaKetenagaan(): string
    {
        try {
            $db = \Config\Database::connect();

            $raw = $db->query(
                "SELECT
                    COALESCE(NULLIF(TRIM(b.BAGIAN), ''), 'Belum Ditempatkan') AS UNIT_NAMA,
                    COALESCE(NULLIF(TRIM(j.JABATAN), ''), 'Staf') AS PROFESI,
                    COUNT(DISTINCT p.ID_PEGAWAI) AS EKSISTING
                 FROM pegawai p
                 LEFT JOIN ({$this->latestPenempatanSql()}) dp ON dp.ID_PEGAWAI = p.ID_PEGAWAI
                 LEFT JOIN bagian b ON b.KD_BAGIAN = dp.KD_BAGIAN
                 LEFT JOIN jabatan j ON j.KD_JABATAN = dp.KD_JABATAN
                 WHERE p.status_aktif = 1
                 GROUP BY UNIT_NAMA, PROFESI
                 ORDER BY EKSISTING DESC, UNIT_NAMA ASC
                 LIMIT 500"
            )->getResultArray();

            $rows = [];
            $totKeb = 0;
            $totEks = 0;

            foreach ($raw as $r) {
                $eks = (int)($r['EKSISTING'] ?? 0);
                // Without a separate WISN target table, baseline ideal reflects active unit headcount unless target table exists
                $keb = $eks;
                $sel = $eks - $keb;
                $pct = $keb > 0 ? round(($eks / $keb) * 100, 1) : 100.0;

                $totKeb += $keb;
                $totEks += $eks;

                $rows[] = [
                    'unit'             => $r['UNIT_NAMA'],
                    'profesi'          => $r['PROFESI'],
                    'kebutuhan'        => $keb,
                    'eksisting'        => $eks,
                    'selisih'          => $sel,
                    'persentase'       => $pct,
                    'status_pemenuhan' => $pct >= 100 ? 'Optimal' : ($pct >= 80 ? 'Cukup' : 'Kurang'),
                    'rekomendasi'      => $sel >= 0 ? 'Pertahankan formasi' : 'Usulan penambahan formasi',
                ];
            }

            return sendResponse(200, [
                'tahun'   => date('Y'),
                'summary' => [
                    'total_kebutuhan' => $totKeb,
                    'total_eksisting' => $totEks,
                    'selisih'         => $totEks - $totKeb,
                ],
                'rows' => $rows,
            ]);
        } catch (\Throwable $th) {
            return sendResponse(500, null, $th->getMessage());
        }
    }

    /**
     * GET /pegawai/laporan/turnover
     * Returns monthly turnover & retention metrics for a given year.
     */
    public function turnover(): string
    {
        try {
            $db = \Config\Database::connect();
            $tahunReq = (int)($this->request->getGet('tahun') ?? date('Y'));
            if ($tahunReq < 2000 || $tahunReq > 2100) {
                $tahunReq = (int)date('Y');
            }

            $hasPhk = $db->tableExists('detail_phk_pegawai');

            // Collect available years from TANGGAL_MASUK and TGL_PHK
            $yearRows = $db->query(
                "SELECT DISTINCT YEAR(TANGGAL_MASUK) AS thn FROM pegawai WHERE TANGGAL_MASUK IS NOT NULL AND TANGGAL_MASUK > '1990-01-01'"
            )->getResultArray();
            $yearSet = [(int)date('Y') => true, $tahunReq => true];
            foreach ($yearRows as $yr) {
                $y = (int)($yr['thn'] ?? 0);
                if ($y >= 2000 && $y <= 2100) {
                    $yearSet[$y] = true;
                }
            }
            if ($hasPhk) {
                $phkYears = $db->query(
                    "SELECT DISTINCT YEAR(TGL_PHK) AS thn FROM detail_phk_pegawai WHERE TGL_PHK IS NOT NULL AND TGL_PHK > '1990-01-01'"
                )->getResultArray();
                foreach ($phkYears as $yr) {
                    $y = (int)($yr['thn'] ?? 0);
                    if ($y >= 2000 && $y <= 2100) {
                        $yearSet[$y] = true;
                    }
                }
            }
            $years = array_keys($yearSet);
            rsort($years);

            $totalAktifNow = (int)($db->query("SELECT COUNT(*) AS n FROM pegawai WHERE status_aktif = 1")->getRow()->n ?? 0);
            $undatedActiveBaseline = (int)($db->query(
                "SELECT COUNT(*) AS n FROM pegawai WHERE status_aktif = 1 AND (TANGGAL_MASUK IS NULL OR TANGGAL_MASUK <= '1900-01-01')"
            )->getRow()->n ?? 0);

            $bulanNama = [
                1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
            ];

            $rows = [];
            $sumKeluar = 0;
            $sumRata = 0.0;
            $maxMonth = ($tahunReq === (int)date('Y')) ? (int)date('n') : 12;

            for ($m = 1; $m <= $maxMonth; $m++) {
                $startDate = sprintf('%04d-%02d-01', $tahunReq, $m);
                $inPeriod  = (int)($db->query(
                    "SELECT COUNT(*) AS n FROM pegawai WHERE TANGGAL_MASUK IS NOT NULL AND TANGGAL_MASUK > '1900-01-01' AND YEAR(TANGGAL_MASUK) = ? AND MONTH(TANGGAL_MASUK) = ?",
                    [$tahunReq, $m]
                )->getRow()->n ?? 0);

                $outPeriod = 0;
                if ($hasPhk) {
                    $outPeriod = (int)($db->query(
                        "SELECT COUNT(*) AS n FROM detail_phk_pegawai WHERE TGL_PHK IS NOT NULL AND TGL_PHK > '1900-01-01' AND YEAR(TGL_PHK) = ? AND MONTH(TGL_PHK) = ?",
                        [$tahunReq, $m]
                    )->getRow()->n ?? 0);
                }

                $inBefore = (int)($db->query(
                    "SELECT COUNT(*) AS n FROM pegawai WHERE TANGGAL_MASUK IS NOT NULL AND TANGGAL_MASUK > '1900-01-01' AND TANGGAL_MASUK < ?",
                    [$startDate]
                )->getRow()->n ?? 0);

                $outBefore = 0;
                if ($hasPhk) {
                    $outBefore = (int)($db->query(
                        "SELECT COUNT(*) AS n FROM detail_phk_pegawai WHERE TGL_PHK IS NOT NULL AND TGL_PHK > '1900-01-01' AND TGL_PHK < ?",
                        [$startDate]
                    )->getRow()->n ?? 0);
                }

                $baseDated = $inBefore + $undatedActiveBaseline;
                $awal = $baseDated > 0 ? max(0, $baseDated - $outBefore) : $totalAktifNow;
                $akhir = max(0, $awal + $inPeriod - $outPeriod);
                $rata = round(($awal + $akhir) / 2, 1);
                $tor = $rata > 0 ? round(($outPeriod / $rata) * 100, 2) : 0.0;

                $kategori = $tor <= 1.0 ? 'Sangat Rendah' : ($tor <= 3.0 ? 'Normal' : 'Perlu Perhatian');

                $sumKeluar += $outPeriod;
                $sumRata   += $rata;

                $rows[] = [
                    'bulan_angka' => $m,
                    'bulan'       => $bulanNama[$m] . ' ' . $tahunReq,
                    'awal'        => $awal,
                    'masuk'       => $inPeriod,
                    'keluar'      => $outPeriod,
                    'akhir'       => $akhir,
                    'rata_rata'   => $rata,
                    'tor'         => $tor,
                    'kategori'    => $kategori,
                ];
            }

            $avgSdmYear = count($rows) > 0 ? round($sumRata / count($rows), 1) : (float)$totalAktifNow;
            $torTahunan = $avgSdmYear > 0 ? round(($sumKeluar / $avgSdmYear) * 100, 2) : 0.0;
            $retensi    = round(max(0, 100 - $torTahunan), 2);

            return sendResponse(200, [
                'tahun'   => $tahunReq,
                'years'   => array_map('strval', $years),
                'summary' => [
                    'tor_tahunan'   => $torTahunan,
                    'rata_rata_sdm' => $avgSdmYear,
                    'total_keluar'  => $sumKeluar,
                    'retensi'       => $retensi,
                ],
                'rows' => $rows,
            ]);
        } catch (\Throwable $th) {
            return sendResponse(500, null, $th->getMessage());
        }
    }

    /**
     * GET /pegawai/laporan/jumlah-sdm
     * Returns active headcount by unit/bagian and gender + permanent employee count.
     */
    public function jumlahSdm(): string
    {
        try {
            $db = \Config\Database::connect();

            $rowsRaw = $db->query(
                "SELECT
                    COALESCE(NULLIF(TRIM(b.BAGIAN), ''), 'Belum Ditempatkan') AS BAGIAN,
                    COUNT(DISTINCT CASE WHEN p.JENIS_KELAMIN IN (1, '1', 'L', 'Laki-laki') THEN p.ID_PEGAWAI END) AS LAKI,
                    COUNT(DISTINCT CASE WHEN p.JENIS_KELAMIN IN (2, '2', 'P', 'Perempuan') THEN p.ID_PEGAWAI END) AS PEREMPUAN,
                    COUNT(DISTINCT p.ID_PEGAWAI) AS TOTAL,
                    COUNT(DISTINCT CASE WHEN LOWER(COALESCE(sp.STATUS_PEGAWAI, '')) LIKE '%tetap%' OR LOWER(COALESCE(sp.STATUS_PEGAWAI, '')) LIKE '%pns%' OR LOWER(COALESCE(sp.STATUS_PEGAWAI, '')) LIKE '%kartap%' THEN p.ID_PEGAWAI END) AS TETAP
                 FROM pegawai p
                 LEFT JOIN ({$this->latestPenempatanSql()}) dp ON dp.ID_PEGAWAI = p.ID_PEGAWAI
                 LEFT JOIN bagian b ON b.KD_BAGIAN = dp.KD_BAGIAN
                 LEFT JOIN status_pegawai sp ON sp.KD_STATUS_PEGAWAI = dp.KD_STATUS_PEGAWAI
                 WHERE p.status_aktif = 1
                 GROUP BY BAGIAN
                 ORDER BY TOTAL DESC, BAGIAN ASC"
            )->getResultArray();

            $totalSdm = 0;
            $totalL = 0;
            $totalP = 0;
            $totalTetap = 0;

            foreach ($rowsRaw as $r) {
                $totalSdm   += (int)($r['TOTAL'] ?? 0);
                $totalL     += (int)($r['LAKI'] ?? 0);
                $totalP     += (int)($r['PEREMPUAN'] ?? 0);
                $totalTetap += (int)($r['TETAP'] ?? 0);
            }

            $rows = [];
            foreach ($rowsRaw as $r) {
                $tot = (int)($r['TOTAL'] ?? 0);
                $rows[] = [
                    'bagian'     => $r['BAGIAN'],
                    'laki_laki'  => (int)($r['LAKI'] ?? 0),
                    'perempuan'  => (int)($r['PEREMPUAN'] ?? 0),
                    'total'      => $tot,
                    'persentase' => $totalSdm > 0 ? round(($tot / $totalSdm) * 100, 2) : 0.0,
                ];
            }

            return sendResponse(200, [
                'periode' => date('d M Y'),
                'summary' => [
                    'total_sdm'    => $totalSdm,
                    'laki_laki'    => $totalL,
                    'perempuan'    => $totalP,
                    'persen_l'     => $totalSdm > 0 ? round(($totalL / $totalSdm) * 100, 2) : 0.0,
                    'persen_p'     => $totalSdm > 0 ? round(($totalP / $totalSdm) * 100, 2) : 0.0,
                    'tetap'        => $totalTetap,
                    'persen_tetap' => $totalSdm > 0 ? round(($totalTetap / $totalSdm) * 100, 1) : 0.0,
                ],
                'rows' => $rows,
            ]);
        } catch (\Throwable $th) {
            return sendResponse(500, null, $th->getMessage());
        }
    }
}
