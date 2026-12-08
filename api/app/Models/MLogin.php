<?php

namespace App\Models;

use CodeIgniter\Model;

class MLogin extends Model
{
    protected $table         = 'tb_users';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = [
        'id_pegawai',
        'nip',
        'nama_lengkap',
        'username',
        'pass_login',
        'pass_real',
        'level_akses',
        'kd_userlevel',
        'status_user',
        'status',
        'login_terakhir',
        'foto',
    ];

    public const TOKEN_TTL = 43200; // 12 hours

    private function getSigningSecret(): string
    {
        $envSecret = getenv('AUTH_SECRET') ?: ($_ENV['AUTH_SECRET'] ?? '');
        if (!empty($envSecret)) {
            return (string) $envSecret;
        }

        $enc = config('Encryption');
        if ($enc && !empty($enc->key)) {
            return (string) $enc->key;
        }

        return 'evoHRIS_v2.1_auth_hmac_secret_2026';
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): ?string
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? null : $decoded;
    }

    private function passwordFingerprint(string $passLogin): string
    {
        return substr(hash('sha256', $passLogin), 0, 12);
    }

    public function generateToken(array $userRow): string
    {
        $now     = time();
        $payload = [
            'uid' => (int) ($userRow['id'] ?? 0),
            'usr' => (string) (($userRow['username'] ?? '') !== '' ? $userRow['username'] : ($userRow['nip'] ?? $userRow['id'] ?? '')),
            'pwd' => $this->passwordFingerprint((string) ($userRow['pass_login'] ?? '')),
            'iat' => $now,
            'exp' => $now + self::TOKEN_TTL,
        ];

        $encodedPayload = $this->base64UrlEncode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
        $signature      = hash_hmac('sha256', $encodedPayload, $this->getSigningSecret(), true);

        return $encodedPayload . '.' . $this->base64UrlEncode($signature);
    }

    public function verifyToken(?string $token): ?array
    {
        if (empty($token) || !is_string($token)) {
            return null;
        }

        $parts = explode('.', trim($token));
        if (count($parts) !== 2) {
            return null;
        }

        [$encodedPayload, $encodedSignature] = $parts;
        if ($encodedPayload === '' || $encodedSignature === '') {
            return null;
        }

        $expectedSig = $this->base64UrlEncode(
            hash_hmac('sha256', $encodedPayload, $this->getSigningSecret(), true)
        );
        if (!hash_equals($expectedSig, $encodedSignature)) {
            return null;
        }

        $jsonPayload = $this->base64UrlDecode($encodedPayload);
        if ($jsonPayload === null) {
            return null;
        }

        $payload = json_decode($jsonPayload, true);
        if (!is_array($payload) || empty($payload['uid']) || empty($payload['exp'])) {
            return null;
        }

        if ((int) $payload['exp'] < time()) {
            return null;
        }

        $userRow = $this->db->table('tb_users')
            ->where('id', (int) $payload['uid'])
            ->get()
            ->getRowArray();

        if (!$userRow) {
            return null;
        }

        $statusUser = strtolower(trim((string) ($userRow['status_user'] ?? '')));
        if ($statusUser !== 'valid') {
            return null;
        }

        $currentFp = $this->passwordFingerprint((string) ($userRow['pass_login'] ?? ''));
        if (!isset($payload['pwd']) || !hash_equals($currentFp, (string) $payload['pwd'])) {
            return null;
        }

        return $userRow;
    }

    public function isValidUser($kdUser, ?string $token)
    {
        $userRow = $this->verifyToken($token);
        if (!$userRow) {
            return false;
        }

        if ($kdUser !== null && $kdUser !== '' && (int) $kdUser !== (int) $userRow['id']) {
            return false;
        }

        return $userRow;
    }

    public function verifyPassword(string $plainPassword, array $userRow): bool
    {
        if ($plainPassword === '') {
            return false;
        }

        $passLogin = trim((string) ($userRow['pass_login'] ?? ''));
        $passReal  = trim((string) ($userRow['pass_real'] ?? ''));

        if ($passLogin !== '') {
            if (password_verify($plainPassword, $passLogin)) {
                return true;
            }
            if (hash_equals(strtolower($passLogin), md5($plainPassword))) {
                return true;
            }
            if (hash_equals($passLogin, $plainPassword)) {
                return true;
            }
        }

        if ($passReal !== '' && hash_equals($passReal, $plainPassword)) {
            return true;
        }

        return false;
    }

    public function authenticate(string $username, string $password): array
    {
        $cleanUsername = trim($username);
        if ($cleanUsername === '' || $password === '') {
            return [
                'ok'      => false,
                'code'    => 400,
                'message' => 'Username dan password harus diisi',
                'user'    => null,
                'token'   => null,
            ];
        }

        $rows = $this->db->table('tb_users')
            ->groupStart()
                ->where('username', $cleanUsername)
                ->orWhere('nip', $cleanUsername)
            ->groupEnd()
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();

        if (empty($rows)) {
            return [
                'ok'      => false,
                'code'    => 401,
                'message' => 'Username atau password salah',
                'user'    => null,
                'token'   => null,
            ];
        }

        $userRow          = null;
        $hasInactiveMatch = false;

        foreach ($rows as $candidate) {
            if ($this->verifyPassword($password, $candidate)) {
                $statusUser = strtolower(trim((string) ($candidate['status_user'] ?? '')));
                if ($statusUser === 'valid') {
                    $userRow = $candidate;
                    break;
                }
                $hasInactiveMatch = true;
            }
        }

        if (!$userRow) {
            if ($hasInactiveMatch) {
                return [
                    'ok'      => false,
                    'code'    => 403,
                    'message' => 'Akun pengguna belum aktif / tidak valid',
                    'user'    => null,
                    'token'   => null,
                ];
            }

            return [
                'ok'      => false,
                'code'    => 401,
                'message' => 'Username atau password salah',
                'user'    => null,
                'token'   => null,
            ];
        }

        $now = date('Y-m-d H:i:s');
        try {
            $this->db->table('tb_users')
                ->where('id', (int) $userRow['id'])
                ->update([
                    'status'         => 'online',
                    'login_terakhir' => $now,
                ]);
            $userRow['status']         = 'online';
            $userRow['login_terakhir'] = $now;
        } catch (\Throwable $e) {
            // Non-fatal if login_terakhir or status column differs
        }

        $token   = $this->generateToken($userRow);
        $payload = $this->buildUserSessionPayload($userRow, $token);

        return [
            'ok'      => true,
            'code'    => 200,
            'message' => 'Login berhasil',
            'user'    => $payload,
            'token'   => $token,
        ];
    }

    public function resolveHakAksesUserLevelId($kdUserLevel, string $levelAkses = ''): ?int
    {
        if (!$this->db->tableExists('user_level')) {
            return null;
        }

        $levelRow = null;
        if ($kdUserLevel !== null && $kdUserLevel !== '') {
            $levelRow = $this->db->table('user_level')
                ->groupStart()
                    ->where('KD_LEVEL', $kdUserLevel)
                    ->orWhere('ID', $kdUserLevel)
                ->groupEnd()
                ->get()
                ->getRowArray();
        }

        if (!$levelRow && $levelAkses !== '') {
            $labelCol = $this->db->fieldExists('LEVEL', 'user_level') ? 'LEVEL' : 'LEVEL_USER';
            $levelRow = $this->db->table('user_level')
                ->where("LOWER({$labelCol})", strtolower(trim($levelAkses)))
                ->get()
                ->getRowArray();
        }

        if (!$levelRow) {
            return is_numeric($kdUserLevel) ? (int) $kdUserLevel : null;
        }

        $levelId   = isset($levelRow['ID']) ? (int) $levelRow['ID'] : null;
        $levelName = strtolower(trim((string) ($levelRow['LEVEL'] ?? $levelRow['LEVEL_USER'] ?? '')));

        if ($this->db->tableExists('user_hak_akses')) {
            if ($levelId !== null) {
                $directCount = $this->db->table('user_hak_akses')
                    ->where('id_user_level', $levelId)
                    ->countAllResults();
                if ($directCount > 0) {
                    return $levelId;
                }
            }

            // Legacy Staf (10) / Manajer (12) fallback matching MKonfigurasi
            $legacyMap = [
                'staf'    => 10,
                'staff'   => 10,
                'manajer' => 12,
                'manager' => 12,
            ];
            if (isset($legacyMap[$levelName])) {
                $legacyId    = $legacyMap[$levelName];
                $legacyCount = $this->db->table('user_hak_akses')
                    ->where('id_user_level', $legacyId)
                    ->countAllResults();
                if ($legacyCount > 0) {
                    return $legacyId;
                }
            }
        }

        return $levelId;
    }

    public function getUserPrivileges(array $userRow): array
    {
        $levelAkses  = strtolower(trim((string) ($userRow['level_akses'] ?? '')));
        $kdUserLevel = $userRow['kd_userlevel'] ?? null;
        $isSuper     = ($levelAkses === 'super_admin' || $levelAkses === 'administrator' || (string) $kdUserLevel === '1');

        $hakLevelId = $this->resolveHakAksesUserLevelId($kdUserLevel, $levelAkses);
        $items      = [];
        $paths      = [];

        if ($this->db->tableExists('user_hak_akses') && $this->db->tableExists('tb_menu') && $hakLevelId !== null) {
            try {
                $rows = $this->db->table('user_hak_akses uha')
                    ->select('m.*, uha.id_user_level')
                    ->join('tb_menu m', 'm.id = uha.id_menu', 'inner')
                    ->where('uha.id_user_level', $hakLevelId)
                    ->get()
                    ->getResultArray();

                foreach ($rows as $rawRow) {
                    $row    = array_change_key_case($rawRow, CASE_LOWER);
                    $idMenu = (int) ($row['id'] ?? $row['id_menu'] ?? 0);
                    $nama   = (string) ($row['menu'] ?? $row['nama_menu'] ?? $row['title'] ?? '');
                    $link   = (string) ($row['link'] ?? $row['url'] ?? $row['path'] ?? $row['controller'] ?? '');
                    $parent = $row['parent'] ?? $row['id_parent'] ?? $row['parent_id'] ?? null;

                    $items[] = [
                        'id_menu' => $idMenu,
                        'menu'    => $nama,
                        'link'    => $link,
                        'parent'  => $parent,
                    ];

                    if ($link !== '') {
                        $paths[] = ltrim(strtolower(trim($link)), '/');
                    }
                    if ($nama !== '') {
                        $paths[] = strtolower(trim($nama));
                    }
                }
            } catch (\Throwable $e) {
                $items = [];
            }
        }

        $isFullAccess = $isSuper || empty($items);

        return [
            'is_full_access' => $isFullAccess,
            'hak_level_id'   => $hakLevelId,
            'level_akses'    => $levelAkses,
            'items'          => $items,
            'paths'          => array_values(array_unique($paths)),
        ];
    }

    public function buildUserSessionPayload(array $userRow, string $token = ''): array
    {
        $idPegawai = $userRow['id_pegawai'] ?? null;
        $nip       = (string) ($userRow['nip'] ?? '');
        $pegawai   = null;

        if ($this->db->tableExists('pegawai') && (!empty($idPegawai) || $nip !== '')) {
            try {
                $builder = $this->db->table('pegawai');
                if (!empty($idPegawai)) {
                    $builder->where('ID_PEGAWAI', $idPegawai);
                } else {
                    $builder->where('NIP', $nip);
                }
                $pegRaw = $builder->get()->getRowArray();
                if ($pegRaw) {
                    $pegawai = array_change_key_case($pegRaw, CASE_LOWER);
                }
            } catch (\Throwable $e) {
                $pegawai = null;
            }
        }

        // 3-tier unit/bagian resolution: detail_penempatan_pegawai -> t_perencanaan_harikerja -> detail_gaji
        $kdUnit = null;
        $unit   = '';
        $pid    = $idPegawai ?: ($pegawai['id_pegawai'] ?? null);

        if (!empty($pid)) {
            $kdUnit = $pegawai['kd_bagian'] ?? $pegawai['id_bagian'] ?? null;
            $unit   = (string) ($pegawai['nama_bagian'] ?? $pegawai['bagian'] ?? '');

            if (empty($kdUnit) && $this->db->tableExists('detail_penempatan_pegawai')) {
                try {
                    $pen = $this->db->table('detail_penempatan_pegawai')
                        ->where('ID_PEGAWAI', $pid)
                        ->orderBy('ID', 'DESC')
                        ->get()
                        ->getRowArray();
                    if ($pen) {
                        $penL   = array_change_key_case($pen, CASE_LOWER);
                        $kdUnit = $penL['id_bagian'] ?? $penL['kd_bagian'] ?? $penL['id_sub_bagian'] ?? $kdUnit;
                        $unit   = (string) ($penL['nama_bagian'] ?? $penL['bagian'] ?? $unit);
                    }
                } catch (\Throwable $e) {
                    // ignore optional table differences
                }
            }

            if (empty($kdUnit) && $this->db->tableExists('t_perencanaan_harikerja')) {
                try {
                    $plan = $this->db->table('t_perencanaan_harikerja')
                        ->where('ID_PEGAWAI', $pid)
                        ->orderBy('ID', 'DESC')
                        ->get()
                        ->getRowArray();
                    if ($plan) {
                        $planL  = array_change_key_case($plan, CASE_LOWER);
                        $kdUnit = $planL['id_bagian'] ?? $planL['kd_bagian'] ?? $kdUnit;
                    }
                } catch (\Throwable $e) {
                    // ignore optional table differences
                }
            }

            if (empty($kdUnit) && $this->db->tableExists('detail_gaji')) {
                try {
                    $dg = $this->db->table('detail_gaji')
                        ->where('ID_PEGAWAI', $pid)
                        ->orderBy('ID', 'DESC')
                        ->get()
                        ->getRowArray();
                    if ($dg) {
                        $dgL    = array_change_key_case($dg, CASE_LOWER);
                        $kdUnit = $dgL['id_bagian'] ?? $dgL['kd_bagian'] ?? $kdUnit;
                    }
                } catch (\Throwable $e) {
                    // ignore optional table differences
                }
            }

            if (!empty($kdUnit) && $unit === '' && $this->db->tableExists('bagian')) {
                try {
                    $bag = $this->db->table('bagian')
                        ->groupStart()
                            ->where('ID', $kdUnit)
                            ->orWhere('KD_BAGIAN', $kdUnit)
                        ->groupEnd()
                        ->get()
                        ->getRowArray();
                    if ($bag) {
                        $bagL = array_change_key_case($bag, CASE_LOWER);
                        $unit = (string) ($bagL['nama_bagian'] ?? $bagL['bagian'] ?? '');
                    }
                } catch (\Throwable $e) {
                    // ignore
                }
            }
        }

        // Resolve level name from user_level
        $namaLevel = (string) ($userRow['level_akses'] ?? 'User');
        if ($this->db->tableExists('user_level') && !empty($userRow['kd_userlevel'])) {
            try {
                $lvl = $this->db->table('user_level')
                    ->groupStart()
                        ->where('KD_LEVEL', $userRow['kd_userlevel'])
                        ->orWhere('ID', $userRow['kd_userlevel'])
                    ->groupEnd()
                    ->get()
                    ->getRowArray();
                if ($lvl && (!empty($lvl['LEVEL']) || !empty($lvl['LEVEL_USER']))) {
                    $namaLevel = (string) ($lvl['LEVEL'] ?? $lvl['LEVEL_USER']);
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        $namaLengkap = trim((string) ($userRow['nama_lengkap'] ?? ''));
        if ($namaLengkap === '' && $pegawai) {
            $namaLengkap = trim((string) ($pegawai['nama_pegawai'] ?? $pegawai['nama'] ?? ''));
        }
        if ($namaLengkap === '') {
            $namaLengkap = (string) (($userRow['username'] ?? '') !== '' ? $userRow['username'] : 'Pengguna');
        }

        $jabatan = trim((string) ($pegawai['nama_jabatan'] ?? $pegawai['jabatan'] ?? ''));
        if ($jabatan === '') {
            $jabatan = $namaLevel !== '' ? $namaLevel : 'Staff SDM';
        }

        $privileges = $this->getUserPrivileges($userRow);
        $username   = (string) (($userRow['username'] ?? '') !== '' ? $userRow['username'] : $nip);

        return [
            'id'             => (int) $userRow['id'],
            'id_user'        => (int) $userRow['id'],
            'kd_user'        => (int) $userRow['id'],
            'id_pegawai'     => $pid,
            'nip'            => $nip !== '' ? $nip : (string) ($pegawai['nip'] ?? ''),
            'username'       => $username,
            'nama_user'      => $namaLengkap,
            'nama_lengkap'   => $namaLengkap,
            'level_akses'    => (string) ($userRow['level_akses'] ?? ''),
            'kd_userlevel'   => $userRow['kd_userlevel'] ?? null,
            'nama_level'     => $namaLevel,
            'jabatan'        => $jabatan,
            'kd_unit'        => $kdUnit,
            'unit'           => $unit,
            'kd_instalasi'   => 'rumah_sakit',
            'foto'           => (string) ($userRow['foto'] ?? ($pegawai['foto'] ?? '')),
            'status_user'    => (string) ($userRow['status_user'] ?? 'valid'),
            'login_terakhir' => $userRow['login_terakhir'] ?? null,
            'token'          => $token,
            'privileges'     => $privileges,
            'menus'          => $privileges['items'] ?? [],
        ];
    }

    public function markOffline(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }
        try {
            $this->db->table('tb_users')
                ->where('id', $userId)
                ->update(['status' => 'offline']);
        } catch (\Throwable $e) {
            // ignore
        }
    }

    public function changePassword(int $userId, string $oldPassword, string $newPassword): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'code' => 401, 'message' => 'Sesi user tidak valid'];
        }

        if ($oldPassword === '' || $newPassword === '') {
            return ['ok' => false, 'code' => 400, 'message' => 'Password lama dan password baru harus diisi'];
        }

        if (strlen($newPassword) < 6) {
            return ['ok' => false, 'code' => 400, 'message' => 'Password baru minimal 6 karakter'];
        }

        $userRow = $this->db->table('tb_users')
            ->where('id', $userId)
            ->get()
            ->getRowArray();

        if (!$userRow) {
            return ['ok' => false, 'code' => 404, 'message' => 'Akun pengguna tidak ditemukan'];
        }

        if (!$this->verifyPassword($oldPassword, $userRow)) {
            return ['ok' => false, 'code' => 400, 'message' => 'Password lama tidak sesuai'];
        }

        $this->db->table('tb_users')
            ->where('id', $userId)
            ->update([
                'pass_login' => md5($newPassword),
                'pass_real'  => '',
            ]);

        return [
            'ok'      => true,
            'code'    => 200,
            'message' => 'Password berhasil diubah. Silakan login kembali.',
        ];
    }
}
