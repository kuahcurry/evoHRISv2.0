<?php

namespace App\Libraries;

/**
 * Builds the official multi-page A4 PDF for Laporan Data Riwayat Pegawai
 * covering Data Pribadi + all 8 Riwayat sections using SimplePdf.
 */
class RiwayatPdfBuilder
{
    public function build(array $payload, array $instansi): string
    {
        $pdf = new SimplePdf();
        $p = $payload['pegawai'] ?? [];

        $namaRsPemerintah = (string) ($instansi['nama_rs_pemerintah'] ?? 'PEMERINTAH KABUPATEN PULAU TALIABU');
        $namaRs = (string) ($instansi['nama_rs'] ?? 'UOBK RUMAH SAKIT UMUM DAERAH');
        $alamatRs = (string) ($instansi['alamat_rs'] ?? '-');
        $telpRs = (string) ($instansi['telp_rs'] ?? '-');
        $emailRs = (string) ($instansi['email_rs'] ?? '-');
        $kotaRs = (string) ($instansi['kota_rs'] ?? 'PULAU TALIABU');
        $logoPath = (string) ($instansi['logo_path'] ?? '');
        $pejabatNama = (string) ($instansi['pejabat_penandatangan'] ?? 'Drs. H. M. Ridwan, M.Si');
        $pejabatNip = (string) ($instansi['nip_penandatangan'] ?? '19750815 199903 1 004');
        $tglCetak = date('d-m-Y H:i') . ' WIB';
        $tglCetakShort = $this->formatTanggalIndo(date('Y-m-d'));

        // Profile summary fields
        $gelarDepan = trim((string) ($p['GELAR_DEPAN'] ?? ''));
        $gelarBelakang = trim((string) ($p['GELAR_BELAKANG'] ?? ''));
        $namaUtama = trim((string) ($p['NAMA'] ?? '-'));
        $namaLengkap = ($gelarDepan !== '' ? $gelarDepan . ' ' : '')
            . $namaUtama
            . ($gelarBelakang !== '' ? ', ' . $gelarBelakang : '');

        $nip = $this->pick($p, ['NIP']);
        $nik = $this->pick($p, ['NO_IDENTITAS', 'NIK']);
        $tglLahirRaw = $this->pickRaw($p, ['TANGGAL_LAHIR', 'TGL_LAHIR']);
        $tglLahirIndo = $this->formatTanggalIndo($tglLahirRaw);
        $tempatLahir = $this->pick($p, ['TEMPAT_LAHIR']);
        $ttl = trim($tempatLahir . ', ' . $tglLahirIndo, ', ');

        $jkCode = (string) ($p['JENIS_KELAMIN'] ?? '');
        if ($jkCode === '1' || strcasecmp($jkCode, 'L') === 0 || stripos($jkCode, 'laki') !== false) {
            $jk = 'Laki-laki';
        } elseif ($jkCode === '2' || strcasecmp($jkCode, 'P') === 0 || stripos($jkCode, 'perempuan') !== false) {
            $jk = 'Perempuan';
        } else {
            $jk = '-';
        }

        $ttlJk = "{$ttl} / {$jk}";
        $jkAgama = "{$jk} / " . $this->pick($p, ['AGAMA']);

        $tglMasukRaw = $this->pickRaw($p, ['TANGGAL_MASUK', 'TMT_MASUK', 'TGL_MASUK']);
        $tmtMasukStr = $this->formatTanggalIndo($tglMasukRaw);
        $masaKerja = $this->computeMasaKerja($tglMasukRaw);

        $firstPenempatan = !empty($payload['penempatan'][0]) ? $payload['penempatan'][0] : [];
        $bagian = $this->pick($firstPenempatan, ['BAGIAN'], $this->pick($p, ['BAGIAN']));
        $subbagian = $this->pick($firstPenempatan, ['SUBBAGIAN', 'sub_bagian'], $this->pick($p, ['SUBBAGIAN', 'sub_bagian']));
        $jabatan = $this->pick($firstPenempatan, ['JABATAN'], $this->pick($p, ['JABATAN']));
        $golongan = $this->pickRaw($firstPenempatan, ['GOLONGAN']) ?: $this->pickRaw($p, ['GOLONGAN']);
        $pangkat = $this->pickRaw($firstPenempatan, ['PANGKAT']) ?: $this->pickRaw($p, ['PANGKAT']);
        $golonganPangkat = trim("{$pangkat} / {$golongan}", ' /') ?: '-';
        $statusPegawai = $this->pick($firstPenempatan, ['STATUS_PEGAWAI'], $this->pick($p, ['STATUS_PEGAWAI']));

        $firstPendidikan = !empty($payload['pendidikan'][0]) ? $payload['pendidikan'][0] : [];
        if (!empty($firstPendidikan)) {
            $jenjangP = $this->pickRaw($firstPendidikan, ['JENJANG_PENDIDIKAN']);
            $jurusanP = $this->pickRaw($firstPendidikan, ['JURUSAN', 'NAMA_JURUSAN'])
                ?: $this->pickRaw($firstPendidikan, ['NAMA_LEMBAGA', 'NAMA_SEKOLAH']);
            $pendidikanTerakhir = trim("{$jenjangP} - {$jurusanP}", ' -') ?: '-';
        } else {
            $pendidikanTerakhir = $this->pick($p, ['PENDIDIKAN_TERAKHIR', 'JENJANG_PENDIDIKAN']);
        }

        $alamatParts = array_filter([
            trim((string) ($p['ALAMAT'] ?? '')),
            !empty($p['KELURAHAN']) ? 'Kel. ' . $p['KELURAHAN'] : '',
            !empty($p['KECAMATAN']) ? 'Kec. ' . $p['KECAMATAN'] : '',
            trim((string) ($p['KABUPATEN'] ?? '')),
            trim((string) ($p['PROVINSI'] ?? '')),
        ]);
        $alamatLengkap = !empty($alamatParts) ? implode(', ', $alamatParts) : '-';

        $golDarah = $this->pick($p, ['GOLONGAN_DARAH', 'GOL_DARAH']);
        $rhesus = trim((string) ($p['RHESUS'] ?? ''));
        if ($rhesus !== '' && $rhesus !== '-') {
            $golDarah .= ($golDarah !== '-' ? ' (' . $rhesus . ')' : $rhesus);
        }

        $bpjsTk = $this->pick($p, ['NO_BPJS_TK', 'BPJS_KETENAGAKERJAAN']);
        $bpjsKes = $this->pick($p, ['NO_BPJS_KES', 'BPJS_KESEHATAN']);
        $bpjsInfo = "TK: {$bpjsTk} | Kes: {$bpjsKes}";

        // =====================================================================
        // KOP SURAT & KARTU IDENTITAS RINGKAS
        // =====================================================================
        $startX = $pdf->marginLeft;
        $totalW = $pdf->getContentWidth();
        $headerY = $pdf->currentY();

        $leftW = $totalW * 0.57;
        $rightW = $totalW * 0.41;
        $rightX = $startX + $totalW - $rightW;

        $logoBoxW = 48.0;
        $logoBoxH = 48.0;
        $logoDrawn = $logoPath !== '' && $pdf->addPngImage($logoPath, $startX, $headerY + 4.0, $logoBoxW, $logoBoxH);
        $textX = $logoDrawn ? ($startX + $logoBoxW + 8.0) : $startX;
        $textMaxW = ($startX + $leftW) - $textX - 6.0;

        $ly = $headerY + 11.0;
        $pdf->setTextColor(34, 34, 34);
        foreach ($pdf->wrapText($namaRsPemerintah, $textMaxW, 'F2', 8.0) as $line) {
            $pdf->text($textX, $ly, $line, 'F2', 8.0);
            $ly += 10.0;
        }
        $pdf->setTextColor(0, 0, 0);
        foreach ($pdf->wrapText(strtoupper($namaRs), $textMaxW, 'F2', 10.5) as $line) {
            $pdf->text($textX, $ly, $line, 'F2', 10.5);
            $ly += 12.5;
        }
        $pdf->setTextColor(65, 65, 65);
        foreach ($pdf->wrapText($alamatRs, $textMaxW, 'F1', 7.2) as $line) {
            $pdf->text($textX, $ly, $line, 'F1', 7.2);
            $ly += 9.2;
        }
        $pdf->text($textX, $ly, "Telp: {$telpRs} | Email: {$emailRs}", 'F1', 7.2);
        $leftBottom = max($headerY + 58.0, $ly + 6.0);

        // Kartu identitas ringkas di kanan
        $cardItems = [
            ['NIP', $nip],
            ['Nama', $namaLengkap],
            ['NIK / KTP', $nik],
            ['TTL / JK', $ttlJk],
            ['Unit Kerja', $bagian],
        ];
        $cardPadX = 6.0;
        $cardPadY = 5.0;
        $cardLabelW = 48.0;
        $cardValW = $rightW - $cardLabelW - (2 * $cardPadX) - 6.0;
        $cardLineH = 9.5;
        $cardLinesList = [];
        $cardInnerH = 0.0;
        foreach ($cardItems as $idx => [$lbl, $val]) {
            $font = $idx <= 1 ? 'F2' : 'F1';
            $wrapped = $pdf->wrapText($val, $cardValW, $font, 7.6);
            $cardLinesList[] = [$lbl, $wrapped, $font];
            $cardInnerH += count($wrapped) * $cardLineH + 1.5;
        }
        $cardH = max(58.0, $cardInnerH + 2 * $cardPadY);

        $pdf->setLineWidth(0.9);
        $pdf->setDrawColor(34, 34, 34);
        $pdf->setFillColor(255, 255, 255);
        $pdf->rect($rightX, $headerY, $rightW, $cardH, 'DF');

        $cy = $headerY + $cardPadY + 7.5;
        foreach ($cardLinesList as [$lbl, $wrapped, $font]) {
            $pdf->setTextColor(34, 34, 34);
            $pdf->text($rightX + $cardPadX, $cy, $lbl, 'F2', 7.6);
            $pdf->text($rightX + $cardPadX + $cardLabelW - 4.0, $cy, ':', 'F2', 7.6);
            $pdf->setTextColor(0, 0, 0);
            foreach ($wrapped as $wLine) {
                $pdf->text($rightX + $cardPadX + $cardLabelW + 3.0, $cy, $wLine, $font, 7.6);
                $cy += $cardLineH;
            }
            $cy += 1.5;
        }

        $headerBottom = max($leftBottom, $headerY + $cardH) + 8.0;
        $pdf->setY($headerBottom);

        // Judul Dokumen
        $titleH = 22.0;
        $pdf->setLineWidth(1.0);
        $pdf->setDrawColor(34, 34, 34);
        $pdf->setFillColor(241, 243, 245);
        $pdf->rect($startX, $pdf->currentY(), $totalW, $titleH, 'DF');
        $pdf->setTextColor(0, 0, 0);
        $pdf->textAligned($startX, $pdf->currentY() + 14.5, $totalW, 'LAPORAN DATA RIWAYAT PEGAWAI', 'C', 'F2', 11.0);
        $pdf->setY($pdf->currentY() + $titleH + 8.0);

        // =====================================================================
        // I. DATA PRIBADI & PROFIL KEPEGAWAIAN
        // =====================================================================
        $pdf->drawSectionHeader('I. DATA PRIBADI & PROFIL KEPEGAWAIAN');
        $pdf->drawKeyValueGrid([
            [
                ['label' => 'Nama Lengkap', 'value' => $namaLengkap],
                ['label' => 'Status Pegawai', 'value' => $statusPegawai],
            ],
            [
                ['label' => 'NIP / No. Induk', 'value' => $nip],
                ['label' => 'Pangkat / Gol.', 'value' => $golonganPangkat],
            ],
            [
                ['label' => 'Tempat, Tgl Lahir', 'value' => $ttl],
                ['label' => 'Jabatan Sekarang', 'value' => $jabatan],
            ],
            [
                ['label' => 'JK / Agama', 'value' => $jkAgama],
                ['label' => 'Unit Kerja', 'value' => trim("{$bagian} - {$subbagian}", ' -') ?: '-'],
            ],
            [
                ['label' => 'Status Nikah', 'value' => $this->pick($p, ['STATUS_PERKAWINAN'])],
                ['label' => 'Pendidikan Terakhir', 'value' => $pendidikanTerakhir],
            ],
            [
                ['label' => 'Golongan Darah', 'value' => $golDarah],
                ['label' => 'TMT Mulai Kerja', 'value' => $tmtMasukStr . ($masaKerja !== '-' ? " ({$masaKerja})" : '')],
            ],
            [
                ['label' => 'Alamat Lengkap', 'value' => $alamatLengkap, 'full' => true],
            ],
            [
                ['label' => 'No. Telepon / HP', 'value' => $this->pick($p, ['HANDPHONE', 'NO_HP', 'TELP', 'TELEPON'])],
                ['label' => 'Email', 'value' => $this->pick($p, ['EMAIL'])],
            ],
            [
                ['label' => 'NPWP', 'value' => $this->pick($p, ['NO_NPWP', 'NPWP'])],
                ['label' => 'BPJS (TK / Kes)', 'value' => $bpjsInfo],
            ],
        ], 92.0);
        $pdf->setY($pdf->currentY() + 8.0);

        // =====================================================================
        // II. RIWAYAT KEPANGKATAN & PENEMPATAN
        // =====================================================================
        $pdf->drawSectionHeader('II. RIWAYAT KEPANGKATAN & PENEMPATAN');
        $rowsPenempatan = [];
        foreach (($payload['penempatan'] ?? []) as $idx => $r) {
            $pangkatGol = trim(($r['PANGKAT'] ?? '') . ' / ' . ($r['GOLONGAN'] ?? ''), ' /') ?: '-';
            $tglMulai = $this->formatTanggalShort($this->pickRaw($r, ['TANGGAL_MULAI', 'TGL_MULAI', 'TGL_SK']));
            $noSk = $this->pick($r, ['NO_SK', 'NOMOR_SK']);
            $rowsPenempatan[] = [
                (string) ($idx + 1),
                $this->pick($r, ['BAGIAN']),
                $this->pick($r, ['SUBBAGIAN', 'sub_bagian']),
                $this->pick($r, ['JABATAN']),
                $pangkatGol,
                $this->pick($r, ['STATUS_PEGAWAI']),
                "{$tglMulai}" . ($noSk !== '-' ? "\nSK: {$noSk}" : ''),
            ];
        }
        $pdf->drawTable([
            ['label' => 'No', 'width' => 24.0, 'align' => 'C'],
            ['label' => 'Unit / Bagian', 'width' => 95.0, 'align' => 'L'],
            ['label' => 'Sub Bagian', 'width' => 82.0, 'align' => 'L'],
            ['label' => 'Jabatan', 'width' => 88.0, 'align' => 'L'],
            ['label' => 'Pangkat / Gol', 'width' => 76.0, 'align' => 'C'],
            ['label' => 'Status', 'width' => 64.0, 'align' => 'C'],
            ['label' => 'Tgl Mulai / SK', 'width' => $totalW - 429.0, 'align' => 'L'],
        ], $rowsPenempatan, '- Belum ada data riwayat kepangkatan & penempatan -');
        $pdf->setY($pdf->currentY() + 8.0);

        // =====================================================================
        // III. RIWAYAT PENDIDIKAN FORMAL
        // =====================================================================
        $pdf->drawSectionHeader('III. RIWAYAT PENDIDIKAN FORMAL');
        $rowsPendidikan = [];
        foreach (($payload['pendidikan'] ?? []) as $idx => $r) {
            $periode = $this->pick($r, ['PERIODE_SAMPAI', 'TAHUN_LULUS', 'THN_LULUS']);
            $rowsPendidikan[] = [
                (string) ($idx + 1),
                $this->pick($r, ['JENJANG_PENDIDIKAN']),
                $this->pick($r, ['NAMA_LEMBAGA', 'NAMA_SEKOLAH']),
                $this->pick($r, ['JURUSAN', 'NAMA_JURUSAN']),
                $periode,
                $this->pick($r, ['NO_IJAZAH']),
            ];
        }
        $pdf->drawTable([
            ['label' => 'No', 'width' => 24.0, 'align' => 'C'],
            ['label' => 'Jenjang', 'width' => 64.0, 'align' => 'C'],
            ['label' => 'Nama Lembaga / Institusi', 'width' => 155.0, 'align' => 'L'],
            ['label' => 'Jurusan', 'width' => 118.0, 'align' => 'L'],
            ['label' => 'Periode / Lulus', 'width' => 76.0, 'align' => 'C'],
            ['label' => 'No. Ijazah', 'width' => $totalW - 437.0, 'align' => 'L'],
        ], $rowsPendidikan, '- Belum ada data riwayat pendidikan formal -');
        $pdf->setY($pdf->currentY() + 8.0);

        // =====================================================================
        // IV. PENGALAMAN KERJA EXTERNAL
        // =====================================================================
        $pdf->drawSectionHeader('IV. PENGALAMAN KERJA EXTERNAL');
        $rowsPengalaman = [];
        foreach (($payload['pengalaman'] ?? []) as $idx => $r) {
            $rowsPengalaman[] = [
                (string) ($idx + 1),
                $this->pick($r, ['NAMA_PERUSAHAAN', 'PERUSAHAAN']),
                $this->pick($r, ['JABATAN']),
                $this->pick($r, ['JENIS_PENGALAMAN']),
                $this->formatTanggalShort($this->pickRaw($r, ['TANGGAL_MULAI', 'TGL_MASUK'])),
                $this->formatTanggalShort($this->pickRaw($r, ['TANGGAL_SAMPAI', 'TGL_KELUAR'])),
            ];
        }
        $pdf->drawTable([
            ['label' => 'No', 'width' => 24.0, 'align' => 'C'],
            ['label' => 'Perusahaan / Instansi', 'width' => 155.0, 'align' => 'L'],
            ['label' => 'Jabatan', 'width' => 118.0, 'align' => 'L'],
            ['label' => 'Jenis', 'width' => 92.0, 'align' => 'C'],
            ['label' => 'Tgl Mulai', 'width' => 69.0, 'align' => 'C'],
            ['label' => 'Tgl Selesai', 'width' => $totalW - 458.0, 'align' => 'C'],
        ], $rowsPengalaman, '- Belum ada data pengalaman kerja external -');
        $pdf->setY($pdf->currentY() + 8.0);

        // =====================================================================
        // V. INFORMASI KELUARGA
        // =====================================================================
        $pdf->drawSectionHeader('V. INFORMASI KELUARGA');
        $rowsKeluarga = [];
        foreach (($payload['keluarga'] ?? []) as $idx => $r) {
            $tglLahir = $this->formatTanggalShort($this->pickRaw($r, ['TGL_LAHIR', 'TANGGAL_LAHIR']));
            $tempat = $this->pickRaw($r, ['TEMPAT_LAHIR']);
            $ttlKel = trim(($tempat !== '' ? $tempat : '-') . ', ' . $tglLahir, ', ');
            $rowsKeluarga[] = [
                (string) ($idx + 1),
                $this->pick($r, ['NAMA', 'NAMA_KELUARGA']),
                $this->pick($r, ['HUBUNGAN']),
                $ttlKel,
                $this->pick($r, ['PEKERJAAN']),
            ];
        }
        $pdf->drawTable([
            ['label' => 'No', 'width' => 24.0, 'align' => 'C'],
            ['label' => 'Nama Anggota Keluarga', 'width' => 145.0, 'align' => 'L'],
            ['label' => 'Hubungan', 'width' => 92.0, 'align' => 'C'],
            ['label' => 'Tempat / Tgl Lahir', 'width' => 142.0, 'align' => 'L'],
            ['label' => 'Pekerjaan', 'width' => $totalW - 403.0, 'align' => 'L'],
        ], $rowsKeluarga, '- Belum ada data susunan keluarga -');
        $pdf->setY($pdf->currentY() + 8.0);

        // =====================================================================
        // VI. PELATIHAN, KURSUS & WORKSHOP
        // =====================================================================
        $pdf->drawSectionHeader('VI. PELATIHAN, KURSUS & WORKSHOP');
        $rowsPelatihan = [];
        foreach (($payload['pelatihan'] ?? []) as $idx => $r) {
            $tgl = $this->formatTanggalShort($this->pickRaw($r, ['TGL_MULAI', 'TGL_PELATIHAN', 'TGL_AWAL']));
            $durasi = !empty($r['JUMLAH_JAM'])
                ? ($r['JUMLAH_JAM'] . ' Jam')
                : $this->formatTanggalShort($this->pickRaw($r, ['TGL_SELESAI']));
            $rowsPelatihan[] = [
                (string) ($idx + 1),
                $this->pick($r, ['NAMA_PELATIHAN']),
                $this->pick($r, ['PENYELENGGARA', 'LEMBAGA']),
                $tgl,
                $durasi,
                $this->pick($r, ['NO_SERTIFIKAT']),
            ];
        }
        $pdf->drawTable([
            ['label' => 'No', 'width' => 24.0, 'align' => 'C'],
            ['label' => 'Nama Pelatihan / Kursus', 'width' => 150.0, 'align' => 'L'],
            ['label' => 'Penyelenggara', 'width' => 122.0, 'align' => 'L'],
            ['label' => 'Tanggal', 'width' => 70.0, 'align' => 'C'],
            ['label' => 'Durasi / Selesai', 'width' => 74.0, 'align' => 'C'],
            ['label' => 'No. Sertifikat', 'width' => $totalW - 440.0, 'align' => 'L'],
        ], $rowsPelatihan, '- Belum ada data riwayat pelatihan atau kursus -');
        $pdf->setY($pdf->currentY() + 8.0);

        // =====================================================================
        // VII. SURAT TANDA REGISTRASI (STR)
        // =====================================================================
        $pdf->drawSectionHeader('VII. SURAT TANDA REGISTRASI (STR)');
        $rowsStr = [];
        foreach (($payload['str'] ?? []) as $idx => $r) {
            $rowsStr[] = [
                (string) ($idx + 1),
                $this->pick($r, ['NO_STR']),
                $this->formatTanggalShort($this->pickRaw($r, ['TGL_TERBIT', 'TANGGAL_TERBIT'])),
                $this->formatTanggalShort($this->pickRaw($r, ['TGL_KADALUARSA', 'BERLAKU_SAMPAI', 'TANGGAL_BERLAKU'])),
                $this->pick($r, ['KETERANGAN']),
            ];
        }
        $pdf->drawTable([
            ['label' => 'No', 'width' => 24.0, 'align' => 'C'],
            ['label' => 'Nomor STR', 'width' => 155.0, 'align' => 'L'],
            ['label' => 'Tgl Terbit', 'width' => 80.0, 'align' => 'C'],
            ['label' => 'Berlaku Sampai', 'width' => 86.0, 'align' => 'C'],
            ['label' => 'Keterangan', 'width' => $totalW - 345.0, 'align' => 'L'],
        ], $rowsStr, '- Belum ada data STR tercatat -');
        $pdf->setY($pdf->currentY() + 8.0);

        // =====================================================================
        // VIII. SURAT IZIN PRAKTIK (SIP)
        // =====================================================================
        $pdf->drawSectionHeader('VIII. SURAT IZIN PRAKTIK (SIP)');
        $rowsSip = [];
        foreach (($payload['sip'] ?? []) as $idx => $r) {
            $rowsSip[] = [
                (string) ($idx + 1),
                $this->pick($r, ['NO_SIP']),
                $this->pick($r, ['JENIS_SIP', 'INSTANSI_PENERBIT']),
                $this->formatTanggalShort($this->pickRaw($r, ['TGL_TERBIT', 'TGL_BERLAKU'])),
                $this->formatTanggalShort($this->pickRaw($r, ['TGL_KADALUARSA', 'BERLAKU_SAMPAI'])),
            ];
        }
        $pdf->drawTable([
            ['label' => 'No', 'width' => 24.0, 'align' => 'C'],
            ['label' => 'Nomor SIP', 'width' => 165.0, 'align' => 'L'],
            ['label' => 'Jenis SIP', 'width' => 160.0, 'align' => 'L'],
            ['label' => 'Tgl Terbit', 'width' => 88.0, 'align' => 'C'],
            ['label' => 'Berlaku Sampai', 'width' => $totalW - 437.0, 'align' => 'C'],
        ], $rowsSip, '- Belum ada data SIP tercatat -');
        $pdf->setY($pdf->currentY() + 8.0);

        // =====================================================================
        // IX. RIWAYAT KESEHATAN (MCU)
        // =====================================================================
        $pdf->drawSectionHeader('IX. RIWAYAT KESEHATAN (MEDICAL CHECK UP)');
        $rowsMcu = [];
        foreach (($payload['mcu'] ?? []) as $idx => $r) {
            $rowsMcu[] = [
                (string) ($idx + 1),
                $this->formatTanggalShort($this->pickRaw($r, ['TGL_MCU', 'TANGGAL_MCU'])),
                $this->pick($r, ['HASIL_MCU']),
                $this->pick($r, ['DOKTER_PEMERIKSA']),
                $this->pick($r, ['CATATAN', 'KETERANGAN']),
            ];
        }
        $pdf->drawTable([
            ['label' => 'No', 'width' => 24.0, 'align' => 'C'],
            ['label' => 'Tanggal MCU', 'width' => 76.0, 'align' => 'C'],
            ['label' => 'Hasil Pemeriksaan', 'width' => 128.0, 'align' => 'L'],
            ['label' => 'Dokter Pemeriksa', 'width' => 126.0, 'align' => 'L'],
            ['label' => 'Catatan', 'width' => $totalW - 354.0, 'align' => 'L'],
        ], $rowsMcu, '- Belum ada data riwayat kesehatan (MCU) tercatat -');
        $pdf->setY($pdf->currentY() + 14.0);

        // =====================================================================
        // PENGESAHAN / TANDA TANGAN
        // =====================================================================
        $pdf->ensureSpace(112.0);
        $signY = $pdf->currentY();
        $signRightW = $totalW * 0.40;
        $signRightX = $startX + $totalW - $signRightW;

        $pdf->setTextColor(95, 95, 95);
        $disclaimer = "Dokumen ini dicetak otomatis dari Sistem HRIS Rumah Sakit ({$namaRs}) pada {$tglCetak}.";
        $ly = $signY + 14.0;
        foreach ($pdf->wrapText($disclaimer, ($totalW * 0.54), 'F3', 7.5) as $dLine) {
            $pdf->text($startX, $ly, $dLine, 'F3', 7.5);
            $ly += 10.0;
        }

        $pdf->setTextColor(17, 17, 17);
        $pdf->textAligned($signRightX, $signY + 10.0, $signRightW, "{$kotaRs}, {$tglCetakShort}", 'C', 'F1', 8.5);
        $pdf->textAligned($signRightX, $signY + 23.0, $signRightW, 'Mengetahui,', 'C', 'F2', 8.5);
        $pdf->textAligned($signRightX, $signY + 34.0, $signRightW, 'Kepala Bagian SDM / HRD', 'C', 'F2', 8.5);

        $nameY = $signY + 86.0;
        $pdf->textAligned($signRightX, $nameY, $signRightW, $pejabatNama, 'C', 'F2', 9.0);
        $nameW = $pdf->getStringWidth($pejabatNama, 'F2', 9.0);
        $underX = $signRightX + max(0.0, ($signRightW - $nameW) / 2.0);
        $pdf->setLineWidth(0.6);
        $pdf->setDrawColor(17, 17, 17);
        $pdf->line($underX, $nameY + 2.0, $underX + $nameW, $nameY + 2.0);

        $pdf->textAligned($signRightX, $nameY + 12.0, $signRightW, "NIP. {$pejabatNip}", 'C', 'F1', 8.5);

        return $pdf->output("evoHRIS | Laporan Riwayat Pegawai - {$namaLengkap}");
    }

