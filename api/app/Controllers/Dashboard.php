<?php

namespace App\Controllers;

use App\Controllers\BaseController;
use App\Models\MDashboard;

class Dashboard extends BaseController
{
    protected MDashboard $dashboardModel;

    public function __construct()
    {
        helper('response');
        $this->dashboardModel = new MDashboard();
    }

    /**
     * Bundle all dashboard data for instant SPA initialization
     */
    public function all(): string
    {
        try {
            $data = [
                'summary' => $this->dashboardModel->getSummary(),
                'bagian' => $this->dashboardModel->getPegawaiByBagian(),
                'pertumbuhan' => $this->dashboardModel->getPertumbuhanPegawai(),
                'status_pegawai' => $this->dashboardModel->getStatusPegawaiDistribution(),
                'pendidikan' => $this->dashboardModel->getPendidikanDistribution(),
                'kehadiran' => $this->dashboardModel->getKehadiranSummary(),
            ];
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            log_message('error', 'Dashboard::all error: ' . $th->getMessage());
            return sendResponse(500, [], 'Terjadi kesalahan saat memuat data dashboard.');
        }
    }

    public function summary(): string
    {
        try {
            $data = $this->dashboardModel->getSummary();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            log_message('error', 'Dashboard::summary error: ' . $th->getMessage());
            return sendResponse(500, [], 'Terjadi kesalahan saat memuat data dashboard.');
        }
    }

    public function bagian(): string
    {
        try {
            $data = $this->dashboardModel->getPegawaiByBagian();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            log_message('error', 'Dashboard::bagian error: ' . $th->getMessage());
            return sendResponse(500, [], 'Terjadi kesalahan saat memuat data dashboard.');
        }
    }

    public function pertumbuhan(): string
    {
        try {
            $data = $this->dashboardModel->getPertumbuhanPegawai();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            log_message('error', 'Dashboard::pertumbuhan error: ' . $th->getMessage());
            return sendResponse(500, [], 'Terjadi kesalahan saat memuat data dashboard.');
        }
    }

    public function statusPegawai(): string
    {
        try {
            $data = $this->dashboardModel->getStatusPegawaiDistribution();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            log_message('error', 'Dashboard::statusPegawai error: ' . $th->getMessage());
            return sendResponse(500, [], 'Terjadi kesalahan saat memuat data dashboard.');
        }
    }

    public function pendidikan(): string
    {
        try {
            $data = $this->dashboardModel->getPendidikanDistribution();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            log_message('error', 'Dashboard::pendidikan error: ' . $th->getMessage());
            return sendResponse(500, [], 'Terjadi kesalahan saat memuat data dashboard.');
        }
    }

    public function kehadiran(): string
    {
        try {
            $data = $this->dashboardModel->getKehadiranSummary();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            log_message('error', 'Dashboard::kehadiran error: ' . $th->getMessage());
            return sendResponse(500, [], 'Terjadi kesalahan saat memuat data dashboard.');
        }
    }

    public function detailUltah(): string
    {
        try {
            $bulanParam = trim((string) ($this->request->getGet('bulan') ?? ''));
            if ($bulanParam === '0') {
                $bulan = false;
            } elseif (ctype_digit($bulanParam) && (int) $bulanParam >= 1 && (int) $bulanParam <= 12) {
                $bulan = (int) $bulanParam;
            } else {
                $bulan = true;
            }
            $data = $this->dashboardModel->getDetailUltah($bulan);
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            log_message('error', 'Dashboard::detailUltah error: ' . $th->getMessage());
            return sendResponse(500, [], 'Terjadi kesalahan saat memuat data dashboard.');
        }
    }

    public function detailPensiun(): string
    {
        try {
            $data = $this->dashboardModel->getDetailPensiun();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            log_message('error', 'Dashboard::detailPensiun error: ' . $th->getMessage());
            return sendResponse(500, [], 'Terjadi kesalahan saat memuat data dashboard.');
        }
    }

    public function detailStrSip(): string
    {
        try {
            $data = $this->dashboardModel->getDetailStrSipExpiring();
            return sendResponse(200, $data);
        } catch (\Throwable $th) {
            log_message('error', 'Dashboard::detailStrSip error: ' . $th->getMessage());
            return sendResponse(500, [], 'Terjadi kesalahan saat memuat data dashboard.');
        }
    }
}
