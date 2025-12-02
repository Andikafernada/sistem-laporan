<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use App\Mail\NotifikasiLaporan;

class CekLaporan extends Command
{
    protected $signature = 'laporan:cek';
    protected $description = 'Audit Laporan Bulanan (Production)';

    public function handle()
    {
        $this->info("🚀 Memulai Audit Laporan...");

        $users = User::all();
        
        $listBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];

        // Cek sampai bulan Desember (Bisa diganti: (int) date('n') jika ingin dinamis)
        $bulanSekarang = 12; 

        foreach ($users as $user) {
            $this->info("---------------------------------------------");
            $this->info("👤 User: {$user->name}");

            $linkCsv = $user->google_sheet_link;
            if (empty($linkCsv)) {
                $this->warn("   -> Skip: User ini belum menyetor Link Google Sheet.");
                continue;
            }

            // 1. DOWNLOAD CSV (Fitur Stabilizer: Retry 3x)
            try {
                $urlAntiCache = $linkCsv . '&t=' . time();
                
                $response = Http::withoutVerifying()
                                ->timeout(30)
                                ->retry(3, 2000) 
                                ->get($urlAntiCache);

                if ($response->failed()) throw new \Exception("Gagal akses link (Private/Rusak).");
                
                $tempPath = storage_path('app/temp_laporan.csv');
                file_put_contents($tempPath, $response->body());

            } catch (\Exception $e) {
                $this->error("   ❌ Gagal Download: " . $e->getMessage());
                continue;
            }

            // 2. BACA CSV
            $rows = [];
            if (($handle = fopen($tempPath, "r")) !== FALSE) {
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    $rows[] = $data;
                }
                fclose($handle);
            }
            @unlink($tempPath);

            if (count($rows) < 3) {
                $this->error("   ❌ File Laporan Kosong / Salah Format.");
                continue;
            }

            // 3. LOGIKA DETEKSI KETAT
            $laporanError = []; 

            // Loop Bulan (Jan - Des)
            for ($b = 1; $b <= $bulanSekarang; $b++) {
                $indexKolom = $b + 1; // Sesuaikan dengan kolom Excel (A=0, B=1, C=2=Jan)
                
                // Cek setiap baris kegiatan
                for ($r = 2; $r < count($rows); $r++) {
                    
                    // Ambil Nomor Baris (Kolom A)
                    $nomor = $rows[$r][0] ?? '';
                    $nomor = trim(str_replace('.', '', $nomor)); 

                    // Hanya validasi baris yang ADA NOMORNYA (1, 2, 3...)
                    if (empty($nomor) || !is_numeric($nomor)) {
                        continue; 
                    }

                    $isiSel = $rows[$r][$indexKolom] ?? null;
                    
                    // Jika Kosong/Strip -> Error
                    if (empty($isiSel) || trim($isiSel) == '' || trim($isiSel) == '-') {
                        $laporanError[] = "{$listBulan[$b]} (Kegiatan No {$nomor})";
                        break; // Lanjut ke bulan berikutnya
                    }
                }
            }

            // 4. KEPUTUSAN & NOTIFIKASI
            if (count($laporanError) > 0) {
                $this->error("   ⚠️ Laporan Belum Lengkap.");
                
                // Preview di terminal
                $preview = array_slice($laporanError, 0, 3);
                $this->line("      Detail: " . implode(', ', $preview) . (count($laporanError) > 3 ? ", dst..." : ""));

                // Susun Pesan Email
                $detailError = implode(', ', $laporanError);
                $pesan = "Halo {$user->name}, Sistem mendeteksi laporan Anda BELUM LENGKAP pada bagian: [ $detailError ]. Mohon segera dilengkapi.";

                $this->kirimEmail($user, $pesan);

            } else {
                $this->info("   ✅ Laporan AMAN & LENGKAP.");
            }
        }
    }

    private function kirimEmail($user, $pesanError)
    {
        if ($user->email) {
            $this->warn("      📩 Notifikasi dikirim ke email user.");
            Mail::to($user->email)->send(new NotifikasiLaporan($user->name, $pesanError));
        }
    }
}