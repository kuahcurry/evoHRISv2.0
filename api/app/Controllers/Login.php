<?php

namespace App\Controllers;

use App\Filters\AuthFilter;
use App\Models\MLogin;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class Login extends BaseController
{
    protected MLogin $mLogin;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        helper(['common', 'response']);
        $this->mLogin = new MLogin();
    }

    private function getRequestPayload(): array
    {
        $json = null;
        try {
            $json = $this->request->getJSON(true);
        } catch (\Throwable $e) {
            $json = null;
        }

        if (is_array($json) && !empty($json)) {
            return $json;
        }

        $post = $this->request->getPost();
        return is_array($post) ? $post : [];
    }

    private function setAuthCookie(string $token, int $expiresAt): void
    {
        $isSecure = $this->request->isSecure();
        setcookie('evohris_token', $token, [
            'expires'  => $expiresAt,
            'path'     => '/',
            'httponly' => true,
            'secure'   => $isSecure,
            'samesite' => 'Lax',
        ]);
    }

    private function getVerifiedUser(): ?array
    {
        $userRow = AuthFilter::user();
        if ($userRow) {
            return $userRow;
        }

        $token = AuthFilter::extractToken($this->request);
        if (!$token) {
            return null;
        }

        $userRow = $this->mLogin->verifyToken($token);
        if ($userRow) {
            AuthFilter::setUser($userRow);
        }

        return $userRow;
    }

    public function auth()
    {
        $req      = $this->getRequestPayload();
        $username = (string) ($req['username'] ?? $req['nip'] ?? '');
        $password = (string) ($req['password'] ?? $req['pass'] ?? '');

        $result = $this->mLogin->authenticate($username, $password);

        if (!$result['ok']) {
            return sendResponse($result['code'], ['msg' => $result['message']], $result['message']);
        }

        $this->setAuthCookie((string) $result['token'], time() + MLogin::TOKEN_TTL);

        return sendResponse(200, [$result['user']], 'Login berhasil');
    }

    public function logout()
    {
        $userRow = $this->getVerifiedUser();
        if ($userRow && !empty($userRow['id'])) {
            $this->mLogin->markOffline((int) $userRow['id']);
        }

        $this->setAuthCookie('', time() - 3600);
        AuthFilter::setUser(null);

        return sendResponse(200, ['logged_out' => true], 'Logout berhasil');
    }

    public function check()
    {
        $token   = AuthFilter::extractToken($this->request);
        $userRow = $this->mLogin->verifyToken($token);

        if (!$userRow) {
            $this->setAuthCookie('', time() - 3600);
            return sendResponse(401, ['authenticated' => false], 'Sesi tidak valid atau telah berakhir');
        }

        $payload = $this->mLogin->buildUserSessionPayload($userRow, (string) $token);

        return sendResponse(200, [
            'authenticated' => true,
            'user'          => $payload,
        ], 'Sesi aktif');
    }

    public function privileges()
    {
        $userRow = $this->getVerifiedUser();
        if (!$userRow) {
            return sendResponse(401, null, 'Unauthorized');
        }

        $privileges = $this->mLogin->getUserPrivileges($userRow);
        return sendResponse(200, $privileges, 'OK');
    }

    public function defaultModules()
    {
        $userRow = $this->getVerifiedUser();
        if (!$userRow) {
            return sendResponse(401, null, 'Unauthorized');
        }

        $privileges = $this->mLogin->getUserPrivileges($userRow);
        return sendResponse(200, [
            'instalasi'  => 'rumah_sakit',
            'privileges' => $privileges,
        ], 'OK');
    }

    public function changePassword()
    {
        $userRow = $this->getVerifiedUser();
        if (!$userRow) {
            return sendResponse(401, ['msg' => 'Sesi login berakhir, silakan login ulang'], 'Unauthorized');
        }

        $req         = $this->getRequestPayload();
        $oldPassword = (string) ($req['password_lama'] ?? $req['old_password'] ?? '');
        $newPassword = (string) ($req['password_baru'] ?? $req['new_password'] ?? '');
        $confirmPass = (string) ($req['password_baru_ulangi'] ?? $req['confirm_password'] ?? '');

        if ($confirmPass !== '' && $newPassword !== $confirmPass) {
            return sendResponse(400, ['msg' => 'Konfirmasi password baru tidak cocok'], 'Konfirmasi password baru tidak cocok');
        }

        $res = $this->mLogin->changePassword((int) $userRow['id'], $oldPassword, $newPassword);

        if ($res['ok']) {
            $this->mLogin->markOffline((int) $userRow['id']);
            $this->setAuthCookie('', time() - 3600);
        }

        return sendResponse($res['code'], ['msg' => $res['message']], $res['message']);
    }
}
