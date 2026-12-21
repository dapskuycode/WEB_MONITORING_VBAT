<?php

namespace Database\Seeders;

use App\Models\HelpFaq;
use App\Models\LegalContent;
use Illuminate\Database\Seeder;

/**
 * Starting texts, copied from the app (about_page.dart, help_center_page.dart) until the final legal texts
 * are approved. Only empty places are filled, so admin edits survive a re-run. The app has no consent text.
 */
class LegalContentSeeder extends Seeder
{
    private const TEXTS = [
        'about' => <<<'TEXT'
            Platform belajar dan belanja untuk teknisi HP. Dikembangkan untuk VBAT dan dinaungi oleh PT Quantum Telematika Nusantara (Quantum Tele).

            Pelopor platform edukasi teknisi ponsel dan telekomunikasi terintegrasi di Indonesia. VBat Ponsel menghadirkan kurikulum berbasis video, dokumen panduan teknis, dan sertifikasi keahlian terstandarisasi industri.
            TEXT,
        'terms' => <<<'TEXT'
            1. Hak Akses & Akun
            Akun VBat Ponsel bersifat personal dan tidak dapat dipindahtangankan.

            2. Hak Cipta & Materi Pelatihan
            Seluruh konten video, dokumen skematik, e-book, dan bahan ajar dilindungi hak cipta PT Quantum Telematika Nusantara.

            3. Skema Langganan & Akses Kursus
            Akses materi premium berlaku sesuai masa aktif paket yang diselesaikan pembayarannya.
            TEXT,
        'privacy' => <<<'TEXT'
            PT Quantum Telematika Nusantara berkomitmen melindungi privasi data pribadi Anda:

            1. Pengumpulan Data
            Kami mengumpulkan nama, email, telepon, dan riwayat pelatihan untuk sertifikasi keahlian.

            2. Keamanan Data & Penyimpanan
            Token autentikasi disimpan menggunakan penyimpanan terenkripsi pada perangkat Anda.

            3. Perlindungan Rekaman Layar
            Aplikasi dilengkapi proteksi keamanan layar saat memutar konten berhak cipta.
            TEXT,
    ];

    private const FAQS = [
        'Kenapa video tidak bisa dipercepat?' => 'Materi pokok wajib ditonton minimal 70% sebagai syarat sertifikat, jadi tombol percepat dan lewati dimatikan.',
        'Kapan Hardware Solution terbuka?' => 'Panduan Hardware Solution terbuka setelah kamu menyelesaikan syarat belajar dasar di kelas terkait.',
        'Apa yang terjadi setelah Januari 2027?' => 'Sertifikat dan KTA digital tetap aktif seumur hidup, sementara akses materi video terbaru mengikuti status langganan aktif.',
        'Bagaimana memverifikasi sertifikat?' => 'Pindai QR pada sertifikat atau KTA digital untuk membuka halaman verifikasi publik resmi VBAT Ponsel.',
        'Bagaimana cara klaim garansi baterai/LCD?' => 'Pastikan segel distributor tidak rusak. Sertakan video unboxing dan tes nyala produk lalu hubungi tim retur mitra via marketplace terkait.',
        'Metode pembayaran apa saja yang tersedia?' => 'Mendukung Transfer Bank, Virtual Account, E-Wallet, dan QRIS melalui Midtrans.',
    ];

    public function run(): void
    {
        foreach (self::TEXTS as $type => $content) {
            if (! LegalContent::where('type', $type)->exists()) {
                LegalContent::create(['type' => $type, 'version' => '1.0', 'content' => $content, 'published_at' => now()]);
            }
        }

        // All or nothing: matching by question would add an edited question a second time.
        if (HelpFaq::exists()) {
            return;
        }
        $order = 0;
        foreach (self::FAQS as $question => $answer) {
            HelpFaq::create(['category' => 'Umum', 'question' => $question, 'answer' => $answer, 'sort_order' => ++$order, 'is_active' => true]);
        }
    }
}
