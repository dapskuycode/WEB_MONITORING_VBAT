<?php

namespace App\Livewire\Admin;

use App\Models\PushNotification;
use App\Models\Sponsor;
use App\Services\AdminNotificationService;
use App\Services\BroadcastService;
use App\Services\ToastService;
use Livewire\Component;

class PushNotificationManager extends Component
{
    public $activeTab = 'pending'; // 'pending' | 'history'

    public $showModal = false;

    // Form fields untuk Kirim Notifikasi Baru
    public $title = '';

    public $message = '';

    public $deep_link = '';

    public $target_audience = 'all';

    public string $kind = 'announcement'; // 'announcement' | 'promo'

    public $sponsor_id = null;

    public $sendType = 'instant'; // 'instant' | 'scheduled'

    public $scheduled_at = '';

    public function openCreateModal()
    {
        $this->reset(['title', 'message', 'deep_link', 'scheduled_at', 'sponsor_id', 'kind']);
        $this->target_audience = 'all';
        $this->sendType = 'instant';
        $this->showModal = true;
    }

    public function closeModal()
    {
        $this->showModal = false;
    }

    public function send()
    {
        $this->validate([
            'title' => 'required|string|max:255',
            'message' => 'required|string|max:1000',
            'target_audience' => 'required|in:all,android,iphone,premium',
            'kind' => 'required|in:announcement,promo',
            'deep_link' => 'nullable|string|max:255',
            'sponsor_id' => 'nullable|exists:sponsors,id',
            'scheduled_at' => 'exclude_unless:sendType,scheduled|required|date|after:now',
        ], [
            'title.required' => 'Judul notifikasi wajib diisi.',
            'message.required' => 'Isi pesan notifikasi wajib diisi.',
            'target_audience.required' => 'Target audiens pengguna wajib dipilih.',
            'scheduled_at.required' => 'Waktu jadwal wajib diisi untuk pengiriman terjadwal.',
            'scheduled_at.after' => 'Waktu jadwal harus di masa depan.',
        ]);

        $scheduled = $this->sendType === 'scheduled';
        $notif = PushNotification::create([
            'sponsor_id' => $this->sponsor_id ?: null,
            'title' => $this->title,
            'message' => $this->message,
            'deep_link' => $this->deep_link ?: null,
            'target_audience' => $this->target_audience,
            'kind' => $this->sponsor_id ? 'promo' : $this->kind,
            'scheduled_at' => $scheduled ? $this->scheduled_at : null,
            'status' => $scheduled ? 'scheduled' : 'draft',
        ]);
        if (! $scheduled) {
            app(BroadcastService::class)->dispatch($notif);
        }

        app(AdminNotificationService::class)->notify(
            type: 'push_notification.created',
            title: 'Push Notification Dibuat',
            body: "Push notification '{$notif->title}' berhasil dibuat ({$notif->status}).",
            targetType: 'push_notification',
            targetId: $notif->id
        );

        ToastService::success($this, $scheduled ? 'Notifikasi Dijadwalkan' : 'Notifikasi Sedang Dikirim',
            $scheduled ? 'Notifikasi akan dikirim pada waktu yang dipilih.' : 'Pesan masuk ke kotak masuk penerima. Jumlah perangkat bertambah selama pengiriman berjalan.');
        $this->showModal = false;
    }

    /** @param string|null $seenVersion updated_at of the message as the admin read it; a sponsor may have edited it since */
    public function approve($notificationId, ?string $seenVersion = null)
    {
        $notif = PushNotification::whereKey($notificationId)->where('status', 'pending')->firstOrFail();
        if ($notif->updated_at?->toIso8601String() !== $seenVersion) {
            ToastService::warning($this, 'Pesan sudah diubah', 'Sponsor mengubah pesan ini setelah Anda membukanya. Baca ulang lalu setujui lagi.');

            return;
        }
        if ($notif->scheduled_at?->isFuture()) {
            $notif->update(['status' => 'scheduled']);
        } else {
            app(BroadcastService::class)->dispatch($notif);
        }

        app(AdminNotificationService::class)->notify(
            type: 'push_notification.approved',
            title: 'Notifikasi Sponsor Disetujui',
            body: "Pengajuan notifikasi sponsor '{$notif->title}' telah disetujui ({$notif->status}).",
            targetType: 'push_notification',
            targetId: $notif->id
        );

        ToastService::approved($this, "Notifikasi '{$notif->title}'");
    }

    public function reject($notificationId)
    {
        $notif = PushNotification::whereKey($notificationId)->where('status', 'pending')->firstOrFail();
        $notif->update(['status' => 'rejected']);

        app(AdminNotificationService::class)->notify(
            type: 'push_notification.rejected',
            title: 'Notifikasi Sponsor Ditolak',
            body: "Pengajuan notifikasi sponsor '{$notif->title}' ditolak oleh admin.",
            targetType: 'push_notification',
            targetId: $notif->id
        );

        ToastService::rejected($this, "Notifikasi '{$notif->title}'");
    }

    public function delete($notificationId)
    {
        $notif = PushNotification::findOrFail($notificationId);
        $notif->delete();
        ToastService::deleted($this, 'Notifikasi');
    }

    public function render()
    {
        $notifications = PushNotification::with('sponsor')
            ->when($this->activeTab === 'pending', fn ($q) => $q->where('status', 'pending'))
            ->when($this->activeTab === 'history', fn ($q) => $q->whereIn('status', ['sent', 'scheduled', 'rejected']))
            ->latest()
            ->get();

        $pendingCount = PushNotification::where('status', 'pending')->count();
        $historyCount = PushNotification::whereIn('status', ['sent', 'scheduled', 'rejected'])->count();
        $sponsors = Sponsor::orderBy('name')->get();

        return view('livewire.admin.push-notification-manager', [
            'notifications' => $notifications,
            'pendingCount' => $pendingCount,
            'historyCount' => $historyCount,
            'sponsors' => $sponsors,
        ]);
    }
}
