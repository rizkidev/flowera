<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\BlockedUser;
use App\Models\Conversation;
use App\Models\Division;
use App\Models\LinkedDevice;
use App\Models\Message;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['slug' => 'super_admin', 'name' => 'Super Admin', 'description' => 'Akses penuh seluruh sistem', 'is_system' => true],
            ['slug' => 'co_admin', 'name' => 'Co-Admin', 'description' => 'Akses penuh admin untuk membantu pemilik lewat chat', 'is_system' => true],
            ['slug' => 'admin_divisi', 'name' => 'Admin Divisi', 'description' => 'Kelola pengguna dan grup divisi', 'is_system' => true],
            ['slug' => 'staff', 'name' => 'Staff', 'description' => 'Pengguna internal perusahaan', 'is_system' => true],
            ['slug' => 'tamu', 'name' => 'Tamu', 'description' => 'Akses terbatas eksternal', 'is_system' => true],
        ] as $roleData) {
            Role::firstOrCreate(['slug' => $roleData['slug']], $roleData);
        }

        foreach (['Produk & Desain', 'Engineering & IT', 'HR & Operasional', 'Keuangan', 'Eksternal'] as $divName) {
            Division::firstOrCreate(['name' => $divName]);
        }

        $password = Hash::make('password');

        $nadya = User::create([
            'name' => 'Nadya Pratama',
            'email' => 'nadya@flowera.id',
            'password' => $password,
            'division' => 'Produk & Desain',
            'job_title' => 'Product Lead',
            'bio' => 'Product Lead • Fokus pada pengalaman komunikasi tim yang cepat dan ringkas.',
            'role' => 'super_admin',
            'status' => 'aktif',
            'is_online' => true,
            'last_seen_at' => now(),
            'email_verified_at' => now(),
        ]);

        $raka = User::create([
            'name' => 'Raka Wijaya',
            'email' => 'raka@flowera.id',
            'password' => $password,
            'division' => 'Engineering & IT',
            'job_title' => 'Lead Engineer',
            'bio' => 'Lead Engineer — Fokus arsitektur real-time WebSocket & PWA Flow Era.',
            'role' => 'admin_divisi',
            'status' => 'aktif',
            'is_online' => true,
            'last_seen_at' => now()->subMinutes(5),
            'email_verified_at' => now(),
        ]);

        $sinta = User::create([
            'name' => 'Sinta Maharani',
            'email' => 'sinta@flowera.id',
            'password' => $password,
            'division' => 'Produk & Desain',
            'job_title' => 'Product Manager',
            'bio' => 'Product Manager — Mengawal roadmap sprint dan rilis kuartal.',
            'role' => 'staff',
            'status' => 'aktif',
            'is_online' => true,
            'last_seen_at' => now()->subMinutes(12),
            'email_verified_at' => now(),
        ]);

        $bima = User::create([
            'name' => 'Bima Santoso',
            'email' => 'bima@flowera.id',
            'password' => $password,
            'division' => 'Engineering & IT',
            'job_title' => 'DevOps',
            'bio' => 'DevOps & Infrastructure — Menjaga uptime server produksi dan staging.',
            'role' => 'staff',
            'status' => 'aktif',
            'is_online' => false,
            'last_seen_at' => now()->subHours(3),
            'email_verified_at' => now(),
        ]);

        $tari = User::create([
            'name' => 'Tari Kusuma',
            'email' => 'tari@flowera.id',
            'password' => $password,
            'division' => 'HR & Operasional',
            'job_title' => 'HR Specialist',
            'bio' => 'HR & Operasional — Pengelolaan SDM dan kebijakan internal perusahaan.',
            'role' => 'admin_divisi',
            'status' => 'aktif',
            'is_online' => false,
            'last_seen_at' => now()->subHours(2),
            'email_verified_at' => now(),
        ]);

        $dimas = User::create([
            'name' => 'Dimas Ramadhan',
            'email' => 'dimas@flowera.id',
            'password' => $password,
            'division' => 'Keuangan',
            'job_title' => 'Finance Analyst',
            'bio' => 'Analis Keuangan — Baru bergabung di divisi Keuangan.',
            'role' => 'staff',
            'status' => 'pending',
            'is_online' => false,
            'last_seen_at' => now()->subMinutes(25),
        ]);

        $arif = User::create([
            'name' => 'Arif Permana',
            'email' => 'arif@flowera.id',
            'password' => $password,
            'division' => 'Eksternal',
            'job_title' => 'Konsultan Eksternal',
            'bio' => 'Akses tamu eksternal.',
            'role' => 'tamu',
            'status' => 'suspended',
            'is_online' => false,
            'last_seen_at' => now()->subDays(3),
        ]);

        foreach ([$nadya, $raka, $sinta, $bima, $tari, $dimas, $arif] as $user) {
            $user->getOrCreateSettings();
        }

        $nadya->settings()->update([
            'two_factor_enabled' => true,
            'two_factor_pin' => '123456',
            'recovery_email' => 'nadya.backup@flowera.id',
            'pwa_installed' => true,
            'last_backup_at' => now()->setTime(2, 0),
        ]);

        // Blocked user sample
        BlockedUser::create([
            'user_id' => $nadya->id,
            'blocked_user_id' => $arif->id,
            'reason' => 'Akun eksternal ditangguhkan',
        ]);

        // Linked devices for Nadya
        LinkedDevice::create([
            'user_id' => $nadya->id,
            'device_name' => 'Flow Era PWA Desktop (Windows)',
            'device_type' => 'pwa_desktop',
            'ip_address' => '10.24.8.12',
            'is_active' => true,
            'last_active_at' => now(),
        ]);
        LinkedDevice::create([
            'user_id' => $nadya->id,
            'device_name' => 'Google Chrome (Linux)',
            'device_type' => 'browser',
            'ip_address' => '10.24.8.19',
            'is_active' => true,
            'last_active_at' => now()->subMinutes(20),
        ]);

        // 1. Group: Tim Produk & Desain
        $groupProduk = Conversation::create([
            'type' => 'group',
            'name' => 'Tim Produk & Desain',
            'description' => 'Koordinasi harian desain UI/UX, sprint produk kuartal empat, serta pengujian rilis PWA Flow Era.',
            'created_by' => $nadya->id,
            'last_message_at' => now()->subMinutes(5),
        ]);
        $groupProduk->participants()->attach([
            $nadya->id => ['role' => 'admin', 'is_favorite' => true, 'unread_count' => 2, 'joined_at' => now()->subDays(30)],
            $raka->id => ['role' => 'admin', 'is_favorite' => true, 'unread_count' => 0, 'joined_at' => now()->subDays(30)],
            $sinta->id => ['role' => 'member', 'is_favorite' => false, 'unread_count' => 0, 'joined_at' => now()->subDays(28)],
            $bima->id => ['role' => 'member', 'is_favorite' => false, 'unread_count' => 1, 'joined_at' => now()->subDays(25)],
        ]);

        $m1 = Message::create([
            'conversation_id' => $groupProduk->id,
            'sender_id' => $sinta->id,
            'body' => 'Selamat siang tim, apakah versi responsif untuk tampilan mobile dan desktop sudah selesai diuji di PWA?',
            'created_at' => now()->subMinutes(15),
            'updated_at' => now()->subMinutes(15),
        ]);

        $m2 = Message::create([
            'conversation_id' => $groupProduk->id,
            'sender_id' => $nadya->id,
            'body' => 'Sudah beres Sinta! Tampilan otomatis menyesuaikan ke mode 3-kolom di PC dan bottom-tab di mobile, notifikasi pop-up juga sudah aktif.',
            'read_at' => now()->subMinutes(10),
            'created_at' => now()->subMinutes(12),
            'updated_at' => now()->subMinutes(12),
        ]);

        Message::create([
            'conversation_id' => $groupProduk->id,
            'sender_id' => $raka->id,
            'reply_to_id' => $m2->id,
            'body' => 'Mantap! Revisi wireframe PWA sudah siap dicek di staging. Panel admin kontrol user juga sudah terhubung dengan role staff dan admin.',
            'created_at' => now()->subMinutes(5),
            'updated_at' => now()->subMinutes(5),
        ]);

        // 2. Private: Nadya <-> Raka
        $chatRaka = Conversation::create([
            'type' => 'private',
            'created_by' => $nadya->id,
            'last_message_at' => now()->subMinutes(18),
        ]);
        $chatRaka->participants()->attach([
            $nadya->id => ['role' => 'member', 'is_favorite' => true, 'unread_count' => 0, 'joined_at' => now()->subDays(20)],
            $raka->id => ['role' => 'member', 'is_favorite' => true, 'unread_count' => 0, 'joined_at' => now()->subDays(20)],
        ]);
        Message::create([
            'conversation_id' => $chatRaka->id,
            'sender_id' => $raka->id,
            'body' => 'Halo Nadya, apakah menu kontrol user di panel admin perlu fitur blokir akun sementara?',
            'read_at' => now()->subMinutes(22),
            'created_at' => now()->subMinutes(24),
        ]);
        $rReply = Message::create([
            'conversation_id' => $chatRaka->id,
            'sender_id' => $nadya->id,
            'body' => 'Iya Raka, tambahkan status Aktif, Pending, dan Suspended supaya admin bisa pantau aktivitas login sekaligus atur role.',
            'read_at' => now()->subMinutes(19),
            'created_at' => now()->subMinutes(20),
        ]);
        Message::create([
            'conversation_id' => $chatRaka->id,
            'sender_id' => $raka->id,
            'reply_to_id' => $rReply->id,
            'body' => 'Siap, nanti kita review bareng jam 3 sekalian tes notifikasi PWA-nya.',
            'read_at' => now()->subMinutes(17),
            'created_at' => now()->subMinutes(18),
        ]);

        // 3. Group: Divisi HR & Operasional
        $groupHr = Conversation::create([
            'type' => 'group',
            'name' => 'Divisi HR & Operasional',
            'description' => 'Informasi kepegawaian, jadwal cuti bersama, dan pengumuman resmi perusahaan.',
            'created_by' => $tari->id,
            'last_message_at' => now()->subHours(1),
        ]);
        $groupHr->participants()->attach([
            $tari->id => ['role' => 'admin', 'unread_count' => 0, 'joined_at' => now()->subDays(40)],
            $nadya->id => ['role' => 'member', 'unread_count' => 2, 'joined_at' => now()->subDays(40)],
            $sinta->id => ['role' => 'member', 'unread_count' => 1, 'joined_at' => now()->subDays(40)],
        ]);
        Message::create([
            'conversation_id' => $groupHr->id,
            'sender_id' => $tari->id,
            'body' => 'Pengumuman jadwal cuti bersama Desember telah diperbarui di portal internal.',
            'created_at' => now()->subHours(1),
        ]);

        // 4. Private: Nadya <-> Sinta
        $chatSinta = Conversation::create([
            'type' => 'private',
            'created_by' => $nadya->id,
            'last_message_at' => now()->subHours(3),
        ]);
        $chatSinta->participants()->attach([
            $nadya->id => ['role' => 'member', 'unread_count' => 0, 'joined_at' => now()->subDays(15)],
            $sinta->id => ['role' => 'member', 'unread_count' => 0, 'joined_at' => now()->subDays(15)],
        ]);
        Message::create([
            'conversation_id' => $chatSinta->id,
            'sender_id' => $nadya->id,
            'body' => 'Dokumen sprint Q4 sudah saya setujui',
            'read_at' => now()->subHours(2),
            'created_at' => now()->subHours(3),
        ]);

        // 5. Private (Archived): Nadya <-> Bima
        $chatBima = Conversation::create([
            'type' => 'private',
            'created_by' => $bima->id,
            'last_message_at' => now()->subDay(),
        ]);
        $chatBima->participants()->attach([
            $nadya->id => ['role' => 'member', 'is_archived' => true, 'unread_count' => 0, 'joined_at' => now()->subDays(10)],
            $bima->id => ['role' => 'member', 'is_archived' => false, 'unread_count' => 0, 'joined_at' => now()->subDays(10)],
        ]);
        Message::create([
            'conversation_id' => $chatBima->id,
            'sender_id' => $bima->id,
            'body' => 'Server staging sudah aktif kembali',
            'read_at' => now()->subHours(20),
            'created_at' => now()->subDay(),
        ]);

        // Activity Logs
        ActivityLog::record($raka, 'menautkan perangkat PWA Desktop', 'IP 10.24.8.12', '10.24.8.12');
        ActivityLog::record($dimas, 'mengajukan pendaftaran akun baru', 'Menunggu verifikasi', '10.24.8.44');
        ActivityLog::record($nadya, 'mengubah role Sinta ke Staff Produk', 'Log #ADM-892', '10.24.8.10');
        ActivityLog::record($sinta, 'melakukan reset kata sandi', 'Terverifikasi email', '10.24.8.31');
    }
}
