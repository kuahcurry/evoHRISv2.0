<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use App\Models\mArsip;
use App\Models\mBuku;

class cPegawai extends BaseController
{
    protected $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
        helper(['response', 'url', 'filesystem']);
    }

    /**
     * Master Dropdowns / References
     */
    public function master()
    {
        $goldaBuilder = $this->db->table('golongan_darah')->select('KD_GOLDA, GOLONGAN_DARAH, GOLONGAN_DARAH as NAMA_GOLDA');
        if (in_array('status_hapus', $this->db->getFieldNames('golongan_darah'), true)) {
            $goldaBuilder->where('status_hapus', 0);
        }

        $subBagianBuilder = $this->db->table('sub_bagian')->select('kd_sub_bagian as KD_SUBBAGIAN, sub_bagian as SUBBAGIAN, kd_bagian as KD_BAGIAN');
        if (in_array('status_hapus', $this->db->getFieldNames('sub_bagian'), true)) {
            $subBagianBuilder->where('status_hapus', 0);
        }

        $data = [
            'agama'             => $this->db->table('agama')->select('KD_AGAMA, AGAMA')->get()->getResultArray(),
            'identitas'         => $this->db->table('identitas')->select('KD_IDENTITAS, IDENTITAS, IDENTITAS as NAMA_IDENTITAS')->get()->getResultArray(),
            'golda'             => $goldaBuilder->get()->getResultArray(),
            'status_perkawinan' => $this->db->table('status_perkawinan')->select('KD_STATUS_PERKAWINAN, STATUS_PERKAWINAN, STATUS_PERKAWINAN as NAMA_STATUS_PERKAWINAN')->get()->getResultArray(),
            'provinsi'          => $this->db->table('provinsi')->select('KD_PROVINSI, PROVINSI, PROVINSI as NAMA_PROVINSI')->get()->getResultArray(),
            'bagian'            => $this->db->table('bagian')->select('KD_BAGIAN, BAGIAN')->get()->getResultArray(),
            'sub_bagian'        => $subBagianBuilder->get()->getResultArray(),
            'jabatan'           => $this->db->table('jabatan')->select('KD_JABATAN, JABATAN')->get()->getResultArray(),
            'ekselon'           => $this->db->table('ekselon')->select('KD_EKSELON, EKSELON, EKSELON as NAMA_EKSELON')->get()->getResultArray(),
            'status_pegawai'    => $this->db->table('status_pegawai')->select('KD_STATUS_PEGAWAI, STATUS_PEGAWAI, STATUS_PEGAWAI as NAMA_STATUS_PEGAWAI')->get()->getResultArray(),
            'golongan'          => $this->db->table('golongan')->select('KD_GOLONGAN, GOLONGAN, GOLONGAN as NAMA_GOLONGAN')->get()->getResultArray(),
            'pangkat'           => $this->db->table('pangkat')->select('KD_PANGKAT, PANGKAT, PANGKAT as NAMA_PANGKAT')->get()->getResultArray(),
            'jenis_pegawai'     => $this->db->table('jenis_pegawai')->select('KD_JENIS_PEGAWAI, JENIS_PEGAWAI, JENIS_PEGAWAI as NAMA_JENIS_PEGAWAI')->get()->getResultArray(),
            'lokasi'            => $this->db->table('lokasi')->select('KD_LOKASI, LOKASI, LOKASI as NAMA_LOKASI')->get()->getResultArray(),
            'status_keahlian'   => $this->db->table('status_keahlian')->select('KD_STATUS_KEAHLIAN, STATUS_KEAHLIAN, STATUS_KEAHLIAN as NAMA_STATUS_KEAHLIAN')->get()->getResultArray(),
            'pekerjaan'         => $this->db->table('pekerjaan')->select('KD_PEKERJAAN, PEKERJAAN, PEKERJAAN as NAMA_PEKERJAAN')->get()->getResultArray(),
            'hubungan'          => $this->db->table('hubungan')->select('KD_HUBUNGAN, HUBUNGAN, HUBUNGAN as NAMA_HUBUNGAN')->get()->getResultArray(),
            'jenjang_pendidikan'=> $this->db->table('jenjang_pendidikan')->select('KD_JENJANG, JENJANG_PENDIDIKAN, JENJANG_PENDIDIKAN as NAMA_JENJANG')->get()->getResultArray(),
            'status_asuransi'   => $this->db->table('status_asuransi')->select('KD_STATUS_ASURANSI, STATUS_ASURANSI')->get()->getResultArray(),
            'nama_asuransi'     => $this->db->table('nama_asuransi')->select('KD_ASURANSI, NAMA_ASURANSI')->get()->getResultArray(),
            'jenis_pendidikan'  => $this->db->table('jenis_pendidikan')->select('KD_JENIS_PENDIDIKAN, JENIS_PENDIDIKAN, JENIS_PENDIDIKAN as NAMA_JENIS_PENDIDIKAN')->get()->getResultArray(),
            'status_lulus'      => $this->db->table('status_lulus')->select('KD_STATUS_LULUS, STATUS_LULUS')->get()->getResultArray(),
            'jenis_pengalaman'  => $this->db->table('jenis_pengalaman')->select('KD_JENIS_PENGALAMAN, JENIS_PENGALAMAN, JENIS_PENGALAMAN as NAMA_JENIS_PENGALAMAN')->get()->getResultArray(),
            'level_kemampuan'   => $this->db->table('level_kemampuan')->select('KD_LEVEL, LEVEL, LEVEL as NAMA_LEVEL')->get()->getResultArray(),
            'jenis_sip'         => $this->db->table('jenis_sip')->select('KD_JENIS_SIP, JENIS_SIP, JENIS_SIP as NAMA_JENIS_SIP')->get()->getResultArray(),
            'jenis_cuti'        => $this->db->table('jenis_cuti')->select('KD_JENIS_CUTI, JENIS_CUTI, JENIS_CUTI as NAMA_JENIS_CUTI')->get()->getResultArray(),
            'jenis_kontrak'     => $this->db->table('jenis_kontrak')->select('KD_JENIS_KONTRAK, JENIS_KONTRAK')->get()->getResultArray(),
            'jenis_phk'         => $this->db->table('jenis_phk')->select('KD_JENIS_PHK, JENIS_PHK')->get()->getResultArray(),
            'jenis_penghargaan' => $this->db->table('jenis_penghargaan')->select('KD_JENIS_PENGHARGAAN, JENIS_PENGHARGAAN')->get()->getResultArray(),
            'jenis_sanksi'      => $this->db->table('jenis_sanksi')->select('KD_JENIS_SANKSI, JENIS_SANKSI')->get()->getResultArray(),
            'jenis_catatan'     => $this->db->table('jenis_catatan')->select('KD_JENIS_CATATAN, JENIS_CATATAN')->get()->getResultArray()
        ];

        return sendResponse(200, $data, 'Data master referensi berhasil dimuat');
    }

    public function get_kabupaten($kd_provinsi = null)
    {
        $kd = $kd_provinsi ?? $this->request->getGet('kd_provinsi') ?? $this->request->getPost('kd_provinsi');
        $builder = $this->db->table('kabupaten')->select('KD_KABUPATEN, KABUPATEN, KABUPATEN as NAMA_KABUPATEN, KD_PROVINSI');
        if (!empty($kd)) {
            $builder->where('KD_PROVINSI', $kd);
        }
        return sendResponse(200, $builder->get()->getResultArray());
    }

    public function get_kecamatan($kd_kabupaten = null)
    {
        $kd = $kd_kabupaten ?? $this->request->getGet('kd_kabupaten') ?? $this->request->getPost('kd_kabupaten');
        $builder = $this->db->table('kecamatan')->select('KD_KECAMATAN, KECAMATAN, KECAMATAN as NAMA_KECAMATAN, KD_KABUPATEN');
        if (!empty($kd)) {
            $builder->where('KD_KABUPATEN', $kd);
        }
        return sendResponse(200, $builder->get()->getResultArray());
    }

    public function get_kelurahan($kd_kecamatan = null)
    {
        $kd = $kd_kecamatan ?? $this->request->getGet('kd_kecamatan') ?? $this->request->getPost('kd_kecamatan');
        $builder = $this->db->table('kelurahan')->select('KD_KELURAHAN, KELURAHAN, KELURAHAN as NAMA_KELURAHAN, KD_KECAMATAN');
        if (!empty($kd)) {
            $builder->where('KD_KECAMATAN', $kd);
        }
        return sendResponse(200, $builder->get()->getResultArray());
    }

    public function get_jurusan($kd_jenjang = null)
    {
        $kd = $kd_jenjang ?? $this->request->getGet('kd_jenjang') ?? $this->request->getPost('kd_jenjang');
        $builder = $this->db->table('jurusan')->select('KD_JURUSAN, JURUSAN, JURUSAN as NAMA_JURUSAN, KD_JENJANG');
        if (!empty($kd)) {
            $builder->where('KD_JENJANG', $kd);
        }
        return sendResponse(200, $builder->get()->getResultArray());
    }

    public function get_sub_bagian($kd_bagian = null)
    {
        $kd = $kd_bagian ?? $this->request->getGet('kd_bagian') ?? $this->request->getPost('kd_bagian');
        $builder = $this->db->table('sub_bagian')->select('kd_sub_bagian as KD_SUBBAGIAN, sub_bagian as SUBBAGIAN, kd_bagian as KD_BAGIAN');
        if (in_array('status_hapus', $this->db->getFieldNames('sub_bagian'), true)) {
            $builder->where('status_hapus', 0);
        }
        if (!empty($kd)) {
            $builder->where('kd_bagian', $kd);
        }
        return sendResponse(200, $builder->get()->getResultArray());
    }

    public function get_arsip_rak()
    {
        $mArsip = new mArsip();
        return sendResponse(200, $mArsip->get_data_rak());
    }

    public function get_buku_tanah()
    {
        $mBuku = new mBuku();
        return sendResponse(200, $mBuku->get_data_buku());
    }

    /**
     * Cek Password User (tb_users)
     */
    public function cek_pass()
    {
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $idPegawai = $req['id_pegawai'] ?? $req['ID_PEGAWAI'] ?? null;
        $password  = $req['password'] ?? $req['pass'] ?? '';

        if (empty($idPegawai)) {
            return sendResponse(400, null, 'ID Pegawai tidak boleh kosong');
        }

        $user = $this->db->table('tb_users')
            ->groupStart()
                ->where('id_pegawai', $idPegawai)
                ->orWhere('username', $idPegawai)
                ->orWhere('nip', $idPegawai)
            ->groupEnd()
            ->get()->getRowArray();

        if (!$user) {
            return sendResponse(404, ['valid' => false], 'Akun user belum terdaftar untuk pegawai ini');
        }

        $storedHash = (string) ($user['pass_login'] ?? '');
        $storedReal = (string) ($user['pass_real'] ?? '');
        $isValid    = false;

        if ($storedHash !== '' && (password_verify($password, $storedHash) || hash_equals(strtolower($storedHash), md5($password)) || hash_equals($storedHash, $password))) {
            $isValid = true;
        } elseif ($storedReal !== '' && hash_equals($storedReal, $password)) {
            $isValid = true;
        }

        return sendResponse(200, [
            'valid'    => $isValid,
            'username' => $user['username'] ?? '',
            'id_user'  => $user['id'] ?? null
        ], $isValid ? 'Password cocok' : 'Password tidak cocok');
    }

    /**
     * Update Password User (tb_users)
     */
    public function update_pass()
    {
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $idPegawai   = $req['id_pegawai'] ?? $req['ID_PEGAWAI'] ?? null;
        $oldPassword = $req['old_password'] ?? $req['old_pass'] ?? '';
        $newPassword = $req['new_password'] ?? $req['new_pass'] ?? '';

        if (empty($idPegawai) || empty($newPassword)) {
            return sendResponse(400, null, 'ID Pegawai dan Password Baru harus diisi');
        }

        $user = $this->db->table('tb_users')
            ->groupStart()
                ->where('id_pegawai', $idPegawai)
                ->orWhere('username', $idPegawai)
                ->orWhere('nip', $idPegawai)
            ->groupEnd()
            ->get()->getRowArray();

        $hashed = md5($newPassword);

        if ($user) {
            $storedHash = (string) ($user['pass_login'] ?? '');
            $storedReal = (string) ($user['pass_real'] ?? '');
            if (!empty($oldPassword)) {
                $matched = ($storedHash !== '' && (password_verify($oldPassword, $storedHash) || hash_equals(strtolower($storedHash), md5($oldPassword)) || hash_equals($storedHash, $oldPassword)))
                    || ($storedReal !== '' && hash_equals($storedReal, $oldPassword));
                if (!$matched) {
                    return sendResponse(400, null, 'Password lama tidak sesuai');
                }
            }

            $this->db->table('tb_users')
                ->where('id', $user['id'])
                ->update([
                    'pass_login' => $hashed,
                    'pass_real'  => '',
                ]);
            return sendResponse(200, ['status' => 'updated'], 'Password user berhasil diubah');
        } else {
            $peg = $this->db->table('pegawai')->where('ID_PEGAWAI', $idPegawai)->get()->getRowArray();
            $username = $peg['NIP'] ?? (string) $idPegawai;
            $maxRow = $this->db->table('tb_users')->selectMax('id')->get()->getRowArray();
            $nextId = ((int) ($maxRow['id'] ?? 0)) + 1;

            $this->db->table('tb_users')->insert([
                'id'           => $nextId,
                'id_pegawai'   => $idPegawai,
                'nip'          => $peg['NIP'] ?? '',
                'nama_lengkap' => $peg['NAMA_PEGAWAI'] ?? $peg['NAMA'] ?? '',
                'username'     => $username,
                'pass_login'   => $hashed,
                'pass_real'    => '',
                'status_user'  => 'valid',
            ]);
            return sendResponse(201, ['status' => 'created'], 'Akun user baru berhasil dibuat');
        }
    }

    private function filterTableData(string $table, array $data): array
    {
        $colMap = [];
        foreach ($this->db->getFieldNames($table) as $col) {
            $colMap[strtoupper($col)] = $col;
        }
        $filtered = [];
        foreach ($data as $key => $val) {
            $upper = strtoupper((string)$key);
            if (isset($colMap[$upper])) {
                $filtered[$colMap[$upper]] = $val;
            }
        }
        return $filtered;
    }

    private function firstMasterId(string $table, string $pk): ?int
    {
        try {
            $row = $this->db->query("SELECT MIN(`{$pk}`) AS first_id FROM `{$table}`")->getRowArray();
            if ($row && $row['first_id'] !== null && is_numeric($row['first_id'])) {
                return (int)$row['first_id'];
            }
        } catch (\Throwable $e) {
            // ignore missing table/column fallback
        }
        return null;
    }

    /**
     * Simpan Pegawai Baru Lengkap (Multipart FormData & JSON)
     */
    public function save_data()
    {
        $uploadDir = ROOTPATH . '../assets/user/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0777, true);
        }
        $uploadedFiles = [];

        $cleanupUploadedFiles = static function () use ($uploadDir, &$uploadedFiles): void {
            $baseUploadDir = realpath($uploadDir);
            foreach ($uploadedFiles as $f) {
                $realFile = realpath($f);
                if ($realFile !== false && $baseUploadDir !== false && strpos($realFile, $baseUploadDir) === 0 && is_file($realFile)) {
                    // nosemgrep: php.lang.security.unlink-use.unlink-use
                    @unlink($realFile);
                }
            }
        };

        try {
            // Support multipart FormData first, then JSON payload
            $req = $this->request->getPost();
            if (empty($req)) {
                try {
                    $req = $this->request->getJSON(true) ?: [];
                } catch (\Throwable $e) {
                    $req = [];
                }
            }
            if (empty($req)) {
                $req = $_POST;
            }

            $val = static function ($keys, $default = null) use ($req) {
                if (!is_array($keys)) {
                    $keys = [$keys];
                }
                foreach ($keys as $k) {
                    if (is_array($req) && isset($req[$k]) && $req[$k] !== '') {
                        return trim((string)$req[$k]);
                    }
                }
                return $default;
            };

            $valInt = static function ($keys, $default = null) use ($req) {
                if (!is_array($keys)) {
                    $keys = [$keys];
                }
                foreach ($keys as $k) {
                    if (is_array($req) && isset($req[$k]) && $req[$k] !== '' && $req[$k] !== '-' && is_numeric($req[$k])) {
                        return (int)$req[$k];
                    }
                }
                return $default;
            };

            $toNullableDate = static function ($raw, $default = null): ?string {
                $s = trim((string)($raw ?? ''));
                if ($s === '' || $s === '-' || strpos($s, '0000-00-00') === 0) {
                    return $default;
                }
                $s10 = substr($s, 0, 10);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s10)) {
                    return $s10;
                }
                $ts = strtotime($s);
                return ($ts !== false && $ts > 0) ? date('Y-m-d', $ts) : $default;
            };

            $nip  = $val(['nip', 'NIP', 'txt_nip', 'add-nip']);
            $nama = $val(['nama', 'NAMA', 'txt_nama', 'add-nama']);

            if (empty($nip) || empty($nama)) {
                return sendResponse(400, null, 'NIP dan Nama Pegawai wajib diisi');
            }

            // Cek duplikasi NIP
            $cek = $this->db->table('pegawai')->where('NIP', $nip)->get()->getRowArray();
            if ($cek) {
                return sendResponse(400, null, 'NIP sudah terdaftar dalam sistem');
            }

            // Hitung ID_PEGAWAI baru
            $resId = $this->db->query("SELECT COALESCE(MAX(CAST(ID_PEGAWAI AS UNSIGNED)), 0) + 1 AS new_id FROM pegawai")->getRowArray();
            $idPegawai = (string)($resId['new_id'] ?? 1);

            // Handle KTP upload with extension validation
            $fileKtp = '';
            $ktpUpload = $this->request->getFile('file_ktp')
                ?? $this->request->getFile('ktp')
                ?? $this->request->getFile('upload_ktp')
                ?? $this->request->getFile('add-upload-ktp');
            if ($ktpUpload && $ktpUpload->isValid() && !$ktpUpload->hasMoved()) {
                $ext = strtolower((string)($ktpUpload->getClientExtension() ?: $ktpUpload->guessExtension() ?: ''));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)) {
                    return sendResponse(400, null, 'Format file KTP harus berupa JPG, JPEG, PNG, WEBP, atau PDF');
                }
                $newKtpName = 'ktp_' . $idPegawai . '_' . time() . '.' . $ext;
                $ktpUpload->move($uploadDir, $newKtpName);
                $uploadedFiles[] = $uploadDir . $newKtpName;
                $fileKtp = $newKtpName;
            }

            $handleUpload = function ($fileKey) use ($uploadDir, &$uploadedFiles) {
                try {
                    $file = $this->request->getFile($fileKey);
                    if ($file && $file->isValid() && !$file->hasMoved()) {
                        $ext = $file->getClientExtension();
                        $newName = time() . '_' . bin2hex(random_bytes(6)) . ($ext ? '.' . $ext : '');
                        $file->move($uploadDir, $newName);
                        $uploadedFiles[] = $uploadDir . $newName;
                        return $newName;
                    }
                } catch (\Throwable $e) {
                    log_message('error', 'File upload error: ' . $e->getMessage());
                }
                return '';
            };

            // Handle other uploaded files
            $fotoProfile    = $handleUpload('foto') ?: $handleUpload('imgprofile') ?: $handleUpload('input-file-foto') ?: $val(['FOTO', 'foto', 'txt_foto'], '');
            $filePenempatan = $handleUpload('file_penempatan') ?: $handleUpload('dokumen_penempatan') ?: $handleUpload('add-upload-dokumen');
            $filePendidikan = $handleUpload('file_pendidikan') ?: $handleUpload('upload_ijazah') ?: $handleUpload('add-upload-ijazah');
            $filePengalaman = $handleUpload('file_pengalaman') ?: $handleUpload('upload_sk') ?: $handleUpload('add-pengalaman-sk');
            $fileKeahlian   = $handleUpload('file_keahlian') ?: $handleUpload('upload_keahlian') ?: $handleUpload('add-keahlian-upload');
            $fileKeluarga   = $handleUpload('file_keluarga') ?: $handleUpload('upload_keluarga') ?: $handleUpload('add-keluarga-upload');

            // Normalize Jenis Kelamin: 1 (Laki-laki), 2 (Perempuan)
            $jkRaw = $val(['jenis_kelamin', 'JENIS_KELAMIN', 'cmb_jk', 'add-jk'], '1');
            $jk = (strtoupper((string)$jkRaw) === 'P' || $jkRaw === '2' || stripos((string)$jkRaw, 'perempuan') !== false) ? 2 : 1;

            $tglLahir = $toNullableDate($val(['tgl_lahir', 'tanggal_lahir', 'TANGGAL_LAHIR', 'txt_tgl_lahir', 'add-tgl-lahir']));
            $tglMasuk = $toNullableDate($val(['tgl_masuk', 'tanggal_masuk', 'TANGGAL_MASUK', 'txt_tgl_masuk', 'add-tgl-masuk']));

            $statusAktifRaw = $val(['status_aktif', 'STATUS_AKTIF'], '1');
            $isInactive = ($statusAktifRaw === '0' || $statusAktifRaw === 'false');

            $pegColMap = [];
            foreach ($this->db->getFieldNames('pegawai') as $col) {
                $pegColMap[strtoupper($col)] = $col;
            }

            $dataPegawai = [
                'ID_PEGAWAI'           => $idPegawai,
                'NIP'                  => $nip,
                'NAMA'                 => $nama,
                'NAMA_ALIAS'           => $val(['nama_alias', 'NAMA_ALIAS', 'txt_alias'], ''),
                'TEMPAT_LAHIR'         => $val(['tempat_lahir', 'TEMPAT_LAHIR', 'txt_tempat_lahir', 'add-tempat-lahir'], ''),
                'TANGGAL_LAHIR'        => $tglLahir,
                'JENIS_KELAMIN'        => $jk,
                'KD_AGAMA'             => $valInt(['kd_agama', 'KD_AGAMA', 'cmb_agama', 'add-agama']),
                'KD_GOLDA'             => $valInt(['kd_golda', 'KD_GOLDA', 'cmb_golda', 'add-goldar']),
                'KD_STATUS_PERKAWINAN' => $valInt(['kd_status_perkawinan', 'KD_STATUS_PERKAWINAN', 'cmb_status_nikah', 'add-status-nikah']),
                'ALAMAT'               => $val(['alamat', 'ALAMAT', 'txt_alamat', 'add-alamat'], ''),
                'KD_PROVINSI'          => $valInt(['kd_provinsi', 'KD_PROVINSI', 'cmb_provinsi', 'add-provinsi']),
                'KD_KABUPATEN'         => $valInt(['kd_kabupaten', 'KD_KABUPATEN', 'cmb_kabupaten', 'add-kabupaten']),
                'KD_KECAMATAN'         => $valInt(['kd_kecamatan', 'KD_KECAMATAN', 'cmb_kecamatan', 'add-kecamatan']),
                'KD_KELURAHAN'         => $valInt(['kd_kelurahan', 'KD_KELURAHAN', 'cmb_kelurahan', 'add-kelurahan']),
                'HANDPHONE'            => $val(['handphone', 'HANDPHONE', 'hp', 'txt_hp', 'add-hp'], ''),
                'EMAIL'                => $val(['email', 'EMAIL', 'txt_email', 'add-email'], ''),
                'KD_IDENTITAS'         => $valInt(['kd_identitas', 'KD_IDENTITAS', 'cmb_identitas', 'add-identitas']),
                'NO_IDENTITAS'         => $val(['no_identitas', 'NO_IDENTITAS', 'nik', 'txt_nik', 'add-nik'], ''),
                'FOTO'                 => $fotoProfile ?: '',
                'TANGGAL_MASUK'        => $tglMasuk,
                'status_aktif'         => $isInactive ? 0 : 1,
                'jml_cuti'             => 12
            ];

            $dynamicPegFields = [
                [['ALAMAT_DOMISILI', 'DOMISILI'], null, [], $val(['alamat_domisili', 'ALAMAT_DOMISILI', 'domisili', 'DOMISILI'], '')],
                [['TELEPHONE', 'TELEPON', 'TELP', 'NO_TELP'], null, [], $val(['telephone', 'TELEPHONE', 'telepon', 'TELEPON', 'telp', 'TELP', 'no_telp', 'txt_telepon'], '')],
                [['KODEPOS', 'KODE_POS'], null, [], $val(['kodepos', 'KODEPOS', 'kode_pos', 'KODE_POS', 'txt_kodepos', 'add-kodepos'], '')],
                [['NO_NPWP', 'NPWP'], null, [], $val(['no_npwp', 'NO_NPWP', 'npwp', 'NPWP', 'txt_npwp', 'add-npwp'], '')],
                [['NO_REKENING', 'NOMOR_REKENING', 'NO_REK', 'NOREK', 'REKENING'], '/REK/i', [], $val(['no_rekening', 'NO_REKENING', 'nomor_rekening', 'no_rek', 'NO_REK', 'norek', 'rekening', 'REKENING'], '')],
                [['NAMA_BANK', 'BANK', 'NM_BANK'], '/BANK/i', ['KD_BANK'], $val(['nama_bank', 'NAMA_BANK', 'bank', 'BANK', 'nm_bank'], '')],
            ];
            foreach ($dynamicPegFields as [$candidates, $regex, $exclude, $fieldVal]) {
                $targetCol = $this->resolvePegawaiColumn($pegColMap, $candidates, $regex, $exclude);
                if ($targetCol !== null) {
                    $dataPegawai[$targetCol] = $fieldVal;
                }
            }

            $anakCol = $this->resolvePegawaiColumn($pegColMap, ['JUMLAH_ANAK', 'JML_ANAK', 'JMLH_ANAK', 'ANAK'], '/ANAK/i');
            if ($anakCol !== null) {
                $anakRaw = $val(['jumlah_anak', 'JUMLAH_ANAK', 'jml_anak', 'JML_ANAK', 'anak', 'ANAK']);
                $dataPegawai[$anakCol] = ($anakRaw !== null && $anakRaw !== '-' && is_numeric($anakRaw)) ? (int)$anakRaw : null;
            }

            if ($fileKtp !== '') {
                $ktpCol = $this->resolvePegawaiColumn(
                    $pegColMap,
                    ['IMAGE_KTP', 'GAMBAR_KTP', 'FOTO_KTP', 'FILE_KTP', 'UPLOAD_KTP', 'SCAN_KTP', 'KTP', 'BERKAS_KTP', 'IMG_KTP'],
                    '/KTP/i',
                    ['ALAMAT_KTP']
                );
                if ($ktpCol !== null) {
                    $dataPegawai[$ktpCol] = $fileKtp;
                }
            }

            $this->db->transStart();

            // 1. Insert Pegawai
            $this->db->table('pegawai')->insert($this->filterTableData('pegawai', $dataPegawai));

            // 2. Insert Penempatan Pegawai (Wajib)
            $resPen = $this->db->query("SELECT COALESCE(MAX(KD_PENEMPATAN), 0) + 1 AS new_id FROM detail_penempatan_pegawai")->getRowArray();
            $kdPenempatan = (int)($resPen['new_id'] ?? 1);

            $kdBagian        = $valInt(['kd_bagian', 'KD_BAGIAN', 'cmb_bagian', 'add-bagian']) ?? $this->firstMasterId('bagian', 'KD_BAGIAN');
            $kdSubBagian     = $valInt(['kd_subbagian', 'KD_SUBBAGIAN', 'kd_sub_bagian', 'add-sub-bagian']);
            $kdJabatan       = $valInt(['kd_jabatan', 'KD_JABATAN', 'cmb_jabatan', 'add-jabatan']) ?? $this->firstMasterId('jabatan', 'KD_JABATAN');
            $kdGolongan      = $valInt(['kd_golongan', 'KD_GOLONGAN', 'cmb_golongan', 'add-golongan']) ?? $this->firstMasterId('golongan', 'KD_GOLONGAN');
            $kdPangkat       = $valInt(['kd_pangkat', 'KD_PANGKAT', 'cmb_pangkat', 'add-pangkat']);
            $kdEkselon       = $valInt(['kd_eselon', 'kd_ekselon', 'KD_EKSELON', 'cmb_eselon', 'add-eselon']);
            $kdJenisPegawai  = $valInt(['kd_jenis_pegawai', 'KD_JENIS_PEGAWAI', 'cmb_jenis_pegawai', 'add-jenis-pegawai']) ?? $this->firstMasterId('jenis_pegawai', 'KD_JENIS_PEGAWAI');
            $kdStatusPegawai = $valInt(['kd_status_pegawai', 'KD_STATUS_PEGAWAI', 'cmb_status_pegawai', 'add-status-pegawai']) ?? $this->firstMasterId('status_pegawai', 'KD_STATUS_PEGAWAI');
            $kdLokasi        = $valInt(['kd_lokasi', 'KD_LOKASI', 'cmb_lokasi', 'add-lokasi']) ?? $this->firstMasterId('lokasi', 'KD_LOKASI');

            $jenisPenempatanRaw = $val(['jenis_penempatan', 'JENIS_PENEMPATAN', 'add-jenis-penempatan'], '1');
            if (is_numeric($jenisPenempatanRaw)) {
                $jenisPenempatan = (int)$jenisPenempatanRaw;
            } else {
                $jpLower = strtolower((string)$jenisPenempatanRaw);
                $jenisPenempatan = ($jpLower === 'kontrak') ? 2 : (($jpLower === 'mutasi') ? 3 : 1);
            }

            $tglMulaiPen = $tglMasuk ?: date('Y-m-d');
            $dataPenempatan = [
                'KD_PENEMPATAN'           => $kdPenempatan,
                'ID_PEGAWAI'              => $idPegawai,
                'KD_BAGIAN'               => $kdBagian,
                'KD_SUBBAGIAN'            => $kdSubBagian,
                'KD_JABATAN'              => $kdJabatan,
                'KD_GOLONGAN'             => $kdGolongan,
                'KD_PANGKAT'              => $kdPangkat,
                'KD_EKSELON'              => $kdEkselon,
                'KD_JENIS_PEGAWAI'        => $kdJenisPegawai,
                'KD_STATUS_PEGAWAI'       => $kdStatusPegawai,
                'KD_LOKASI'               => $kdLokasi,
                'JENIS_PENEMPATAN'        => $jenisPenempatan,
                'TANGGAL_MULAI'           => $tglMulaiPen,
                'TANGGAL_SK_PENGANGKATAN' => $tglMulaiPen,
                'IMAGE'                   => $filePenempatan ?: ''
            ];
            $this->db->table('detail_penempatan_pegawai')->insert($this->filterTableData('detail_penempatan_pegawai', $dataPenempatan));

            // 3. Insert Pendidikan Pegawai (Opsional jika ada input)
            $namaLembaga = $val(['nama_lembaga', 'NAMA_LEMBAGA', 'txt_lembaga', 'add-lembaga', 'pendidikan', 'add-pendidikan']);
            $kdJenjang   = $valInt(['kd_jenjang', 'KD_JENJANG', 'cmb_jenjang', 'add-jenjang-pendidikan']);
            $kdJurusan   = $valInt(['kd_jurusan', 'KD_JURUSAN', 'cmb_jurusan', 'add-jurusan']);
            if (!empty($namaLembaga) || !empty($kdJenjang) || !empty($kdJurusan) || !empty($filePendidikan)) {
                $resPdk = $this->db->query("SELECT COALESCE(MAX(KD_PENDIDIKAN), 0) + 1 AS new_id FROM detail_pendidikan_pegawai")->getRowArray();
                $kdPendidikan = (int)($resPdk['new_id'] ?? 1);

                $jurusanText = $val(['jurusan', 'JURUSAN', 'txt_jurusan'], '');
                if ($jurusanText === '' && !empty($kdJurusan)) {
                    $jurRow = $this->db->table('jurusan')->select('JURUSAN')->where('KD_JURUSAN', $kdJurusan)->get()->getRowArray();
                    $jurusanText = $jurRow['JURUSAN'] ?? '-';
                }

                $dataPendidikan = [
                    'KD_PENDIDIKAN'       => $kdPendidikan,
                    'ID_PEGAWAI'          => $idPegawai,
                    'NAMA_LEMBAGA'        => $namaLembaga ?: '-',
                    'KD_JENJANG'          => $kdJenjang ?? $this->firstMasterId('jenjang_pendidikan', 'KD_JENJANG'),
                    'ALAMAT'              => $val(['alamat_lembaga', 'ALAMAT_LEMBAGA', 'add-alamat-lembaga'], '-'),
                    'PERIODE_MULAI'       => $toNullableDate($val(['periode_mulai', 'PERIODE_MULAI', 'add-tgl-periode']), '2000-01-01'),
                    'PERIODE_SAMPAI'      => $toNullableDate($val(['periode_sampai', 'PERIODE_SAMPAI', 'add-sampai-dengan']), '2004-01-01'),
                    'IPK'                 => $val(['ipk', 'IPK', 'add-ipk'], '0.00'),
                    'KD_JURUSAN'          => $kdJurusan,
                    'KD_STATUS_LULUS'     => $valInt(['kd_status_lulus', 'KD_STATUS_LULUS', 'add-status-lulus']) ?? $this->firstMasterId('status_lulus', 'KD_STATUS_LULUS'),
                    'KD_JENIS_PENDIDIKAN' => $valInt(['kd_jenis_pendidikan', 'KD_JENIS_PENDIDIKAN', 'add-jenis-pendidikan']) ?? $this->firstMasterId('jenis_pendidikan', 'KD_JENIS_PENDIDIKAN'),
                    'NAMA_PEJABAT'        => $val(['nama_pejabat', 'NAMA_PEJABAT', 'add-nama-pejabat'], '-'),
                    'NO_IJAZAH'           => $val(['no_ijazah', 'NO_IJAZAH', 'add-no-ijazah'], '-'),
                    'GAMBAR_IJAZAH'       => $filePendidikan ?: '',
                    'JURUSAN'             => $jurusanText ?: '-'
                ];
                $this->db->table('detail_pendidikan_pegawai')->insert($this->filterTableData('detail_pendidikan_pegawai', $dataPendidikan));
            }

            // 4. Insert Pengalaman Pegawai (Multi-entry repeater & legacy fallback)
            $pengalamanListRaw = $this->request->getPost('pengalaman_list') ?: $this->request->getPost('pengalaman');
            $pengalamanItems = [];
            if (!empty($pengalamanListRaw)) {
                if (is_string($pengalamanListRaw)) {
                    $pengalamanItems = json_decode($pengalamanListRaw, true) ?: [];
                } elseif (is_array($pengalamanListRaw)) {
                    $pengalamanItems = $pengalamanListRaw;
                }
            }

            $defaultJabatanId = $this->firstMasterId('jabatan', 'KD_JABATAN');
            $defaultJenisPengId = $this->firstMasterId('jenis_pengalaman', 'KD_JENIS_PENGALAMAN');

            if (!empty($pengalamanItems) && is_array($pengalamanItems)) {
                $resPeng = $this->db->query("SELECT COALESCE(MAX(KD_PENGALAMAN), 0) AS max_id FROM detail_pengalaman_pegawai")->getRowArray();
                $nextKdPengalaman = (int)($resPeng['max_id'] ?? 0) + 1;

                foreach ($pengalamanItems as $idx => $item) {
                    $namaPerusahaan = trim((string)($item['nama_perusahaan'] ?? $item['perusahaan'] ?? ''));
                    $fileItem = $handleUpload("file_pengalaman_{$idx}") ?: ($idx === 0 ? $filePengalaman : '');
                    $kdJabItem = !empty($item['kd_jabatan']) && is_numeric($item['kd_jabatan']) ? (int)$item['kd_jabatan'] : null;
                    if (!empty($namaPerusahaan) || !empty($fileItem) || !empty($kdJabItem)) {
                        $dataPeng = [
                            'KD_PENGALAMAN'       => $nextKdPengalaman++,
                            'ID_PEGAWAI'          => $idPegawai,
                            'NAMA_PERUSAHAAN'     => $namaPerusahaan ?: '-',
                            'KD_JABATAN'          => $kdJabItem ?? $defaultJabatanId,
                            'JABATAN'             => !empty($item['jabatan']) ? $item['jabatan'] : '-',
                            'ALAMAT'              => !empty($item['alamat']) ? $item['alamat'] : '-',
                            'KD_JENIS_PENGALAMAN' => !empty($item['kd_jenis_pengalaman']) && is_numeric($item['kd_jenis_pengalaman']) ? (int)$item['kd_jenis_pengalaman'] : $defaultJenisPengId,
                            'KD_PROVINSI'         => !empty($item['kd_provinsi']) && is_numeric($item['kd_provinsi']) ? (int)$item['kd_provinsi'] : null,
                            'KD_KABUPATEN'        => !empty($item['kd_kabupaten']) && is_numeric($item['kd_kabupaten']) ? (int)$item['kd_kabupaten'] : null,
                            'KD_KECAMATAN'        => !empty($item['kd_kecamatan']) && is_numeric($item['kd_kecamatan']) ? (int)$item['kd_kecamatan'] : null,
                            'KD_KELURAHAN'        => !empty($item['kd_kelurahan']) && is_numeric($item['kd_kelurahan']) ? (int)$item['kd_kelurahan'] : null,
                            'TANGGAL_MULAI'       => $toNullableDate($item['periode_mulai'] ?? null, '2020-01-01'),
                            'TANGGAL_SAMPAI'      => $toNullableDate($item['periode_selesai'] ?? null, '2022-01-01'),
                            'IMAGE_SK'            => $fileItem ?: ''
                        ];
                        $this->db->table('detail_pengalaman_pegawai')->insert($this->filterTableData('detail_pengalaman_pegawai', $dataPeng));
                    }
                }
            } else {
                $namaPerusahaan = $val(['nama_perusahaan', 'NAMA_PERUSAHAAN', 'txt_perusahaan', 'pengalaman_perusahaan', 'add-pengalaman-perusahaan']);
                if (!empty($namaPerusahaan) || !empty($filePengalaman)) {
                    $resPeng = $this->db->query("SELECT COALESCE(MAX(KD_PENGALAMAN), 0) + 1 AS new_id FROM detail_pengalaman_pegawai")->getRowArray();
                    $kdPengalaman = (int)($resPeng['new_id'] ?? 1);

                    $dataPengalaman = [
                        'KD_PENGALAMAN'       => $kdPengalaman,
                        'ID_PEGAWAI'          => $idPegawai,
                        'NAMA_PERUSAHAAN'     => $namaPerusahaan ?: '-',
                        'KD_JABATAN'          => $valInt(['pengalaman_jabatan', 'add-pengalaman-jabatan']) ?? $defaultJabatanId,
                        'JABATAN'             => $val(['pengalaman_nama_jabatan', 'add-pengalaman-nama-jabatan'], '-'),
                        'ALAMAT'              => $val(['pengalaman_alamat', 'add-pengalaman-alamat'], '-'),
                        'KD_JENIS_PENGALAMAN' => $valInt(['pengalaman_jenis', 'add-pengalaman-jenis']) ?? $defaultJenisPengId,
                        'KD_PROVINSI'         => $valInt(['pengalaman_provinsi', 'add-pengalaman-provinsi']),
                        'KD_KABUPATEN'        => $valInt(['pengalaman_kabupaten', 'add-pengalaman-kabupaten']),
                        'KD_KECAMATAN'        => $valInt(['pengalaman_kecamatan', 'add-pengalaman-kecamatan']),
                        'KD_KELURAHAN'        => $valInt(['pengalaman_kelurahan', 'add-pengalaman-kelurahan']),
                        'TANGGAL_MULAI'       => $toNullableDate($val(['pengalaman_periode_mulai', 'add-pengalaman-periode-mulai']), '2020-01-01'),
                        'TANGGAL_SAMPAI'      => $toNullableDate($val(['pengalaman_periode_selesai', 'add-pengalaman-periode-selesai']), '2022-01-01'),
                        'IMAGE_SK'            => $filePengalaman ?: ''
                    ];
                    $this->db->table('detail_pengalaman_pegawai')->insert($this->filterTableData('detail_pengalaman_pegawai', $dataPengalaman));
                }
            }

            // 5. Insert Keahlian Pegawai (Multi-entry repeater & legacy fallback)
            $keahlianListRaw = $this->request->getPost('keahlian_list') ?: $this->request->getPost('keahlian');
            $keahlianItems = [];
            if (!empty($keahlianListRaw)) {
                if (is_string($keahlianListRaw)) {
                    $keahlianItems = json_decode($keahlianListRaw, true) ?: [];
                } elseif (is_array($keahlianListRaw)) {
                    $keahlianItems = $keahlianListRaw;
                }
            }

            $defaultStatusKeahlianId = $this->firstMasterId('status_keahlian', 'KD_STATUS_KEAHLIAN');

            if (!empty($keahlianItems) && is_array($keahlianItems)) {
                $resKhl = $this->db->query("SELECT COALESCE(MAX(KD_KEAHLIAN), 0) AS max_id FROM detail_keahlian_pegawai")->getRowArray();
                $nextKdKeahlian = (int)($resKhl['max_id'] ?? 0) + 1;

                foreach ($keahlianItems as $idx => $item) {
                    $namaKhl = trim((string)($item['nama_keahlian'] ?? $item['keahlian'] ?? ''));
                    $fileItem = $handleUpload("file_keahlian_{$idx}") ?: ($idx === 0 ? $fileKeahlian : '');
                    if (!empty($namaKhl) || !empty($fileItem)) {
                        $dataKhl = [
                            'KD_KEAHLIAN'        => $nextKdKeahlian++,
                            'ID_PEGAWAI'         => $idPegawai,
                            'NAMA_KEAHLIAN'      => $namaKhl ?: '-',
                            'KD_STATUS_KEAHLIAN' => !empty($item['kd_status_keahlian']) && is_numeric($item['kd_status_keahlian']) ? (int)$item['kd_status_keahlian'] : $defaultStatusKeahlianId,
                            'KETERANGAN'         => !empty($item['keterangan']) ? $item['keterangan'] : '-',
                            'MULAI'              => !empty($item['mulai']) ? $item['mulai'] : date('Y-m-d'),
                            'SAMPAI'             => !empty($item['sampai']) ? $item['sampai'] : date('Y-m-d', strtotime('+5 years')),
                            'IMAGE'              => $fileItem ?: ''
                        ];
                        $this->db->table('detail_keahlian_pegawai')->insert($this->filterTableData('detail_keahlian_pegawai', $dataKhl));
                    }
                }
            } else {
                $namaKeahlian = $val(['nama_keahlian', 'NAMA_KEAHLIAN', 'keahlian_nama', 'add-keahlian-nama']);
                if (!empty($namaKeahlian) || !empty($fileKeahlian)) {
                    $resKhl = $this->db->query("SELECT COALESCE(MAX(KD_KEAHLIAN), 0) + 1 AS new_id FROM detail_keahlian_pegawai")->getRowArray();
                    $kdKeahlian = (int)($resKhl['new_id'] ?? 1);

                    $dataKeahlian = [
                        'KD_KEAHLIAN'        => $kdKeahlian,
                        'ID_PEGAWAI'         => $idPegawai,
                        'NAMA_KEAHLIAN'      => $namaKeahlian ?: '-',
                        'KD_STATUS_KEAHLIAN' => $valInt(['keahlian_status', 'add-keahlian-status']) ?? $defaultStatusKeahlianId,
                        'KETERANGAN'         => $val(['keahlian_keterangan', 'add-keahlian-keterangan'], '-'),
                        'MULAI'              => date('Y-m-d'),
                        'SAMPAI'             => date('Y-m-d', strtotime('+5 years')),
                        'IMAGE'              => $fileKeahlian ?: ''
                    ];
                    $this->db->table('detail_keahlian_pegawai')->insert($this->filterTableData('detail_keahlian_pegawai', $dataKeahlian));
                }
            }

            // 6. Insert Keluarga Pegawai (Opsional jika ada input)
            $namaKeluarga = $val(['nama_keluarga', 'NAMA_KELUARGA', 'keluarga_nama', 'add-keluarga-nama']);
            if (!empty($namaKeluarga) || !empty($fileKeluarga)) {
                $resKel = $this->db->query("SELECT COALESCE(MAX(KD_KELUARGA), 0) + 1 AS new_id FROM detail_keluarga_pegawai")->getRowArray();
                $kdKeluarga = (int)($resKel['new_id'] ?? 1);

                $jkKelRaw = $val(['keluarga_jk', 'add-keluarga-jk'], '1');
                $jkKel = (strtoupper((string)$jkKelRaw) === 'P' || $jkKelRaw === '2' || stripos((string)$jkKelRaw, 'perempuan') !== false) ? 2 : 1;

                $dataKeluarga = [
                    'KD_KELUARGA'        => $kdKeluarga,
                    'ID_PEGAWAI'         => $idPegawai,
                    'NAMA'               => $namaKeluarga ?: '-',
                    'KD_HUBUNGAN'        => $valInt(['keluarga_hubungan', 'add-keluarga-hubungan']) ?? $this->firstMasterId('hubungan', 'KD_HUBUNGAN'),
                    'TEMPAT_LAHIR'       => $val(['keluarga_tempat_lahir', 'add-keluarga-tempat-lahir'], '-'),
                    'TGL_LAHIR'          => $toNullableDate($val(['keluarga_tgl_lahir', 'add-keluarga-tgl-lahir']), '2000-01-01'),
                    'KD_PEKERJAAN'       => $valInt(['keluarga_pekerjaan', 'add-keluarga-pekerjaan']) ?? $this->firstMasterId('pekerjaan', 'KD_PEKERJAAN'),
                    'KD_JENJANG'         => $valInt(['keluarga_pendidikan', 'add-keluarga-pendidikan']) ?? $this->firstMasterId('jenjang_pendidikan', 'KD_JENJANG'),
                    'KD_STATUS_ASURANSI' => $valInt(['keluarga_status_asuransi', 'add-keluarga-status-asuransi']) ?? $this->firstMasterId('status_asuransi', 'KD_STATUS_ASURANSI'),
                    'KD_ASURANSI'        => $valInt(['keluarga_nama_asuransi', 'add-keluarga-nama-asuransi']) ?? $this->firstMasterId('nama_asuransi', 'KD_ASURANSI'),
                    'JENIS_KELAMIN'      => $jkKel,
                    'KD_GOLDA'           => $valInt(['keluarga_goldar', 'add-keluarga-goldar']),
                    'IMAGE_AKTE_KTP'     => $fileKeluarga ?: ''
                ];
                $this->db->table('detail_keluarga_pegawai')->insert($this->filterTableData('detail_keluarga_pegawai', $dataKeluarga));
            }

            // 7. Insert Akun Pengguna tb_users (Opsional)
            $buatUser = $val(['buat_user', 'add-buat-user', 'is_create_user']);
            $username = $val(['username', 'add-username']);
            $password = $val(['password', 'add-password']);

            if ($buatUser === '1' || $buatUser === 'true' || $buatUser === 'on' || !empty($username)) {
                $userLogin = !empty($username) ? $username : $nip;
                $passReal  = !empty($password) ? $password : (!empty($tglLahir) ? str_replace('-', '', $tglLahir) : '123456');

                $cekUser = $this->db->table('tb_users')->where('username', $userLogin)->get()->getRowArray();
                if (!$cekUser) {
                    $dataUser = [
                        'nip'          => $nip,
                        'nama_lengkap' => $nama,
                        'pass_login'   => md5($passReal),
                        'pass_real'    => $passReal,
                        'foto'         => $fotoProfile ?: '',
                        'level_akses'  => 'operator',
                        'kd_userlevel' => 10,
                        'status_user'  => 'valid',
                        'status'       => 'offline',
                        'id_pegawai'   => $idPegawai,
                        'username'     => $userLogin,
                        'email'        => $val(['email', 'EMAIL', 'add-email'], ''),
                        'allow'        => 1
                    ];
                    $this->db->table('tb_users')->insert($this->filterTableData('tb_users', $dataUser));
                }
            }

            $this->db->transComplete();

            if ($this->db->transStatus() === false) {
                $dbErr = $this->db->error();
                $cleanupUploadedFiles();
                $errDetail = !empty($dbErr['message']) ? $dbErr['message'] : 'Kesalahan database';
                return sendResponse(500, ['message' => $errDetail], 'Gagal menyimpan data pegawai: ' . $errDetail);
            }

            return sendResponse(200, [
                'id_pegawai' => $idPegawai,
                'nip'        => $nip,
                'nama'       => $nama,
                'foto'       => $fotoProfile,
                'file_ktp'   => $fileKtp
            ], 'Data pegawai baru berhasil ditambahkan');
        } catch (\Throwable $e) {
            $cleanupUploadedFiles();
            return sendResponse(500, ['message' => $e->getMessage()], $e->getMessage());
        }
    }

    public function simpan_data_pegawai()
    {
        return $this->save_data();
    }

    private function resolvePegawaiColumn(array $colMap, array $candidates, ?string $regexFallback = null, array $excludeUpper = []): ?string
    {
        foreach ($candidates as $cand) {
            $upper = strtoupper($cand);
            if (isset($colMap[$upper])) {
                return $colMap[$upper];
            }
        }
        if ($regexFallback !== null) {
            $excluded = array_flip(array_map('strtoupper', $excludeUpper));
            foreach ($colMap as $upperCol => $realCol) {
                if (isset($excluded[$upperCol])) {
                    continue;
                }
                if (preg_match($regexFallback, $upperCol)) {
                    return $realCol;
                }
            }
        }
        return null;
    }

    /**
     * Get Pegawai Detail along with all 18 History Tabs
     */
    public function edit_detail($no_auto = 0)
    {
        $id = $no_auto ?: $this->request->getGet('id') ?: $this->request->getGet('no_auto');
        if (empty($id)) {
            return sendResponse(400, null, 'ID atau No Auto Pegawai tidak ditentukan');
        }

        $pegawaiBuilder = $this->db->table('pegawai p');
        $pegawaiBuilder->select('p.*, 
                                 a.AGAMA, 
                                 gd.GOLONGAN_DARAH, 
                                 sk.STATUS_PERKAWINAN, 
                                 pr.PROVINSI, 
                                 kb.KABUPATEN, 
                                 kc.KECAMATAN, 
                                 kl.KELURAHAN,
                                 idnt.IDENTITAS');
        $pegawaiBuilder->join('agama a', 'p.KD_AGAMA = a.KD_AGAMA', 'left');
        $pegawaiBuilder->join('golongan_darah gd', 'p.KD_GOLDA = gd.KD_GOLDA', 'left');
        $pegawaiBuilder->join('status_perkawinan sk', 'p.KD_STATUS_PERKAWINAN = sk.KD_STATUS_PERKAWINAN', 'left');
        $pegawaiBuilder->join('provinsi pr', 'p.KD_PROVINSI = pr.KD_PROVINSI', 'left');
        $pegawaiBuilder->join('kabupaten kb', 'p.KD_KABUPATEN = kb.KD_KABUPATEN', 'left');
        $pegawaiBuilder->join('kecamatan kc', 'p.KD_KECAMATAN = kc.KD_KECAMATAN', 'left');
        $pegawaiBuilder->join('kelurahan kl', 'p.KD_KELURAHAN = kl.KD_KELURAHAN', 'left');
        $pegawaiBuilder->join('identitas idnt', 'p.KD_IDENTITAS = idnt.KD_IDENTITAS', 'left');

        $pegawaiBuilder->groupStart()
            ->where('p.NO_AUTO', is_numeric($id) ? $id : 0)
            ->orWhere('p.ID_PEGAWAI', (string)$id)
            ->orWhere('p.NIP', (string)$id)
            ->groupEnd();

        $pegawai = $pegawaiBuilder->get()->getRowArray();
        if (empty($pegawai)) {
            return sendResponse(404, null, 'Data pegawai tidak ditemukan');
        }

        $colMap = [];
        foreach ($this->db->getFieldNames('pegawai') as $col) {
            $colMap[strtoupper($col)] = $col;
        }
        $normalizedSpecs = [
            'ALAMAT_DOMISILI' => [['ALAMAT_DOMISILI', 'DOMISILI'], null, []],
            'JUMLAH_ANAK'     => [['JUMLAH_ANAK', 'JML_ANAK', 'JMLH_ANAK', 'ANAK'], '/ANAK/i', []],
            'TELEPHONE'       => [['TELEPHONE', 'TELEPON', 'TELP', 'NO_TELP'], null, []],
            'KODEPOS'         => [['KODEPOS', 'KODE_POS'], null, []],
            'NO_NPWP'         => [['NO_NPWP', 'NPWP'], null, []],
            'NO_REKENING'     => [['NO_REKENING', 'NOMOR_REKENING', 'NO_REK', 'NOREK', 'REKENING'], '/REK/i', []],
            'NAMA_BANK'       => [['NAMA_BANK', 'BANK', 'NM_BANK'], '/BANK/i', ['KD_BANK']],
            'FILE_KTP'        => [['IMAGE_KTP', 'GAMBAR_KTP', 'FOTO_KTP', 'FILE_KTP', 'UPLOAD_KTP', 'SCAN_KTP', 'KTP', 'BERKAS_KTP', 'IMG_KTP'], '/KTP/i', ['ALAMAT_KTP']],
        ];
        foreach ($normalizedSpecs as $canonicalKey => [$candidates, $regex, $exclude]) {
            if (!array_key_exists($canonicalKey, $pegawai)) {
                $resolvedCol = $this->resolvePegawaiColumn($colMap, $candidates, $regex, $exclude);
                $pegawai[$canonicalKey] = ($resolvedCol !== null && array_key_exists($resolvedCol, $pegawai)) ? $pegawai[$resolvedCol] : null;
            }
        }
        $ktpFile = trim((string)($pegawai['FILE_KTP'] ?? ''));
        $ktpUrl = '';
        if ($ktpFile !== '' && $ktpFile !== '-' && $ktpFile !== '0') {
            if (preg_match('#^(https?://|/)#i', $ktpFile)) {
                $ktpUrl = $ktpFile;
            } elseif (is_file(ROOTPATH . '../assets/user/' . $ktpFile)) {
                $ktpUrl = 'assets/user/' . $ktpFile;
            } elseif (is_file(ROOTPATH . '../uploads/' . $ktpFile)) {
                $ktpUrl = 'uploads/' . $ktpFile;
            } else {
                $ktpUrl = 'assets/user/' . $ktpFile;
            }
        }
        if (!array_key_exists('KTP_URL', $pegawai)) {
            $pegawai['KTP_URL'] = $ktpUrl;
        }

        $idPeg = $pegawai['ID_PEGAWAI'];

        // Riwayat 1-18
        $penempatan = $this->db->table('detail_penempatan_pegawai d')
            ->select('d.*, b.BAGIAN, sb.sub_bagian as SUBBAGIAN, j.JABATAN, g.GOLONGAN, p.PANGKAT, sp.STATUS_PEGAWAI, jp.JENIS_PEGAWAI, l.LOKASI, ek.EKSELON')
            ->join('bagian b', 'd.KD_BAGIAN = b.KD_BAGIAN', 'left')
            ->join('sub_bagian sb', 'd.KD_SUBBAGIAN = sb.kd_sub_bagian', 'left')
            ->join('jabatan j', 'd.KD_JABATAN = j.KD_JABATAN', 'left')
            ->join('golongan g', 'd.KD_GOLONGAN = g.KD_GOLONGAN', 'left')
            ->join('pangkat p', 'd.KD_PANGKAT = p.KD_PANGKAT', 'left')
            ->join('status_pegawai sp', 'd.KD_STATUS_PEGAWAI = sp.KD_STATUS_PEGAWAI', 'left')
            ->join('jenis_pegawai jp', 'd.KD_JENIS_PEGAWAI = jp.KD_JENIS_PEGAWAI', 'left')
            ->join('lokasi l', 'd.KD_LOKASI = l.KD_LOKASI', 'left')
            ->join('ekselon ek', 'd.KD_EKSELON = ek.KD_EKSELON', 'left')
            ->where('d.ID_PEGAWAI', $idPeg)
            ->orderBy('d.KD_PENEMPATAN', 'DESC')->get()->getResultArray();

        $pendidikan = $this->db->table('detail_pendidikan_pegawai d')
            ->select('d.*, j.JENJANG_PENDIDIKAN, jr.JURUSAN, sl.STATUS_LULUS, jp.JENIS_PENDIDIKAN')
            ->join('jenjang_pendidikan j', 'd.KD_JENJANG = j.KD_JENJANG', 'left')
            ->join('jurusan jr', 'd.KD_JURUSAN = jr.KD_JURUSAN', 'left')
            ->join('status_lulus sl', 'd.KD_STATUS_LULUS = sl.KD_STATUS_LULUS', 'left')
            ->join('jenis_pendidikan jp', 'd.KD_JENIS_PENDIDIKAN = jp.KD_JENIS_PENDIDIKAN', 'left')
            ->where('d.ID_PEGAWAI', $idPeg)
            ->orderBy('d.KD_PENDIDIKAN', 'DESC')->get()->getResultArray();

        $pengalaman = $this->db->table('detail_pengalaman_pegawai d')
            ->select('d.*, j.JABATAN, jp.JENIS_PENGALAMAN, pr.PROVINSI, kb.KABUPATEN')
            ->join('jabatan j', 'd.KD_JABATAN = j.KD_JABATAN', 'left')
            ->join('jenis_pengalaman jp', 'd.KD_JENIS_PENGALAMAN = jp.KD_JENIS_PENGALAMAN', 'left')
            ->join('provinsi pr', 'd.KD_PROVINSI = pr.KD_PROVINSI', 'left')
            ->join('kabupaten kb', 'd.KD_KABUPATEN = kb.KD_KABUPATEN', 'left')
            ->where('d.ID_PEGAWAI', $idPeg)
            ->orderBy('d.KD_PENGALAMAN', 'DESC')->get()->getResultArray();

        $keahlian = $this->db->table('detail_keahlian_pegawai d')
            ->select('d.*, sk.STATUS_KEAHLIAN')
            ->join('status_keahlian sk', 'd.KD_STATUS_KEAHLIAN = sk.KD_STATUS_KEAHLIAN', 'left')
            ->where('d.ID_PEGAWAI', $idPeg)
            ->orderBy('d.KD_KEAHLIAN', 'DESC')->get()->getResultArray();

        $keluarga = $this->db->table('detail_keluarga_pegawai d')
            ->select('d.*, h.HUBUNGAN, pk.PEKERJAAN, j.JENJANG_PENDIDIKAN, gd.GOLONGAN_DARAH, a.NAMA_ASURANSI')
            ->join('hubungan h', 'd.KD_HUBUNGAN = h.KD_HUBUNGAN', 'left')
            ->join('pekerjaan pk', 'd.KD_PEKERJAAN = pk.KD_PEKERJAAN', 'left')
            ->join('jenjang_pendidikan j', 'd.KD_JENJANG = j.KD_JENJANG', 'left')
            ->join('golongan_darah gd', 'd.KD_GOLDA = gd.KD_GOLDA', 'left')
            ->join('nama_asuransi a', 'd.KD_ASURANSI = a.KD_ASURANSI', 'left')
            ->where('d.ID_PEGAWAI', $idPeg)
            ->orderBy('d.KD_KELUARGA', 'ASC')->get()->getResultArray();

        $pelatihan = $this->db->table('detail_pelatihan_pegawai')
            ->where('ID_PEGAWAI', $idPeg)->orderBy('KD_PELATIHAN', 'DESC')->get()->getResultArray();

        $kemampuan = $this->db->table('detail_kemampuan_pegawai d')
            ->select('d.*, l.LEVEL')
            ->join('level_kemampuan l', 'd.KD_LEVEL = l.KD_LEVEL', 'left')
            ->where('d.ID_PEGAWAI', $idPeg)->orderBy('KD_KEMAMPUAN', 'DESC')->get()->getResultArray();

        $str = $this->db->table('detail_str_pegawai')
            ->where('ID_PEGAWAI', $idPeg)->orderBy('KD_STR', 'DESC')->get()->getResultArray();

        $sip = $this->db->table('detail_sip_pegawai d')
            ->select('d.*, js.JENIS_SIP')
            ->join('jenis_sip js', 'd.KD_JENIS_SIP = js.KD_JENIS_SIP', 'left')
            ->where('d.ID_PEGAWAI', $idPeg)->orderBy('KD_SIP', 'DESC')->get()->getResultArray();

        $mcu = $this->db->table('detail_mcu_pegawai')
            ->where('ID_PEGAWAI', $idPeg)->orderBy('KD_MCU', 'DESC')->get()->getResultArray();

        $mutasi = $this->db->table('detail_mutasi_dari_pegawai d')
            ->select('d.*, b1.BAGIAN as BAGIAN_DARI, b2.BAGIAN as BAGIAN_MENJADI, j1.JABATAN as JABATAN_DARI, j2.JABATAN as JABATAN_MENJADI, dm.TGL_MUTASI, dm.KETERANGAN as KET_MUTASI')
            ->join('detail_mutasi_menjadi_pegawai dm', 'd.KD_MUTASI_DARI = dm.KD_MUTASI_DARI', 'left')
            ->join('bagian b1', 'd.KD_BAGIAN = b1.KD_BAGIAN', 'left')
            ->join('bagian b2', 'dm.KD_BAGIAN = b2.KD_BAGIAN', 'left')
            ->join('jabatan j1', 'd.KD_JABATAN = j1.KD_JABATAN', 'left')
            ->join('jabatan j2', 'dm.KD_JABATAN = j2.KD_JABATAN', 'left')
            ->where('d.ID_PEGAWAI', $idPeg)->orderBy('d.KD_MUTASI_DARI', 'DESC')->get()->getResultArray();

        $promosi = $this->db->table('detail_promosi_dari_pegawai d')
            ->select('d.*, j1.JABATAN as JABATAN_DARI, j2.JABATAN as JABATAN_MENJADI, dp.TGL_PROMOSI, dp.KETERANGAN as KET_PROMOSI')
            ->join('detail_promosi_menjadi_pegawai dp', 'd.KD_PROMOSI_DARI = dp.KD_PROMOSI_DARI', 'left')
            ->join('jabatan j1', 'd.KD_JABATAN = j1.KD_JABATAN', 'left')
            ->join('jabatan j2', 'dp.KD_JABATAN = j2.KD_JABATAN', 'left')
            ->where('d.ID_PEGAWAI', $idPeg)->orderBy('d.KD_PROMOSI_DARI', 'DESC')->get()->getResultArray();

        $kontrak = $this->db->table('detail_kontrak_pegawai')
            ->where('ID_PEGAWAI', $idPeg)->orderBy('KD_KONTRAK', 'DESC')->get()->getResultArray();

        $cuti = $this->db->table('detail_cuti_pegawai d')
            ->select('d.*, jc.JENIS_CUTI')
            ->join('jenis_cuti jc', 'd.KD_JENIS_CUTI = jc.KD_JENIS_CUTI', 'left')
            ->where('d.ID_PEGAWAI', $idPeg)->orderBy('KD_CUTI', 'DESC')->get()->getResultArray();

        $penghargaan = $this->db->table('detail_penghargaan_pegawai')
            ->where('ID_PEGAWAI', $idPeg)->orderBy('KD_PENGHARGAAN', 'DESC')->get()->getResultArray();

        $sanksi = $this->db->table('detail_sanksi_pegawai')
            ->where('ID_PEGAWAI', $idPeg)->orderBy('KD_SANKSI', 'DESC')->get()->getResultArray();

        $phk = $this->db->table('detail_phk_pegawai')
            ->where('ID_PEGAWAI', $idPeg)->orderBy('KD_PHK', 'DESC')->get()->getResultArray();

        $mArsip = new mArsip();
        $mBuku = new mBuku();
        $arsipRak = $mArsip->get_data_rak(10);
        $bukuTanah = $mBuku->get_data_buku(10);

        $payload = [
            'pegawai'     => $pegawai,
            'penempatan'  => $penempatan,
            'pendidikan'  => $pendidikan,
            'pengalaman'  => $pengalaman,
            'keahlian'    => $keahlian,
            'keluarga'    => $keluarga,
            'pelatihan'   => $pelatihan,
            'kemampuan'   => $kemampuan,
            'str'         => $str,
            'sip'         => $sip,
            'mcu'         => $mcu,
            'mutasi'      => $mutasi,
            'promosi'     => $promosi,
            'kontrak'     => $kontrak,
            'cuti'        => $cuti,
            'penghargaan' => $penghargaan,
            'sanksi'      => $sanksi,
            'phk'         => $phk,
            'arsip_rak'   => $arsipRak,
            'buku_tanah'  => $bukuTanah
        ];

        return sendResponse(200, $payload, 'Detail data pegawai berhasil dimuat');
    }

    /**
     * Update Biodata Pegawai
     */
    public function update_data_pegawai($id_peg = null)
    {
        try {
            $req = $this->request->getPost();
            if (empty($req)) {
                try {
                    $req = $this->request->getJSON(true) ?: [];
                } catch (\Throwable $e) {
                    $req = [];
                }
            }
            if (empty($req)) {
                $req = $this->request->getRawInput() ?? [];
            }

            $id = $id_peg ?? $req['id_pegawai'] ?? $req['ID_PEGAWAI'] ?? null;
            if (empty($id)) {
                return sendResponse(400, null, 'ID Pegawai tidak boleh kosong');
            }

            $peg = $this->db->table('pegawai')
                ->where('ID_PEGAWAI', (string)$id)
                ->orWhere('NO_AUTO', is_numeric($id) ? (int)$id : 0)
                ->get()->getRowArray();

            if (!$peg) {
                return sendResponse(404, null, 'Data pegawai tidak ditemukan');
            }

            $colMap = [];
            foreach ($this->db->getFieldNames('pegawai') as $col) {
                $colMap[strtoupper($col)] = $col;
            }

            $pick = static function (array $keys) use ($req): array {
                foreach ($keys as $k) {
                    if (is_array($req) && array_key_exists($k, $req)) {
                        return [true, $req[$k]];
                    }
                }
                return [false, null];
            };

            $toNullableInt = static function ($val): ?int {
                if ($val === null || $val === '' || $val === '-') {
                    return null;
                }
                return is_numeric($val) ? (int)$val : null;
            };

            $toNullableDate = static function ($val): ?string {
                $s = trim((string)($val ?? ''));
                if ($s === '' || $s === '-' || strpos($s, '0000-00-00') === 0) {
                    return null;
                }
                $s10 = substr($s, 0, 10);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s10)) {
                    return $s10;
                }
                $ts = strtotime($s);
                return ($ts !== false && $ts > 0) ? date('Y-m-d', $ts) : null;
            };

            $updateData = [];

            $directStringSpecs = [
                'NIP'          => ['NIP', 'nip'],
                'NAMA'         => ['NAMA', 'nama'],
                'TEMPAT_LAHIR' => ['TEMPAT_LAHIR', 'tempat_lahir'],
                'ALAMAT'       => ['ALAMAT', 'alamat'],
                'HANDPHONE'    => ['HANDPHONE', 'handphone'],
                'EMAIL'        => ['EMAIL', 'email'],
                'NO_IDENTITAS' => ['NO_IDENTITAS', 'no_identitas'],
                'FOTO'         => ['FOTO', 'foto'],
            ];

            foreach ($directStringSpecs as $upperCol => $aliases) {
                if (!isset($colMap[$upperCol])) {
                    continue;
                }
                [$found, $val] = $pick($aliases);
                if ($found) {
                    if ($upperCol === 'FOTO' && trim((string)$val) === '') {
                        continue;
                    }
                    $updateData[$colMap[$upperCol]] = trim((string)($val ?? ''));
                }
            }

            $resolvedStringSpecs = [
                [['ALAMAT_DOMISILI', 'DOMISILI'], null, [], ['ALAMAT_DOMISILI', 'alamat_domisili', 'DOMISILI', 'domisili']],
                [['TELEPHONE', 'TELEPON', 'TELP', 'NO_TELP'], null, [], ['TELEPHONE', 'telephone', 'TELEPON', 'telepon', 'TELP', 'telp', 'NO_TELP', 'no_telp']],
                [['KODEPOS', 'KODE_POS'], null, [], ['KODEPOS', 'kodepos', 'KODE_POS', 'kode_pos']],
                [['NO_NPWP', 'NPWP'], null, [], ['NO_NPWP', 'no_npwp', 'NPWP', 'npwp']],
                [['NO_REKENING', 'NOMOR_REKENING', 'NO_REK', 'NOREK', 'REKENING'], '/REK/i', [], ['NO_REKENING', 'no_rekening', 'NOMOR_REKENING', 'NO_REK', 'no_rek', 'NOREK', 'REKENING', 'rekening']],
                [['NAMA_BANK', 'BANK', 'NM_BANK'], '/BANK/i', ['KD_BANK'], ['NAMA_BANK', 'nama_bank', 'BANK', 'bank', 'NM_BANK']],
            ];

            foreach ($resolvedStringSpecs as [$candidates, $regex, $exclude, $aliases]) {
                $targetCol = $this->resolvePegawaiColumn($colMap, $candidates, $regex, $exclude);
                if ($targetCol === null) {
                    continue;
                }
                [$found, $val] = $pick($aliases);
                if ($found) {
                    $updateData[$targetCol] = trim((string)($val ?? ''));
                }
            }

            $intSpecs = [
                'KD_AGAMA'             => ['KD_AGAMA', 'kd_agama'],
                'KD_IDENTITAS'         => ['KD_IDENTITAS', 'kd_identitas'],
                'KD_GOLDA'             => ['KD_GOLDA', 'kd_golda', 'KD_GOLONGAN_DARAH', 'kd_golongan_darah'],
                'KD_STATUS_PERKAWINAN' => ['KD_STATUS_PERKAWINAN', 'kd_status_perkawinan'],
                'KD_PROVINSI'          => ['KD_PROVINSI', 'kd_provinsi'],
                'KD_KABUPATEN'         => ['KD_KABUPATEN', 'kd_kabupaten'],
                'KD_KECAMATAN'         => ['KD_KECAMATAN', 'kd_kecamatan'],
                'KD_KELURAHAN'         => ['KD_KELURAHAN', 'kd_kelurahan'],
            ];

            foreach ($intSpecs as $upperCol => $aliases) {
                if (!isset($colMap[$upperCol])) {
                    continue;
                }
                [$found, $val] = $pick($aliases);
                if ($found) {
                    $updateData[$colMap[$upperCol]] = $toNullableInt($val);
                }
            }

            $anakCol = $this->resolvePegawaiColumn($colMap, ['JUMLAH_ANAK', 'JML_ANAK', 'JMLH_ANAK', 'ANAK'], '/ANAK/i');
            if ($anakCol !== null) {
                [$found, $val] = $pick(['JUMLAH_ANAK', 'jumlah_anak', 'JML_ANAK', 'jml_anak', 'ANAK', 'anak']);
                if ($found) {
                    $sVal = trim((string)($val ?? ''));
                    $updateData[$anakCol] = ($sVal === '' || $sVal === '-') ? null : (is_numeric($sVal) ? (int)$sVal : null);
                }
            }

            if (isset($colMap['TANGGAL_LAHIR'])) {
                [$found, $val] = $pick(['TANGGAL_LAHIR', 'tanggal_lahir']);
                if ($found) {
                    $updateData[$colMap['TANGGAL_LAHIR']] = $toNullableDate($val);
                }
            }

            if (isset($colMap['JENIS_KELAMIN'])) {
                [$found, $val] = $pick(['JENIS_KELAMIN', 'jenis_kelamin']);
                if ($found) {
                    $jkRaw = strtoupper(trim((string)($val ?? '')));
                    $updateData[$colMap['JENIS_KELAMIN']] = ($jkRaw === '2' || $jkRaw === 'P' || strpos($jkRaw, 'PEREMPUAN') === 0) ? 2 : 1;
                }
            }

            if (isset($colMap['STATUS_AKTIF'])) {
                [$found, $val] = $pick(['status_aktif', 'STATUS_AKTIF']);
                if ($found) {
                    $isInactive = ($val === 0 || $val === '0' || $val === false || $val === 'false');
                    $updateData[$colMap['STATUS_AKTIF']] = $isInactive ? 0 : 1;
                }
            }

            $newKtpName = null;
            $ktpUpload = $this->request->getFile('file_ktp') ?? $this->request->getFile('ktp') ?? $this->request->getFile('upload_ktp');
            if ($ktpUpload && $ktpUpload->isValid() && !$ktpUpload->hasMoved()) {
                $ext = strtolower((string)($ktpUpload->getClientExtension() ?: $ktpUpload->guessExtension() ?: ''));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'pdf', 'webp'], true)) {
                    return sendResponse(400, null, 'Format file KTP harus berupa JPG, JPEG, PNG, WEBP, atau PDF');
                }
                $newKtpName = 'ktp_' . $peg['ID_PEGAWAI'] . '_' . time() . '.' . $ext;
                $uploadPath = ROOTPATH . '../assets/user';
                if (!is_dir($uploadPath)) {
                    @mkdir($uploadPath, 0777, true);
                }
                $ktpUpload->move($uploadPath, $newKtpName);

                $ktpCol = $this->resolvePegawaiColumn(
                    $colMap,
                    ['IMAGE_KTP', 'GAMBAR_KTP', 'FOTO_KTP', 'FILE_KTP', 'UPLOAD_KTP', 'SCAN_KTP', 'KTP', 'BERKAS_KTP', 'IMG_KTP'],
                    '/KTP/i',
                    ['ALAMAT_KTP']
                );
                if ($ktpCol !== null) {
                    $updateData[$ktpCol] = $newKtpName;
                }
            }

            if (!empty($updateData)) {
                $this->db->table('pegawai')->where('ID_PEGAWAI', $peg['ID_PEGAWAI'])->update($updateData);
            }

            return sendResponse(200, ['id_pegawai' => $peg['ID_PEGAWAI'], 'file_ktp' => $newKtpName], 'Biodata pegawai berhasil diperbarui');
        } catch (\Throwable $e) {
            return sendResponse(500, ['message' => $e->getMessage()], $e->getMessage());
        }
    }

    /**
     * Upload Foto Profil Pegawai
     */
    public function upload_foto($id_peg = null)
    {
        $id = $id_peg ?? $this->request->getPost('id_pegawai') ?? $this->request->getPost('ID_PEGAWAI');
        $file = $this->request->getFile('foto') ?? $this->request->getFile('file');

        if (!$file || !$file->isValid()) {
            return sendResponse(400, null, 'File foto tidak valid atau belum diunggah');
        }

        $idPeg = $this->resolveIdPegawai($id);
        $newName = 'peg_' . $idPeg . '_' . time() . '.' . $file->guessExtension();

        $uploadPath = ROOTPATH . '../assets/user';
        if (!is_dir($uploadPath)) {
            @mkdir($uploadPath, 0777, true);
        }

        $file->move($uploadPath, $newName);

        $this->db->table('pegawai')->where('ID_PEGAWAI', $idPeg)->update(['FOTO' => $newName]);

        return sendResponse(200, ['foto' => $newName, 'url' => 'assets/user/' . $newName], 'Foto berhasil diperbarui');
    }

    /**
     * Upload Berkas Pendukung Riwayat (uploads/)
     */
    public function upload_berkas()
    {
        $file = $this->request->getFile('berkas') ?? $this->request->getFile('file');
        if (!$file || !$file->isValid()) {
            return sendResponse(400, null, 'File berkas tidak valid atau belum diunggah');
        }

        $newName = 'doc_' . time() . '_' . $file->getRandomName();
        $uploadPath = ROOTPATH . '../uploads';
        if (!is_dir($uploadPath)) {
            @mkdir($uploadPath, 0777, true);
        }

        $file->move($uploadPath, $newName);

        return sendResponse(200, [
            'file_name' => $newName,
            'url'       => 'uploads/' . $newName
        ], 'Berkas berhasil diunggah');
    }

    /**
     * Helper resolve ID_PEGAWAI from no_auto or ID_PEGAWAI
     */
    private function resolveIdPegawai($val)
    {
        if (empty($val)) return 0;
        $peg = $this->db->table('pegawai')
            ->select('ID_PEGAWAI')
            ->where('NO_AUTO', is_numeric($val) ? $val : 0)
            ->orWhere('ID_PEGAWAI', $val)
            ->get()->getRowArray();
        return $peg['ID_PEGAWAI'] ?? $val;
    }

    // ==========================================
    // CRUD RIWAYAT 1-18
    // ==========================================

    private function readRiwayatRequest(): array
    {
        $req = $this->request->getPost();
        if (empty($req)) {
            try {
                $req = $this->request->getJSON(true) ?: [];
            } catch (\Throwable $e) {
                $req = [];
            }
        }
        if (empty($req)) {
            $req = $this->request->getRawInput() ?? [];
        }
        return is_array($req) ? $req : [];
    }

    private function riwayatPick(array $req, array $keys, $default = null)
    {
        $upperMap = [];
        foreach ($req as $k => $v) {
            $upperMap[strtoupper((string)$k)] = $v;
        }
        foreach ($keys as $k) {
            $u = strtoupper($k);
            if (array_key_exists($u, $upperMap)) {
                return $upperMap[$u];
            }
        }
        return $default;
    }

    private function riwayatInt($val, ?int $fallback = null): ?int
    {
        if ($val === null || $val === '' || $val === '-') {
            return $fallback;
        }
        return is_numeric($val) ? (int)$val : $fallback;
    }

    private function riwayatDate($val, ?string $fallback = null): ?string
    {
        $s = trim((string)($val ?? ''));
        if ($s === '' || $s === '-' || strpos($s, '0000-00-00') === 0) {
            return $fallback;
        }
        $s10 = substr($s, 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s10)) {
            return $s10;
        }
        $ts = strtotime($s);
        return ($ts !== false && $ts > 0) ? date('Y-m-d', $ts) : $fallback;
    }

    private function riwayatStr($val, string $fallback = ''): string
    {
        $s = trim((string)($val ?? ''));
        return $s !== '' ? $s : $fallback;
    }

    public function update_data_penempatan($no_auto = null)
    {
        try {
            $req = $this->readRiwayatRequest();
            $idPeg = $this->resolveIdPegawai($no_auto ?: $this->riwayatPick($req, ['ID_PEGAWAI']));
            if (empty($idPeg)) {
                return sendResponse(400, null, 'ID Pegawai tidak valid');
            }
            $kdPenempatan = $this->riwayatInt($this->riwayatPick($req, ['KD_PENEMPATAN']));

            $tglMulai = $this->riwayatDate($this->riwayatPick($req, ['TANGGAL_MULAI', 'TGL_MULAI', 'TGL_MASUK']), date('Y-m-d'));
            $tglSk = $this->riwayatDate($this->riwayatPick($req, ['TGL_SK', 'TANGGAL_SK_PENGANGKATAN']), $tglMulai);

            $data = [
                'ID_PEGAWAI'              => $idPeg,
                'KD_BAGIAN'               => $this->riwayatInt($this->riwayatPick($req, ['KD_BAGIAN']), $this->firstMasterId('bagian', 'KD_BAGIAN')),
                'KD_SUBBAGIAN'            => $this->riwayatInt($this->riwayatPick($req, ['KD_SUBBAGIAN', 'KD_SUB_BAGIAN'])),
                'KD_JABATAN'              => $this->riwayatInt($this->riwayatPick($req, ['KD_JABATAN']), $this->firstMasterId('jabatan', 'KD_JABATAN')),
                'KD_GOLONGAN'             => $this->riwayatInt($this->riwayatPick($req, ['KD_GOLONGAN']), $this->firstMasterId('golongan', 'KD_GOLONGAN')),
                'KD_PANGKAT'              => $this->riwayatInt($this->riwayatPick($req, ['KD_PANGKAT'])),
                'KD_STATUS_PEGAWAI'       => $this->riwayatInt($this->riwayatPick($req, ['KD_STATUS_PEGAWAI']), $this->firstMasterId('status_pegawai', 'KD_STATUS_PEGAWAI')),
                'KD_JENIS_PEGAWAI'        => $this->riwayatInt($this->riwayatPick($req, ['KD_JENIS_PEGAWAI']), $this->firstMasterId('jenis_pegawai', 'KD_JENIS_PEGAWAI')),
                'KD_LOKASI'               => $this->riwayatInt($this->riwayatPick($req, ['KD_LOKASI']), $this->firstMasterId('lokasi', 'KD_LOKASI')),
                'KD_EKSELON'              => $this->riwayatInt($this->riwayatPick($req, ['KD_EKSELON'])),
                'JENIS_PENEMPATAN'        => $this->riwayatInt($this->riwayatPick($req, ['JENIS_PENEMPATAN']), 1),
                'TANGGAL_MULAI'           => $tglMulai,
                'TANGGAL_SAMPAI'          => $this->riwayatDate($this->riwayatPick($req, ['TANGGAL_SAMPAI', 'TGL_SELESAI'])),
                'TANGGAL_SK_PENGANGKATAN' => $tglSk,
                'TGL_SK'                  => $tglSk,
                'NO_SK'                   => $this->riwayatStr($this->riwayatPick($req, ['NO_SK'])),
                'KETERANGAN'              => $this->riwayatStr($this->riwayatPick($req, ['KETERANGAN']))
            ];

            $payload = $this->filterTableData('detail_penempatan_pegawai', $data);
            if (!empty($kdPenempatan)) {
                $this->db->table('detail_penempatan_pegawai')->where('KD_PENEMPATAN', $kdPenempatan)->update($payload);
            } else {
                $max = $this->db->table('detail_penempatan_pegawai')->selectMax('KD_PENEMPATAN', 'max_id')->get()->getRowArray();
                $payload['KD_PENEMPATAN'] = (int)($max['max_id'] ?? 0) + 1;
                $this->db->table('detail_penempatan_pegawai')->insert($payload);
            }

            return sendResponse(200, ['results' => 'sukses'], 'Data riwayat kepangkatan berhasil disimpan');
        } catch (\Throwable $e) {
            return sendResponse(500, ['message' => $e->getMessage()], $e->getMessage());
        }
    }

    public function update_data_pendidikan($no_auto = null)
    {
        try {
            $req = $this->readRiwayatRequest();
            $idPeg = $this->resolveIdPegawai($no_auto ?: $this->riwayatPick($req, ['ID_PEGAWAI']));
            if (empty($idPeg)) {
                return sendResponse(400, null, 'ID Pegawai tidak valid');
            }
            $kdPendidikan = $this->riwayatInt($this->riwayatPick($req, ['KD_PENDIDIKAN']));
            $kdJurusan = $this->riwayatInt($this->riwayatPick($req, ['KD_JURUSAN']));
            $jurusanText = $this->riwayatStr($this->riwayatPick($req, ['JURUSAN']));
            if ($jurusanText === '' && !empty($kdJurusan)) {
                $jurRow = $this->db->table('jurusan')->select('JURUSAN')->where('KD_JURUSAN', $kdJurusan)->get()->getRowArray();
                $jurusanText = $jurRow['JURUSAN'] ?? '-';
            }
            $namaLembaga = $this->riwayatStr($this->riwayatPick($req, ['NAMA_LEMBAGA', 'NAMA_SEKOLAH']), '-');

            $data = [
                'ID_PEGAWAI'          => $idPeg,
                'KD_JENJANG'          => $this->riwayatInt($this->riwayatPick($req, ['KD_JENJANG']), $this->firstMasterId('jenjang_pendidikan', 'KD_JENJANG')),
                'KD_JURUSAN'          => $kdJurusan,
                'JURUSAN'             => $jurusanText ?: '-',
                'KD_STATUS_LULUS'     => $this->riwayatInt($this->riwayatPick($req, ['KD_STATUS_LULUS']), $this->firstMasterId('status_lulus', 'KD_STATUS_LULUS')),
                'KD_JENIS_PENDIDIKAN' => $this->riwayatInt($this->riwayatPick($req, ['KD_JENIS_PENDIDIKAN']), $this->firstMasterId('jenis_pendidikan', 'KD_JENIS_PENDIDIKAN')),
                'NAMA_LEMBAGA'        => $namaLembaga,
                'NAMA_SEKOLAH'        => $namaLembaga,
                'ALAMAT'              => $this->riwayatStr($this->riwayatPick($req, ['ALAMAT']), '-'),
                'PERIODE_MULAI'       => $this->riwayatDate($this->riwayatPick($req, ['PERIODE_MULAI', 'TGL_MULAI']), date('Y-m-d')),
                'PERIODE_SAMPAI'      => $this->riwayatDate($this->riwayatPick($req, ['PERIODE_SAMPAI', 'TGL_SELESAI', 'TAHUN_LULUS']), date('Y-m-d')),
                'NO_IJAZAH'           => $this->riwayatStr($this->riwayatPick($req, ['NO_IJAZAH']), '-'),
                'TGL_IJAZAH'          => $this->riwayatDate($this->riwayatPick($req, ['TGL_IJAZAH'])),
                'IPK'                 => $this->riwayatStr($this->riwayatPick($req, ['IPK']), '0.00'),
                'NAMA_PEJABAT'        => $this->riwayatStr($this->riwayatPick($req, ['NAMA_PEJABAT']), '-')
            ];

            $payload = $this->filterTableData('detail_pendidikan_pegawai', $data);
            if (!empty($kdPendidikan)) {
                $this->db->table('detail_pendidikan_pegawai')->where('KD_PENDIDIKAN', $kdPendidikan)->update($payload);
            } else {
                $max = $this->db->table('detail_pendidikan_pegawai')->selectMax('KD_PENDIDIKAN', 'max_id')->get()->getRowArray();
                $payload['KD_PENDIDIKAN'] = (int)($max['max_id'] ?? 0) + 1;
                $this->db->table('detail_pendidikan_pegawai')->insert($payload);
            }

            return sendResponse(200, ['results' => 'sukses'], 'Data pendidikan berhasil disimpan');
        } catch (\Throwable $e) {
            return sendResponse(500, ['message' => $e->getMessage()], $e->getMessage());
        }
    }

    public function update_data_pengalaman($no_auto = null)
    {
        try {
            $req = $this->readRiwayatRequest();
            $idPeg = $this->resolveIdPegawai($no_auto ?: $this->riwayatPick($req, ['ID_PEGAWAI']));
            if (empty($idPeg)) {
                return sendResponse(400, null, 'ID Pegawai tidak valid');
            }
            $kdPengalaman = $this->riwayatInt($this->riwayatPick($req, ['KD_PENGALAMAN']));
            $kdJabatan = $this->riwayatInt($this->riwayatPick($req, ['KD_JABATAN']), $this->firstMasterId('jabatan', 'KD_JABATAN'));
            $jabatanText = $this->riwayatStr($this->riwayatPick($req, ['JABATAN']));
            if ($jabatanText === '' && !empty($kdJabatan)) {
                $jabRow = $this->db->table('jabatan')->select('JABATAN')->where('KD_JABATAN', $kdJabatan)->get()->getRowArray();
                $jabatanText = $jabRow['JABATAN'] ?? '-';
            }

            $data = [
                'ID_PEGAWAI'          => $idPeg,
                'NAMA_PERUSAHAAN'     => $this->riwayatStr($this->riwayatPick($req, ['NAMA_PERUSAHAAN', 'PERUSAHAAN']), '-'),
                'KD_JABATAN'          => $kdJabatan,
                'JABATAN'             => $jabatanText ?: '-',
                'KD_JENIS_PENGALAMAN' => $this->riwayatInt($this->riwayatPick($req, ['KD_JENIS_PENGALAMAN']), $this->firstMasterId('jenis_pengalaman', 'KD_JENIS_PENGALAMAN')),
                'ALAMAT'              => $this->riwayatStr($this->riwayatPick($req, ['ALAMAT', 'KETERANGAN', 'DESKRIPSI']), '-'),
                'KD_PROVINSI'         => $this->riwayatInt($this->riwayatPick($req, ['KD_PROVINSI'])),
                'KD_KABUPATEN'        => $this->riwayatInt($this->riwayatPick($req, ['KD_KABUPATEN'])),
                'KD_KECAMATAN'        => $this->riwayatInt($this->riwayatPick($req, ['KD_KECAMATAN'])),
                'KD_KELURAHAN'        => $this->riwayatInt($this->riwayatPick($req, ['KD_KELURAHAN'])),
                'TANGGAL_MULAI'       => $this->riwayatDate($this->riwayatPick($req, ['TANGGAL_MULAI', 'TGL_MASUK']), date('Y-m-d')),
                'TANGGAL_SAMPAI'      => $this->riwayatDate($this->riwayatPick($req, ['TANGGAL_SAMPAI', 'TGL_KELUAR'])),
                'TGL_MASUK'           => $this->riwayatDate($this->riwayatPick($req, ['TGL_MASUK', 'TANGGAL_MULAI'])),
                'TGL_KELUAR'          => $this->riwayatDate($this->riwayatPick($req, ['TGL_KELUAR', 'TANGGAL_SAMPAI'])),
                'KETERANGAN'          => $this->riwayatStr($this->riwayatPick($req, ['KETERANGAN', 'DESKRIPSI', 'ALAMAT']))
            ];

            $payload = $this->filterTableData('detail_pengalaman_pegawai', $data);
            if (!empty($kdPengalaman)) {
                $this->db->table('detail_pengalaman_pegawai')->where('KD_PENGALAMAN', $kdPengalaman)->update($payload);
            } else {
                $max = $this->db->table('detail_pengalaman_pegawai')->selectMax('KD_PENGALAMAN', 'max_id')->get()->getRowArray();
                $payload['KD_PENGALAMAN'] = (int)($max['max_id'] ?? 0) + 1;
                $this->db->table('detail_pengalaman_pegawai')->insert($payload);
            }

            return sendResponse(200, ['results' => 'sukses'], 'Data pengalaman kerja berhasil disimpan');
        } catch (\Throwable $e) {
            return sendResponse(500, ['message' => $e->getMessage()], $e->getMessage());
        }
    }

    public function update_data_keahlian($no_auto = null)
    {
        $idPeg = $this->resolveIdPegawai($no_auto);
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $kdKeahlian = $req['kd_keahlian'] ?? $req['KD_KEAHLIAN'] ?? null;

        $data = [
            'ID_PEGAWAI'        => $idPeg,
            'KEAHLIAN'          => $req['keahlian'] ?? '',
            'KD_STATUS_KEAHLIAN'=> $req['kd_status_keahlian'] ?? null,
            'KETERANGAN'        => $req['keterangan'] ?? ''
        ];

        if (!empty($kdKeahlian)) {
            $this->db->table('detail_keahlian_pegawai')->where('KD_KEAHLIAN', $kdKeahlian)->update($data);
        } else {
            $max = $this->db->table('detail_keahlian_pegawai')->selectMax('KD_KEAHLIAN', 'max_id')->get()->getRowArray();
            $data['KD_KEAHLIAN'] = ($max['max_id'] ?? 0) + 1;
            $this->db->table('detail_keahlian_pegawai')->insert($data);
        }

        return sendResponse(200, ['results' => 'sukses'], 'Data keahlian berhasil disimpan');
    }

    public function update_data_keluarga($no_auto = null)
    {
        try {
            $req = $this->readRiwayatRequest();
            $idPeg = $this->resolveIdPegawai($no_auto ?: $this->riwayatPick($req, ['ID_PEGAWAI']));
            if (empty($idPeg)) {
                return sendResponse(400, null, 'ID Pegawai tidak valid');
            }
            $kdKeluarga = $this->riwayatInt($this->riwayatPick($req, ['KD_KELUARGA']));
            $namaKeluarga = $this->riwayatStr($this->riwayatPick($req, ['NAMA', 'NAMA_KELUARGA']), '-');
            $tglLahir = $this->riwayatDate($this->riwayatPick($req, ['TGL_LAHIR', 'TANGGAL_LAHIR']), '2000-01-01');
            $jkRaw = strtoupper($this->riwayatStr($this->riwayatPick($req, ['JENIS_KELAMIN']), '1'));
            $jkVal = ($jkRaw === '2' || $jkRaw === 'P' || strpos($jkRaw, 'PEREMPUAN') === 0) ? 2 : 1;

            $data = [
                'ID_PEGAWAI'         => $idPeg,
                'NAMA'               => $namaKeluarga,
                'NAMA_KELUARGA'      => $namaKeluarga,
                'KD_HUBUNGAN'        => $this->riwayatInt($this->riwayatPick($req, ['KD_HUBUNGAN', 'KD_HUB']), $this->firstMasterId('hubungan', 'KD_HUBUNGAN')),
                'TEMPAT_LAHIR'       => $this->riwayatStr($this->riwayatPick($req, ['TEMPAT_LAHIR']), '-'),
                'TGL_LAHIR'          => $tglLahir,
                'TANGGAL_LAHIR'      => $tglLahir,
                'JENIS_KELAMIN'      => $jkVal,
                'KD_PEKERJAAN'       => $this->riwayatInt($this->riwayatPick($req, ['KD_PEKERJAAN']), $this->firstMasterId('pekerjaan', 'KD_PEKERJAAN')),
                'KD_JENJANG'         => $this->riwayatInt($this->riwayatPick($req, ['KD_JENJANG']), $this->firstMasterId('jenjang_pendidikan', 'KD_JENJANG')),
                'KD_GOLDA'           => $this->riwayatInt($this->riwayatPick($req, ['KD_GOLDA'])),
                'KD_STATUS_ASURANSI' => $this->riwayatInt($this->riwayatPick($req, ['KD_STATUS_ASURANSI']), $this->firstMasterId('status_asuransi', 'KD_STATUS_ASURANSI')),
                'KD_ASURANSI'        => $this->riwayatInt($this->riwayatPick($req, ['KD_ASURANSI']), $this->firstMasterId('nama_asuransi', 'KD_ASURANSI')),
                'NO_ASURANSI'        => $this->riwayatStr($this->riwayatPick($req, ['NO_ASURANSI']))
            ];

            $payload = $this->filterTableData('detail_keluarga_pegawai', $data);
            if (!empty($kdKeluarga)) {
                $this->db->table('detail_keluarga_pegawai')->where('KD_KELUARGA', $kdKeluarga)->update($payload);
            } else {
                $max = $this->db->table('detail_keluarga_pegawai')->selectMax('KD_KELUARGA', 'max_id')->get()->getRowArray();
                $payload['KD_KELUARGA'] = (int)($max['max_id'] ?? 0) + 1;
                $this->db->table('detail_keluarga_pegawai')->insert($payload);
            }

            return sendResponse(200, ['results' => 'sukses'], 'Data keluarga berhasil disimpan');
        } catch (\Throwable $e) {
            return sendResponse(500, ['message' => $e->getMessage()], $e->getMessage());
        }
    }

    public function update_data_pelatihan($no_auto = null)
    {
        try {
            $req = $this->readRiwayatRequest();
            $idPeg = $this->resolveIdPegawai($no_auto ?: $this->riwayatPick($req, ['ID_PEGAWAI']));
            if (empty($idPeg)) {
                return sendResponse(400, null, 'ID Pegawai tidak valid');
            }
            $kdPelatihan = $this->riwayatInt($this->riwayatPick($req, ['KD_PELATIHAN']));
            $penyelenggara = $this->riwayatStr($this->riwayatPick($req, ['PENYELENGGARA', 'LEMBAGA']));
            $tglMulai = $this->riwayatDate($this->riwayatPick($req, ['TGL_MULAI', 'TGL_PELATIHAN', 'TGL_AWAL']), date('Y-m-d'));

            $data = [
                'ID_PEGAWAI'       => $idPeg,
                'NAMA_PELATIHAN'   => $this->riwayatStr($this->riwayatPick($req, ['NAMA_PELATIHAN'])),
                'PENYELENGGARA'    => $penyelenggara,
                'LEMBAGA'          => $penyelenggara,
                'TEMPAT_PELATIHAN' => $this->riwayatStr($this->riwayatPick($req, ['TEMPAT_PELATIHAN'])),
                'TGL_PELATIHAN'    => $tglMulai,
                'TGL_MULAI'        => $tglMulai,
                'TGL_AWAL'         => $tglMulai,
                'TGL_SELESAI'      => $this->riwayatDate($this->riwayatPick($req, ['TGL_SELESAI', 'TGL_AKHIR'])),
                'JUMLAH_JAM'       => $this->riwayatStr($this->riwayatPick($req, ['JUMLAH_JAM'])),
                'NO_SERTIFIKAT'    => $this->riwayatStr($this->riwayatPick($req, ['NO_SERTIFIKAT']))
            ];

            $payload = $this->filterTableData('detail_pelatihan_pegawai', $data);
            if (!empty($kdPelatihan)) {
                $this->db->table('detail_pelatihan_pegawai')->where('KD_PELATIHAN', $kdPelatihan)->update($payload);
            } else {
                $max = $this->db->table('detail_pelatihan_pegawai')->selectMax('KD_PELATIHAN', 'max_id')->get()->getRowArray();
                $payload['KD_PELATIHAN'] = (int)($max['max_id'] ?? 0) + 1;
                $this->db->table('detail_pelatihan_pegawai')->insert($payload);
            }

            return sendResponse(200, ['results' => 'sukses'], 'Data pelatihan berhasil disimpan');
        } catch (\Throwable $e) {
            return sendResponse(500, ['message' => $e->getMessage()], $e->getMessage());
        }
    }

    public function update_data_kemampuan($no_auto = null)
    {
        $idPeg = $this->resolveIdPegawai($no_auto);
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $kdKemampuan = $req['kd_kemampuan'] ?? $req['KD_KEMAMPUAN'] ?? null;

        $data = [
            'ID_PEGAWAI'     => $idPeg,
            'NAMA_KEMAMPUAN' => $req['nama_kemampuan'] ?? '',
            'KD_LEVEL'       => $req['kd_level'] ?? null,
            'KETERANGAN'     => $req['keterangan'] ?? ''
        ];

        if (!empty($kdKemampuan)) {
            $this->db->table('detail_kemampuan_pegawai')->where('KD_KEMAMPUAN', $kdKemampuan)->update($data);
        } else {
            $max = $this->db->table('detail_kemampuan_pegawai')->selectMax('KD_KEMAMPUAN', 'max_id')->get()->getRowArray();
            $data['KD_KEMAMPUAN'] = ($max['max_id'] ?? 0) + 1;
            $this->db->table('detail_kemampuan_pegawai')->insert($data);
        }

        return sendResponse(200, ['results' => 'sukses'], 'Data kemampuan berhasil disimpan');
    }

    public function update_data_str($no_auto = null)
    {
        try {
            $req = $this->readRiwayatRequest();
            $idPeg = $this->resolveIdPegawai($no_auto ?: $this->riwayatPick($req, ['ID_PEGAWAI']));
            if (empty($idPeg)) {
                return sendResponse(400, null, 'ID Pegawai tidak valid');
            }
            $kdStr = $this->riwayatInt($this->riwayatPick($req, ['KD_STR']));
            $tglTerbit = $this->riwayatDate($this->riwayatPick($req, ['TGL_TERBIT', 'TANGGAL_TERBIT']));
            $tglKadaluarsa = $this->riwayatDate($this->riwayatPick($req, ['TGL_KADALUARSA', 'BERLAKU_SAMPAI', 'TANGGAL_BERLAKU']));

            $data = [
                'ID_PEGAWAI'      => $idPeg,
                'NO_STR'          => $this->riwayatStr($this->riwayatPick($req, ['NO_STR'])),
                'TGL_TERBIT'      => $tglTerbit,
                'TANGGAL_TERBIT'  => $tglTerbit,
                'TGL_KADALUARSA'  => $tglKadaluarsa,
                'TANGGAL_BERLAKU' => $tglKadaluarsa,
                'BERLAKU_SAMPAI'  => $tglKadaluarsa,
                'KETERANGAN'      => $this->riwayatStr($this->riwayatPick($req, ['KETERANGAN']))
            ];

            $payload = $this->filterTableData('detail_str_pegawai', $data);
            if (!empty($kdStr)) {
                $this->db->table('detail_str_pegawai')->where('KD_STR', $kdStr)->update($payload);
            } else {
                $max = $this->db->table('detail_str_pegawai')->selectMax('KD_STR', 'max_id')->get()->getRowArray();
                $payload['KD_STR'] = (int)($max['max_id'] ?? 0) + 1;
                $this->db->table('detail_str_pegawai')->insert($payload);
            }

            return sendResponse(200, ['results' => 'sukses'], 'Data STR berhasil disimpan');
        } catch (\Throwable $e) {
            return sendResponse(500, ['message' => $e->getMessage()], $e->getMessage());
        }
    }

    public function update_data_sip($no_auto = null)
    {
        try {
            $req = $this->readRiwayatRequest();
            $idPeg = $this->resolveIdPegawai($no_auto ?: $this->riwayatPick($req, ['ID_PEGAWAI']));
            if (empty($idPeg)) {
                return sendResponse(400, null, 'ID Pegawai tidak valid');
            }
            $kdSip = $this->riwayatInt($this->riwayatPick($req, ['KD_SIP']));
            $tglTerbit = $this->riwayatDate($this->riwayatPick($req, ['TGL_TERBIT', 'TGL_BERLAKU']));
            $tglKadaluarsa = $this->riwayatDate($this->riwayatPick($req, ['TGL_KADALUARSA', 'BERLAKU_SAMPAI']));

            $data = [
                'ID_PEGAWAI'        => $idPeg,
                'KD_JENIS_SIP'      => $this->riwayatInt($this->riwayatPick($req, ['KD_JENIS_SIP']), $this->firstMasterId('jenis_sip', 'KD_JENIS_SIP')),
                'NO_SIP'            => $this->riwayatStr($this->riwayatPick($req, ['NO_SIP'])),
                'INSTANSI_PENERBIT' => $this->riwayatStr($this->riwayatPick($req, ['INSTANSI_PENERBIT'])),
                'TGL_TERBIT'        => $tglTerbit,
                'TGL_BERLAKU'       => $tglTerbit,
                'TGL_KADALUARSA'    => $tglKadaluarsa,
                'BERLAKU_SAMPAI'    => $tglKadaluarsa,
                'KETERANGAN'        => $this->riwayatStr($this->riwayatPick($req, ['KETERANGAN']))
            ];

            $payload = $this->filterTableData('detail_sip_pegawai', $data);
            if (!empty($kdSip)) {
                $this->db->table('detail_sip_pegawai')->where('KD_SIP', $kdSip)->update($payload);
            } else {
                $max = $this->db->table('detail_sip_pegawai')->selectMax('KD_SIP', 'max_id')->get()->getRowArray();
                $payload['KD_SIP'] = (int)($max['max_id'] ?? 0) + 1;
                $this->db->table('detail_sip_pegawai')->insert($payload);
            }

            return sendResponse(200, ['results' => 'sukses'], 'Data SIP berhasil disimpan');
        } catch (\Throwable $e) {
            return sendResponse(500, ['message' => $e->getMessage()], $e->getMessage());
        }
    }

    public function update_data_mcu($no_auto = null)
    {
        try {
            $req = $this->readRiwayatRequest();
            $idPeg = $this->resolveIdPegawai($no_auto ?: $this->riwayatPick($req, ['ID_PEGAWAI']));
            if (empty($idPeg)) {
                return sendResponse(400, null, 'ID Pegawai tidak valid');
            }
            $kdMcu = $this->riwayatInt($this->riwayatPick($req, ['KD_MCU']));
            $tglMcu = $this->riwayatDate($this->riwayatPick($req, ['TGL_MCU', 'TANGGAL_MCU']), date('Y-m-d'));
            $catatan = $this->riwayatStr($this->riwayatPick($req, ['CATATAN', 'KETERANGAN']));

            $data = [
                'ID_PEGAWAI'       => $idPeg,
                'TGL_MCU'          => $tglMcu,
                'TANGGAL_MCU'      => $tglMcu,
                'HASIL_MCU'        => $this->riwayatStr($this->riwayatPick($req, ['HASIL_MCU'])),
                'DOKTER_PEMERIKSA' => $this->riwayatStr($this->riwayatPick($req, ['DOKTER_PEMERIKSA'])),
                'CATATAN'          => $catatan,
                'KETERANGAN'       => $catatan
            ];

            $payload = $this->filterTableData('detail_mcu_pegawai', $data);
            if (!empty($kdMcu)) {
                $this->db->table('detail_mcu_pegawai')->where('KD_MCU', $kdMcu)->update($payload);
            } else {
                $max = $this->db->table('detail_mcu_pegawai')->selectMax('KD_MCU', 'max_id')->get()->getRowArray();
                $payload['KD_MCU'] = (int)($max['max_id'] ?? 0) + 1;
                $this->db->table('detail_mcu_pegawai')->insert($payload);
            }

            return sendResponse(200, ['results' => 'sukses'], 'Data riwayat kesehatan berhasil disimpan');
        } catch (\Throwable $e) {
            return sendResponse(500, ['message' => $e->getMessage()], $e->getMessage());
        }
    }

    public function update_data_mutasi($no_auto = null)
    {
        $idPeg = $this->resolveIdPegawai($no_auto);
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $kdMutasiDari = $req['kd_mutasi_dari'] ?? $req['KD_MUTASI_DARI'] ?? null;

        $peg = $this->db->table('pegawai')->where('ID_PEGAWAI', $idPeg)->get()->getRowArray();
        $nip = $peg['NIP'] ?? '';
        $nama = $peg['NAMA'] ?? '';

        $dataDari = [
            'ID_PEGAWAI' => $idPeg,
            'NIP'        => $nip,
            'NAMA'       => $nama,
            'KD_BAGIAN'  => $req['kd_bagian_dari'] ?? null,
            'KD_JABATAN' => $req['kd_jabatan_dari'] ?? null,
            'NO_SURAT'   => $req['no_surat'] ?? '',
            'TGL_SURAT'  => $req['tgl_surat'] ?? date('Y-m-d')
        ];

        $dataMenjadi = [
            'ID_PEGAWAI'    => $idPeg,
            'KD_BAGIAN'     => $req['kd_bagian_menjadi'] ?? null,
            'KD_JABATAN'    => $req['kd_jabatan_menjadi'] ?? null,
            'TGL_MUTASI'    => $req['tgl_mutasi'] ?? date('Y-m-d'),
            'KETERANGAN'    => $req['keterangan'] ?? '',
            'NAMA_PIMPINAN' => $req['nama_pimpinan'] ?? ''
        ];

        if (!empty($kdMutasiDari)) {
            $this->db->table('detail_mutasi_dari_pegawai')->where('KD_MUTASI_DARI', $kdMutasiDari)->update($dataDari);
            $this->db->table('detail_mutasi_menjadi_pegawai')->where('KD_MUTASI_DARI', $kdMutasiDari)->update($dataMenjadi);
        } else {
            $max = $this->db->table('detail_mutasi_dari_pegawai')->selectMax('KD_MUTASI_DARI', 'max_id')->get()->getRowArray();
            $newKd = ($max['max_id'] ?? 0) + 1;
            $dataDari['KD_MUTASI_DARI'] = $newKd;
            $dataMenjadi['KD_MUTASI_DARI'] = $newKd;

            $maxMenjadi = $this->db->table('detail_mutasi_menjadi_pegawai')->selectMax('KD_MUTASI_MENJADI', 'max_m')->get()->getRowArray();
            $dataMenjadi['KD_MUTASI_MENJADI'] = ($maxMenjadi['max_m'] ?? 0) + 1;

            $this->db->table('detail_mutasi_dari_pegawai')->insert($dataDari);
            $this->db->table('detail_mutasi_menjadi_pegawai')->insert($dataMenjadi);
        }

        return sendResponse(200, ['results' => 'sukses'], 'Data mutasi berhasil disimpan');
    }

    public function update_data_promosi($no_auto = null)
    {
        $idPeg = $this->resolveIdPegawai($no_auto);
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $kdPromosiDari = $req['kd_promosi_dari'] ?? $req['KD_PROMOSI_DARI'] ?? null;

        $peg = $this->db->table('pegawai')->where('ID_PEGAWAI', $idPeg)->get()->getRowArray();
        $nip = $peg['NIP'] ?? '';
        $nama = $peg['NAMA'] ?? '';

        $dataDari = [
            'ID_PEGAWAI' => $idPeg,
            'NIP'        => $nip,
            'NAMA'       => $nama,
            'KD_BAGIAN'  => $req['kd_bagian_dari'] ?? null,
            'KD_JABATAN' => $req['kd_jabatan_dari'] ?? null,
            'NO_SURAT'   => $req['no_surat'] ?? '',
            'TGL_SURAT'  => $req['tgl_surat'] ?? date('Y-m-d')
        ];

        $dataMenjadi = [
            'ID_PEGAWAI'    => $idPeg,
            'KD_BAGIAN'     => $req['kd_bagian_menjadi'] ?? null,
            'KD_JABATAN'    => $req['kd_jabatan_menjadi'] ?? null,
            'TGL_PROMOSI'   => $req['tgl_promosi'] ?? date('Y-m-d'),
            'KETERANGAN'    => $req['keterangan'] ?? '',
            'NAMA_PIMPINAN' => $req['nama_pimpinan'] ?? ''
        ];

        if (!empty($kdPromosiDari)) {
            $this->db->table('detail_promosi_dari_pegawai')->where('KD_PROMOSI_DARI', $kdPromosiDari)->update($dataDari);
            $this->db->table('detail_promosi_menjadi_pegawai')->where('KD_PROMOSI_DARI', $kdPromosiDari)->update($dataMenjadi);
        } else {
            $max = $this->db->table('detail_promosi_dari_pegawai')->selectMax('KD_PROMOSI_DARI', 'max_id')->get()->getRowArray();
            $newKd = ($max['max_id'] ?? 0) + 1;
            $dataDari['KD_PROMOSI_DARI'] = $newKd;
            $dataMenjadi['KD_PROMOSI_DARI'] = $newKd;

            $maxMenjadi = $this->db->table('detail_promosi_menjadi_pegawai')->selectMax('KD_PROMOSI_MENJADI', 'max_m')->get()->getRowArray();
            $dataMenjadi['KD_PROMOSI_MENJADI'] = ($maxMenjadi['max_m'] ?? 0) + 1;

            $this->db->table('detail_promosi_dari_pegawai')->insert($dataDari);
            $this->db->table('detail_promosi_menjadi_pegawai')->insert($dataMenjadi);
        }

        return sendResponse(200, ['results' => 'sukses'], 'Data promosi berhasil disimpan');
    }

    public function update_data_kontrak($no_auto = null)
    {
        $idPeg = $this->resolveIdPegawai($no_auto);
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $kdKontrak = $req['kd_kontrak'] ?? $req['KD_KONTRAK'] ?? null;

        $data = [
            'ID_PEGAWAI' => $idPeg,
            'NO_KONTRAK' => $req['no_kontrak'] ?? '',
            'TGL_MULAI'  => $req['tgl_mulai'] ?? null,
            'TGL_AKHIR'  => $req['tgl_akhir'] ?? null,
            'KETERANGAN' => $req['keterangan'] ?? ''
        ];

        if (!empty($kdKontrak)) {
            $this->db->table('detail_kontrak_pegawai')->where('KD_KONTRAK', $kdKontrak)->update($data);
        } else {
            $max = $this->db->table('detail_kontrak_pegawai')->selectMax('KD_KONTRAK', 'max_id')->get()->getRowArray();
            $data['KD_KONTRAK'] = ($max['max_id'] ?? 0) + 1;
            $this->db->table('detail_kontrak_pegawai')->insert($data);
        }

        return sendResponse(200, ['results' => 'sukses'], 'Data kontrak kerja berhasil disimpan');
    }

    public function update_data_cuti($no_auto = null)
    {
        $idPeg = $this->resolveIdPegawai($no_auto);
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $kdCuti = $req['kd_cuti'] ?? $req['KD_CUTI'] ?? null;

        $data = [
            'ID_PEGAWAI'   => $idPeg,
            'KD_JENIS_CUTI'=> $req['kd_jenis_cuti'] ?? null,
            'TGL_MULAI'    => $req['tgl_mulai'] ?? null,
            'TGL_SELESAI'  => $req['tgl_selesai'] ?? null,
            'JML_HARI'     => $req['jml_hari'] ?? 1,
            'ALASAN'       => $req['alasan'] ?? ''
        ];

        if (!empty($kdCuti)) {
            $this->db->table('detail_cuti_pegawai')->where('KD_CUTI', $kdCuti)->update($data);
        } else {
            $max = $this->db->table('detail_cuti_pegawai')->selectMax('KD_CUTI', 'max_id')->get()->getRowArray();
            $data['KD_CUTI'] = ($max['max_id'] ?? 0) + 1;
            $this->db->table('detail_cuti_pegawai')->insert($data);
        }

        return sendResponse(200, ['results' => 'sukses'], 'Data cuti berhasil disimpan');
    }

    public function update_data_penghargaan($no_auto = null)
    {
        $idPeg = $this->resolveIdPegawai($no_auto);
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $kdPenghargaan = $req['kd_penghargaan'] ?? $req['KD_PENGHARGAAN'] ?? null;

        $data = [
            'ID_PEGAWAI'       => $idPeg,
            'NAMA_PENGHARGAAN' => $req['nama_penghargaan'] ?? '',
            'PEMBERI'          => $req['pemberi'] ?? '',
            'TGL_PENGHARGAAN'  => $req['tgl_penghargaan'] ?? null,
            'KETERANGAN'       => $req['keterangan'] ?? ''
        ];

        if (!empty($kdPenghargaan)) {
            $this->db->table('detail_penghargaan_pegawai')->where('KD_PENGHARGAAN', $kdPenghargaan)->update($data);
        } else {
            $max = $this->db->table('detail_penghargaan_pegawai')->selectMax('KD_PENGHARGAAN', 'max_id')->get()->getRowArray();
            $data['KD_PENGHARGAAN'] = ($max['max_id'] ?? 0) + 1;
            $this->db->table('detail_penghargaan_pegawai')->insert($data);
        }

        return sendResponse(200, ['results' => 'sukses'], 'Data penghargaan berhasil disimpan');
    }

    public function update_data_sanksi($no_auto = null)
    {
        $idPeg = $this->resolveIdPegawai($no_auto);
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $kdSanksi = $req['kd_sanksi'] ?? $req['KD_SANKSI'] ?? null;

        $data = [
            'ID_PEGAWAI'  => $idPeg,
            'NAMA_SANKSI' => $req['nama_sanksi'] ?? '',
            'PEMBERI'     => $req['pemberi'] ?? '',
            'TGL_SANKSI'  => $req['tgl_sanksi'] ?? null,
            'KETERANGAN'  => $req['keterangan'] ?? ''
        ];

        if (!empty($kdSanksi)) {
            $this->db->table('detail_sanksi_pegawai')->where('KD_SANKSI', $kdSanksi)->update($data);
        } else {
            $max = $this->db->table('detail_sanksi_pegawai')->selectMax('KD_SANKSI', 'max_id')->get()->getRowArray();
            $data['KD_SANKSI'] = ($max['max_id'] ?? 0) + 1;
            $this->db->table('detail_sanksi_pegawai')->insert($data);
        }

        return sendResponse(200, ['results' => 'sukses'], 'Data sanksi berhasil disimpan');
    }

    public function update_data_phk($no_auto = null)
    {
        $idPeg = $this->resolveIdPegawai($no_auto);
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $kdPhk = $req['kd_phk'] ?? $req['KD_PHK'] ?? null;

        $data = [
            'ID_PEGAWAI' => $idPeg,
            'NO_SK_PHK'  => $req['no_sk_phk'] ?? '',
            'TGL_PHK'    => $req['tgl_phk'] ?? null,
            'ALASAN_PHK' => $req['alasan_phk'] ?? '',
            'KETERANGAN' => $req['keterangan'] ?? ''
        ];

        if (!empty($kdPhk)) {
            $this->db->table('detail_phk_pegawai')->where('KD_PHK', $kdPhk)->update($data);
        } else {
            $max = $this->db->table('detail_phk_pegawai')->selectMax('KD_PHK', 'max_id')->get()->getRowArray();
            $data['KD_PHK'] = ($max['max_id'] ?? 0) + 1;
            $this->db->table('detail_phk_pegawai')->insert($data);
        }

        return sendResponse(200, ['results' => 'sukses'], 'Data PHK berhasil disimpan');
    }

    public function update_data_arsip_rak()
    {
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $noRak = $req['no_rak'] ?? null;
        $mArsip = new mArsip();

        $data = [
            'no_lemari' => $req['no_lemari'] ?? '',
            'nama_rak'  => $req['nama_rak'] ?? ''
        ];

        if (!empty($noRak)) {
            $mArsip->update_rak($noRak, $data);
        } else {
            $mArsip->tambah_rak($data);
        }

        return sendResponse(200, ['results' => 'sukses'], 'Data rak arsip berhasil disimpan');
    }

    public function update_data_buku_tanah()
    {
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $idBuku = $req['id_buku'] ?? null;
        $mBuku = new mBuku();

        $data = [
            'kd_kec'      => $req['kd_kec'] ?? null,
            'kd_des'      => $req['kd_des'] ?? null,
            'no_hak'      => $req['no_hak'] ?? '',
            'jenis_hak'   => $req['jenis_hak'] ?? null,
            'edisi'       => $req['edisi'] ?? '',
            'tahun'       => $req['tahun'] ?? date('Y'),
            'kd_lemari'   => $req['kd_lemari'] ?? null,
            'kd_rak'      => $req['kd_rak'] ?? null,
            'kd_album'    => $req['kd_album'] ?? null,
            'kd_baris'    => $req['kd_baris'] ?? null,
            'pinjam'      => $req['pinjam'] ?? 0,
            'status_buku' => $req['status_buku'] ?? 1
        ];

        if (!empty($idBuku)) {
            $mBuku->update_buku($idBuku, $data);
        } else {
            $mBuku->tambah_buku($data);
        }

        return sendResponse(200, ['results' => 'sukses'], 'Data buku tanah berhasil disimpan');
    }

    public function update_data_rak()
    {
        return $this->update_data_arsip_rak();
    }

    public function update_data_buku()
    {
        return $this->update_data_buku_tanah();
    }

    /**
     * Delete Data Universal
     */
    public function delete_data()
    {
        $req = $this->request->getJSON(true) ?: $this->request->getPost();
        $mode = $req['mode'] ?? $this->request->getGet('mode');
        $id   = $req['id'] ?? $req['kode'] ?? $this->request->getGet('id');

        if (empty($mode) || empty($id)) {
            return sendResponse(400, null, 'Parameter mode dan id/kode wajib disertakan');
        }

        switch (strtolower($mode)) {
            case 'pegawai':
                $peg = $this->db->table('pegawai')
                    ->groupStart()
                        ->where('NO_AUTO', $id)
                        ->orWhere('ID_PEGAWAI', $id)
                        ->orWhere('NIP', $id)
                    ->groupEnd()
                    ->get()->getRowArray();
                if ($peg) {
                    $idPeg = $peg['ID_PEGAWAI'];
                    $this->db->table('pegawai')->where('ID_PEGAWAI', $idPeg)->update(['status_aktif' => 0]);
                    $this->db->table('tb_users')->where('id_pegawai', $idPeg)->update(['status_hapus' => 1, 'allow' => 0]);
                } else {
                    return sendResponse(404, null, 'Data pegawai tidak ditemukan');
                }
                break;

            case 'penempatan':
                $this->db->table('detail_penempatan_pegawai')->where('KD_PENEMPATAN', $id)->delete();
                break;

            case 'pendidikan':
                $this->db->table('detail_pendidikan_pegawai')->where('KD_PENDIDIKAN', $id)->delete();
                break;

            case 'pengalaman':
                $this->db->table('detail_pengalaman_pegawai')->where('KD_PENGALAMAN', $id)->delete();
                break;

            case 'keahlian':
                $this->db->table('detail_keahlian_pegawai')->where('KD_KEAHLIAN', $id)->delete();
                break;

            case 'keluarga':
                $this->db->table('detail_keluarga_pegawai')->where('KD_KELUARGA', $id)->delete();
                break;

            case 'pelatihan':
                $this->db->table('detail_pelatihan_pegawai')->where('KD_PELATIHAN', $id)->delete();
                break;

            case 'kemampuan':
                $this->db->table('detail_kemampuan_pegawai')->where('KD_KEMAMPUAN', $id)->delete();
                break;

            case 'str':
                $this->db->table('detail_str_pegawai')->where('KD_STR', $id)->delete();
                break;

            case 'sip':
                $this->db->table('detail_sip_pegawai')->where('KD_SIP', $id)->delete();
                break;

            case 'mcu':
                $this->db->table('detail_mcu_pegawai')->where('KD_MCU', $id)->delete();
                break;

            case 'mutasi':
                $this->db->table('detail_mutasi_dari_pegawai')->where('KD_MUTASI_DARI', $id)->delete();
                $this->db->table('detail_mutasi_menjadi_pegawai')->where('KD_MUTASI_DARI', $id)->delete();
                break;

            case 'promosi':
                $this->db->table('detail_promosi_dari_pegawai')->where('KD_PROMOSI_DARI', $id)->delete();
                $this->db->table('detail_promosi_menjadi_pegawai')->where('KD_PROMOSI_DARI', $id)->delete();
                break;

            case 'kontrak':
                $this->db->table('detail_kontrak_pegawai')->where('KD_KONTRAK', $id)->delete();
                break;

            case 'cuti':
                $this->db->table('detail_cuti_pegawai')->where('KD_CUTI', $id)->delete();
                break;

            case 'penghargaan':
                $this->db->table('detail_penghargaan_pegawai')->where('KD_PENGHARGAAN', $id)->delete();
                break;

            case 'sanksi':
                $this->db->table('detail_sanksi_pegawai')->where('KD_SANKSI', $id)->delete();
                break;

            case 'phk':
                $this->db->table('detail_phk_pegawai')->where('KD_PHK', $id)->delete();
                break;

            case 'rak':
            case 'arsip_rak':
                $mArsip = new mArsip();
                $mArsip->hapus_rak($id);
                break;

            case 'buku':
            case 'buku_tanah':
                $mBuku = new mBuku();
                $mBuku->hapus_buku($id);
                break;

            default:
                return sendResponse(400, null, 'Mode penghapusan tidak dikenali: ' . $mode);
        }

        return sendResponse(200, ['results' => 'sukses'], 'Data berhasil dihapus');
    }

    /**
     * Endpoint Perubahan Status Karyawan (Mutasi, Promosi, Kontrak, Cuti, PHK)
     */
    public function get_perubahan_status()
    {
        $jenis = strtolower($this->request->getGet('jenis') ?? 'semua');
        $search = trim($this->request->getGet('search') ?? '');
        $limit = (int)($this->request->getGet('limit') ?? 20);
        $page = (int)($this->request->getGet('page') ?? 1);
        $offset = ($page - 1) * $limit;

        $results = [];

        // 1. Mutasi
        if ($jenis === 'semua' || $jenis === 'mutasi') {
            $mutasi = $this->db->table('detail_mutasi_menjadi_pegawai m')
                ->select('m.KD_MUTASI_MENJADI, m.KD_MUTASI_DARI, m.ID_PEGAWAI, m.TGL_MUTASI as TANGGAL, m.KETERANGAN, 
                          p.NAMA, p.NIP, 
                          bd.BAGIAN as BAGIAN_DARI, bm.BAGIAN as BAGIAN_MENJADI,
                          jd.JABATAN as JABATAN_DARI, jm.JABATAN as JABATAN_MENJADI,
                          d.NO_SURAT, d.TGL_SURAT')
                ->join('pegawai p', 'p.ID_PEGAWAI = m.ID_PEGAWAI', 'left')
                ->join('detail_mutasi_dari_pegawai d', 'd.KD_MUTASI_DARI = m.KD_MUTASI_DARI', 'left')
                ->join('bagian bd', 'bd.KD_BAGIAN = d.KD_BAGIAN', 'left')
                ->join('bagian bm', 'bm.KD_BAGIAN = m.KD_BAGIAN', 'left')
                ->join('jabatan jd', 'jd.KD_JABATAN = d.KD_JABATAN', 'left')
                ->join('jabatan jm', 'jm.KD_JABATAN = m.KD_JABATAN', 'left');

            if ($search) {
                $mutasi->groupStart()
                    ->like('p.NAMA', $search)
                    ->orLike('p.NIP', $search)
                    ->orLike('d.NO_SURAT', $search)
                    ->groupEnd();
            }
            foreach ($mutasi->orderBy('m.TGL_MUTASI', 'DESC')->limit($limit)->get()->getResultArray() as $row) {
                $results[] = [
                    'id'            => $row['KD_MUTASI_MENJADI'],
                    'id_pegawai'    => $row['ID_PEGAWAI'],
                    'nama'          => $row['NAMA'] ?? 'Pegawai',
                    'nip'           => $row['NIP'] ?? '-',
                    'jenis'         => 'Mutasi',
                    'tanggal'       => $row['TANGGAL'] ?: ($row['TGL_SURAT'] ?? '-'),
                    'no_surat'      => $row['NO_SURAT'] ?? '-',
                    'sebelum'       => ($row['BAGIAN_DARI'] ?? '-') . ' - ' . ($row['JABATAN_DARI'] ?? '-'),
                    'menjadi'       => ($row['BAGIAN_MENJADI'] ?? '-') . ' - ' . ($row['JABATAN_MENJADI'] ?? '-'),
                    'keterangan'    => $row['KETERANGAN'] ?? '-'
                ];
            }
        }

        // 2. Promosi
        if ($jenis === 'semua' || $jenis === 'promosi') {
            $promosi = $this->db->table('detail_promosi_menjadi_pegawai m')
                ->select('m.KD_PROMOSI_MENJADI, m.KD_PROMOSI_DARI, m.ID_PEGAWAI, m.TGL_PROMOSI as TANGGAL, m.KETERANGAN, 
                          p.NAMA, p.NIP, 
                          bd.BAGIAN as BAGIAN_DARI, bm.BAGIAN as BAGIAN_MENJADI,
                          jd.JABATAN as JABATAN_DARI, jm.JABATAN as JABATAN_MENJADI,
                          d.NO_SURAT, d.TGL_SURAT')
                ->join('pegawai p', 'p.ID_PEGAWAI = m.ID_PEGAWAI', 'left')
                ->join('detail_promosi_dari_pegawai d', 'd.KD_PROMOSI_DARI = m.KD_PROMOSI_DARI', 'left')
                ->join('bagian bd', 'bd.KD_BAGIAN = d.KD_BAGIAN', 'left')
                ->join('bagian bm', 'bm.KD_BAGIAN = m.KD_BAGIAN', 'left')
                ->join('jabatan jd', 'jd.KD_JABATAN = d.KD_JABATAN', 'left')
                ->join('jabatan jm', 'jm.KD_JABATAN = m.KD_JABATAN', 'left');

            if ($search) {
                $promosi->groupStart()
                    ->like('p.NAMA', $search)
                    ->orLike('p.NIP', $search)
                    ->orLike('d.NO_SURAT', $search)
                    ->groupEnd();
            }
            foreach ($promosi->orderBy('m.TGL_PROMOSI', 'DESC')->limit($limit)->get()->getResultArray() as $row) {
                $results[] = [
                    'id'            => $row['KD_PROMOSI_MENJADI'],
                    'id_pegawai'    => $row['ID_PEGAWAI'],
                    'nama'          => $row['NAMA'] ?? 'Pegawai',
                    'nip'           => $row['NIP'] ?? '-',
                    'jenis'         => 'Promosi',
                    'tanggal'       => $row['TANGGAL'] ?: ($row['TGL_SURAT'] ?? '-'),
                    'no_surat'      => $row['NO_SURAT'] ?? '-',
                    'sebelum'       => ($row['BAGIAN_DARI'] ?? '-') . ' - ' . ($row['JABATAN_DARI'] ?? '-'),
                    'menjadi'       => ($row['BAGIAN_MENJADI'] ?? '-') . ' - ' . ($row['JABATAN_MENJADI'] ?? '-'),
                    'keterangan'    => $row['KETERANGAN'] ?? '-'
                ];
            }
        }

        // 3. Kontrak
        if ($jenis === 'semua' || $jenis === 'kontrak') {
            $kontrak = $this->db->table('detail_kontrak_pegawai k')
                ->select('k.*, p.NAMA, p.NIP')
                ->join('pegawai p', 'p.ID_PEGAWAI = k.ID_PEGAWAI', 'left');

            if ($search) {
                $kontrak->groupStart()
                    ->like('p.NAMA', $search)
                    ->orLike('p.NIP', $search)
                    ->groupEnd();
            }
            foreach ($kontrak->orderBy('k.KD_KONTRAK', 'DESC')->limit($limit)->get()->getResultArray() as $row) {
                $results[] = [
                    'id'            => $row['KD_KONTRAK'] ?? '',
                    'id_pegawai'    => $row['ID_PEGAWAI'] ?? '',
                    'nama'          => $row['NAMA'] ?? 'Pegawai',
                    'nip'           => $row['NIP'] ?? '-',
                    'jenis'         => 'Kontrak PKWT',
                    'tanggal'       => ($row['TGL_MULAI'] ?? '-') . ' s/d ' . ($row['TGL_AKHIR'] ?? ($row['TANGGAL_AKHIR'] ?? '-')),
                    'no_surat'      => $row['NO_KONTRAK'] ?? ($row['NOMOR_KONTRAK'] ?? ($row['NO_SURAT'] ?? '-')),
                    'sebelum'       => 'Pegawai Kontrak',
                    'menjadi'       => 'Masa Berlaku Kontrak',
                    'keterangan'    => $row['KETERANGAN'] ?? '-'
                ];
            }
        }

        // 4. Cuti
        if ($jenis === 'semua' || $jenis === 'cuti') {
            $cuti = $this->db->table('detail_cuti_pegawai c')
                ->select('c.*, p.NAMA, p.NIP, jc.JENIS_CUTI')
                ->join('pegawai p', 'p.ID_PEGAWAI = c.ID_PEGAWAI', 'left')
                ->join('jenis_cuti jc', 'c.KD_JENIS_CUTI = jc.KD_JENIS_CUTI', 'left');

            if ($search) {
                $cuti->groupStart()
                    ->like('p.NAMA', $search)
                    ->orLike('p.NIP', $search)
                    ->groupEnd();
            }
            foreach ($cuti->orderBy('c.KD_CUTI', 'DESC')->limit($limit)->get()->getResultArray() as $row) {
                $results[] = [
                    'id'            => $row['KD_CUTI'] ?? '',
                    'id_pegawai'    => $row['ID_PEGAWAI'] ?? '',
                    'nama'          => $row['NAMA'] ?? 'Pegawai',
                    'nip'           => $row['NIP'] ?? '-',
                    'jenis'         => 'Cuti (' . ($row['JENIS_CUTI'] ?? 'Tahunan') . ')',
                    'tanggal'       => ($row['TGL_MULAI'] ?? '-') . ' s/d ' . ($row['TGL_AKHIR'] ?? '-'),
                    'no_surat'      => ($row['LAMA'] ?? '0') . ' Hari',
                    'sebelum'       => 'Cuti Kerja',
                    'menjadi'       => 'Izin Cuti Kerja',
                    'keterangan'    => $row['KETERANGAN'] ?? '-'
                ];
            }
        }

        // 5. PHK
        if ($jenis === 'semua' || $jenis === 'phk') {
            $phk = $this->db->table('detail_phk_pegawai ph')
                ->select('ph.*, p.NAMA, p.NIP, jp.JENIS_PHK')
                ->join('pegawai p', 'p.ID_PEGAWAI = ph.ID_PEGAWAI', 'left')
                ->join('jenis_phk jp', 'jp.KD_JENIS_PHK = ph.KD_JENIS_PHK', 'left');

            if ($search) {
                $phk->groupStart()
                    ->like('p.NAMA', $search)
                    ->orLike('p.NIP', $search)
                    ->groupEnd();
            }
            foreach ($phk->orderBy('ph.KD_PHK', 'DESC')->limit($limit)->get()->getResultArray() as $row) {
                $results[] = [
                    'id'            => $row['KD_PHK'] ?? '',
                    'id_pegawai'    => $row['ID_PEGAWAI'] ?? '',
                    'nama'          => $row['NAMA'] ?? 'Pegawai',
                    'nip'           => $row['NIP'] ?? '-',
                    'jenis'         => 'PHK / Berhenti (' . ($row['JENIS_PHK'] ?? 'Terminasi') . ')',
                    'tanggal'       => $row['TGL_BERHENTI'] ?? ($row['TANGGAL'] ?? '-'),
                    'no_surat'      => $row['NO_SURAT'] ?? '-',
                    'sebelum'       => 'Pegawai Aktif',
                    'menjadi'       => 'Status Nonaktif',
                    'keterangan'    => $row['KETERANGAN'] ?? '-'
                ];
            }
        }

        // Urutkan tanggal descending
        usort($results, function($a, $b) {
            return strcmp($b['tanggal'], $a['tanggal']);
        });

        $total = count($results);
        $paginated = array_slice($results, $offset, $limit);

        return sendResponse(200, [
            'data'  => $paginated,
            'total' => $total,
            'page'  => $page,
            'limit' => $limit
        ], 'Data perubahan status berhasil diambil');
    }

    /**
     * Unduh Template Excel untuk Import Pegawai
     */
    public function download_template()
    {
        $filename = 'Template_Import_Pegawai_' . date('Ymd_His') . '.xls';

        $template = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
  <meta http-equiv="Content-Type" content="application/vnd.ms-excel; charset=utf-8">
  <!--[if gte mso 9]>
  <xml>
    <x:ExcelWorkbook>
      <x:ExcelWorksheets>
        <x:ExcelWorksheet>
          <x:Name>Template Import Pegawai</x:Name>
          <x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions>
        </x:ExcelWorksheet>
      </x:ExcelWorksheets>
    </x:ExcelWorkbook>
  </xml>
  <![endif]-->
  <style>
    body { font-family: Arial, sans-serif; font-size: 11pt; }
    table { border-collapse: collapse; width: 100%; }
    th { background-color: #1f6feb; color: #ffffff; font-weight: bold; border: 1px solid #094cb0; padding: 8px; text-align: center; }
    td { border: 1px solid #cccccc; padding: 6px; }
    .text { mso-number-format:"\\@"; }
    .date { mso-number-format:"yyyy-mm-dd"; text-align: center; }
    .center { text-align: center; }
  </style>
</head>
<body>
  <table border="1">
    <thead>
      <tr>
        <th style="width: 50px;">No</th>
        <th style="width: 180px;">NIP</th>
        <th style="width: 250px;">Nama Lengkap</th>
        <th style="width: 150px;">Tempat Lahir</th>
        <th style="width: 140px;">Tanggal Lahir</th>
        <th style="width: 130px;">Jenis Kelamin</th>
        <th style="width: 200px;">Bagian / Unit</th>
        <th style="width: 180px;">Jabatan</th>
        <th style="width: 150px;">Status Pegawai</th>
        <th style="width: 160px;">No. Handphone</th>
        <th style="width: 200px;">Email</th>
        <th style="width: 300px;">Alamat</th>
        <th style="width: 180px;">NIK</th>
        <th style="width: 180px;">NPWP</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td class="center">1</td>
        <td class="text center">199001012020011001</td>
        <td>Budi Santoso, S.Kom</td>
        <td>Surabaya</td>
        <td class="date">1990-01-01</td>
        <td class="center">Laki-laki</td>
        <td>Teknologi Informasi</td>
        <td>Staf IT</td>
        <td class="center">Tetap</td>
        <td class="text center">081234567890</td>
        <td>budi.santoso@rs.co.id</td>
        <td>Jl. Raya Darmo No. 10, Surabaya</td>
        <td class="text center">3578010101900001</td>
        <td class="text center">09.123.456.7-604.000</td>
      </tr>
      <tr>
        <td class="center">2</td>
        <td class="text center">199205152021022002</td>
        <td>Siti Rahmawati, A.Md.Keb</td>
        <td>Sidoarjo</td>
        <td class="date">1992-05-15</td>
        <td class="center">Perempuan</td>
        <td>Rawat Inap</td>
        <td>Bidan Pelaksana</td>
        <td class="center">Kontrak</td>
        <td class="text center">081298765432</td>
        <td>siti.rahma@rs.co.id</td>
        <td>Jl. Pahlawan No. 45, Sidoarjo</td>
        <td class="text center">3515025505920003</td>
        <td class="text center">09.234.567.8-603.000</td>
      </tr>
    </tbody>
  </table>
</body>
</html>';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.ms-excel; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'max-age=0')
            ->setBody($template);
    }

    /**
     * Import Data Pegawai dari Berkas Excel / CSV
     */
    public function import_excel()
    {
        $file = $this->request->getFile('file_excel') 
            ?: $this->request->getFile('file') 
            ?: $this->request->getFile('excel');

        if (!$file || !$file->isValid()) {
            // Check if uploaded via $_FILES
            if (!empty($_FILES['file_excel']['tmp_name']) && is_uploaded_file($_FILES['file_excel']['tmp_name'])) {
                $filePath = $_FILES['file_excel']['tmp_name'];
                $origName = $_FILES['file_excel']['name'];
            } elseif (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
                $filePath = $_FILES['file']['tmp_name'];
                $origName = $_FILES['file']['name'];
            } else {
                return sendResponse(400, null, 'Tidak ada berkas Excel yang diunggah atau berkas tidak valid.');
            }
        } else {
            $filePath = $file->getTempName();
            $origName = $file->getClientName();
        }

        $updateIfExists = (bool)($this->request->getPost('update_if_exists') ?? false);

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $rows = [];

        try {
            if ($ext === 'xlsx') {
                $rows = $this->_parseXlsx($filePath);
            } elseif ($ext === 'csv' || $ext === 'txt' || $ext === 'tsv') {
                $rows = $this->_parseCsv($filePath);
            } elseif ($ext === 'xls') {
                // Bisa format HTML table atau CSV atau binary
                $content = @file_get_contents($filePath);
                if (stripos($content, '<table') !== false || stripos($content, '<html') !== false) {
                    $rows = $this->_parseHtmlTable($content);
                } else {
                    // Coba parse CSV jika bukan HTML
                    $rows = $this->_parseCsv($filePath);
                }
            } else {
                // Fallback: coba baca sebagai HTML atau CSV
                $content = @file_get_contents($filePath);
                if (stripos($content, '<table') !== false) {
                    $rows = $this->_parseHtmlTable($content);
                } else {
                    $rows = $this->_parseCsv($filePath);
                }
            }
        } catch (\Throwable $e) {
            return sendResponse(400, null, 'Gagal membaca berkas: ' . $e->getMessage());
        }

        if (empty($rows) || count($rows) < 2) {
            return sendResponse(400, null, 'Berkas Excel kosong atau tidak memiliki baris data.');
        }

        // Ambil header row dan normalisasi
        $rawHeaders = array_shift($rows);
        $headerMap = [];
        foreach ($rawHeaders as $idx => $h) {
            $normalized = strtolower(trim((string)$h));
            $normalized = preg_replace('/[^a-z0-9_]/', '', str_replace([' ', '/', '-', '.'], '_', $normalized));
            $headerMap[$idx] = $normalized;
        }

        // Cache Master Data
        $bagianMap = [];
        $resBagian = $this->db->table('bagian')->select('KD_BAGIAN, BAGIAN')->get()->getResultArray();
        foreach ($resBagian as $b) {
            $bagianMap[strtolower(trim($b['BAGIAN']))] = (int)$b['KD_BAGIAN'];
        }

        $jabatanMap = [];
        $resJabatan = $this->db->table('jabatan')->select('KD_JABATAN, JABATAN')->get()->getResultArray();
        foreach ($resJabatan as $j) {
            $jabatanMap[strtolower(trim($j['JABATAN']))] = (int)$j['KD_JABATAN'];
        }

        $statusPegawaiMap = [];
        $resStatus = $this->db->table('status_pegawai')->select('KD_STATUS_PEGAWAI, STATUS_PEGAWAI')->get()->getResultArray();
        foreach ($resStatus as $s) {
            $statusPegawaiMap[strtolower(trim($s['STATUS_PEGAWAI']))] = (int)$s['KD_STATUS_PEGAWAI'];
        }

        $golonganMap = [];
        $resGol = $this->db->table('golongan')->select('KD_GOLONGAN, GOLONGAN')->get()->getResultArray();
        foreach ($resGol as $g) {
            $golonganMap[strtolower(trim($g['GOLONGAN']))] = (int)$g['KD_GOLONGAN'];
        }

        $total = 0;
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];

        $parseDate = function($val) {
            if (empty($val)) return null;
            $val = trim((string)$val);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) return $val;
            if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/', $val, $m)) {
                return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            }
            if (is_numeric($val) && (int)$val > 1000 && (int)$val < 100000) {
                $ts = ((int)$val - 25569) * 86400;
                if ($ts > 0) return gmdate('Y-m-d', $ts);
            }
            $ts = strtotime($val);
            return ($ts && $ts > 0) ? date('Y-m-d', $ts) : null;
        };

        foreach ($rows as $rowIndex => $rowCells) {
            // Cek apakah seluruh baris kosong
            $allEmpty = true;
            foreach ($rowCells as $c) {
                if (trim((string)$c) !== '') {
                    $allEmpty = false;
                    break;
                }
            }
            if ($allEmpty) continue;

            $total++;
            $rowNum = $rowIndex + 2; // Baris 1 adalah header, baris 2 adalah data pertama

            // Petakan kolom berdasarkan header
            $data = [];
            foreach ($rowCells as $colIdx => $cellVal) {
                $hName = $headerMap[$colIdx] ?? ('col_' . $colIdx);
                $data[$hName] = trim((string)$cellVal);
            }

            // Ekstrak field penting
            $nip = '';
            foreach (['nip', 'no_induk', 'nrp'] as $k) {
                if (!empty($data[$k])) { $nip = $data[$k]; break; }
            }
            // Bersihkan format notasi ilmiah jika ada (misal 1.99E+17)
            if (stripos($nip, 'e+') !== false && is_numeric($nip)) {
                $nip = sprintf('%.0f', (float)$nip);
            }

            $nama = '';
            foreach (['nama_lengkap', 'nama', 'nama_pegawai', 'nama_karyawan'] as $k) {
                if (!empty($data[$k])) { $nama = $data[$k]; break; }
            }

            if (empty($nip) || empty($nama)) {
                $errors[] = "Baris $rowNum: NIP dan Nama Lengkap wajib diisi.";
                $failed++;
                continue;
            }

            $tempatLahir = $data['tempat_lahir'] ?? ($data['tempat'] ?? '');
            $tglLahirRaw = $data['tanggal_lahir'] ?? ($data['tgl_lahir'] ?? ($data['tgl_lhr'] ?? ''));
            $tglLahir = $parseDate($tglLahirRaw);

            $jkRaw = $data['jenis_kelamin'] ?? ($data['jk'] ?? ($data['gender'] ?? '1'));
            $jk = (strtoupper((string)$jkRaw) === 'P' || stripos((string)$jkRaw, 'perempuan') !== false || $jkRaw === '2') ? 2 : 1;

            $alamat = $data['alamat'] ?? ($data['alamat_lengkap'] ?? '');
            $hp = $data['no_handphone'] ?? ($data['handphone'] ?? ($data['hp'] ?? ($data['no_hp'] ?? '')));
            if (stripos($hp, 'e+') !== false && is_numeric($hp)) {
                $hp = sprintf('%.0f', (float)$hp);
            }
            $email = $data['email'] ?? '';
            $nik = $data['nik'] ?? ($data['no_identitas'] ?? ($data['no_ktp'] ?? ''));
            if (stripos($nik, 'e+') !== false && is_numeric($nik)) {
                $nik = sprintf('%.0f', (float)$nik);
            }
            $npwp = $data['npwp'] ?? ($data['no_npwp'] ?? '');

            // Resolusi Bagian
            $bagianInput = strtolower(trim($data['bagian_unit'] ?? ($data['bagian'] ?? ($data['unit'] ?? ($data['unit_kerja'] ?? '')))));
            $kdBagian = $bagianMap[$bagianInput] ?? (is_numeric($bagianInput) ? (int)$bagianInput : 1);

            // Resolusi Jabatan
            $jabatanInput = strtolower(trim($data['jabatan'] ?? ($data['posisi'] ?? '')));
            $kdJabatan = $jabatanMap[$jabatanInput] ?? (is_numeric($jabatanInput) ? (int)$jabatanInput : 1);

            // Resolusi Status Pegawai
            $statusInput = strtolower(trim($data['status_pegawai'] ?? ($data['status'] ?? '')));
            $kdStatusPegawai = $statusPegawaiMap[$statusInput] ?? (is_numeric($statusInput) ? (int)$statusInput : 1);

            // Resolusi Golongan
            $golInput = strtolower(trim($data['pangkat_golongan'] ?? ($data['golongan'] ?? '')));
            $kdGolongan = $golonganMap[$golInput] ?? (is_numeric($golInput) ? (int)$golInput : 1);

            // Cek apakah NIP sudah ada di database
            $existing = $this->db->table('pegawai')->where('NIP', $nip)->get()->getRowArray();

            if ($existing) {
                if ($updateIfExists) {
                    $this->db->table('pegawai')->where('ID_PEGAWAI', $existing['ID_PEGAWAI'])->update([
                        'NAMA'         => $nama,
                        'TEMPAT_LAHIR' => !empty($tempatLahir) ? $tempatLahir : $existing['TEMPAT_LAHIR'],
                        'TANGGAL_LAHIR'=> !empty($tglLahir) ? $tglLahir : $existing['TANGGAL_LAHIR'],
                        'JENIS_KELAMIN'=> $jk,
                        'ALAMAT'       => !empty($alamat) ? $alamat : $existing['ALAMAT'],
                        'HANDPHONE'    => !empty($hp) ? $hp : $existing['HANDPHONE'],
                        'EMAIL'        => !empty($email) ? $email : $existing['EMAIL'],
                        'NO_IDENTITAS' => !empty($nik) ? $nik : $existing['NO_IDENTITAS'],
                        'NO_NPWP'      => !empty($npwp) ? $npwp : $existing['NO_NPWP'],
                        'status_aktif' => 1
                    ]);

                    // Perbarui penempatan jika ada
                    $pnm = $this->db->table('detail_penempatan_pegawai')->where('ID_PEGAWAI', $existing['ID_PEGAWAI'])->get()->getRowArray();
                    if ($pnm) {
                        $this->db->table('detail_penempatan_pegawai')->where('KD_PENEMPATAN', $pnm['KD_PENEMPATAN'])->update([
                            'KD_BAGIAN'         => $kdBagian ?: $pnm['KD_BAGIAN'],
                            'KD_JABATAN'        => $kdJabatan ?: $pnm['KD_JABATAN'],
                            'KD_STATUS_PEGAWAI' => $kdStatusPegawai ?: $pnm['KD_STATUS_PEGAWAI']
                        ]);
                    }
                    $updated++;
                } else {
                    $errors[] = "Baris $rowNum: NIP '{$nip}' sudah terdaftar atas nama '{$existing['NAMA']}' (dilewati).";
                    $skipped++;
                }
            } else {
                // Generate ID Pegawai baru secara aman
                $resId = $this->db->query("SELECT COALESCE(MAX(CAST(ID_PEGAWAI AS UNSIGNED)), 0) + 1 AS new_id FROM pegawai")->getRowArray();
                $newIdPegawai = (string)($resId['new_id'] ?? 1);

                $insertPegawai = [
                    'ID_PEGAWAI'   => $newIdPegawai,
                    'NIP'          => $nip,
                    'NAMA'         => $nama,
                    'TEMPAT_LAHIR' => $tempatLahir,
                    'TANGGAL_LAHIR'=> $tglLahir,
                    'JENIS_KELAMIN'=> $jk,
                    'ALAMAT'       => $alamat,
                    'HANDPHONE'    => $hp,
                    'EMAIL'        => $email,
                    'NO_IDENTITAS' => $nik,
                    'NO_NPWP'      => $npwp,
                    'status_aktif' => 1,
                    'jml_cuti'     => 12,
                    'TANGGAL_MASUK'=> date('Y-m-d')
                ];
                $this->db->table('pegawai')->insert($insertPegawai);

                // Insert detail penempatan
                $resPnm = $this->db->query("SELECT COALESCE(MAX(KD_PENEMPATAN), 0) + 1 AS new_id FROM detail_penempatan_pegawai")->getRowArray();
                $newKdPenempatan = (int)($resPnm['new_id'] ?? 1);

                $insertPenempatan = [
                    'KD_PENEMPATAN'          => $newKdPenempatan,
                    'ID_PEGAWAI'             => $newIdPegawai,
                    'KD_BAGIAN'              => $kdBagian ?: 1,
                    'KD_JABATAN'             => $kdJabatan ?: 1,
                    'KD_GOLONGAN'            => $kdGolongan ?: 1,
                    'KD_STATUS_PEGAWAI'      => $kdStatusPegawai ?: 1,
                    'KD_JENIS_PEGAWAI'       => 1,
                    'KD_LOKASI'              => 1,
                    'TANGGAL_MULAI'          => date('Y-m-d'),
                    'TANGGAL_SK_PENGANGKATAN'=> date('Y-m-d')
                ];
                $this->db->table('detail_penempatan_pegawai')->insert($insertPenempatan);

                $imported++;
            }
        }

        $msg = "Impor selesai: $imported data berhasil ditambahkan, $updated diperbarui, $skipped dilewati, $failed gagal.";

        return sendResponse(200, [
            'total'    => $total,
            'imported' => $imported,
            'updated'  => $updated,
            'skipped'  => $skipped,
            'failed'   => $failed,
            'errors'   => $errors
        ], $msg);
    }

    /**
     * Helper Parser XLSX via ZipArchive + SimpleXML
     */
    private function _parseXlsx($filePath)
    {
        $zip = new \ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \Exception('Berkas .xlsx tidak dapat dibuka.');
        }

        $strings = [];
        if ($zip->locateName('xl/sharedStrings.xml') !== false) {
            $xmlStrings = simplexml_load_string($zip->getFromName('xl/sharedStrings.xml'));
            foreach ($xmlStrings->si as $si) {
                if (isset($si->t)) {
                    $strings[] = (string)$si->t;
                } elseif (isset($si->r)) {
                    $t = '';
                    foreach ($si->r as $r) { $t .= (string)$r->t; }
                    $strings[] = $t;
                } else {
                    $strings[] = '';
                }
            }
        }

        $sheetName = 'xl/worksheets/sheet1.xml';
        if ($zip->locateName($sheetName) === false) {
            $zip->close();
            throw new \Exception('Lembar kerja sheet1.xml tidak ditemukan dalam berkas .xlsx.');
        }

        $sheetXml = simplexml_load_string($zip->getFromName($sheetName));
        $rows = [];

        $colToIdx = function($col) {
            $idx = 0;
            $col = strtoupper($col);
            for ($i = 0; $i < strlen($col); $i++) {
                $idx = $idx * 26 + (ord($col[$i]) - ord('A') + 1);
            }
            return $idx - 1;
        };

        foreach ($sheetXml->sheetData->row as $row) {
            $rowData = [];
            foreach ($row->c as $cell) {
                $ref = (string)$cell['r'];
                $colLetters = preg_replace('/[0-9]/', '', $ref);
                $colIdx = $colToIdx($colLetters);

                $t = (string)$cell['t'];
                $val = (string)$cell->v;

                if ($t === 's' && isset($strings[(int)$val])) {
                    $val = $strings[(int)$val];
                } elseif ($t === 'inlineStr' && isset($cell->is->t)) {
                    $val = (string)$cell->is->t;
                }

                $rowData[$colIdx] = $val;
            }

            if (!empty($rowData)) {
                $maxIdx = max(array_keys($rowData));
                $fullRow = [];
                for ($i = 0; $i <= $maxIdx; $i++) {
                    $fullRow[$i] = $rowData[$i] ?? '';
                }
                $rows[] = $fullRow;
            }
        }

        $zip->close();
        return $rows;
    }

    /**
     * Helper Parser HTML Table (Format .xls dari evoHRIS / Excel HTML)
     */
    private function _parseHtmlTable($content)
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML(mb_convert_encoding($content, 'HTML-ENTITIES', 'UTF-8'));
        $trElements = $dom->getElementsByTagName('tr');

        $rows = [];
        foreach ($trElements as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $node) {
                if (in_array(strtolower($node->nodeName), ['th', 'td'])) {
                    $cells[] = trim($node->textContent);
                }
            }
            if (!empty($cells)) {
                $rows[] = $cells;
            }
        }
        return $rows;
    }

    /**
     * Helper Parser CSV / TSV / TXT
     */
    private function _parseCsv($filePath)
    {
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            throw new \Exception('Tidak dapat membaca berkas CSV.');
        }

        $firstLine = fgets($handle);
        rewind($handle);

        $delimiter = ',';
        if (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
            $delimiter = ';';
        } elseif (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) {
            $delimiter = "\t";
        }

        $rows = [];
        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rows[] = $data;
        }
        fclose($handle);
        return $rows;
    }
}
