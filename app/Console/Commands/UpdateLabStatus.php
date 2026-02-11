<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Lab;
use App\Models\LaporanLab;
use Carbon\Carbon;

class UpdateLabStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:update-lab-status';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update lab status and expire reports based on current time';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting lab status update...');

        $currentTime = Carbon::now('Asia/Jakarta')->toTimeString(); // HH:MM:SS
        $currentDate = Carbon::now('Asia/Jakarta')->toDateString(); // YYYY-MM-DD

        // 1. Update semua laporan dari hari sebelumnya menjadi expired
        $expiredLabIds = LaporanLab::whereDate('created_at', '<', $currentDate)
            ->where('exp', false)
            ->pluck('lab_id')
            ->toArray();

        if (!empty($expiredLabIds)) {
            $count = LaporanLab::whereDate('created_at', '<', $currentDate)
                ->where('exp', false)
                ->update(['exp' => true]);

            $this->info("Expired $count reports from previous days.");

            // 2. Update status lab jika lab_id ada di daftar expired
            foreach ($expiredLabIds as $labId) {
                $lab = Lab::find($labId);
                if (!$lab)
                    continue;

                // Cek apakah ada laporan berjalan hari ini untuk lab ini
                $laporanBerjalan = LaporanLab::whereDate('created_at', $currentDate)
                    ->where('exp', false)
                    ->where('lab_id', $lab->id)
                    ->exists();

                if (!$laporanBerjalan) {
                    $lab->used = false;
                    $lab->user_id = null;
                    $lab->save();
                    $this->info("Set lab {$lab->name} to not used.");
                }
            }
        }

        // 3. Update laporan selesai menjadi expired
        $laporanSelesai = LaporanLab::whereDate('created_at', $currentDate)
            ->where('jam_selesai', '<', $currentTime)
            ->where('exp', false)
            ->orderBy('jam_selesai', 'asc')
            ->get();

        if ($laporanSelesai->isNotEmpty()) {
            foreach ($laporanSelesai as $laporan) {
                $laporan->exp = true;
                $laporan->save();

                // Set lab terkait menjadi "tidak digunakan"
                $lab = Lab::find($laporan->lab_id);
                if ($lab) {
                    $lab->used = false;
                    $lab->user_id = null;
                    $lab->save();
                    $this->info("Expired report for lab {$lab->name} and set to not used.");
                }
            }
        }

        // 4. SET LAB SEDANG DIGUNAKAN JIKA ADA LAPORAN BERJALAN
        $laporanBerjalan = LaporanLab::whereDate('created_at', $currentDate)
            ->whereTime('jam_mulai', '<=', $currentTime)
            ->whereTime('jam_selesai', '>=', $currentTime)
            ->where('exp', false)
            ->get();

        if ($laporanBerjalan->isNotEmpty()) {
            foreach ($laporanBerjalan as $laporan) {
                $lab = Lab::find($laporan->lab_id);
                if ($lab) {
                    $lab->used = true;
                    $lab->save();
                    $this->info("Set lab {$lab->name} to used.");
                }
            }
        }

        $this->info('Lab status update completed.');
    }
}
