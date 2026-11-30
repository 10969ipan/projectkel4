<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * MODEL ITEM REQUEST (PERMINTAAN BARANG)
 * 
 * Model ini merepresentasikan permintaan barang dari staff ke admin
 * Staff membuat permintaan, admin menyetujui (approve) atau menolak (reject)
 * 
 * Tabel Database: item_requests
 * 
 * Kolom:
 * - id: Primary key
 * - item_id: Foreign key ke tabel items (barang yang diminta)
 * - user_id: Foreign key ke tabel users (staff yang meminta)
 * - quantity: Jumlah yang diminta
 * - reason: Alasan permintaan (wajib diisi oleh staff)
 * - status: Status permintaan ('pending', 'approved', 'rejected')
 * - rejection_reason: Alasan penolakan (diisi jika status = rejected)
 * - processed_by: Foreign key ke tabel users (admin yang memproses)
 * - processed_at: Waktu pemrosesan (approve/reject)
 * - created_at: Waktu pembuatan permintaan
 * - updated_at: Waktu update terakhir
 * 
 * Alur Proses:
 * 1. Staff membuat permintaan (status: pending)
 * 2. Admin melihat permintaan
 * 3. Admin approve ATAU reject:
 *    - Approve: Status → approved, buat transaksi keluar, kurangi stok
 *    - Reject: Status → rejected, simpan alasan penolakan, stok tidak berubah
 * 
 * Status Permintaan:
 * - 'pending': Menunggu persetujuan admin
 * - 'approved': Disetujui admin, stok sudah dikurangi
 * - 'rejected': Ditolak admin, stok tidak berubah
 * 
 * Konsep Penting:
 * - Permintaan yang sudah diproses (approved/rejected) tidak bisa diubah
 * - Saat approved, otomatis membuat transaksi keluar
 * - Validasi stok dilakukan saat approve (bukan saat create request)
 * 
 * Relasi:
 * - item: Permintaan belongs to satu barang
 * - user: Permintaan belongs to satu user (staff yang meminta)
 * - processedBy: Permintaan belongs to satu user (admin yang memproses)
 */
class ItemRequest extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_PARTIALLY_APPROVED = 'partially_approved';
    public const STATUS_READY = 'ready';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    public const PRIORITY_NORMAL = 'normal';
    public const PRIORITY_URGENT = 'urgent';

    /**
     * MASS ASSIGNMENT
     * 
     * Kolom yang boleh diisi secara mass assignment
     */
    protected $fillable = [
        'request_code',     // Nomor dokumen permintaan (contoh: REQ-202611-0001)
        'item_id',          // ID barang (legacy single-item, nullable untuk multi-item)
        'user_id',          // ID staff yang membuat permintaan
        'quantity',         // Jumlah (legacy single-item, nullable untuk multi-item)
        'type',             // Jenis: 'in' (tambah stok), 'out' (kurangi stok)
        'priority',         // Prioritas: 'normal', 'urgent'
        'department',       // Unit/Ruangan tujuan
        'needed_by',        // Tanggal dibutuhkan
        'reason',           // Alasan permintaan
        'status',           // Status: pending, approved, partially_approved, ready, completed, rejected, cancelled
        'rejection_reason', // Alasan penolakan (diisi jika rejected)
        'approval_note',    // Catatan persetujuan / penyesuaian dari admin
        'processed_by',     // ID admin yang memproses (approve/reject)
        'processed_at',     // Waktu pemrosesan
        'prepared_by',      // ID petugas yang menyiapkan obat (FEFO/Batch)
        'prepared_at',      // Waktu selesai disiapkan
        'received_by',      // ID penerima saat serah terima
        'received_at',      // Waktu serah terima selesai
        'cancelled_at',     // Waktu pembatalan oleh staff
    ];

    /**
     * ATTRIBUTE CASTING
     * 
     * Konversi tipe data otomatis
     * 
     * @var array<string, string>
     */
    protected $casts = [
        'needed_by' => 'date',
        'processed_at' => 'datetime',
        'prepared_at' => 'datetime',
        'received_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    // ========================================================================
    // ELOQUENT RELATIONSHIPS
    // ========================================================================

    /**
     * RELASI: Permintaan belongs to satu barang
     * 
     * Setiap permintaan harus terkait dengan satu barang
     * Digunakan untuk mengetahui barang apa yang diminta
     * 
     * Contoh penggunaan:
     * $request->item // Barang yang diminta
     * $request->item->name // Nama barang
     * 
     * @return BelongsTo
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }



    /**
     * RELASI: Permintaan belongs to satu user (staff yang meminta)
     * 
     * Setiap permintaan harus terkait dengan satu staff
     * Digunakan untuk tracking siapa yang membuat permintaan
     * 
     * Contoh penggunaan:
     * $request->user // Staff yang membuat permintaan
     * $request->user->name // Nama staff
     * 
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * RELASI: Permintaan belongs to satu user (admin yang memproses)
     * 
     * Setiap permintaan yang sudah diproses terkait dengan satu admin
     * Digunakan untuk tracking siapa yang approve/reject
     * 
     * CATATAN: Relasi ini menggunakan kolom 'processed_by' bukan 'user_id'
     * 
     * Contoh penggunaan:
     * $request->processedBy // Admin yang memproses
     * $request->processedBy->name // Nama admin
     * 
     * Jika permintaan masih pending, processedBy akan null
     * 
     * @return BelongsTo
     */
    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItemRequestItem::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ItemRequestLog::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public static function generateRequestCode(): string
    {
        $prefix = 'REQ-' . now()->format('Ym') . '-';
        $latest = static::where('request_code', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('request_code');

        $nextNumber = 1;
        if ($latest) {
            $parts = explode('-', $latest);
            $nextNumber = ((int) end($parts)) + 1;
        }

        return $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    public function recordLog(string $action, ?string $fromStatus, string $toStatus, ?string $note = null, ?int $userId = null): ItemRequestLog
    {
        return $this->logs()->create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Menunggu Review',
            self::STATUS_APPROVED => 'Disetujui Penuh',
            self::STATUS_PARTIALLY_APPROVED => 'Disetujui Sebagian',
            self::STATUS_READY => 'Siap Diambil',
            self::STATUS_COMPLETED => 'Selesai',
            self::STATUS_REJECTED => 'Ditolak',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default => ucfirst($this->status),
        };
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'bg-yellow-100 text-yellow-800',
            self::STATUS_APPROVED => 'bg-blue-100 text-blue-800',
            self::STATUS_PARTIALLY_APPROVED => 'bg-indigo-100 text-indigo-800',
            self::STATUS_READY => 'bg-purple-100 text-purple-800',
            self::STATUS_COMPLETED => 'bg-green-100 text-green-800',
            self::STATUS_REJECTED => 'bg-red-100 text-red-800',
            self::STATUS_CANCELLED => 'bg-gray-100 text-gray-700',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    public function getTotalRequestedQtyAttribute(): int
    {
        if ($this->relationLoaded('items') ? $this->items->isNotEmpty() : $this->items()->exists()) {
            return (int) $this->items->sum('requested_qty');
        }

        return (int) ($this->quantity ?? 0);
    }

    public function getTotalApprovedQtyAttribute(): int
    {
        if ($this->relationLoaded('items') ? $this->items->isNotEmpty() : $this->items()->exists()) {
            return (int) $this->items->sum('approved_qty');
        }

        return (int) ($this->quantity ?? 0);
    }
}