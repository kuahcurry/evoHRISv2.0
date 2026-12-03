<?php

namespace App\Models;

use CodeIgniter\Model;

class MKonfigurasi extends Model
{
    protected $db;

    public function __construct()
    {
        parent::__construct();
        $this->db = \Config\Database::connect();
    }

    /**
     * Master dropdown data
     */
    public function getMaster()
    {
        $roles = $this->getRoles();
        $kelompok = $this->getKelompok();
        $standarisasi = $this->getStandarisasi();
        $pegawai = $this->db->table('pegawai')
            ->select('ID_PEGAWAI, NIP, NAMA')
            ->where('STATUS_AKTIF', '1')
            ->orderBy('NAMA', 'ASC')
            ->get()->getResultArray();

        return [
            'roles' => $roles,
            'kelompok' => $kelompok,
            'standarisasi' => $standarisasi,
            'pegawai' => $pegawai
        ];
    }

    /* ============================================================
     * USER MANAGEMENT (tb_users)
     * ============================================================ */

    public function getUsers($search = '', $roleId = null, $status = '', $page = 1, $perPage = 0)
    {
        $builder = $this->db->table('tb_users u')
            ->select(
                'u.id, u.nip, u.nama_lengkap, u.username, '
                . 'u.level_akses, u.kd_userlevel, u.status_user, u.status, '
                . 'u.login_terakhir, u.id_pegawai, l.LEVEL as role_name'
            )
            ->join('user_level l', 'u.kd_userlevel = l.KD_LEVEL', 'left');

        $search = trim((string) $search);
        if ($search !== '') {
            $builder->groupStart()
                ->like('u.nama_lengkap', $search)
                ->orLike('u.nip', $search)
                ->orLike('u.username', $search)
                ->orLike('l.LEVEL', $search)
                ->groupEnd();
        }

        if ($roleId !== null && $roleId !== '' && $roleId !== 'all') {
            $builder->where('u.kd_userlevel', $roleId);
        }

        if ($status !== '' && $status !== 'all') {
            $builder->where('u.status_user', $status);
        }

        $totalBuilder = clone $builder;
        $total = $totalBuilder->countAllResults();

        $builder->orderBy('u.id', 'DESC');
        if ($perPage > 0) {
            $offset = max(0, ((int) $page - 1) * (int) $perPage);
            $builder->limit((int) $perPage, $offset);
        }

        $rawUsers = $builder->get()->getResultArray();
        $users = [];
        foreach ($rawUsers as $r) {
            $nip = trim((string) ($r['nip'] ?? ''));
            $username = trim((string) ($r['username'] ?? ''));
            if ($username === '') {
                $username = $nip;
            }
            $roleName = trim((string) ($r['role_name'] ?? ''));
            if ($roleName === '') {
                $roleName = '-';
            }
            $statusUser = trim((string) ($r['status_user'] ?? 'valid'));
            $isAktif = ($statusUser === 'valid');

            $r['username'] = $username;
            $r['role_name'] = $roleName;
            $r['status_label'] = $isAktif ? 'Aktif' : 'Non-Aktif';
            $r['is_aktif'] = $isAktif;
            $r['is_online'] = (strtolower((string) ($r['status'] ?? '')) === 'online');
            $r['has_password'] = true;
            $users[] = $r;
        }

        return [
            'users'   => $users,
            'total'   => $total,
            'page'    => (int) $page,
            'perPage' => (int) $perPage,
        ];
    }

    public function getUserDetail($id)
    {
        $r = $this->db->table('tb_users u')
            ->select(
                'u.id, u.nip, u.nama_lengkap, u.username, '
                . 'u.level_akses, u.kd_userlevel, u.status_user, u.status, '
                . 'u.login_terakhir, u.id_pegawai, l.LEVEL as role_name'
            )
            ->join('user_level l', 'u.kd_userlevel = l.KD_LEVEL', 'left')
            ->where('u.id', (int) $id)
            ->get()
            ->getRowArray();

        if (!$r) {
            return null;
        }

        if (trim((string) ($r['username'] ?? '')) === '') {
            $r['username'] = trim((string) ($r['nip'] ?? ''));
        }
        $r['has_password'] = true;
        return $r;
    }

    private function mapCanonicalRoleAccess(string $levelLabel): string
    {
        $norm = strtolower(str_replace([' ', '-'], '_', trim($levelLabel)));
        if (in_array($norm, ['super_admin', 'superadmin', 'direktur'], true)) {
            return 'super_admin';
        }
        if (in_array($norm, ['administrator', 'admin'], true)) {
            return 'admin';
        }
        if (in_array($norm, ['kepala', 'manajer', 'manager', 'gm', 'kepru'], true) || strpos($norm, 'wakil_direktur') === 0) {
            return 'kepala';
        }
        if (in_array($norm, ['operator', 'hrd'], true)) {
            return 'operator';
        }
        return 'viewer';
    }

