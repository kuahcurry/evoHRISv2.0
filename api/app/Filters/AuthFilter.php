<?php

namespace App\Filters;

use App\Models\MLogin;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    private static ?array $currentUser = null;

    public static function user(): ?array
    {
        return self::$currentUser;
    }

    public static function setUser(?array $user): void
    {
        self::$currentUser = $user;
    }

    public static function extractToken(RequestInterface $request): ?string
    {
        $xToken = trim((string) $request->getHeaderLine('X-Token'));
        if ($xToken !== '' && strtolower($xToken) !== 'null' && strtolower($xToken) !== 'undefined') {
            return $xToken;
        }

        $authHeader = trim((string) $request->getHeaderLine('Authorization'));
        if (stripos($authHeader, 'Bearer ') === 0) {
            $bearer = trim(substr($authHeader, 7));
            if ($bearer !== '' && strtolower($bearer) !== 'null') {
                return $bearer;
            }
        }

        $cookieToken = $_COOKIE['evohris_token'] ?? '';
        if (is_string($cookieToken) && trim($cookieToken) !== '') {
            return trim($cookieToken);
        }

        $queryToken = $request->getGet('token');
        if (is_string($queryToken) && trim($queryToken) !== '') {
            return trim($queryToken);
        }

        return null;
    }

    public function before(RequestInterface $request, $arguments = null)
    {
        if (strtolower($request->getMethod()) === 'options') {
            return null;
        }

        $token   = self::extractToken($request);
        $mLogin  = new MLogin();
        $userRow = $mLogin->verifyToken($token);

        if (!$userRow) {
            self::$currentUser = null;

            $accept = strtolower((string) $request->getHeaderLine('Accept'));
            $uri    = strtolower((string) $request->getUri()->getPath());
            $isPrintOrHtml = (str_contains($uri, 'cetak') || str_contains($uri, 'export'))
                && str_contains($accept, 'text/html')
                && !str_contains($accept, 'application/json');

            $response = service('response');
            if ($isPrintOrHtml) {
                $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Sesi Berakhir</title></head>'
                    . '<body style="font-family:sans-serif;padding:2rem;text-align:center;">'
                    . '<h3>Sesi login Anda telah berakhir</h3>'
                    . '<p>Silakan login kembali untuk mengakses halaman cetak atau ekspor ini.</p>'
                    . '<p><a href="../login.html">Kembali ke Halaman Login</a></p>'
                    . '</body></html>';
                return $response->setStatusCode(401)->setContentType('text/html')->setBody($html);
            }

            return $response
                ->setStatusCode(401)
                ->setJSON([
                    'code'     => 401,
                    'status'   => 'error',
                    'loadtime' => 0,
                    'data'     => null,
                    'rows'     => [],
                    'message'  => 'Unauthorized: sesi login berakhir atau token tidak valid',
                ]);
        }

        self::$currentUser = $userRow;
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // No post-processing required
    }
}
