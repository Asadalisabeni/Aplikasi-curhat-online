<?php

declare(strict_types=1);

namespace App\Modules\Notification\Database\Seeders;

use App\Modules\Notification\Domain\Channel;
use App\Modules\Notification\Models\NotificationTemplate;
use Illuminate\Database\Seeder;

/**
 * Default texts (admins can change them). Rules: no health or mental-health words anywhere (the fact of using
 * the service is sensitive, privacy §1); push has no placeholders; email subjects are neutral.
 * Existing rows are left alone so admin edits survive re-seeding.
 */
final class NotificationTemplateSeeder extends Seeder
{
    private const PUSH = [
        'id' => ['Pemberitahuan baru', 'Buka aplikasi untuk melihat detailnya.'],
        'en' => ['New notification', 'Open the app to see the details.'],
    ];

    /** key => locale => [title, body] for in-app and email. */
    private const TEXT = [
        'appointment.confirmed' => [
            'id' => ['Janji temu terkonfirmasi', 'Janji temu Anda pada :starts_at sudah terkonfirmasi.'],
            'en' => ['Appointment confirmed', 'Your appointment on :starts_at is confirmed.'],
        ],
        'appointment.reminder_24h' => [
            'id' => ['Pengingat janji temu', 'Janji temu Anda dimulai besok, :starts_at.'],
            'en' => ['Appointment reminder', 'Your appointment starts tomorrow, :starts_at.'],
        ],
        'appointment.reminder_1h' => [
            'id' => ['Pengingat janji temu', 'Janji temu Anda dimulai dalam 1 jam (:starts_at).'],
            'en' => ['Appointment reminder', 'Your appointment starts in 1 hour (:starts_at).'],
        ],
        'appointment.reminder_10m' => [
            'id' => ['Segera dimulai', 'Janji temu Anda dimulai dalam 10 menit. Anda sudah bisa masuk.'],
            'en' => ['Starting soon', 'Your appointment starts in 10 minutes. You can join now.'],
        ],
        'appointment.cancelled' => [
            'id' => ['Janji temu dibatalkan', 'Janji temu pada :starts_at dibatalkan. Bila sudah dibayar, pengembalian dana mengikuti kebijakan.'],
            'en' => ['Appointment cancelled', 'The appointment on :starts_at was cancelled. If it was paid, any refund follows the policy.'],
        ],
        'appointment.rescheduled' => [
            'id' => ['Jadwal diubah', 'Janji temu dipindah ke :starts_at.'],
            'en' => ['Appointment moved', 'The appointment was moved to :starts_at.'],
        ],
        'review.invite' => [
            'id' => ['Bagaimana sesi Anda?', 'Anda dapat memberi ulasan anonim dalam 14 hari.'],
            'en' => ['How was your session?', 'You can leave an anonymous review within 14 days.'],
        ],
        'refund.completed' => [
            'id' => ['Pengembalian dana diproses', 'Pengembalian dana :reference telah diproses.'],
            'en' => ['Refund processed', 'Refund :reference has been processed.'],
        ],
        'withdrawal.completed' => [
            'id' => ['Pencairan selesai', 'Pencairan :reference telah ditransfer.'],
            'en' => ['Withdrawal completed', 'Withdrawal :reference has been transferred.'],
        ],
        'withdrawal.rejected' => [
            'id' => ['Pencairan ditolak', 'Pencairan :reference ditolak. Saldo dikembalikan; lihat alasannya di aplikasi.'],
            'en' => ['Withdrawal rejected', 'Withdrawal :reference was rejected. The balance was returned; see the reason in the app.'],
        ],
        'account.deletion_requested' => [
            'id' => ['Permintaan hapus akun', 'Akun Anda akan dihapus pada :due_at. Masuk dan batalkan sebelum tanggal itu bila Anda berubah pikiran.'],
            'en' => ['Account deletion requested', 'Your account will be deleted on :due_at. Sign in and cancel before then if you change your mind.'],
        ],
        'content.review_requested' => [
            'id' => ['Permintaan tinjauan artikel', 'Ada artikel yang menunggu tinjauan profesional Anda.'],
            'en' => ['Article review request', 'An article is waiting for your professional review.'],
        ],
        'data_export.ready' => [
            'id' => ['Salinan data siap', 'Salinan data Anda siap diunduh di aplikasi selama 7 hari.'],
            'en' => ['Your data copy is ready', 'Your data copy can be downloaded in the app for 7 days.'],
        ],
    ];

    /** Types that also go out by email (the rest are in-app + push only). */
    private const EMAIL = ['appointment.confirmed', 'appointment.reminder_24h', 'appointment.cancelled', 'appointment.rescheduled',
        'refund.completed', 'withdrawal.completed', 'withdrawal.rejected', 'account.deletion_requested', 'data_export.ready'];

    public function run(): void
    {
        foreach (self::TEXT as $key => $locales) {
            foreach ($locales as $locale => [$title, $body]) {
                $this->put($key, $locale, Channel::InApp, $title, $body);
                if (in_array($key, self::EMAIL, true)) {
                    $this->put($key, $locale, Channel::Email, $title, $body);
                }
                if ($key !== 'account.deletion_requested') { // the user is signed out by then
                    $this->put($key, $locale, Channel::Push, self::PUSH[$locale][0], self::PUSH[$locale][1]);
                }
            }
        }
    }

    private function put(string $key, string $locale, Channel $channel, string $title, string $body): void
    {
        NotificationTemplate::query()->firstOrCreate(['key' => $key, 'locale' => $locale, 'channel' => $channel->value], ['title' => $title, 'body' => $body, 'active' => true]);
    }
}