    public function saveUser($data)
    {
        $roleIdRaw = trim((string) ($data['kd_userlevel'] ?? $data['KD_LEVEL'] ?? '0'));
        if ($roleIdRaw !== '' && !is_numeric($roleIdRaw)) {
            throw new \InvalidArgumentException('Level akses tidak valid.');
        }
        $roleId = (int) $roleIdRaw;

        $roleName = 'viewer';
        if ($roleId > 0) {
            $roleRow = $this->db->table('user_level')->where('KD_LEVEL', $roleId)->get()->getRowArray();
            if (!$roleRow) {
                throw new \InvalidArgumentException('Level akses tidak ditemukan.');
            }
            $roleName = $this->mapCanonicalRoleAccess((string) ($roleRow['LEVEL'] ?? ''));
        }

        $nip = trim((string) ($data['nip'] ?? $data['user_nip'] ?? ''));
        $namaLengkap = trim((string) ($data['nama_lengkap'] ?? $data['nama'] ?? ''));
        if ($nip === '' || $namaLengkap === '') {
            throw new \InvalidArgumentException('NIP dan Nama Lengkap wajib diisi.');
        }
        if (mb_strlen($nip) > 50 || mb_strlen($namaLengkap) > 150) {
            throw new \InvalidArgumentException('Panjang NIP atau Nama Lengkap melebihi batas.');
        }

        $username = trim((string) ($data['username'] ?? ''));
        if ($username === '') {
            $username = $nip;
        }
        $username = mb_substr($username, 0, 50);

        $statusUserRaw = strtolower(trim((string) ($data['status_user'] ?? 'valid')));
        if (!in_array($statusUserRaw, ['valid', 'aktif', '1', 'true', 'not', 'non-aktif', 'nonaktif', '0', 'false', 'blocked'], true)) {
            throw new \InvalidArgumentException('Status pengguna tidak valid.');
        }
        $statusUser = in_array($statusUserRaw, ['not', 'non-aktif', 'nonaktif', '0', 'false', 'blocked'], true)
            ? 'not'
            : 'valid';

        $id = (int) ($data['id'] ?? 0);
        $pwd = trim((string) ($data['password'] ?? $data['pass_real'] ?? ''));
        if ($id <= 0 && $pwd === '') {
            throw new \InvalidArgumentException('Password wajib diisi minimal 6 karakter untuk pengguna baru.');
        }
        if ($pwd !== '' && mb_strlen($pwd) < 6) {
            throw new \InvalidArgumentException('Password minimal 6 karakter.');
        }

        $userData = [
            'nip'          => $nip,
            'nama_lengkap' => $namaLengkap,
            'username'     => $username,
            'level_akses'  => $roleName,
            'kd_userlevel' => $roleId,
            'status_user'  => $statusUser,
        ];

        if (isset($data['status']) && in_array($data['status'], ['online', 'offline'], true)) {
            $userData['status'] = $data['status'];
        }
        if ($pwd !== '') {
            $userData['pass_login'] = md5($pwd);
            $userData['pass_real'] = '';
        }

        $this->db->transBegin();
        try {
            if ($id > 0) {
                $existingRow = $this->db->table('tb_users')->where('id', $id)->get()->getRowArray();
                if (!$existingRow) {
                    throw new \DomainException('Pengguna tidak ditemukan.', 404);
                }

                $dupNip = $this->db->table('tb_users')->where('nip', $nip)->where('id !=', $id)->countAllResults();
                $dupUser = $this->db->table('tb_users')->where('username', $username)->where('id !=', $id)->countAllResults();
                if ($dupNip > 0 || $dupUser > 0) {
                    throw new \DomainException('NIP atau Username sudah digunakan oleh pengguna lain.', 409);
                }

                $this->db->table('tb_users')->where('id', $id)->update($userData);
                $this->db->transCommit();
                return $id;
            }

            $dupNip = $this->db->table('tb_users')->where('nip', $nip)->countAllResults();
            $dupUser = $this->db->table('tb_users')->where('username', $username)->countAllResults();
            if ($dupNip > 0 || $dupUser > 0) {
                throw new \DomainException('NIP atau Username sudah terdaftar.', 409);
            }

            $userData['status'] = $userData['status'] ?? 'offline';
            $userData['foto'] = '';
            $userData['login_terakhir'] = date('Y-m-d H:i:s');

            $maxIdRow = $this->db->query('SELECT COALESCE(MAX(id), 0) AS max_id FROM tb_users FOR UPDATE')->getRowArray();
            $nextId = ((int) ($maxIdRow['max_id'] ?? 0)) + 1;
            $userData['id'] = $nextId;

            $this->db->table('tb_users')->insert($userData);
            $this->db->transCommit();
            return $nextId;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function updateUserStatus($id, $status): string
    {
        $id = (int) $id;
        $statusRaw = strtolower(trim((string) $status));
        if (!in_array($statusRaw, ['valid', 'aktif', '1', 'true', 'not', 'non-aktif', 'nonaktif', '0', 'false', 'blocked'], true)) {
            throw new \InvalidArgumentException('Status pengguna tidak valid.');
        }
        $normalized = in_array($statusRaw, ['not', 'non-aktif', 'nonaktif', '0', 'false', 'blocked'], true)
            ? 'not'
            : 'valid';

        $exists = $this->db->table('tb_users')->where('id', $id)->countAllResults();
        if ($exists === 0) {
            throw new \DomainException('Pengguna tidak ditemukan.', 404);
        }

        $this->db->table('tb_users')->where('id', $id)->update(['status_user' => $normalized]);
        return $normalized;
    }

    public function resetPassword($id, $newPassword)
    {
        $id = (int) $id;
        $pwd = trim((string) $newPassword);
        if (mb_strlen($pwd) < 6) {
            throw new \InvalidArgumentException('Password baru minimal 6 karakter.');
        }

        $exists = $this->db->table('tb_users')->where('id', $id)->countAllResults();
        if ($exists === 0) {
            throw new \DomainException('Pengguna tidak ditemukan.', 404);
        }

        return $this->db->table('tb_users')->where('id', $id)->update([
            'pass_login' => md5($pwd),
            'pass_real'  => '',
        ]);
    }

    public function deleteUser($id)
    {
        $id = (int) $id;
        $exists = $this->db->table('tb_users')->where('id', $id)->countAllResults();
        if ($exists === 0) {
            throw new \DomainException('Pengguna tidak ditemukan.', 404);
        }
        $this->db->table('tb_users')->where('id', $id)->delete();
        return $this->db->affectedRows() > 0;
    }

    /* ============================================================
     * USER LEVELS / ROLES (user_level)
     * ============================================================ */

    public function getRoles()
    {
        $roles = $this->db->table('user_level')->orderBy('ID', 'ASC')->get()->getResultArray();
        $countRows = $this->db->query('SELECT kd_userlevel, COUNT(*) AS cnt FROM tb_users GROUP BY kd_userlevel')->getResultArray();
        $userCounts = [];
        foreach ($countRows as $cr) {
            $userCounts[(string) ($cr['kd_userlevel'] ?? '')] = (int) ($cr['cnt'] ?? 0);
        }

        $byLevelName = [];
        foreach ($roles as &$role) {
            $kd = (string) ($role['KD_LEVEL'] ?? $role['ID'] ?? '');
            $role['user_count'] = $userCounts[$kd] ?? 0;
            $lvlUpper = mb_strtolower(trim((string) ($role['LEVEL'] ?? '')));
            if ($lvlUpper !== '' && !isset($byLevelName[$lvlUpper])) {
                $byLevelName[$lvlUpper] = $role;
            }
        }
        unset($role);

        $preferredOrder = [
            ['name' => 'Staf', 'fallback_id' => 10, 'fallback_kd' => 12],
            ['name' => 'Manajer', 'fallback_id' => 12, 'fallback_kd' => 3],
            ['name' => 'Administrator', 'fallback_id' => 13, 'fallback_kd' => 4],
            ['name' => 'Direktur', 'fallback_id' => 14, 'fallback_kd' => 5],
            ['name' => 'GM', 'fallback_id' => 15, 'fallback_kd' => 6],
            ['name' => 'Wakil Direktur Umum dan Keuangan', 'fallback_id' => 16, 'fallback_kd' => 7],
            ['name' => 'Wakil Direktur Pelayanan', 'fallback_id' => 17, 'fallback_kd' => 8],
            ['name' => 'HRD', 'fallback_id' => 18, 'fallback_kd' => 9],
            ['name' => 'Security', 'fallback_id' => 19, 'fallback_kd' => 10],
            ['name' => 'Kepru', 'fallback_id' => 20, 'fallback_kd' => 11],
        ];

        $ordered = [];
        $usedIds = [];

        foreach ($preferredOrder as $pref) {
            $key = mb_strtolower($pref['name']);
            if (isset($byLevelName[$key])) {
                $row = $byLevelName[$key];
                $ordered[] = $row;
                $usedIds[(string) ($row['ID'] ?? '')] = true;
            } else {
                $ordered[] = [
                    'ID'                    => (string) $pref['fallback_id'],
                    'KD_LEVEL'              => (string) $pref['fallback_kd'],
                    'LEVEL'                 => $pref['name'],
                    'BAGIAN'                => '',
                    'SUB_BAGIAN'            => '',
                    'KETERANGAN_BAGIAN'     => '',
                    'KETERANGAN_SUB_BAGIAN' => '',
                    'STATUS_AKTIF'          => '1',
                    'user_count'            => 0,
                ];
                $usedIds[(string) $pref['fallback_id']] = true;
            }
        }

        foreach ($roles as $r) {
            $rid = (string) ($r['ID'] ?? '');
            if (!isset($usedIds[$rid])) {
                $ordered[] = $r;
                $usedIds[$rid] = true;
            }
        }

        return $ordered;
    }

    public function saveRole($data)
    {
        $level = trim((string) ($data['LEVEL'] ?? ''));
        if ($level === '') {
            throw new \InvalidArgumentException('Nama Level Role wajib diisi.');
        }

        $statusAktif = ((string) ($data['STATUS_AKTIF'] ?? '1') === '0') ? '0' : '1';
        $roleData = [
            'LEVEL'                 => mb_substr($level, 0, 100),
            'BAGIAN'                => (string) ($data['BAGIAN'] ?? ''),
            'SUB_BAGIAN'            => (string) ($data['SUB_BAGIAN'] ?? ''),
            'KETERANGAN_BAGIAN'     => (string) ($data['KETERANGAN_BAGIAN'] ?? ''),
            'KETERANGAN_SUB_BAGIAN' => (string) ($data['KETERANGAN_SUB_BAGIAN'] ?? ''),
            'STATUS_AKTIF'          => $statusAktif,
        ];

        $id = !empty($data['ID']) ? (int) $data['ID'] : 0;

        $this->db->transBegin();
        try {
            $dupQuery = $this->db->table('user_level')->where('LOWER(LEVEL)', mb_strtolower($level));
            if ($id > 0) {
                $existing = $this->db->table('user_level')->where('ID', $id)->get()->getRowArray();
                if (!$existing) {
                    throw new \DomainException('Role tidak ditemukan.', 404);
                }
                $dupQuery->where('ID !=', $id);
            }
            if ($dupQuery->countAllResults() > 0) {
                throw new \DomainException('Nama Level Role sudah ada.', 409);
            }

            if ($id > 0) {
                $this->db->table('user_level')->where('ID', $id)->update($roleData);
                $this->db->transCommit();
                return $id;
            }

            $maxKdRow = $this->db->query('SELECT COALESCE(MAX(CAST(KD_LEVEL AS UNSIGNED)), 20) AS max_kd FROM user_level FOR UPDATE')->getRowArray();
            $roleData['KD_LEVEL'] = ((int) ($maxKdRow['max_kd'] ?? 20)) + 1;
            $this->db->table('user_level')->insert($roleData);
            $newId = (int) $this->db->insertID();
            $this->db->transCommit();
            return $newId;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function deleteRole($id)
    {
        $id = (int) $id;
        $this->db->transBegin();
        try {
            $role = $this->db->table('user_level')->where('ID', $id)->get()->getRowArray();
            if (!$role) {
                throw new \DomainException('Role tidak ditemukan.', 404);
            }
            $kd = $role['KD_LEVEL'] ?? $role['ID'];
            $usedCount = $this->db->table('tb_users')->where('kd_userlevel', $kd)->countAllResults();
            if ($usedCount > 0) {
                throw new \DomainException('Role masih digunakan oleh ' . $usedCount . ' pengguna.', 409);
            }

            $targetLevels = array_unique(array_filter([(int) $kd, (int) $id], static fn($v) => $v > 0));
            $this->db->table('user_hak_akses')->whereIn('id_user_level', $targetLevels)->delete();
            $this->db->table('user_level')->where('ID', $id)->delete();
            $this->db->transCommit();
            return true;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /* ============================================================
     * KELOMPOK KERJA / UNIT (kelompok)
     * ============================================================ */

    private const KELOMPOK_EXT_KEY = 'KONFIG_KELOMPOK_EXT';

    public function getKelompok(string $search = ''): array
    {
        $extRows = $this->db->table('map_konfig')
            ->select('f1, nama')
            ->where('bagian', self::KELOMPOK_EXT_KEY)
            ->get()
            ->getResultArray();
        $extMap = [];
        foreach ($extRows as $er) {
            $k = trim((string) ($er['f1'] ?? ''));
            $v = trim((string) ($er['nama'] ?? ''));
            if ($k !== '' && $v !== '') {
                $extMap[$k] = $v;
            }
        }

        $kelompok = $this->db->table('kelompok')
            ->orderBy('CAST(KD_KELOMPOK AS UNSIGNED)', 'ASC', false)
            ->orderBy('KD_KELOMPOK', 'ASC')
            ->get()
            ->getResultArray();

        $searchLower = mb_strtolower(trim($search));
        $result = [];
        foreach ($kelompok as $k) {
            $kd = (string) ($k['KD_KELOMPOK'] ?? '');
            $nama = $extMap[$kd] ?? (string) ($k['KELOMPOK'] ?? '');

            if ($searchLower !== '') {
                if (
                    mb_strpos(mb_strtolower($kd), $searchLower) === false &&
                    mb_strpos(mb_strtolower($nama), $searchLower) === false
                ) {
                    continue;
                }
            }

            $result[] = [
                'KD_KELOMPOK' => $kd,
                'KELOMPOK'    => $nama,
                'id'          => $kd,
                'kode'        => $kd,
                'kelompok'    => $nama,
            ];
        }
        return $result;
    }

    public function saveKelompok($data)
    {
        $namaKelompok = trim((string) ($data['KELOMPOK'] ?? $data['kelompok'] ?? $data['nama_kelompok'] ?? ''));
        $kdKelompok = trim((string) ($data['KD_KELOMPOK'] ?? $data['kd_kelompok'] ?? $data['id'] ?? ''));

        if ($namaKelompok === '') {
            throw new \InvalidArgumentException('Nama Kelompok wajib diisi.');
        }

        $kelData = [
            'KELOMPOK' => mb_substr($namaKelompok, 0, 12)
        ];

        $this->db->transBegin();
        try {
            if ($kdKelompok !== '' && $kdKelompok !== '0') {
                $existingRow = $this->db->table('kelompok')->where('KD_KELOMPOK', $kdKelompok)->get()->getRowArray();
                if (!$existingRow) {
                    throw new \DomainException('Data kelompok tidak ditemukan.', 404);
                }
            }

            $allExisting = $this->getKelompok('');
            $namaLower = mb_strtolower($namaKelompok);
            foreach ($allExisting as $item) {
                if ((string) $item['KD_KELOMPOK'] !== $kdKelompok && mb_strtolower(trim((string) $item['KELOMPOK'])) === $namaLower) {
                    throw new \DomainException('Nama kelompok sudah digunakan.', 409);
                }
            }

            if ($kdKelompok !== '' && $kdKelompok !== '0') {
                $this->db->table('kelompok')->where('KD_KELOMPOK', $kdKelompok)->update($kelData);
                $targetKd = $kdKelompok;
            } else {
                $maxRow = $this->db->query("SELECT COALESCE(MAX(CAST(KD_KELOMPOK AS UNSIGNED)), 0) AS max_kd FROM kelompok FOR UPDATE")->getRowArray();
                $nextKd = ((int) ($maxRow['max_kd'] ?? 0)) + 1;
                $kelData['KD_KELOMPOK'] = $nextKd;
                $this->db->table('kelompok')->insert($kelData);
                $targetKd = (string) $nextKd;
            }

            $existingExt = $this->db->table('map_konfig')
                ->where('bagian', self::KELOMPOK_EXT_KEY)
                ->where('f1', (string) $targetKd)
                ->get()
                ->getRowArray();

            if (mb_strlen($namaKelompok) > 12) {
                if ($existingExt) {
                    $this->db->table('map_konfig')
                        ->where('no', $existingExt['no'])
                        ->update(['nama' => $namaKelompok, 'status' => '1']);
                } else {
                    $maxNoRow = $this->db->query('SELECT COALESCE(MAX(no), 0) AS max_no FROM map_konfig FOR UPDATE')->getRowArray();
                    $nextNo = ((int) ($maxNoRow['max_no'] ?? 0)) + 1;
                    $this->db->table('map_konfig')->insert([
                        'no'     => $nextNo,
                        'bagian' => self::KELOMPOK_EXT_KEY,
                        'nama'   => $namaKelompok,
                        'f1'     => (string) $targetKd,
                        'f2'     => '',
                        'f3'     => '',
                        'f4'     => '',
                        'status' => '1',
                    ]);
                }
            } elseif ($existingExt) {
                $this->db->table('map_konfig')
                    ->where('no', $existingExt['no'])
                    ->delete();
            }

            $this->db->transCommit();
            return $targetKd;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function deleteKelompok($id)
    {
        $id = trim((string) $id);
        if ($id === '') {
            throw new \InvalidArgumentException('Kode Kelompok wajib diisi.');
        }

        $this->db->transBegin();
        try {
            $existing = $this->db->table('kelompok')->where('KD_KELOMPOK', $id)->countAllResults();
            if ($existing === 0) {
                throw new \DomainException('Data kelompok tidak ditemukan.', 404);
            }

            $usedInStandarisasi = $this->db->table('standarisasi')->where('KD_KELOMPOK', $id)->countAllResults();
            if ($usedInStandarisasi > 0) {
                throw new \DomainException('Kelompok masih digunakan pada ' . $usedInStandarisasi . ' data standarisasi.', 409);
            }

            $this->db->table('map_konfig')
                ->where('bagian', self::KELOMPOK_EXT_KEY)
                ->where('f1', $id)
                ->delete();
            $this->db->table('kelompok')->where('KD_KELOMPOK', $id)->delete();
            $this->db->transCommit();
            return true;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /* ============================================================
     * HAK AKSES MATRIX (tb_menu & user_hak_akses)
     * ============================================================ */

    private function resolveHakAksesUserLevelId($idUserLevel): int
    {
        $id = (int) $idUserLevel;
        if ($id <= 0) {
            throw new \InvalidArgumentException('ID User Level tidak valid.');
        }

        // Check if this ID directly has rows in user_hak_akses
        $count = $this->db->table('user_hak_akses')->where('id_user_level', $id)->countAllResults();
        if ($count > 0) {
            return $id;
        }

        // In user_level, Staf has ID=21 (KD_LEVEL=12), whereas legacy user_hak_akses stores Staf under id_user_level=10
        $role = $this->db->table('user_level')->where('ID', $id)->get()->getRowArray();
        if (!$role) {
            $role = $this->db->table('user_level')->where('KD_LEVEL', $id)->get()->getRowArray();
            if ($role) {
                $roleId = (int) ($role['ID'] ?? 0);
                if ($roleId > 0 && $this->db->table('user_hak_akses')->where('id_user_level', $roleId)->countAllResults() > 0) {
                    return $roleId;
                }
            }
        }

        if (!$role) {
            throw new \DomainException('Level user tidak ditemukan.', 404);
        }

        $lvlName = mb_strtolower(trim((string) ($role['LEVEL'] ?? '')));
        if ($lvlName === 'staf' || $lvlName === 'staff') {
            if ($this->db->table('user_hak_akses')->where('id_user_level', 10)->countAllResults() > 0) {
                return 10;
            }
        }
        if ($lvlName === 'manajer' || $lvlName === 'manager') {
            if ($this->db->table('user_hak_akses')->where('id_user_level', 12)->countAllResults() > 0) {
                return 12;
            }
        }

        return $id;
    }

    public function getHakAksesMatrix($idUserLevel)
    {
        $resolvedLevelId = $this->resolveHakAksesUserLevelId($idUserLevel);

        $rows = $this->db->query("
            SELECT m.id_menu, m.parent_id, m.menu, m.menu_order, m.icon, m.active_controller, m.link_controller,
                   p.id_menu AS p_id_menu,
                   p.menu AS parent_menu,
                   SUBSTRING_INDEX(TRIM(p.menu), ' ', 1) AS group_name,
                   p.menu_order AS parent_order,
                   COALESCE(MAX(h.flag_view), 0) AS flag_view,
                   COALESCE(MAX(h.flag_add), 0) AS flag_add,
                   COALESCE(MAX(h.flag_edit), 0) AS flag_edit,
                   COALESCE(MAX(h.flag_delete), 0) AS flag_delete
            FROM tb_menu m
            INNER JOIN tb_menu p ON m.parent_id = p.id_menu
            LEFT JOIN user_hak_akses h ON m.id_menu = h.id_menu AND h.id_user_level = ?
            WHERE m.parent_id != 0
            GROUP BY m.id_menu, m.parent_id, m.menu, m.menu_order, m.icon, m.active_controller, m.link_controller, p.id_menu, p.menu, p.menu_order
            ORDER BY p.menu_order ASC, m.menu_order ASC, p.id_menu DESC, m.id_menu ASC
        ", [$resolvedLevelId])->getResultArray();

        $groupsMap = [];
        $items = [];

        foreach ($rows as $index => $r) {
            $gName = (string) ($r['group_name'] ?? 'Lainnya');
            $item = [
                'id_menu'           => (int) $r['id_menu'],
                'parent_id'         => (int) $r['parent_id'],
                'menu'              => (string) $r['menu'],
                'menu_order'        => (int) $r['menu_order'],
                'parent_menu'       => (string) $r['parent_menu'],
                'group_name'        => $gName,
                'parent_order'      => (int) $r['parent_order'],
                'global_order'      => $index,
                'icon'              => (string) ($r['icon'] ?? ''),
                'active_controller' => (string) ($r['active_controller'] ?? ''),
                'link_controller'   => (string) ($r['link_controller'] ?? ''),
                'flag_view'         => (int) $r['flag_view'],
                'flag_add'          => (int) $r['flag_add'],
                'flag_edit'         => (int) $r['flag_edit'],
                'flag_delete'       => (int) $r['flag_delete'],
            ];

            $items[] = $item;
        }

        $canonicalGroupOrder = [
            'Dasar', 'Master', 'Laporan', 'Pegawai', 'Ijin', 'Cuti',
            'eAbsensi', 'Perubahan', 'Lembur', 'eKinerja', 'Absensi',
            'Dinas', 'Konfigurasi', 'Tes', 'Gaji', 'Payroll',
        ];
        foreach ($canonicalGroupOrder as $cg) {
            $groupsMap[$cg] = [
                'group_name'  => $cg,
                'parent_id'   => 0,
                'parent_menu' => $cg,
                'icon'        => '',
                'children'    => [],
            ];
        }

        foreach ($items as $item) {
            $gName = $item['group_name'];
            if (!isset($groupsMap[$gName])) {
                $groupsMap[$gName] = [
                    'group_name'  => $gName,
                    'parent_id'   => $item['parent_id'],
                    'parent_menu' => $gName,
                    'icon'        => $item['icon'],
                    'children'    => [],
                ];
            }
            if ($groupsMap[$gName]['parent_id'] === 0) {
                $groupsMap[$gName]['parent_id'] = $item['parent_id'];
                $groupsMap[$gName]['icon'] = $item['icon'];
            }
            $groupsMap[$gName]['children'][] = $item;
        }

        $groups = array_values(array_filter($groupsMap, static fn($g) => !empty($g['children'])));
        foreach ($groups as &$g) {
            $total = count($g['children']);
            $checked = 0;
            foreach ($g['children'] as $c) {
                if ((int) $c['flag_view'] === 1) {
                    $checked++;
                }
            }
            $g['total_count'] = $total;
            $g['checked_count'] = $checked;
            $g['parent_view'] = ($total > 0 && $checked === $total) ? 1 : 0;
            $g['state'] = $checked === 0 ? 'unchecked' : ($checked === $total ? 'checked' : 'indeterminate');
        }
        unset($g);

        return [
            'id_user_level'          => (int) $idUserLevel,
            'resolved_id_user_level' => $resolvedLevelId,
            'groups'                 => $groups,
            'items'                  => $items,
        ];
    }

    private function syncParentHakAksesView(int $lvlId, int $parentId): void
    {
        if ($lvlId <= 0 || $parentId <= 0) {
            return;
        }
        $row = $this->db->query("
            SELECT COUNT(*) AS cnt
            FROM tb_menu m
            INNER JOIN user_hak_akses h ON m.id_menu = h.id_menu AND h.id_user_level = ?
            WHERE m.parent_id = ? AND h.flag_view = 1
        ", [$lvlId, $parentId])->getRowArray();
        $parentView = ((int) ($row['cnt'] ?? 0)) > 0 ? 1 : 0;

        $pRow = $this->db->table('user_hak_akses')
            ->where('id_user_level', $lvlId)
            ->where('id_menu', $parentId)
            ->get()->getRowArray();
        if ($pRow) {
            $this->db->table('user_hak_akses')
                ->where('id_user_level', $lvlId)
                ->where('id_menu', $parentId)
                ->update(['flag_view' => $parentView]);
        } elseif ($parentView === 1) {
            $this->db->table('user_hak_akses')->insert([
                'id_user_level' => $lvlId,
                'id_menu'       => $parentId,
                'flag_view'     => 1,
                'flag_add'      => 0,
                'flag_edit'     => 0,
                'flag_delete'   => 0,
            ]);
        }
    }

    public function saveHakAksesSingle($idUserLevel, $idMenu, $field, $value)
    {
        $validFields = ['flag_view', 'flag_add', 'flag_edit', 'flag_delete'];
        if (!in_array($field, $validFields, true)) {
            throw new \InvalidArgumentException('Field hak akses tidak valid.');
        }

        $idMenu = (int) $idMenu;
        if ($idMenu <= 0) {
            throw new \InvalidArgumentException('ID Menu tidak valid.');
        }

        $resolvedLevelId = $this->resolveHakAksesUserLevelId($idUserLevel);
        $targetLevels = array_unique(array_filter([(int) $idUserLevel, $resolvedLevelId], static fn($v) => $v > 0));
        $val = $value ? 1 : 0;

        $menu = $this->db->table('tb_menu')->where('id_menu', $idMenu)->get()->getRowArray();
        if (!$menu) {
            throw new \DomainException('Menu tidak ditemukan.', 404);
        }

        $this->db->transBegin();
        try {
            foreach ($targetLevels as $lvlId) {
                $row = $this->db->table('user_hak_akses')
                    ->where('id_user_level', $lvlId)
                    ->where('id_menu', $idMenu)
                    ->get()->getRowArray();

                if ($row) {
                    $this->db->table('user_hak_akses')
                        ->where('id_user_level', $lvlId)
                        ->where('id_menu', $idMenu)
                        ->update([$field => $val]);
                } else {
                    $insertData = [
                        'id_user_level' => $lvlId,
                        'id_menu'       => $idMenu,
                        'flag_view'     => 0,
                        'flag_add'      => 0,
                        'flag_edit'     => 0,
                        'flag_delete'   => 0,
                    ];
                    $insertData[$field] = $val;
                    $this->db->table('user_hak_akses')->insert($insertData);
                }

                if ($field === 'flag_view' && !empty($menu['parent_id'])) {
                    $this->syncParentHakAksesView((int) $lvlId, (int) $menu['parent_id']);
                }
            }

            $this->db->transCommit();
            return true;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function saveHakAksesBatch($idUserLevel, $items): int
    {
        if (!is_array($items) || count($items) > 500) {
            throw new \InvalidArgumentException('Data batch hak akses tidak valid (maksimal 500 item).');
        }

        $resolvedLevelId = $this->resolveHakAksesUserLevelId($idUserLevel);
        $targetLevels = array_unique(array_filter([(int) $idUserLevel, $resolvedLevelId], static fn($v) => $v > 0));

        $menuIds = [];
        foreach ($items as $item) {
            $idMenu = (int) ($item['id_menu'] ?? 0);
            if ($idMenu > 0) {
                $menuIds[$idMenu] = $idMenu;
            }
        }
        $menuById = [];
        if (!empty($menuIds)) {
            $menuRows = $this->db->table('tb_menu')->whereIn('id_menu', array_values($menuIds))->get()->getResultArray();
            foreach ($menuRows as $mr) {
                $menuById[(int) $mr['id_menu']] = $mr;
            }
        }

        $this->db->transBegin();
        try {
            $savedCount = 0;
            $parentIds = [];
            foreach ($items as $item) {
                $idMenu = (int) ($item['id_menu'] ?? 0);
                if ($idMenu <= 0 || !isset($menuById[$idMenu])) {
                    throw new \InvalidArgumentException('Item batch mengandung ID Menu yang tidak valid: ' . $idMenu);
                }

                $flagView = !empty($item['flag_view']) ? 1 : 0;
                $flagAdd = isset($item['flag_add']) ? (!empty($item['flag_add']) ? 1 : 0) : $flagView;
                $flagEdit = isset($item['flag_edit']) ? (!empty($item['flag_edit']) ? 1 : 0) : $flagView;
                $flagDelete = isset($item['flag_delete']) ? (!empty($item['flag_delete']) ? 1 : 0) : $flagView;

                $menu = $menuById[$idMenu];
                if (!empty($menu['parent_id'])) {
                    $parentIds[(int) $menu['parent_id']] = true;
                }

                foreach ($targetLevels as $lvlId) {
                    $row = $this->db->table('user_hak_akses')
                        ->where('id_user_level', $lvlId)
                        ->where('id_menu', $idMenu)
                        ->get()->getRowArray();

                    if ($row) {
                        $this->db->table('user_hak_akses')
                            ->where('id_user_level', $lvlId)
                            ->where('id_menu', $idMenu)
                            ->update([
                                'flag_view'   => $flagView,
                                'flag_add'    => $flagAdd,
                                'flag_edit'   => $flagEdit,
                                'flag_delete' => $flagDelete,
                            ]);
                    } else {
                        $this->db->table('user_hak_akses')->insert([
                            'id_user_level' => $lvlId,
                            'id_menu'       => $idMenu,
                            'flag_view'     => $flagView,
                            'flag_add'      => $flagAdd,
                            'flag_edit'     => $flagEdit,
                            'flag_delete'   => $flagDelete,
                        ]);
                    }
                }
                $savedCount++;
            }

            foreach ($targetLevels as $lvlId) {
                foreach (array_keys($parentIds) as $parentId) {
                    $this->syncParentHakAksesView((int) $lvlId, (int) $parentId);
                }
            }

            $this->db->transCommit();
            return $savedCount;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /* ============================================================
     * STANDARISASI JAM KERJA & SHIFT (standarisasi)
     * ============================================================ */

    private const STANDARISASI_EXT_KEY = 'KONFIG_STANDARISASI_EXT';

    private function normalizeTimeValue(?string $raw, bool $strict = false): string
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return '00:00:00';
        }
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $val, $m)) {
            $h = (int) $m[1];
            $i = (int) $m[2];
            if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59) {
                return sprintf('%02d:%02d:00', $h, $i);
            }
            if ($strict) {
                throw new \InvalidArgumentException('Format jam tidak valid (00:00 - 23:59).');
            }
            return '00:00:00';
        }
        if (preg_match('/^(\d{1,2}):(\d{2}):(\d{2})$/', $val, $m)) {
            $h = (int) $m[1];
            $i = (int) $m[2];
            $s = (int) $m[3];
            if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59 && $s >= 0 && $s <= 59) {
                return sprintf('%02d:%02d:%02d', $h, $i, $s);
            }
            if ($strict) {
                throw new \InvalidArgumentException('Format jam tidak valid (00:00:00 - 23:59:59).');
            }
            return '00:00:00';
        }
        if ($strict) {
            throw new \InvalidArgumentException('Format jam tidak valid.');
        }
        return '00:00:00';
    }

    public function getStandarisasi(string $search = ''): array
    {
        $extRows = $this->db->table('map_konfig')
            ->select('f1, nama')
            ->where('bagian', self::STANDARISASI_EXT_KEY)
            ->get()
            ->getResultArray();
        $extInisialMap = [];
        foreach ($extRows as $er) {
            $k = trim((string) ($er['f1'] ?? ''));
            $v = trim((string) ($er['nama'] ?? ''));
            if ($k !== '' && $v !== '') {
                $extInisialMap[$k] = $v;
            }
        }

        $rows = $this->db->table('standarisasi s')
            ->select('s.*, k.KELOMPOK as nama_kelompok')
            ->join('kelompok k', 's.KD_KELOMPOK = k.KD_KELOMPOK', 'left')
            ->orderBy('CAST(s.KD_STANDARISASI AS UNSIGNED)', 'ASC', false)
            ->orderBy('s.KD_STANDARISASI', 'ASC')
            ->get()
            ->getResultArray();

        $searchLower = mb_strtolower(trim($search));
        $result = [];

        foreach ($rows as $r) {
            $kd = (string) ($r['KD_STANDARISASI'] ?? '');
            $nama = (string) ($r['STANDARISASI'] ?? '');
            $inisial = $extInisialMap[$kd] ?? (string) ($r['PENDEK'] ?? '');
            $jamMasuk = $this->normalizeTimeValue((string) ($r['JAM_MASUK'] ?? '00:00:00'));
            $jamPulang = $this->normalizeTimeValue((string) ($r['JAM_PULANG'] ?? '00:00:00'));

            $tolMenit = (int) ($r['TOLERANSI_MENIT'] ?? 0);
            if ($tolMenit === 0 && !empty($r['TOLERANSI']) && $r['TOLERANSI'] !== '00:00:00') {
                $parts = explode(':', (string) $r['TOLERANSI']);
                if (count($parts) >= 2) {
                    $tolMenit = ((int) $parts[0] * 60) + (int) $parts[1];
                }
            }

            if ($searchLower !== '') {
                if (
                    mb_strpos(mb_strtolower($kd), $searchLower) === false &&
                    mb_strpos(mb_strtolower($nama), $searchLower) === false &&
                    mb_strpos(mb_strtolower($inisial), $searchLower) === false
                ) {
                    continue;
                }
            }

            $r['PENDEK'] = $inisial;
            $r['JAM_MASUK'] = $jamMasuk;
            $r['JAM_PULANG'] = $jamPulang;
            $r['TOLERANSI_MENIT'] = $tolMenit;
            $r['id'] = $kd;
            $r['kode'] = $kd;
            $r['id_standarisasi'] = $kd;
            $r['standarisasi'] = $nama;
            $r['nama_standarisasi'] = $nama;
            $r['inisial'] = $inisial;
            $r['jam_masuk'] = $jamMasuk;
            $r['jam_mulai'] = $jamMasuk;
            $r['jam_pulang'] = $jamPulang;
            $r['jam_selesai'] = $jamPulang;
            $r['toleransi_menit'] = $tolMenit;
            $r['toleransi_label'] = $tolMenit . ' Menit';
            $r['kd_kelompok'] = (string) ($r['KD_KELOMPOK'] ?? '0');
            $r['is_active'] = 1;

            $result[] = $r;
        }

        return $result;
    }

    public function saveStandarisasi($data)
    {
        $nama = trim((string) ($data['STANDARISASI'] ?? $data['standarisasi'] ?? $data['nama_standarisasi'] ?? ''));
        if ($nama === '') {
            throw new \InvalidArgumentException('Standarisasi wajib diisi.');
        }

        $inisial = trim((string) ($data['PENDEK'] ?? $data['pendek'] ?? $data['INISIAL'] ?? $data['inisial'] ?? ''));
        if ($inisial === '') {
            $inisial = $nama;
        }

        $jamMasuk = $this->normalizeTimeValue((string) ($data['JAM_MASUK'] ?? $data['jam_masuk'] ?? $data['jam_mulai'] ?? '00:00:00'), true);
        $jamPulang = $this->normalizeTimeValue((string) ($data['JAM_PULANG'] ?? $data['jam_pulang'] ?? $data['jam_selesai'] ?? '00:00:00'), true);

        $tolRaw = trim((string) ($data['TOLERANSI_MENIT'] ?? $data['toleransi_menit'] ?? $data['TOLERANSI'] ?? $data['toleransi'] ?? '0'));
        if ($tolRaw === '') {
            $tolMenit = 0;
        } elseif (!preg_match('/^\d+$/', $tolRaw)) {
            throw new \InvalidArgumentException('Toleransi harus berupa angka bulat non-negatif.');
        } else {
            $tolMenit = (int) $tolRaw;
        }
        if ($tolMenit < 0 || $tolMenit > 1440) {
            throw new \InvalidArgumentException('Toleransi harus antara 0 sampai 1440 menit.');
        }
        $tolTime = sprintf('%02d:%02d:00', intdiv($tolMenit, 60), $tolMenit % 60);

        $kdKelompokRaw = trim((string) ($data['KD_KELOMPOK'] ?? $data['kd_kelompok'] ?? '0'));
        if ($kdKelompokRaw !== '' && !is_numeric($kdKelompokRaw)) {
            throw new \InvalidArgumentException('Kode kelompok tidak valid.');
        }
        $kdKelompok = (int) $kdKelompokRaw;

        $id = trim((string) ($data['KD_STANDARISASI'] ?? $data['kd_standarisasi'] ?? $data['id_standarisasi'] ?? $data['id'] ?? ''));

        $this->db->transBegin();
        try {
            $existingRow = null;
            if ($id !== '' && $id !== '0') {
                $existingRow = $this->db->table('standarisasi')->where('KD_STANDARISASI', $id)->get()->getRowArray();
                if (!$existingRow) {
                    throw new \DomainException('Data standarisasi tidak ditemukan.', 404);
                }
            }

            $stanData = [
                'STANDARISASI'     => mb_substr($nama, 0, 100),
                'KD_KELOMPOK'      => $kdKelompok,
                'JAM_MASUK'        => $jamMasuk,
                'JAM_PULANG'       => $jamPulang,
                'TOLERANSI'        => $tolTime,
                'PENDEK'           => mb_substr($inisial, 0, 20),
                'TOTAL_JAM'        => array_key_exists('TOTAL_JAM', $data) ? $data['TOTAL_JAM'] : ($existingRow['TOTAL_JAM'] ?? null),
                'STATUS_LIBUR'     => array_key_exists('STATUS_LIBUR', $data) ? (int) $data['STATUS_LIBUR'] : (int) ($existingRow['STATUS_LIBUR'] ?? 0),
                'TOLERANSI_MENIT'  => $tolMenit,
                'TOLERANSI_MASUK'  => array_key_exists('TOLERANSI_MASUK', $data) ? (int) $data['TOLERANSI_MASUK'] : (int) ($existingRow['TOLERANSI_MASUK'] ?? 1000000000),
                'TOLERANSI_PULANG' => array_key_exists('TOLERANSI_PULANG', $data) ? (int) $data['TOLERANSI_PULANG'] : (int) ($existingRow['TOLERANSI_PULANG'] ?? 1000000000),
            ];

            if ($existingRow) {
                $this->db->table('standarisasi')->where('KD_STANDARISASI', $id)->update($stanData);
                $targetKd = $id;
            } else {
                $maxRow = $this->db->query("SELECT COALESCE(MAX(CAST(KD_STANDARISASI AS UNSIGNED)), 0) AS max_kd FROM standarisasi FOR UPDATE")->getRowArray();
                $nextKd = ((int) ($maxRow['max_kd'] ?? 0)) + 1;
                $stanData['KD_STANDARISASI'] = $nextKd;
                $this->db->table('standarisasi')->insert($stanData);
                $targetKd = (string) $nextKd;
            }

            $existingExt = $this->db->table('map_konfig')
                ->where('bagian', self::STANDARISASI_EXT_KEY)
                ->where('f1', (string) $targetKd)
                ->get()
                ->getRowArray();

            if (mb_strlen($inisial) > 20) {
                if ($existingExt) {
                    $this->db->table('map_konfig')
                        ->where('no', $existingExt['no'])
                        ->update(['nama' => $inisial, 'status' => '1']);
                } else {
                    $maxNoRow = $this->db->query('SELECT COALESCE(MAX(no), 0) AS max_no FROM map_konfig FOR UPDATE')->getRowArray();
                    $nextNo = ((int) ($maxNoRow['max_no'] ?? 0)) + 1;
                    $this->db->table('map_konfig')->insert([
                        'no'     => $nextNo,
                        'bagian' => self::STANDARISASI_EXT_KEY,
                        'nama'   => $inisial,
                        'f1'     => (string) $targetKd,
                        'f2'     => '',
                        'f3'     => '',
                        'f4'     => '',
                        'status' => '1',
                    ]);
                }
            } elseif ($existingExt) {
                $this->db->table('map_konfig')
                    ->where('no', $existingExt['no'])
                    ->delete();
            }

            $this->db->transCommit();
            return $targetKd;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function deleteStandarisasi($id)
    {
        $id = trim((string) $id);
        if ($id === '') {
            throw new \InvalidArgumentException('Kode Standarisasi wajib diisi.');
        }

        $this->db->transBegin();
        try {
            $exists = $this->db->table('standarisasi')->where('KD_STANDARISASI', $id)->countAllResults();
            if ($exists === 0) {
                throw new \DomainException('Data standarisasi tidak ditemukan.', 404);
            }

            $usedAdmin = $this->db->table('jadwal_administrasi')->where('KD_STANDARISASI', $id)->countAllResults();
            $usedTarget = $this->db->table('target')->where('KD_STANDARISASI', $id)->countAllResults();
            if ($usedAdmin > 0 || $usedTarget > 0) {
                throw new \DomainException('Standarisasi masih digunakan pada jadwal administrasi atau target jam kerja.', 409);
            }

            $this->db->table('map_konfig')
                ->where('bagian', self::STANDARISASI_EXT_KEY)
                ->where('f1', $id)
                ->delete();
            $this->db->table('standarisasi')->where('KD_STANDARISASI', $id)->delete();
            $this->db->transCommit();
            return true;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /* ============================================================
     * JADWAL ADMINISTRASI / STANDARISASI ADMINISTRASI (jadwal_administrasi)
     * ============================================================ */

    private const JADWAL_ADMIN_EXT_KEY = 'KONFIG_JADWAL_ADMIN_EXT';

    public function getJadwalAdministrasi(string $search = ''): array
    {
        $extRows = $this->db->table('map_konfig')
            ->select('f1, nama')
            ->where('bagian', self::JADWAL_ADMIN_EXT_KEY)
            ->get()
            ->getResultArray();
        $extHariMap = [];
        foreach ($extRows as $er) {
            $k = trim((string) ($er['f1'] ?? ''));
            $v = trim((string) ($er['nama'] ?? ''));
            if ($k !== '' && $v !== '') {
                $extHariMap[$k] = $v;
            }
        }

        $rows = $this->db->table('jadwal_administrasi j')
            ->select('j.*, s.STANDARISASI as nama_standarisasi')
            ->join('standarisasi s', 'j.KD_STANDARISASI = s.KD_STANDARISASI', 'left')
            ->orderBy('j.ID', 'ASC')
            ->get()
            ->getResultArray();

        $searchLower = mb_strtolower(trim($search));
        $result = [];

        foreach ($rows as $r) {
            $id = (string) ($r['ID'] ?? '');
            $hari = $extHariMap[$id] ?? (string) ($r['HARI'] ?? '');
            $jamMasuk = $this->normalizeTimeValue((string) ($r['JAM_MASUK'] ?? '00:00:00'));
            $jamPulang = $this->normalizeTimeValue((string) ($r['JAM_PULANG'] ?? '00:00:00'));
            $namaStandarisasi = trim((string) ($r['nama_standarisasi'] ?? ''));
            if ($namaStandarisasi === '') {
                $namaStandarisasi = (string) ($r['KD_STANDARISASI'] ?? '-');
            }

            if ($searchLower !== '') {
                if (
                    mb_strpos(mb_strtolower($namaStandarisasi), $searchLower) === false &&
                    mb_strpos(mb_strtolower($hari), $searchLower) === false
                ) {
                    continue;
                }
            }

            $r['HARI'] = $hari;
            $r['JAM_MASUK'] = $jamMasuk;
            $r['JAM_PULANG'] = $jamPulang;
            $r['id'] = (int) $id;
            $r['hari'] = $hari;
            $r['jam_masuk'] = $jamMasuk;
            $r['jam_pulang'] = $jamPulang;
            $r['kd_standarisasi'] = (string) ($r['KD_STANDARISASI'] ?? '0');
            $r['nama_standarisasi'] = $namaStandarisasi;
            $r['standarisasi'] = $namaStandarisasi;
            $result[] = $r;
        }

        return $result;
    }

    public function saveJadwalAdministrasi($data)
    {
        $hari = trim((string) ($data['HARI'] ?? $data['hari'] ?? ''));
        if ($hari === '') {
            throw new \InvalidArgumentException('Hari wajib diisi.');
        }

        $jamMasuk = $this->normalizeTimeValue((string) ($data['JAM_MASUK'] ?? $data['jam_masuk'] ?? '00:00:00'), true);
        $jamPulang = $this->normalizeTimeValue((string) ($data['JAM_PULANG'] ?? $data['jam_pulang'] ?? '00:00:00'), true);
        $kdStandarisasiRaw = trim((string) ($data['KD_STANDARISASI'] ?? $data['kd_standarisasi'] ?? $data['shift'] ?? '0'));
        if ($kdStandarisasiRaw === '' || !is_numeric($kdStandarisasiRaw) || (int) $kdStandarisasiRaw <= 0) {
            throw new \InvalidArgumentException('Shift standarisasi wajib dipilih.');
        }
        $kdStandarisasi = (int) $kdStandarisasiRaw;

        $jadwalData = [
            'HARI'            => mb_substr($hari, 0, 15),
            'JAM_MASUK'       => $jamMasuk,
            'JAM_PULANG'      => $jamPulang,
            'KD_STANDARISASI' => $kdStandarisasi,
        ];

        $id = (int) ($data['ID'] ?? $data['id'] ?? 0);

        $this->db->transBegin();
        try {
            $shiftExists = $this->db->table('standarisasi')->where('KD_STANDARISASI', $kdStandarisasi)->countAllResults();
            if ($shiftExists === 0) {
                throw new \InvalidArgumentException('Shift standarisasi tidak ditemukan.');
            }

            if ($id > 0) {
                $existingRow = $this->db->table('jadwal_administrasi')->where('ID', $id)->get()->getRowArray();
                if (!$existingRow) {
                    throw new \DomainException('Data standarisasi administrasi tidak ditemukan.', 404);
                }
                $this->db->table('jadwal_administrasi')->where('ID', $id)->update($jadwalData);
                $targetId = $id;
            } else {
                $this->db->table('jadwal_administrasi')->insert($jadwalData);
                $targetId = (int) $this->db->insertID();
                if ($targetId <= 0) {
                    $maxRow = $this->db->query('SELECT COALESCE(MAX(ID), 1) AS max_id FROM jadwal_administrasi FOR UPDATE')->getRowArray();
                    $targetId = (int) ($maxRow['max_id'] ?? 1);
                }
            }

            $existingExt = $this->db->table('map_konfig')
                ->where('bagian', self::JADWAL_ADMIN_EXT_KEY)
                ->where('f1', (string) $targetId)
                ->get()
                ->getRowArray();

            if (mb_strlen($hari) > 15) {
                if ($existingExt) {
                    $this->db->table('map_konfig')
                        ->where('no', $existingExt['no'])
                        ->update(['nama' => $hari, 'status' => '1']);
                } else {
                    $maxNoRow = $this->db->query('SELECT COALESCE(MAX(no), 0) AS max_no FROM map_konfig FOR UPDATE')->getRowArray();
                    $nextNo = ((int) ($maxNoRow['max_no'] ?? 0)) + 1;
                    $this->db->table('map_konfig')->insert([
                        'no'     => $nextNo,
                        'bagian' => self::JADWAL_ADMIN_EXT_KEY,
                        'nama'   => $hari,
                        'f1'     => (string) $targetId,
                        'f2'     => '',
                        'f3'     => '',
                        'f4'     => '',
                        'status' => '1',
                    ]);
                }
            } elseif ($existingExt) {
                $this->db->table('map_konfig')
                    ->where('no', $existingExt['no'])
                    ->delete();
            }

            $this->db->transCommit();
            return $targetId;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function deleteJadwalAdministrasi($id)
    {
        $id = (int) $id;
        if ($id <= 0) {
            throw new \InvalidArgumentException('ID Standarisasi Administrasi wajib diisi.');
        }

        $this->db->transBegin();
        try {
            $exists = $this->db->table('jadwal_administrasi')->where('ID', $id)->countAllResults();
            if ($exists === 0) {
                throw new \DomainException('Data standarisasi administrasi tidak ditemukan.', 404);
            }
            $this->db->table('map_konfig')
                ->where('bagian', self::JADWAL_ADMIN_EXT_KEY)
                ->where('f1', (string) $id)
                ->delete();
            $this->db->table('jadwal_administrasi')->where('ID', $id)->delete();
            $this->db->transCommit();
            return true;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /* ============================================================
     * TARGET JAM KERJA SKP (target)
     * ============================================================ */

    public function getTarget()
    {
        return $this->db->table('target t')
            ->select('t.*, s.STANDARISASI as nama_standarisasi, s.JAM_MASUK, s.JAM_PULANG, s.PENDEK')
            ->join('standarisasi s', 't.KD_STANDARISASI = s.KD_STANDARISASI', 'left')
            ->orderBy('t.KD_TARGET', 'ASC')
            ->get()->getResultArray();
    }

    public function saveTarget($data)
    {
        $kdStandarisasi = (int) ($data['KD_STANDARISASI'] ?? 0);
        if ($kdStandarisasi <= 0) {
            throw new \InvalidArgumentException('Shift standarisasi tidak valid.');
        }
        $targetRaw = $data['TARGET'] ?? null;
        if ($targetRaw === null || trim((string) $targetRaw) === '' || !is_numeric($targetRaw) || (float) $targetRaw < 0) {
            throw new \InvalidArgumentException('Target jam kerja harus berupa angka >= 0.');
        }

        $shiftExists = $this->db->table('standarisasi')->where('KD_STANDARISASI', $kdStandarisasi)->countAllResults();
        if ($shiftExists === 0) {
            throw new \InvalidArgumentException('Shift standarisasi tidak ditemukan.');
        }

        $targetData = [
            'KD_STANDARISASI' => $kdStandarisasi,
            'TARGET'          => $targetRaw,
        ];

        $kdTarget = !empty($data['KD_TARGET']) ? (int) $data['KD_TARGET'] : 0;
        if ($kdTarget > 0) {
            $exists = $this->db->table('target')->where('KD_TARGET', $kdTarget)->countAllResults();
            if ($exists === 0) {
                throw new \DomainException('Data target tidak ditemukan.', 404);
            }
            $this->db->table('target')->where('KD_TARGET', $kdTarget)->update($targetData);
            return $kdTarget;
        }

        $this->db->table('target')->insert($targetData);
        return (int) $this->db->insertID();
    }

    public function deleteTarget($id)
    {
        $id = (int) $id;
        $exists = $this->db->table('target')->where('KD_TARGET', $id)->countAllResults();
        if ($exists === 0) {
            throw new \DomainException('Data target tidak ditemukan.', 404);
        }
        $this->db->table('target')->where('KD_TARGET', $id)->delete();
        return $this->db->affectedRows() > 0;
    }

    /* ============================================================
     * SETTING & PEJABAT RS (setting)
     * ============================================================ */

    public function getSettings()
    {
        return $this->db->table('setting')->orderBy('id', 'ASC')->get()->getResultArray();
    }

    public function saveSetting($data)
    {
        $id = !empty($data['id']) ? (int) $data['id'] : 0;
        $komponen = trim((string) ($data['komponen'] ?? ''));
        if ($id <= 0 && $komponen === '') {
            throw new \InvalidArgumentException('ID atau komponen setting wajib diisi.');
        }

        $builder = $this->db->table('setting');
        $existing = $id > 0
            ? $builder->where('id', $id)->get()->getRowArray()
            : $builder->where('komponen', $komponen)->get()->getRowArray();

        if (!$existing) {
            throw new \DomainException('Data setting tidak ditemukan.', 404);
        }

        $updateData = [
            'setting'   => array_key_exists('setting', $data) ? $data['setting'] : ($existing['setting'] ?? ''),
            'setting2'  => array_key_exists('setting2', $data) ? $data['setting2'] : ($existing['setting2'] ?? ''),
            'parameter' => array_key_exists('parameter', $data) ? $data['parameter'] : ($existing['parameter'] ?? ''),
            'aktif'     => array_key_exists('aktif', $data) ? ((int) $data['aktif'] ? 1 : 0) : (int) ($existing['aktif'] ?? 1),
        ];

        return $this->db->table('setting')->where('id', (int) $existing['id'])->update($updateData);
    }

    /* ============================================================
     * APPROVAL ROUTE (ekinerja_route_approval & tb_approval_config)
     * ============================================================ */

    public function getApprovalRoutes($search = '', $page = 1, $perPage = 10)
    {
        $builder = $this->db->table('ekinerja_route_approval r')
            ->select('r.id_route, r.nip, r.nip_atasan, r.level_atasan, p1.NAMA as nama_pegawai, p2.NAMA as nama_atasan')
            ->join('pegawai p1', 'r.nip = p1.NIP', 'left')
            ->join('pegawai p2', 'r.nip_atasan = p2.NIP', 'left');

        $search = trim((string) $search);
        if ($search !== '') {
            $builder->groupStart()
                ->like('p1.NAMA', $search)
                ->orLike('p2.NAMA', $search)
                ->orLike('r.nip', $search)
                ->orLike('r.nip_atasan', $search)
                ->groupEnd();
        }

        $totalBuilder = clone $builder;
        $total = $totalBuilder->countAllResults();

        $page = max(1, (int) $page);
        $perPage = max(1, (int) $perPage);
        $offset = ($page - 1) * $perPage;
        $routes = $builder->orderBy('r.id_route', 'DESC')->limit($perPage, $offset)->get()->getResultArray();

        return [
            'routes' => $routes,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage
        ];
    }

    public function saveApprovalRoute($data)
    {
        $nip = trim((string) ($data['nip'] ?? ''));
        $nipAtasan = trim((string) ($data['nip_atasan'] ?? ''));
        if ($nip === '' || $nipAtasan === '') {
            throw new \InvalidArgumentException('Pegawai dan Atasan wajib dipilih.');
        }
        if ($nip === $nipAtasan) {
            throw new \InvalidArgumentException('Pegawai dan Atasan tidak boleh sama.');
        }

        $levelRaw = $data['level_atasan'] ?? 1;
        $levelAtasan = filter_var($levelRaw, FILTER_VALIDATE_INT);
        if ($levelAtasan === false || $levelAtasan < 1 || $levelAtasan > 10) {
            throw new \InvalidArgumentException('Level atasan harus bernilai 1 sampai 10.');
        }

        $routeData = [
            'nip'          => $nip,
            'nip_atasan'   => $nipAtasan,
            'level_atasan' => $levelAtasan,
        ];

        $idRoute = !empty($data['id_route']) ? (int) $data['id_route'] : 0;

        $this->db->transBegin();
        try {
            $pegExists = $this->db->table('pegawai')->where('NIP', $nip)->countAllResults();
            $atasanExists = $this->db->table('pegawai')->where('NIP', $nipAtasan)->countAllResults();
            if ($pegExists === 0 || $atasanExists === 0) {
                throw new \InvalidArgumentException('Data Pegawai atau Atasan tidak ditemukan.');
            }

            $dupBuilder = $this->db->table('ekinerja_route_approval')
                ->where('nip', $nip)
                ->where('level_atasan', $levelAtasan);
            if ($idRoute > 0) {
                $existingRoute = $this->db->table('ekinerja_route_approval')->where('id_route', $idRoute)->get()->getRowArray();
                if (!$existingRoute) {
                    throw new \DomainException('Routing approval tidak ditemukan.', 404);
                }
                $dupBuilder->where('id_route !=', $idRoute);
            }
            if ($dupBuilder->countAllResults() > 0) {
                throw new \DomainException('Routing approval untuk pegawai dan level atasan tersebut sudah ada.', 409);
            }

            if ($idRoute > 0) {
                $this->db->table('ekinerja_route_approval')->where('id_route', $idRoute)->update($routeData);
                $id = $idRoute;
            } else {
                $this->db->table('ekinerja_route_approval')->insert($routeData);
                $id = (int) $this->db->insertID();
            }

            $existsConfig = $this->db->table('tb_approval_config')->where('ID_PEGAWAI', $nip)->get()->getRowArray();
            if ($existsConfig) {
                if ((int) $levelAtasan === 1) {
                    $this->db->table('tb_approval_config')->where('ID_PEGAWAI', $nip)->update(['ID_ATASAN' => $nipAtasan]);
                }
            } else {
                $this->db->table('tb_approval_config')->insert([
                    'ID_PEGAWAI' => $nip,
                    'ID_ATASAN'  => $nipAtasan,
                ]);
            }

            $this->db->transCommit();
            return $id;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function deleteApprovalRoute($id)
    {
        $id = (int) $id;
        $this->db->transBegin();
        try {
            $route = $this->db->table('ekinerja_route_approval')->where('id_route', $id)->get()->getRowArray();
            if (!$route) {
                throw new \DomainException('Routing approval tidak ditemukan.', 404);
            }

            $this->db->table('ekinerja_route_approval')->where('id_route', $id)->delete();

            $remaining = $this->db->table('ekinerja_route_approval')
                ->where('nip', $route['nip'])
                ->orderBy('level_atasan', 'ASC')
                ->orderBy('id_route', 'ASC')
                ->get()->getRowArray();
            if ($remaining) {
                $this->db->table('tb_approval_config')
                    ->where('ID_PEGAWAI', $route['nip'])
                    ->update(['ID_ATASAN' => $remaining['nip_atasan']]);
            } else {
                $this->db->table('tb_approval_config')->where('ID_PEGAWAI', $route['nip'])->delete();
            }

            $this->db->transCommit();
            return true;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}
