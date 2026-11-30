<?php

namespace App\Notifications;

use App\Models\ItemRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ItemRequestStatusNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly ItemRequest $itemRequest,
        private readonly string $event
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $code = $this->itemRequest->request_code ?? ('#' . $this->itemRequest->id);
        $priorityTag = $this->itemRequest->priority === 'urgent' ? ' [CITO]' : '';

        [$message, $icon] = match ($this->event) {
            'created' => ["Permintaan obat baru {$code}{$priorityTag} dari " . ($this->itemRequest->user->name ?? 'Staff'), 'fa-file-medical'],
            'approved' => ["Permintaan {$code} disetujui penuh oleh Admin.", 'fa-check-circle'],
            'partially_approved' => ["Permintaan {$code} disetujui sebagian oleh Admin.", 'fa-adjust'],
            'ready' => ["Obat untuk permintaan {$code} sudah disiapkan dan siap diambil.", 'fa-box-open'],
            'completed' => ["Serah terima permintaan {$code} telah selesai.", 'fa-clipboard-check'],
            'rejected' => ["Permintaan {$code} ditolak oleh Admin.", 'fa-times-circle'],
            'cancelled' => ["Permintaan {$code} dibatalkan oleh pemohon.", 'fa-ban'],
            default => ["Pembaruan status permintaan {$code}.", 'fa-info-circle'],
        };

        return [
            'item_request_id' => $this->itemRequest->id,
            'request_code' => $code,
            'status' => $this->itemRequest->status,
            'message' => $message,
            'icon' => $icon,
            'url' => route('item-requests.show', $this->itemRequest->id),
        ];
    }
}
