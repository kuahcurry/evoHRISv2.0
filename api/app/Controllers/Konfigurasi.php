<?php

namespace App\Controllers;

use App\Models\MKonfigurasi;

class Konfigurasi extends BaseController
{
    protected $mKonfig;

    public function __construct()
    {
        $this->mKonfig = new MKonfigurasi();
    }

    private function getRequestInput(): array
    {
        $input = null;
        try {
            $input = $this->request->getJSON(true);
        } catch (\Throwable $e) {
            $input = null;
        }
        if (!is_array($input) || empty($input)) {
            $post = $this->request->getPost();
            if (is_array($post) && !empty($post)) {
                $input = $post;
            }
        }
        return is_array($input) ? $input : [];
    }

    private function toBoolFlag($value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_int($value) || is_float($value)) {
            return $value > 0 ? 1 : 0;
        }
        $str = strtolower(trim((string) $value));
        if ($str === '' || in_array($str, ['0', 'false', 'no', 'off', 'tidak', 'n'], true)) {
            return 0;
        }
        if (in_array($str, ['1', 'true', 'yes', 'on', 'ya', 'y'], true)) {
            return 1;
        }
        return is_numeric($str) && (float) $str > 0 ? 1 : 0;
    }

    private function handleException(\Throwable $th, string $context)
    {
        if ($th instanceof \InvalidArgumentException) {
            return sendResponse(422, ['message' => $th->getMessage()], $th->getMessage());
        }
        if ($th instanceof \DomainException) {
            $status = ($th->getCode() === 404 || $th->getCode() === 409) ? (int) $th->getCode() : 409;
            return sendResponse($status, ['message' => $th->getMessage()], $th->getMessage());
        }
        log_message('error', 'Konfigurasi::' . $context . ' error: ' . $th->getMessage());
        return sendResponse(500, ['message' => 'Terjadi kesalahan pada server.'], 'Terjadi kesalahan pada server.');
    }

    /**
     * Master Dropdowns
     * GET /konfigurasi/master
     */
    public function getMaster()
    {
        try {
            $data = $this->mKonfig->getMaster();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /* ============================================================
     * USERS
     * ============================================================ */

    /**
     * GET /konfigurasi/users
     * GET /konfigurasi/users/list
     */
    public function getUsers()
    {
        try {
            $search = trim((string) ($this->request->getGet('search') ?? ''));
            $roleId = $this->request->getGet('role_id') ?? null;
            $status = trim((string) ($this->request->getGet('status') ?? ''));
            $page = max(1, (int) ($this->request->getGet('page') ?? 1));
            $perPageRaw = (int) ($this->request->getGet('per_page') ?? 0);
            $perPage = $perPageRaw > 0 ? min(1000, max(1, $perPageRaw)) : 0;

            $result = $this->mKonfig->getUsers($search, $roleId, $status, $page, $perPage);
            return sendResponse(200, $result['users']);
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * GET /konfigurasi/users/detail/(:num)
     */
    public function getUserDetail($id)
    {
        try {
            $idInt = (int) $id;
            if ($idInt <= 0) {
                return sendResponse(422, ['message' => 'ID Pengguna tidak valid'], 'ID Pengguna tidak valid');
            }
            $data = $this->mKonfig->getUserDetail($idInt);
            if (!$data) {
                return sendResponse(404, ['message' => 'User tidak ditemukan'], 'User tidak ditemukan');
            }
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST /konfigurasi/users/save
     */
    public function saveUser()
    {
        try {
            $input = $this->getRequestInput();

            $nip = trim((string) ($input['nip'] ?? $input['user_nip'] ?? ''));
            $nama = trim((string) ($input['nama_lengkap'] ?? $input['nama'] ?? ''));
            if ($nip === '' || $nama === '') {
                return sendResponse(422, ['message' => 'NIP dan Nama Lengkap wajib diisi'], 'NIP dan Nama Lengkap wajib diisi');
            }

            $input['nip'] = $nip;
            $input['nama_lengkap'] = $nama;
            $id = $this->mKonfig->saveUser($input);
            return sendResponse(200, ['id' => $id], 'Data pengguna berhasil disimpan');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST /konfigurasi/users/status
     */
    public function updateUserStatus()
    {
        try {
            $input = $this->getRequestInput();

            $id = (int) ($input['id'] ?? 0);
            $statusUser = trim((string) ($input['status_user'] ?? ''));
            if ($id <= 0 || $statusUser === '') {
                return sendResponse(422, ['message' => 'ID dan Status wajib diisi'], 'ID dan Status wajib diisi');
            }

            $normalizedStatus = $this->mKonfig->updateUserStatus($id, $statusUser);
            return sendResponse(200, ['id' => $id, 'status_user' => $normalizedStatus], 'Status pengguna berhasil diperbarui');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST /konfigurasi/users/reset-password
     */
    public function resetPassword()
    {
        try {
            $input = $this->getRequestInput();

            $id = (int) ($input['id'] ?? 0);
            $password = trim((string) ($input['password'] ?? ''));
            if ($id <= 0 || $password === '') {
                return sendResponse(422, ['message' => 'ID dan Password Baru wajib diisi'], 'ID dan Password Baru wajib diisi');
            }

            $this->mKonfig->resetPassword($id, $password);
            return sendResponse(200, ['id' => $id], 'Password pengguna berhasil direset');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST/DELETE /konfigurasi/users/delete/(:num)
     * POST /konfigurasi/users/delete
     */
    public function deleteUser($id = null)
    {
        try {
            if ($id === null || trim((string) $id) === '') {
                $input = $this->getRequestInput();
                $id = $input['id'] ?? null;
            }
            $id = (int) $id;
            if ($id <= 0) {
                return sendResponse(422, ['message' => 'ID Pengguna wajib diisi'], 'ID Pengguna wajib diisi');
            }

            $this->mKonfig->deleteUser($id);
            return sendResponse(200, ['id' => $id], 'Pengguna berhasil dihapus');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /* ============================================================
     * ROLES (user_level)
     * ============================================================ */

    /**
     * GET /konfigurasi/roles
     * GET /konfigurasi/roles/list
     */
    public function getRoles()
    {
        try {
            $roles = $this->mKonfig->getRoles();
            return sendResponse(200, $roles);
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST /konfigurasi/roles/save
     */
    public function saveRole()
    {
        try {
            $input = $this->getRequestInput();
            $level = trim((string) ($input['LEVEL'] ?? $input['level'] ?? ''));
            if ($level === '') {
                return sendResponse(422, ['message' => 'Nama Level Role wajib diisi'], 'Nama Level Role wajib diisi');
            }
            $input['LEVEL'] = $level;

            $id = $this->mKonfig->saveRole($input);
            return sendResponse(200, ['id' => $id], 'Role berhasil disimpan');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST/DELETE /konfigurasi/roles/delete/(:num)
     * POST /konfigurasi/roles/delete
     */
    public function deleteRole($id = null)
    {
        try {
            if ($id === null || trim((string) $id) === '') {
                $input = $this->getRequestInput();
                $id = $input['id'] ?? $input['ID'] ?? null;
            }
            $id = (int) $id;
            if ($id <= 0) {
                return sendResponse(422, ['message' => 'ID Role tidak valid'], 'ID Role tidak valid');
            }

            $this->mKonfig->deleteRole($id);
            return sendResponse(200, ['id' => $id], 'Role berhasil dihapus');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /* ============================================================
     * KELOMPOK KERJA (kelompok)
     * ============================================================ */

    /**
     * GET /konfigurasi/kelompok
     * GET /konfigurasi/kelompok/list
     */
    public function getKelompok()
    {
        try {
            $search = trim((string) ($this->request->getGet('search') ?? ''));
            $kelompok = $this->mKonfig->getKelompok($search);
            return sendResponse(200, $kelompok);
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST /konfigurasi/kelompok/save
     */
    public function saveKelompok()
    {
        try {
            $input = $this->getRequestInput();

            $namaKelompok = trim((string) ($input['KELOMPOK'] ?? $input['kelompok'] ?? $input['nama_kelompok'] ?? ''));
            if ($namaKelompok === '') {
                return sendResponse(422, ['message' => 'Nama Kelompok wajib diisi'], 'Nama Kelompok wajib diisi');
            }

            $input['KELOMPOK'] = $namaKelompok;
            $id = $this->mKonfig->saveKelompok($input);
            return sendResponse(200, ['id' => $id, 'KD_KELOMPOK' => $id, 'KELOMPOK' => $namaKelompok], 'Data kelompok berhasil disimpan');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST/DELETE /konfigurasi/kelompok/delete/(:segment)
     * POST /konfigurasi/kelompok/delete
     */
    public function deleteKelompok($id = null)
    {
        try {
            if ($id === null || trim((string) $id) === '') {
                $input = $this->getRequestInput();
                $id = $input['id'] ?? $input['kd_kelompok'] ?? $input['KD_KELOMPOK'] ?? null;
            }

            $id = trim((string) $id);
            if ($id === '') {
                return sendResponse(422, ['message' => 'Kode Kelompok wajib diisi'], 'Kode Kelompok wajib diisi');
            }

            $this->mKonfig->deleteKelompok($id);
            return sendResponse(200, ['id' => $id], 'Data kelompok berhasil dihapus');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /* ============================================================
     * HAK AKSES MATRIX
     * ============================================================ */

    /**
     * GET /konfigurasi/hak-akses/matrix/(:num)
     * GET /konfigurasi/hak-akses/matrix
     */
    public function getHakAkses($idUserLevel = null)
    {
        try {
            if ($idUserLevel === null || trim((string) $idUserLevel) === '') {
                $idUserLevel = $this->request->getGet('id_user_level')
                    ?? $this->request->getGet('level')
                    ?? null;
            }
            $idInt = filter_var($idUserLevel, FILTER_VALIDATE_INT);
            if ($idInt === false || $idInt <= 0) {
                return sendResponse(422, ['message' => 'ID User Level tidak valid'], 'ID User Level tidak valid');
            }
            $matrix = $this->mKonfig->getHakAksesMatrix($idInt);
            return sendResponse(200, $matrix);
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST /konfigurasi/hak-akses/toggle
     */
    public function saveHakAkses()
    {
        try {
            $input = $this->getRequestInput();

            $idUserLevel = filter_var($input['id_user_level'] ?? null, FILTER_VALIDATE_INT);
            $idMenu = filter_var($input['id_menu'] ?? null, FILTER_VALIDATE_INT);
            $field = trim((string) ($input['field'] ?? 'flag_view'));
            $value = $this->toBoolFlag($input['value'] ?? 0);

            if ($idUserLevel === false || $idUserLevel <= 0 || $idMenu === false || $idMenu <= 0 || $field === '') {
                return sendResponse(422, ['message' => 'Parameter hak akses tidak valid'], 'Parameter hak akses tidak valid');
            }

            $validFields = ['flag_view', 'flag_add', 'flag_edit', 'flag_delete'];
            if (!in_array($field, $validFields, true)) {
                return sendResponse(422, ['message' => 'Field hak akses tidak valid'], 'Field hak akses tidak valid');
            }

            $this->mKonfig->saveHakAksesSingle($idUserLevel, $idMenu, $field, $value);
            return sendResponse(200, [
                'id_user_level' => (int) $idUserLevel,
                'id_menu'       => (int) $idMenu,
                'field'         => $field,
                'value'         => $value,
            ], 'Hak akses berhasil diperbarui');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST /konfigurasi/hak-akses/save-batch
     */
    public function saveHakAksesBatch()
    {
        try {
            $input = $this->getRequestInput();

            $idUserLevel = filter_var($input['id_user_level'] ?? null, FILTER_VALIDATE_INT);
            $items = $input['items'] ?? [];

            if (is_string($items)) {
                $decodedItems = json_decode($items, true);
                if (!is_array($decodedItems)) {
                    $decodedItemsBase64 = base64_decode($items, true);
                    $decodedItems = $decodedItemsBase64 === false
                        ? null
                        : json_decode($decodedItemsBase64, true);
                }
                $items = $decodedItems;
            }

            if ($idUserLevel === false || $idUserLevel <= 0 || !is_array($items)) {
                return sendResponse(422, ['message' => 'Data batch hak akses tidak valid'], 'Data batch hak akses tidak valid');
            }
            if (count($items) > 500) {
                return sendResponse(422, ['message' => 'Maksimal 500 item hak akses per permintaan'], 'Maksimal 500 item hak akses per permintaan');
            }

            $savedCount = $this->mKonfig->saveHakAksesBatch($idUserLevel, $items);
            return sendResponse(200, ['id_user_level' => (int) $idUserLevel, 'count' => $savedCount], 'Semua perubahan hak akses berhasil disimpan');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /* ============================================================
     * STANDARISASI JAM KERJA
     * ============================================================ */

    /**
     * GET /konfigurasi/standarisasi
     * GET /konfigurasi/standarisasi/list
     */
    public function getStandarisasi()
    {
        try {
            $search = trim((string) ($this->request->getGet('search') ?? ''));
            $data = $this->mKonfig->getStandarisasi($search);
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST /konfigurasi/standarisasi/save
     */
    public function saveStandarisasi()
    {
        try {
            $input = $this->getRequestInput();

            $namaShift = trim((string) ($input['STANDARISASI'] ?? $input['standarisasi'] ?? $input['nama_standarisasi'] ?? ''));
            if ($namaShift === '') {
                return sendResponse(422, ['message' => 'Standarisasi wajib diisi'], 'Standarisasi wajib diisi');
            }

            $id = $this->mKonfig->saveStandarisasi($input);
            return sendResponse(200, ['id' => $id, 'KD_STANDARISASI' => $id], 'Data standarisasi berhasil disimpan');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST/DELETE /konfigurasi/standarisasi/delete/(:segment)
     * POST /konfigurasi/standarisasi/delete
     */
    public function deleteStandarisasi($id = null)
    {
        try {
            if ($id === null || trim((string) $id) === '') {
                $input = $this->getRequestInput();
                $id = $input['id'] ?? $input['kd_standarisasi'] ?? $input['KD_STANDARISASI'] ?? null;
            }

            $id = trim((string) $id);
            if ($id === '') {
                return sendResponse(422, ['message' => 'Kode Standarisasi wajib diisi'], 'Kode Standarisasi wajib diisi');
            }

            $this->mKonfig->deleteStandarisasi($id);
            return sendResponse(200, ['id' => $id], 'Data standarisasi berhasil dihapus');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /* ============================================================
     * JADWAL ADMINISTRASI / STANDARISASI ADMINISTRASI
     * ============================================================ */

    /**
     * GET /konfigurasi/administrasi/list
     * GET /konfigurasi/jadwal-admin/list
     */
    public function getJadwalAdministrasi()
    {
        try {
            $search = trim((string) ($this->request->getGet('search') ?? ''));
            $data = $this->mKonfig->getJadwalAdministrasi($search);
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST /konfigurasi/administrasi/save
     * POST /konfigurasi/jadwal-admin/save
     */
    public function saveJadwalAdministrasi()
    {
        try {
            $input = $this->getRequestInput();

            $kdStandarisasi = trim((string) ($input['KD_STANDARISASI'] ?? $input['kd_standarisasi'] ?? $input['shift'] ?? ''));
            $hari = trim((string) ($input['HARI'] ?? $input['hari'] ?? ''));
            if ($kdStandarisasi === '' || $hari === '') {
                return sendResponse(422, ['message' => 'Shift dan Hari wajib diisi'], 'Shift dan Hari wajib diisi');
            }

            $id = $this->mKonfig->saveJadwalAdministrasi($input);
            return sendResponse(200, ['id' => $id, 'ID' => $id], 'Standarisasi administrasi berhasil disimpan');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST/DELETE /konfigurasi/administrasi/delete/(:num)
     * POST /konfigurasi/administrasi/delete
     */
    public function deleteJadwalAdministrasi($id = null)
    {
        try {
            if ($id === null || trim((string) $id) === '') {
                $input = $this->getRequestInput();
                $id = $input['id'] ?? $input['ID'] ?? null;
            }
            $id = (int) $id;
            if ($id <= 0) {
                return sendResponse(422, ['message' => 'ID Standarisasi Administrasi wajib diisi'], 'ID Standarisasi Administrasi wajib diisi');
            }

            $this->mKonfig->deleteJadwalAdministrasi($id);
            return sendResponse(200, ['id' => $id], 'Standarisasi administrasi berhasil dihapus');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /* ============================================================
     * TARGET JAM KERJA SKP
     * ============================================================ */

    /**
     * GET /konfigurasi/target
     * GET /konfigurasi/target/list
     */
    public function getTarget()
    {
        try {
            $data = $this->mKonfig->getTarget();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST /konfigurasi/target/save
     */
    public function saveTarget()
    {
        try {
            $input = $this->getRequestInput();
            if (empty($input['KD_STANDARISASI']) || !isset($input['TARGET']) || trim((string) $input['TARGET']) === '') {
                return sendResponse(422, ['message' => 'Shift Standarisasi dan Target Jam Kerja wajib diisi'], 'Shift Standarisasi dan Target Jam Kerja wajib diisi');
            }

            $id = $this->mKonfig->saveTarget($input);
            return sendResponse(200, ['id' => $id], 'Target jam kerja berhasil disimpan');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST/DELETE /konfigurasi/target/delete/(:num)
     * POST /konfigurasi/target/delete
     */
    public function deleteTarget($id = null)
    {
        try {
            if ($id === null || trim((string) $id) === '') {
                $input = $this->getRequestInput();
                $id = $input['id'] ?? $input['KD_TARGET'] ?? $input['kd_target'] ?? null;
            }
            $id = (int) $id;
            if ($id <= 0) {
                return sendResponse(422, ['message' => 'ID Target tidak valid'], 'ID Target tidak valid');
            }

            $this->mKonfig->deleteTarget($id);
            return sendResponse(200, ['id' => $id], 'Target jam kerja berhasil dihapus');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /* ============================================================
     * SETTING & PEJABAT RS
     * ============================================================ */

    /**
     * GET /konfigurasi/settings
     * GET /konfigurasi/settings/list
     */
    public function getSettings()
    {
        try {
            $data = $this->mKonfig->getSettings();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST /konfigurasi/settings/save
     */
    public function saveSetting()
    {
        try {
            $input = $this->getRequestInput();
            $this->mKonfig->saveSetting($input);
            return sendResponse(200, ['updated' => true], 'Pengaturan pejabat/sistem berhasil diperbarui');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /* ============================================================
     * APPROVAL ROUTING
     * ============================================================ */

    /**
     * GET /konfigurasi/approval
     * GET /konfigurasi/approval/list
     */
    public function getApproval()
    {
        try {
            $search = trim((string) ($this->request->getGet('search') ?? ''));
            $page = max(1, (int) ($this->request->getGet('page') ?? 1));
            $perPageRaw = (int) ($this->request->getGet('per_page') ?? 10);
            $perPage = min(200, max(1, $perPageRaw > 0 ? $perPageRaw : 10));

            $result = $this->mKonfig->getApprovalRoutes($search, $page, $perPage);
            return sendResponse(200, [
                'routes'   => $result['routes'],
                'total'    => $result['total'],
                'page'     => $result['page'],
                'per_page' => $result['perPage'],
            ]);
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST /konfigurasi/approval/save
     */
    public function saveApproval()
    {
        try {
            $input = $this->getRequestInput();
            $nip = trim((string) ($input['nip'] ?? ''));
            $nipAtasan = trim((string) ($input['nip_atasan'] ?? ''));
            if ($nip === '' || $nipAtasan === '') {
                return sendResponse(422, ['message' => 'Pegawai dan Atasan wajib dipilih'], 'Pegawai dan Atasan wajib dipilih');
            }
            $input['nip'] = $nip;
            $input['nip_atasan'] = $nipAtasan;

            $id = $this->mKonfig->saveApprovalRoute($input);
            return sendResponse(200, ['id' => $id], 'Routing hirarki approval berhasil disimpan');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }

    /**
     * POST/DELETE /konfigurasi/approval/delete/(:num)
     * POST /konfigurasi/approval/delete
     */
    public function deleteApproval($id = null)
    {
        try {
            if ($id === null || trim((string) $id) === '') {
                $input = $this->getRequestInput();
                $id = $input['id'] ?? $input['id_route'] ?? null;
            }
            $id = (int) $id;
            if ($id <= 0) {
                return sendResponse(422, ['message' => 'ID Routing approval tidak valid'], 'ID Routing approval tidak valid');
            }

            $this->mKonfig->deleteApprovalRoute($id);
            return sendResponse(200, ['id' => $id], 'Routing approval berhasil dihapus');
        } catch (\Throwable $th) {
            return $this->handleException($th, __FUNCTION__);
        }
    }
}
