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
        $roles = $this->db->table('user_level')->orderBy('ID', 'ASC')->get()->getResultArray();
        $kelompok = $this->db->table('kelompok')->orderBy('KD_KELOMPOK', 'ASC')->get()->getResultArray();
        $standarisasi = $this->db->table('standarisasi')->orderBy('KD_STANDARISASI', 'ASC')->get()->getResultArray();
        $pegawai = $this->db->table('pegawai')
            ->select('ID_PEGAWAI, NIP, NAMA')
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
                'u.id, u.nip, u.nama_lengkap, u.username, u.pass_real, '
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
            $passReal = (string) ($r['pass_real'] ?? '');
            if ($passReal === '') {
                $passReal = '123456';
            }
            $roleName = trim((string) ($r['role_name'] ?? ''));
            if ($roleName === '') {
                $roleName = '-';
            }
            $statusUser = trim((string) ($r['status_user'] ?? 'valid'));
            $isAktif = ($statusUser === 'valid');

            $r['username'] = $username;
            $r['pass_real'] = $passReal;
            $r['password'] = $passReal;
            $r['role_name'] = $roleName;
            $r['status_label'] = $isAktif ? 'Aktif' : 'Non-Aktif';
            $r['is_aktif'] = $isAktif;
            $r['is_online'] = (strtolower((string) ($r['status'] ?? '')) === 'online');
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
                'u.id, u.nip, u.nama_lengkap, u.username, u.pass_real, '
                . 'u.level_akses, u.kd_userlevel, u.status_user, u.status, '
                . 'u.login_terakhir, u.id_pegawai, l.LEVEL as role_name'
            )
            ->join('user_level l', 'u.kd_userlevel = l.KD_LEVEL', 'left')
            ->where('u.id', $id)
            ->get()
            ->getRowArray();

        if (!$r) {
            return null;
        }

        if (trim((string) ($r['username'] ?? '')) === '') {
            $r['username'] = trim((string) ($r['nip'] ?? ''));
        }
        if ((string) ($r['pass_real'] ?? '') === '') {
            $r['pass_real'] = '123456';
        }
        $r['password'] = $r['pass_real'];
        return $r;
    }

    public function saveUser($data)
    {
        $roleIdRaw = trim((string) ($data['kd_userlevel'] ?? $data['KD_LEVEL'] ?? ''));
        $roleId = ($roleIdRaw !== '' && is_numeric($roleIdRaw)) ? (int) $roleIdRaw : 0;

        $roleName = 'viewer';
        if ($roleId === 14) {
            $roleName = 'super_admin';
        } elseif ($roleId === 13) {
            $roleName = 'admin';
        } elseif ($roleId === 12) {
            $roleName = 'kepala';
        } elseif ($roleId > 0) {
            $roleRow = $this->db->table('user_level')->where('KD_LEVEL', $roleId)->get()->getRowArray();
            if ($roleRow) {
                $candidate = strtolower(str_replace(' ', '_', trim((string) ($roleRow['LEVEL'] ?? ''))));
                if (in_array($candidate, ['super_admin', 'operator', 'admin', 'kepala', 'viewer'], true)) {
                    $roleName = $candidate;
                }
            }
        }

        $nip = trim((string) ($data['nip'] ?? $data['user_nip'] ?? ''));
        $namaLengkap = trim((string) ($data['nama_lengkap'] ?? $data['nama'] ?? ''));
        $username = trim((string) ($data['username'] ?? ''));
        if ($username === '') {
            $username = $nip;
        }

        $statusUserRaw = trim((string) ($data['status_user'] ?? 'valid'));
        $statusUser = (in_array(strtolower($statusUserRaw), ['not', 'non-aktif', 'nonaktif', '0', 'false', 'blocked'], true))
            ? 'not'
            : 'valid';

        $userData = [
            'nip'          => $nip,
            'nama_lengkap' => $namaLengkap,
            'username'     => mb_substr($username, 0, 50),
            'level_akses'  => $roleName,
            'kd_userlevel' => $roleId,
            'status_user'  => $statusUser,
        ];

        if (isset($data['status']) && in_array($data['status'], ['online', 'offline'], true)) {
            $userData['status'] = $data['status'];
        }

        $pwd = trim((string) ($data['password'] ?? $data['pass_real'] ?? ''));
        if ($pwd !== '') {
            $userData['pass_login'] = md5($pwd);
            $userData['pass_real'] = $pwd;
        }

        $id = (int) ($data['id'] ?? 0);
        if ($id > 0) {
            $this->db->table('tb_users')->where('id', $id)->update($userData);
            return $id;
        }

        $existing = $this->db->table('tb_users')->where('nip', $nip)->get()->getRowArray();
        if ($existing) {
            $existingId = (int) $existing['id'];
            $this->db->table('tb_users')->where('id', $existingId)->update($userData);
            return $existingId;
        }

        if (empty($userData['pass_login'])) {
            $userData['pass_login'] = md5('123456');
            $userData['pass_real'] = '123456';
        }
        $userData['status'] = $userData['status'] ?? 'offline';
        $userData['foto'] = '';
        $userData['login_terakhir'] = date('Y-m-d H:i:s');

        $maxIdRow = $this->db->table('tb_users')->selectMax('id', 'max_id')->get()->getRowArray();
        $nextId = ((int) ($maxIdRow['max_id'] ?? 0)) + 1;
        $userData['id'] = $nextId;

        $this->db->table('tb_users')->insert($userData);
        return $nextId;
    }

    public function updateUserStatus($id, $status)
    {
        $statusRaw = strtolower(trim((string) $status));
        $normalized = in_array($statusRaw, ['not', 'non-aktif', 'nonaktif', '0', 'false', 'blocked'], true)
            ? 'not'
            : 'valid';
        return $this->db->table('tb_users')->where('id', (int) $id)->update(['status_user' => $normalized]);
    }

    public function resetPassword($id, $newPassword)
    {
        return $this->db->table('tb_users')->where('id', (int) $id)->update([
            'pass_login' => md5((string) $newPassword),
            'pass_real'  => (string) $newPassword,
        ]);
    }

    public function deleteUser($id)
    {
        $this->db->table('tb_users')->where('id', (int) $id)->delete();
        return $this->db->affectedRows() > 0;
    }

    /* ============================================================
     * USER LEVELS / ROLES (user_level)
     * ============================================================ */

    public function getRoles()
    {
        $roles = $this->db->table('user_level')->orderBy('ID', 'ASC')->get()->getResultArray();

        $byLevelName = [];
        foreach ($roles as &$role) {
            $kd = $role['KD_LEVEL'] ?? $role['ID'];
            $role['user_count'] = $this->db->table('tb_users')->where('kd_userlevel', $kd)->countAllResults();
            $lvlUpper = mb_strtolower(trim((string) ($role['LEVEL'] ?? '')));
            if ($lvlUpper !== '' && !isset($byLevelName[$lvlUpper])) {
                $byLevelName[$lvlUpper] = $role;
            }
        }
        unset($role);

        // Ensure Manajer (ID=12) and Staf (ID=10 or 21) exist in the exact dropdown order from Screenshot 2:
        // Staf, Manajer, Administrator, Direktur, GM, Wakil Direktur Umum dan Keuangan, Wakil Direktur Pelayanan, HRD, Security, Kepru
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

        // Append any extra roles created later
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
        $roleData = [
            'LEVEL' => $data['LEVEL'],
            'BAGIAN' => $data['BAGIAN'] ?? '',
            'SUB_BAGIAN' => $data['SUB_BAGIAN'] ?? '',
            'KETERANGAN_BAGIAN' => $data['KETERANGAN_BAGIAN'] ?? '',
            'KETERANGAN_SUB_BAGIAN' => $data['KETERANGAN_SUB_BAGIAN'] ?? '',
            'STATUS_AKTIF' => $data['STATUS_AKTIF'] ?? 1
        ];

        if (!empty($data['ID'])) {
            $this->db->table('user_level')->where('ID', $data['ID'])->update($roleData);
            return $data['ID'];
        } else {
            // Find max KD_LEVEL
            $maxKd = $this->db->table('user_level')->selectMax('KD_LEVEL')->get()->getRowArray();
            $roleData['KD_LEVEL'] = ($maxKd['KD_LEVEL'] ?? 20) + 1;
            $this->db->table('user_level')->insert($roleData);
            return $this->db->insertID();
        }
    }

    public function deleteRole($id)
    {
        $role = $this->db->table('user_level')->where('ID', $id)->get()->getRowArray();
        if ($role) {
            $kd = $role['KD_LEVEL'] ?? $role['ID'];
            // Clean up permissions
            $this->db->table('user_hak_akses')->where('id_user_level', $kd)->delete();
            return $this->db->table('user_level')->where('ID', $id)->delete();
        }
        return false;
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

        // Table `kelompok.KELOMPOK` is varchar(12); store 12-char prefix in `kelompok` and full name in `map_konfig`
        $kelData = [
            'KELOMPOK' => mb_substr($namaKelompok, 0, 12)
        ];

        if ($kdKelompok !== '' && $kdKelompok !== '0') {
            $this->db->table('kelompok')->where('KD_KELOMPOK', $kdKelompok)->update($kelData);
            $targetKd = $kdKelompok;
        } else {
            $maxRow = $this->db->query("SELECT MAX(CAST(KD_KELOMPOK AS UNSIGNED)) AS max_kd FROM kelompok")->getRowArray();
            $nextKd = ((int) ($maxRow['max_kd'] ?? 0)) + 1;
            $kelData['KD_KELOMPOK'] = $nextKd;
            $this->db->table('kelompok')->insert($kelData);
            $targetKd = (string) $nextKd;
        }

        // Sync full name in map_konfig so names > 12 chars are never truncated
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
                $maxNoRow = $this->db->table('map_konfig')->selectMax('no', 'max_no')->get()->getRowArray();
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

        return $targetKd;
    }

    public function deleteKelompok($id)
    {
        $id = trim((string) $id);
        if ($id === '') {
            return false;
        }
        $this->db->table('map_konfig')
            ->where('bagian', self::KELOMPOK_EXT_KEY)
            ->where('f1', $id)
            ->delete();
        $this->db->table('kelompok')->where('KD_KELOMPOK', $id)->delete();
        return $this->db->affectedRows() > 0;
    }

    /* ============================================================
     * HAK AKSES MATRIX (tb_menu & user_hak_akses)
     * ============================================================ */

    private function resolveHakAksesUserLevelId($idUserLevel): int
    {
        $id = (int) $idUserLevel;
        if ($id <= 0) {
            return 13; // Default Administrator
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

        if ($role) {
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
        }

        return $id;
    }

    public function getHakAksesMatrix($idUserLevel)
    {
        $resolvedLevelId = $this->resolveHakAksesUserLevelId($idUserLevel);

        $rows = $this->db->query("
            SELECT m.id_menu, m.parent_id, m.menu, m.menu_order, m.icon, m.active_controller, m.link_controller,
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
            GROUP BY m.id_menu, m.parent_id, m.menu, m.menu_order, m.icon, m.active_controller, m.link_controller, p.menu, p.menu_order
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

        // Order the 16 category groups in the exact canonical left-pane sequence from Screenshot 1:
        // Dasar, Master, Laporan, Pegawai, Ijin, Cuti, eAbsensi, Perubahan, Lembur, eKinerja, Absensi, Dinas, Konfigurasi, Tes, Gaji, Payroll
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

        // Filter out any empty canonical group if none exist in tb_menu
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

    public function saveHakAksesSingle($idUserLevel, $idMenu, $field, $value)
    {
        $validFields = ['flag_view', 'flag_add', 'flag_edit', 'flag_delete'];
        if (!in_array($field, $validFields, true)) {
            return false;
        }

        $resolvedLevelId = $this->resolveHakAksesUserLevelId($idUserLevel);
        $targetLevels = array_unique([(int) $idUserLevel, $resolvedLevelId]);

        $val = $value ? 1 : 0;
        $menu = $this->db->table('tb_menu')->where('id_menu', $idMenu)->get()->getRowArray();

        foreach ($targetLevels as $lvlId) {
            if ($lvlId <= 0) {
                continue;
            }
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

            // If enabling view on child, also ensure parent menu has flag_view = 1
            if ($field === 'flag_view' && $val === 1 && $menu && !empty($menu['parent_id'])) {
                $pRow = $this->db->table('user_hak_akses')
                    ->where('id_user_level', $lvlId)
                    ->where('id_menu', $menu['parent_id'])
                    ->get()->getRowArray();
                if ($pRow) {
                    $this->db->table('user_hak_akses')
                        ->where('id_user_level', $lvlId)
                        ->where('id_menu', $menu['parent_id'])
                        ->update(['flag_view' => 1]);
                } else {
                    $this->db->table('user_hak_akses')->insert([
                        'id_user_level' => $lvlId,
                        'id_menu'       => $menu['parent_id'],
                        'flag_view'     => 1,
                        'flag_add'      => 0,
                        'flag_edit'     => 0,
                        'flag_delete'   => 0,
                    ]);
                }
            }
        }

        return true;
    }

    public function saveHakAksesBatch($idUserLevel, $items)
    {
        $resolvedLevelId = $this->resolveHakAksesUserLevelId($idUserLevel);
        $targetLevels = array_unique([(int) $idUserLevel, $resolvedLevelId]);

        foreach ($items as $item) {
            $idMenu = (int) ($item['id_menu'] ?? 0);
            if ($idMenu <= 0) {
                continue;
            }
            $flagView = !empty($item['flag_view']) ? 1 : 0;
            $flagAdd = isset($item['flag_add']) ? (!empty($item['flag_add']) ? 1 : 0) : $flagView;
            $flagEdit = isset($item['flag_edit']) ? (!empty($item['flag_edit']) ? 1 : 0) : $flagView;
            $flagDelete = isset($item['flag_delete']) ? (!empty($item['flag_delete']) ? 1 : 0) : $flagView;

            $menu = $this->db->table('tb_menu')->where('id_menu', $idMenu)->get()->getRowArray();

            foreach ($targetLevels as $lvlId) {
                if ($lvlId <= 0) {
                    continue;
                }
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

                // Sync parent view
                if ($flagView === 1 && $menu && !empty($menu['parent_id'])) {
                    $pRow = $this->db->table('user_hak_akses')
                        ->where('id_user_level', $lvlId)
                        ->where('id_menu', $menu['parent_id'])
                        ->get()->getRowArray();
                    if ($pRow) {
                        $this->db->table('user_hak_akses')
                            ->where('id_user_level', $lvlId)
                            ->where('id_menu', $menu['parent_id'])
                            ->update(['flag_view' => 1]);
                    } else {
                        $this->db->table('user_hak_akses')->insert([
                            'id_user_level' => $lvlId,
                            'id_menu'       => $menu['parent_id'],
                            'flag_view'     => 1,
                            'flag_add'      => 0,
                            'flag_edit'     => 0,
                            'flag_delete'   => 0,
                        ]);
                    }
                }
            }
        }
        return true;
    }

    /* ============================================================
     * STANDARISASI JAM KERJA & SHIFT (standarisasi)
     * ============================================================ */

    private const STANDARISASI_EXT_KEY = 'KONFIG_STANDARISASI_EXT';

    private function normalizeTimeValue(?string $raw): string
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return '00:00:00';
        }
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $val, $m)) {
            $h = str_pad($m[1], 2, '0', STR_PAD_LEFT);
            return "{$h}:{$m[2]}:00";
        }
        if (preg_match('/^(\d{1,2}):(\d{2}):(\d{2})$/', $val, $m)) {
            $h = str_pad($m[1], 2, '0', STR_PAD_LEFT);
            return "{$h}:{$m[2]}:{$m[3]}";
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
        $inisial = trim((string) ($data['PENDEK'] ?? $data['pendek'] ?? $data['INISIAL'] ?? $data['inisial'] ?? ''));
        if ($inisial === '') {
            $inisial = $nama;
        }

        $jamMasuk = $this->normalizeTimeValue((string) ($data['JAM_MASUK'] ?? $data['jam_masuk'] ?? $data['jam_mulai'] ?? '00:00:00'));
        $jamPulang = $this->normalizeTimeValue((string) ($data['JAM_PULANG'] ?? $data['jam_pulang'] ?? $data['jam_selesai'] ?? '00:00:00'));

        $tolRaw = $data['TOLERANSI_MENIT'] ?? $data['toleransi_menit'] ?? $data['TOLERANSI'] ?? $data['toleransi'] ?? 0;
        $tolMenit = (int) preg_replace('/[^0-9]/', '', (string) $tolRaw);

        $kdKelompokRaw = trim((string) ($data['KD_KELOMPOK'] ?? $data['kd_kelompok'] ?? '0'));
        $kdKelompok = ($kdKelompokRaw !== '' && is_numeric($kdKelompokRaw)) ? (int) $kdKelompokRaw : 0;

        $stanData = [
            'STANDARISASI'     => mb_substr($nama, 0, 100),
            'KD_KELOMPOK'      => $kdKelompok,
            'JAM_MASUK'        => $jamMasuk,
            'JAM_PULANG'       => $jamPulang,
            'TOLERANSI'        => '00:00:00',
            'PENDEK'           => mb_substr($inisial, 0, 20),
            'TOTAL_JAM'        => null,
            'STATUS_LIBUR'     => (int) ($data['STATUS_LIBUR'] ?? 0),
            'TOLERANSI_MENIT'  => $tolMenit,
            'TOLERANSI_MASUK'  => (int) ($data['TOLERANSI_MASUK'] ?? 1000000000),
            'TOLERANSI_PULANG' => (int) ($data['TOLERANSI_PULANG'] ?? 1000000000),
        ];

        $id = trim((string) ($data['KD_STANDARISASI'] ?? $data['kd_standarisasi'] ?? $data['id_standarisasi'] ?? $data['id'] ?? ''));
        if ($id !== '' && $id !== '0') {
            $this->db->table('standarisasi')->where('KD_STANDARISASI', $id)->update($stanData);
            $targetKd = $id;
        } else {
            $maxRow = $this->db->query("SELECT MAX(CAST(KD_STANDARISASI AS UNSIGNED)) AS max_kd FROM standarisasi")->getRowArray();
            $nextKd = ((int) ($maxRow['max_kd'] ?? 0)) + 1;
            $stanData['KD_STANDARISASI'] = $nextKd;
            $this->db->table('standarisasi')->insert($stanData);
            $targetKd = (string) $nextKd;
        }

        // Sync full Inisial in map_konfig if > 20 chars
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
                $maxNoRow = $this->db->table('map_konfig')->selectMax('no', 'max_no')->get()->getRowArray();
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

        return $targetKd;
    }

    public function deleteStandarisasi($id)
    {
        $id = trim((string) $id);
        if ($id === '') {
            return false;
        }
        $this->db->table('map_konfig')
            ->where('bagian', self::STANDARISASI_EXT_KEY)
            ->where('f1', $id)
            ->delete();
        $this->db->table('standarisasi')->where('KD_STANDARISASI', $id)->delete();
        return $this->db->affectedRows() > 0;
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
        $jamMasuk = $this->normalizeTimeValue((string) ($data['JAM_MASUK'] ?? $data['jam_masuk'] ?? '00:00:00'));
        $jamPulang = $this->normalizeTimeValue((string) ($data['JAM_PULANG'] ?? $data['jam_pulang'] ?? '00:00:00'));
        $kdStandarisasiRaw = trim((string) ($data['KD_STANDARISASI'] ?? $data['kd_standarisasi'] ?? $data['shift'] ?? '0'));
        $kdStandarisasi = ($kdStandarisasiRaw !== '' && is_numeric($kdStandarisasiRaw)) ? (int) $kdStandarisasiRaw : 0;

        $jadwalData = [
            'HARI'            => mb_substr($hari, 0, 15),
            'JAM_MASUK'       => $jamMasuk,
            'JAM_PULANG'      => $jamPulang,
            'KD_STANDARISASI' => $kdStandarisasi,
        ];

        $id = (int) ($data['ID'] ?? $data['id'] ?? 0);
        if ($id > 0) {
            $this->db->table('jadwal_administrasi')->where('ID', $id)->update($jadwalData);
            $targetId = $id;
        } else {
            $this->db->table('jadwal_administrasi')->insert($jadwalData);
            $targetId = (int) $this->db->insertID();
            if ($targetId <= 0) {
                $maxRow = $this->db->table('jadwal_administrasi')->selectMax('ID', 'max_id')->get()->getRowArray();
                $targetId = (int) ($maxRow['max_id'] ?? 1);
            }
        }

        // Sync full Hari in map_konfig if > 15 chars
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
                $maxNoRow = $this->db->table('map_konfig')->selectMax('no', 'max_no')->get()->getRowArray();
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

        return $targetId;
    }

    public function deleteJadwalAdministrasi($id)
    {
        $id = (int) $id;
        if ($id <= 0) {
            return false;
        }
        $this->db->table('map_konfig')
            ->where('bagian', self::JADWAL_ADMIN_EXT_KEY)
            ->where('f1', (string) $id)
            ->delete();
        $this->db->table('jadwal_administrasi')->where('ID', $id)->delete();
        return $this->db->affectedRows() > 0;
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
        $targetData = [
            'KD_STANDARISASI' => $data['KD_STANDARISASI'],
            'TARGET' => $data['TARGET']
        ];

        if (!empty($data['KD_TARGET'])) {
            $this->db->table('target')->where('KD_TARGET', $data['KD_TARGET'])->update($targetData);
            return $data['KD_TARGET'];
        } else {
            $this->db->table('target')->insert($targetData);
            return $this->db->insertID();
        }
    }

    public function deleteTarget($id)
    {
        return $this->db->table('target')->where('KD_TARGET', $id)->delete();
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
        $updateData = [
            'setting' => $data['setting'] ?? '',
            'setting2' => $data['setting2'] ?? '',
            'parameter' => $data['parameter'] ?? '',
            'aktif' => $data['aktif'] ?? 1
        ];

        if (!empty($data['id'])) {
            return $this->db->table('setting')->where('id', $data['id'])->update($updateData);
        } else if (!empty($data['komponen'])) {
            return $this->db->table('setting')->where('komponen', $data['komponen'])->update($updateData);
        }
        return false;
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

        if (!empty($search)) {
            $builder->groupStart()
                ->like('p1.NAMA', $search)
                ->orLike('p2.NAMA', $search)
                ->orLike('r.nip', $search)
                ->orLike('r.nip_atasan', $search)
                ->groupEnd();
        }

        $totalBuilder = clone $builder;
        $total = $totalBuilder->countAllResults();

        $offset = ($page - 1) * $perPage;
        $routes = $builder->orderBy('r.id_route', 'DESC')->limit($perPage, $offset)->get()->getResultArray();

        return [
            'routes' => $routes,
            'total' => $total,
            'page' => (int)$page,
            'perPage' => (int)$perPage
        ];
    }

    public function saveApprovalRoute($data)
    {
        $routeData = [
            'nip' => $data['nip'],
            'nip_atasan' => $data['nip_atasan'],
            'level_atasan' => $data['level_atasan'] ?? 1
        ];

        if (!empty($data['id_route'])) {
            $this->db->table('ekinerja_route_approval')->where('id_route', $data['id_route'])->update($routeData);
            $id = $data['id_route'];
        } else {
            $this->db->table('ekinerja_route_approval')->insert($routeData);
            $id = $this->db->insertID();
        }

        // Also sync to tb_approval_config
        $existsConfig = $this->db->table('tb_approval_config')->where('ID_PEGAWAI', $data['nip'])->get()->getRowArray();
        if ($existsConfig) {
            $this->db->table('tb_approval_config')->where('ID_PEGAWAI', $data['nip'])->update(['ID_ATASAN' => $data['nip_atasan']]);
        } else {
            $this->db->table('tb_approval_config')->insert([
                'ID_PEGAWAI' => $data['nip'],
                'ID_ATASAN' => $data['nip_atasan']
            ]);
        }

        return $id;
    }

    public function deleteApprovalRoute($id)
    {
        $route = $this->db->table('ekinerja_route_approval')->where('id_route', $id)->get()->getRowArray();
        if ($route) {
            $this->db->table('tb_approval_config')->where('ID_PEGAWAI', $route['nip'])->delete();
            return $this->db->table('ekinerja_route_approval')->where('id_route', $id)->delete();
        }
        return false;
    }
}
