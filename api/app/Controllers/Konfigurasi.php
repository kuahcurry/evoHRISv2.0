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
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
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
            $page = (int) ($this->request->getGet('page') ?? 1);
            $perPage = (int) ($this->request->getGet('per_page') ?? 0);

            $result = $this->mKonfig->getUsers($search, $roleId, $status, $page, $perPage);
            return sendResponse(200, $result['users']);
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * GET /konfigurasi/users/detail/(:num)
     */
    public function getUserDetail($id)
    {
        try {
            $data = $this->mKonfig->getUserDetail($id);
            if (!$data) {
                return sendResponse(404, ['message' => 'User tidak ditemukan'], 'User tidak ditemukan');
            }
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * POST /konfigurasi/users/save
     */
    public function saveUser()
    {
        try {
            $input = $this->request->getJSON(true);
            if (!is_array($input) || empty($input)) {
                $input = $this->request->getPost();
            }
            if (!is_array($input)) {
                $input = [];
            }

            $nip = trim((string) ($input['nip'] ?? $input['user_nip'] ?? ''));
            $nama = trim((string) ($input['nama_lengkap'] ?? $input['nama'] ?? ''));
            if ($nip === '' || $nama === '') {
                return sendResponse(400, ['message' => 'NIP dan Nama Lengkap wajib diisi'], 'NIP dan Nama Lengkap wajib diisi');
            }

            $input['nip'] = $nip;
            $input['nama_lengkap'] = $nama;
            $id = $this->mKonfig->saveUser($input);
            return sendResponse(200, ['id' => $id], 'Data pengguna berhasil disimpan');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * POST /konfigurasi/users/status
     */
    public function updateUserStatus()
    {
        try {
            $input = $this->request->getJSON(true);
            if (!is_array($input) || empty($input)) {
                $input = $this->request->getPost();
            }
            if (!is_array($input)) {
                $input = [];
            }

            $id = (int) ($input['id'] ?? 0);
            $statusUser = trim((string) ($input['status_user'] ?? ''));
            if ($id <= 0 || $statusUser === '') {
                return sendResponse(400, ['message' => 'ID dan Status wajib diisi'], 'ID dan Status wajib diisi');
            }

            $this->mKonfig->updateUserStatus($id, $statusUser);
            return sendResponse(200, ['id' => $id, 'status_user' => $statusUser], 'Status pengguna berhasil diperbarui');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * POST /konfigurasi/users/reset-password
     */
    public function resetPassword()
    {
        try {
            $input = $this->request->getJSON(true);
            if (!is_array($input) || empty($input)) {
                $input = $this->request->getPost();
            }
            if (!is_array($input)) {
                $input = [];
            }

            $id = (int) ($input['id'] ?? 0);
            $password = trim((string) ($input['password'] ?? ''));
            if ($id <= 0 || $password === '') {
                return sendResponse(400, ['message' => 'ID dan Password Baru wajib diisi'], 'ID dan Password Baru wajib diisi');
            }

            $this->mKonfig->resetPassword($id, $password);
            return sendResponse(200, ['id' => $id], 'Password pengguna berhasil direset');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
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
                $input = $this->request->getJSON(true);
                if (!is_array($input) || empty($input)) {
                    $input = $this->request->getPost();
                }
                $id = $input['id'] ?? null;
            }
            $id = (int) $id;
            if ($id <= 0) {
                return sendResponse(400, ['message' => 'ID Pengguna wajib diisi'], 'ID Pengguna wajib diisi');
            }

            $this->mKonfig->deleteUser($id);
            return sendResponse(200, ['id' => $id], 'Pengguna berhasil dihapus');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /* ============================================================
     * ROLES (user_level)
     * ============================================================ */

    /**
     * GET /konfigurasi/roles/list
     */
    public function getRoles()
    {
        try {
            $roles = $this->mKonfig->getRoles();
            return sendResponse(200, $roles);
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * POST /konfigurasi/roles/save
     */
    public function saveRole()
    {
        try {
            $input = $this->request->getJSON(true);
            if (!is_array($input) || empty($input)) {
                $input = $this->request->getPost();
            }
            if (empty($input['LEVEL'])) {
                return sendResponse(400, ['message' => 'Nama Level Role wajib diisi'], 'Nama Level Role wajib diisi');
            }

            $id = $this->mKonfig->saveRole($input);
            return sendResponse(200, ['id' => $id], 'Role berhasil disimpan');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * DELETE /konfigurasi/roles/delete/(:num)
     */
    public function deleteRole($id)
    {
        try {
            $this->mKonfig->deleteRole($id);
            return sendResponse(200, ['id' => $id], 'Role berhasil dihapus');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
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
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * POST /konfigurasi/kelompok/save
     */
    public function saveKelompok()
    {
        try {
            $input = $this->request->getJSON(true);
            if (!is_array($input) || empty($input)) {
                $input = $this->request->getPost();
            }
            if (!is_array($input)) {
                $input = [];
            }

            $namaKelompok = trim((string) ($input['KELOMPOK'] ?? $input['kelompok'] ?? $input['nama_kelompok'] ?? ''));
            if ($namaKelompok === '') {
                return sendResponse(400, ['message' => 'Nama Kelompok wajib diisi'], 'Nama Kelompok wajib diisi');
            }

            $input['KELOMPOK'] = $namaKelompok;
            $id = $this->mKonfig->saveKelompok($input);
            return sendResponse(200, ['id' => $id, 'KD_KELOMPOK' => $id, 'KELOMPOK' => $namaKelompok], 'Data kelompok berhasil disimpan');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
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
                $input = $this->request->getJSON(true);
                if (!is_array($input) || empty($input)) {
                    $input = $this->request->getPost();
                }
                $id = $input['id'] ?? $input['kd_kelompok'] ?? $input['KD_KELOMPOK'] ?? null;
            }

            $id = trim((string) $id);
            if ($id === '') {
                return sendResponse(400, ['message' => 'Kode Kelompok wajib diisi'], 'Kode Kelompok wajib diisi');
            }

            $this->mKonfig->deleteKelompok($id);
            return sendResponse(200, ['id' => $id], 'Data kelompok berhasil dihapus');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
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
                    ?? 13;
            }
            $matrix = $this->mKonfig->getHakAksesMatrix($idUserLevel);
            return sendResponse(200, $matrix);
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * POST /konfigurasi/hak-akses/toggle
     */
    public function saveHakAkses()
    {
        try {
            $input = $this->request->getJSON(true);
            if (!is_array($input) || empty($input)) {
                $input = $this->request->getPost();
            }
            if (!is_array($input)) {
                $input = [];
            }

            $idUserLevel = $input['id_user_level'] ?? null;
            $idMenu = $input['id_menu'] ?? null;
            $field = $input['field'] ?? 'flag_view';
            $value = $input['value'] ?? 0;

            if (!$idUserLevel || !$idMenu || !$field) {
                return sendResponse(400, ['message' => 'Parameter hak akses tidak lengkap'], 'Parameter hak akses tidak lengkap');
            }

            $this->mKonfig->saveHakAksesSingle($idUserLevel, $idMenu, $field, $value);
            return sendResponse(200, [
                'id_user_level' => (int) $idUserLevel,
                'id_menu'       => (int) $idMenu,
                'field'         => $field,
                'value'         => $value ? 1 : 0,
            ], 'Hak akses berhasil diperbarui');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * POST /konfigurasi/hak-akses/save-batch
     */
    public function saveHakAksesBatch()
    {
        try {
            $input = $this->request->getJSON(true);
            if (!is_array($input) || empty($input)) {
                $input = $this->request->getPost();
            }
            if (!is_array($input)) {
                $input = [];
            }

            $idUserLevel = $input['id_user_level'] ?? null;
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

            if (!$idUserLevel || !is_array($items)) {
                return sendResponse(400, ['message' => 'Data batch hak akses tidak valid'], 'Data batch hak akses tidak valid');
            }

            $this->mKonfig->saveHakAksesBatch($idUserLevel, $items);
            return sendResponse(200, ['id_user_level' => (int) $idUserLevel, 'count' => count($items)], 'Semua perubahan hak akses berhasil disimpan');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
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
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * POST /konfigurasi/standarisasi/save
     */
    public function saveStandarisasi()
    {
        try {
            $input = $this->request->getJSON(true);
            if (!is_array($input) || empty($input)) {
                $input = $this->request->getPost();
            }
            if (!is_array($input)) {
                $input = [];
            }

            $namaShift = trim((string) ($input['STANDARISASI'] ?? $input['standarisasi'] ?? $input['nama_standarisasi'] ?? ''));
            if ($namaShift === '') {
                return sendResponse(400, ['message' => 'Standarisasi wajib diisi'], 'Standarisasi wajib diisi');
            }

            $id = $this->mKonfig->saveStandarisasi($input);
            return sendResponse(200, ['id' => $id, 'KD_STANDARISASI' => $id], 'Data standarisasi berhasil disimpan');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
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
                $input = $this->request->getJSON(true);
                if (!is_array($input) || empty($input)) {
                    $input = $this->request->getPost();
                }
                $id = $input['id'] ?? $input['kd_standarisasi'] ?? $input['KD_STANDARISASI'] ?? null;
            }

            $id = trim((string) $id);
            if ($id === '') {
                return sendResponse(400, ['message' => 'Kode Standarisasi wajib diisi'], 'Kode Standarisasi wajib diisi');
            }

            $this->mKonfig->deleteStandarisasi($id);
            return sendResponse(200, ['id' => $id], 'Data standarisasi berhasil dihapus');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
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
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * POST /konfigurasi/administrasi/save
     * POST /konfigurasi/jadwal-admin/save
     */
    public function saveJadwalAdministrasi()
    {
        try {
            $input = $this->request->getJSON(true);
            if (!is_array($input) || empty($input)) {
                $input = $this->request->getPost();
            }
            if (!is_array($input)) {
                $input = [];
            }

            $kdStandarisasi = trim((string) ($input['KD_STANDARISASI'] ?? $input['kd_standarisasi'] ?? $input['shift'] ?? ''));
            $hari = trim((string) ($input['HARI'] ?? $input['hari'] ?? ''));
            if ($kdStandarisasi === '' || $hari === '') {
                return sendResponse(400, ['message' => 'Shift dan Hari wajib diisi'], 'Shift dan Hari wajib diisi');
            }

            $id = $this->mKonfig->saveJadwalAdministrasi($input);
            return sendResponse(200, ['id' => $id, 'ID' => $id], 'Standarisasi administrasi berhasil disimpan');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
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
                $input = $this->request->getJSON(true);
                if (!is_array($input) || empty($input)) {
                    $input = $this->request->getPost();
                }
                $id = $input['id'] ?? $input['ID'] ?? null;
            }
            $id = (int) $id;
            if ($id <= 0) {
                return sendResponse(400, ['message' => 'ID Standarisasi Administrasi wajib diisi'], 'ID Standarisasi Administrasi wajib diisi');
            }

            $this->mKonfig->deleteJadwalAdministrasi($id);
            return sendResponse(200, ['id' => $id], 'Standarisasi administrasi berhasil dihapus');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /* ============================================================
     * TARGET JAM KERJA SKP
     * ============================================================ */

    /**
     * GET /konfigurasi/target/list
     */
    public function getTarget()
    {
        try {
            $data = $this->mKonfig->getTarget();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * POST /konfigurasi/target/save
     */
    public function saveTarget()
    {
        try {
            $input = $this->request->getJSON(true) ?? $this->request->getPost();
            if (empty($input['KD_STANDARISASI']) || !isset($input['TARGET'])) {
                return sendResponse(400, ['message' => 'Shift Standarisasi dan Target Jam Kerja wajib diisi'], 'Shift Standarisasi dan Target Jam Kerja wajib diisi');
            }

            $id = $this->mKonfig->saveTarget($input);
            return sendResponse(200, ['id' => $id], 'Target jam kerja berhasil disimpan');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * DELETE /konfigurasi/target/delete/(:num)
     */
    public function deleteTarget($id)
    {
        try {
            $this->mKonfig->deleteTarget($id);
            return sendResponse(200, ['id' => $id], 'Target jam kerja berhasil dihapus');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /* ============================================================
     * SETTING & PEJABAT RS
     * ============================================================ */

    /**
     * GET /konfigurasi/settings/list
     */
    public function getSettings()
    {
        try {
            $data = $this->mKonfig->getSettings();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * POST /konfigurasi/settings/save
     */
    public function saveSetting()
    {
        try {
            $input = $this->request->getJSON(true) ?? $this->request->getPost();
            $this->mKonfig->saveSetting($input);
            return sendResponse(200, ['updated' => true], 'Pengaturan pejabat/sistem berhasil diperbarui');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /* ============================================================
     * APPROVAL ROUTING
     * ============================================================ */

    /**
     * GET /konfigurasi/approval/list
     */
    public function getApproval()
    {
        try {
            $search = $this->request->getGet('search') ?? '';
            $page = (int)($this->request->getGet('page') ?? 1);
            $perPage = (int)($this->request->getGet('per_page') ?? 10);

            $result = $this->mKonfig->getApprovalRoutes($search, $page, $perPage);
            return sendResponse(200, [
                'routes'   => $result['routes'],
                'total'    => $result['total'],
                'page'     => $result['page'],
                'per_page' => $result['perPage'],
            ]);
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * POST /konfigurasi/approval/save
     */
    public function saveApproval()
    {
        try {
            $input = $this->request->getJSON(true) ?? $this->request->getPost();
            if (empty($input['nip']) || empty($input['nip_atasan'])) {
                return sendResponse(400, ['message' => 'Pegawai dan Atasan wajib dipilih'], 'Pegawai dan Atasan wajib dipilih');
            }

            $id = $this->mKonfig->saveApprovalRoute($input);
            return sendResponse(200, ['id' => $id], 'Routing hirarki approval berhasil disimpan');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }

    /**
     * DELETE /konfigurasi/approval/delete/(:num)
     */
    public function deleteApproval($id)
    {
        try {
            $this->mKonfig->deleteApprovalRoute($id);
            return sendResponse(200, ['id' => $id], 'Routing approval berhasil dihapus');
        } catch (\Throwable $th) {
            return sendResponse(500, ['message' => $th->getMessage()], $th->getMessage());
        }
    }
}