    /**
     * @param string[] $keys
     */
    private function pick(array $row, array $keys, string $fallback = '-'): string
    {
        $val = $this->pickRaw($row, $keys);
        return $val !== '' ? $val : $fallback;
    }

    /**
     * @param string[] $keys
     */
    private function pickRaw(array $row, array $keys): string
    {
        foreach ($keys as $k) {
            if (array_key_exists($k, $row) && $row[$k] !== null) {
                $str = trim((string) $row[$k]);
                if ($str !== '' && $str !== 'null') {
                    return $str;
                }
            }
        }
        return '';
    }

    private function formatTanggalShort(string $tgl): string
    {
        if ($tgl === '' || str_starts_with($tgl, '0000-00-00') || str_starts_with($tgl, '1970-01-01')) {
            return '-';
        }
        $ts = strtotime($tgl);
        return $ts ? date('d-m-Y', $ts) : $tgl;
    }

    private function formatTanggalIndo(string $tgl): string
    {
        if ($tgl === '' || str_starts_with($tgl, '0000-00-00') || str_starts_with($tgl, '1970-01-01')) {
            return '-';
        }
        $bulan = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        $ts = strtotime($tgl);
        if (!$ts) {
            return $tgl;
        }
        $d = date('j', $ts);
        $m = (int) date('n', $ts);
        $y = date('Y', $ts);
        return "{$d} " . ($bulan[$m] ?? '') . " {$y}";
    }

    private function computeMasaKerja(string $tglMasuk): string
    {
        if ($tglMasuk === '' || str_starts_with($tglMasuk, '0000-00-00')) {
            return '-';
        }
        try {
            $d1 = new \DateTime($tglMasuk);
            $d2 = new \DateTime();
            $diff = $d1->diff($d2);
            return "{$diff->y} thn {$diff->m} bln";
        } catch (\Throwable $e) {
            return '-';
        }
    }
}
