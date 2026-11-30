<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ItemRequest;
use App\Models\ItemRequestItem;
use App\Models\User;
use App\Notifications\ItemRequestStatusNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ItemRequestController extends Controller
{
    public function index(Request $request): View
    {
        $query = ItemRequest::with([
            'item.unit',
            'items.item.unit',
            'user',
            'processedBy',
            'preparedBy',
            'receivedBy',
        ]);

        if (auth()->user()->isStaff()) {
            $query->where('user_id', auth()->id());
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('request_code', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('items.item', fn ($i) => $i->where('name', 'like', "%{$search}%"));
            });
        }

        // Prioritaskan permintaan Urgent (Cito) yang masih aktif di bagian atas
        $requests = $query
            ->orderByRaw("CASE WHEN status IN ('pending', 'approved', 'partially_approved', 'ready') AND priority = 'urgent' THEN 0 ELSE 1 END")
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('backend.item-requests.index', compact('requests'));
    }

    public function create(): View
    {
        $items = Item::with('unit')->orderBy('name')->get();
        return view('backend.item-requests.create', compact('items'));
    }

    public function store(Request $request): RedirectResponse
    {
        // Normalisasi input agar kompatibel dengan form multi-item maupun single-item
        $rawItems = $request->input('items');
        if (empty($rawItems) && $request->filled('item_id')) {
            $rawItems = [[
                'item_id' => $request->input('item_id'),
                'quantity' => $request->input('quantity'),
                'notes' => null,
            ]];
            $request->merge(['items' => $rawItems]);
        }

        $validated = $request->validate([
            'type' => 'required|in:in,out',
            'priority' => 'required|in:normal,urgent',
            'department' => 'nullable|string|max:100',
            'needed_by' => 'nullable|date|after_or_equal:today',
            'reason' => 'required|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|exists:items,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.notes' => 'nullable|string|max:255',
        ], [
            'items.required' => 'Minimal harus memilih 1 obat.',
            'items.min' => 'Minimal harus memilih 1 obat.',
        ]);

        // Gabungkan jika ada item_id duplikat dalam satu pengajuan
        $groupedItems = [];
        foreach ($validated['items'] as $row) {
            $itemId = (int) $row['item_id'];
            if (!isset($groupedItems[$itemId])) {
                $groupedItems[$itemId] = [
                    'item_id' => $itemId,
                    'quantity' => 0,
                    'notes' => $row['notes'] ?? null,
                ];
            }
            $groupedItems[$itemId]['quantity'] += (int) $row['quantity'];
            if (!empty($row['notes']) && $groupedItems[$itemId]['notes'] !== $row['notes']) {
                $groupedItems[$itemId]['notes'] = trim(($groupedItems[$itemId]['notes'] ? $groupedItems[$itemId]['notes'] . '; ' : '') . $row['notes']);
            }
        }

        // Validasi ketersediaan stok (available = stock - reserved_stock) untuk permintaan keluar
        if ($validated['type'] === 'out') {
            $itemModels = Item::whereIn('id', array_keys($groupedItems))->get()->keyBy('id');
            foreach ($groupedItems as $itemId => $row) {
                $item = $itemModels->get($itemId);
                if (!$item || $row['quantity'] > $item->available_stock) {
                    return back()->withInput()->with(
                        'error',
                        "Jumlah permintaan untuk {$item->name} ({$row['quantity']}) melebihi stok tersedia ({$item->available_stock})."
                    );
                }
            }
        }

        try {
            $itemRequest = DB::transaction(function () use ($validated, $groupedItems) {
                $firstItem = reset($groupedItems);

                $itemRequest = ItemRequest::create([
                    'request_code' => ItemRequest::generateRequestCode(),
                    'item_id' => count($groupedItems) === 1 ? $firstItem['item_id'] : null,
                    'quantity' => count($groupedItems) === 1 ? $firstItem['quantity'] : null,
                    'user_id' => auth()->id(),
                    'type' => $validated['type'],
                    'priority' => $validated['priority'],
                    'department' => $validated['department'] ?? null,
                    'needed_by' => $validated['needed_by'] ?? null,
                    'reason' => $validated['reason'],
                    'status' => ItemRequest::STATUS_PENDING,
                ]);

                foreach ($groupedItems as $row) {
                    $itemRequest->items()->create([
                        'item_id' => $row['item_id'],
                        'requested_qty' => $row['quantity'],
                        'notes' => $row['notes'],
                    ]);
                }

                $itemRequest->recordLog(
                    'created',
                    null,
                    ItemRequest::STATUS_PENDING,
                    'Permintaan dibuat (' . count($groupedItems) . ' item).'
                );

                return $itemRequest;
            });

            $this->notifyAdmins($itemRequest, 'created');

            return redirect()
                ->route('item-requests.show', $itemRequest->id)
                ->with('success', "Permintaan {$itemRequest->request_code} berhasil dikirim.");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menyimpan permintaan: ' . $e->getMessage());
        }
    }

    public function show(ItemRequest $itemRequest): View
    {
        if (auth()->user()->isStaff() && (int) $itemRequest->user_id !== (int) auth()->id()) {
            abort(403);
        }

        $itemRequest->load([
            'item.unit',
            'items.item.unit',
            'user',
            'processedBy',
            'preparedBy',
            'receivedBy',
            'logs.user',
        ]);

        return view('backend.item-requests.show', compact('itemRequest'));
    }

    /**
     * APPROVE (Full atau Partial Approval) + Reservasi Stok untuk tipe 'out'.
     */
    public function approve(Request $request, ItemRequest $itemRequest): RedirectResponse
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        if ($itemRequest->status !== ItemRequest::STATUS_PENDING) {
            return back()->with('error', 'Permintaan ini sudah diproses sebelumnya.');
        }

        $request->validate([
            'approval_note' => 'nullable|string|max:500',
            'approved_quantities' => 'nullable|array',
            'approved_quantities.*' => 'integer|min:0',
        ]);

        $itemRequest->load('items.item');

        // Fallback jika data legacy belum memiliki baris di item_request_items
        if ($itemRequest->items->isEmpty() && $itemRequest->item_id) {
            $itemRequest->items()->create([
                'item_id' => $itemRequest->item_id,
                'requested_qty' => (int) $itemRequest->quantity,
            ]);
            $itemRequest->load('items.item');
        }

        $approvedInput = $request->input('approved_quantities', []);

        try {
            DB::transaction(function () use ($itemRequest, $approvedInput, $request) {
                $totalApproved = 0;
                $isPartial = false;

                foreach ($itemRequest->items as $detail) {
                    $approvedQty = array_key_exists($detail->id, $approvedInput)
                        ? (int) $approvedInput[$detail->id]
                        : (int) $detail->requested_qty;

                    if ($approvedQty > $detail->requested_qty) {
                        throw new \RuntimeException("Jumlah disetujui untuk {$detail->item->name} tidak boleh melebihi jumlah diminta.");
                    }

                    if ($approvedQty < $detail->requested_qty) {
                        $isPartial = true;
                    }

                    $totalApproved += $approvedQty;

                    if ($approvedQty > 0 && $itemRequest->type === 'out') {
                        $lockedItem = Item::where('id', $detail->item_id)->lockForUpdate()->firstOrFail();
                        if ($lockedItem->available_stock < $approvedQty) {
                            throw new \RuntimeException("Stok tersedia untuk {$lockedItem->name} tidak mencukupi (tersedia: {$lockedItem->available_stock}).");
                        }
                        $lockedItem->increment('reserved_stock', $approvedQty);
                    }

                    $detail->update(['approved_qty' => $approvedQty]);
                }

                if ($totalApproved <= 0) {
                    throw new \RuntimeException('Minimal satu item harus memiliki jumlah disetujui lebih dari 0. Gunakan tombol Tolak jika ingin menolak seluruh permintaan.');
                }

                $newStatus = $isPartial
                    ? ItemRequest::STATUS_PARTIALLY_APPROVED
                    : ItemRequest::STATUS_APPROVED;

                $itemRequest->update([
                    'status' => $newStatus,
                    'approval_note' => $request->input('approval_note'),
                    'processed_by' => auth()->id(),
                    'processed_at' => now(),
                ]);

                $itemRequest->recordLog(
                    $newStatus,
                    ItemRequest::STATUS_PENDING,
                    $newStatus,
                    $request->input('approval_note') ?: ($isPartial ? 'Disetujui sebagian oleh Admin.' : 'Disetujui penuh oleh Admin.')
                );
            });

            $this->notifyUser($itemRequest->user, $itemRequest, $itemRequest->status);

            return redirect()
                ->route('item-requests.show', $itemRequest->id)
                ->with('success', 'Permintaan berhasil disetujui. Stok telah direservasi dan siap untuk penyiapan.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * PREPARE: Admin/Gudang mencatat Batch & Expired Date (FEFO) dan menandai obat siap diambil.
     */
    public function prepare(Request $request, ItemRequest $itemRequest): RedirectResponse
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        if (!in_array($itemRequest->status, [ItemRequest::STATUS_APPROVED, ItemRequest::STATUS_PARTIALLY_APPROVED], true)) {
            return back()->with('error', 'Permintaan harus berstatus disetujui sebelum disiapkan.');
        }

        $request->validate([
            'batches' => 'nullable|array',
            'batches.*.batch_number' => 'nullable|string|max:100',
            'batches.*.expired_at' => 'nullable|date',
            'prepare_note' => 'nullable|string|max:500',
        ]);

        $fromStatus = $itemRequest->status;
        $batches = $request->input('batches', []);

        DB::transaction(function () use ($itemRequest, $batches, $fromStatus, $request) {
            $itemRequest->load('items');
            foreach ($itemRequest->items as $detail) {
                if (isset($batches[$detail->id])) {
                    $detail->update([
                        'batch_number' => $batches[$detail->id]['batch_number'] ?? $detail->batch_number,
                        'expired_at' => !empty($batches[$detail->id]['expired_at']) ? $batches[$detail->id]['expired_at'] : $detail->expired_at,
                    ]);
                }
            }

            $itemRequest->update([
                'status' => ItemRequest::STATUS_READY,
                'prepared_by' => auth()->id(),
                'prepared_at' => now(),
            ]);

            $itemRequest->recordLog(
                'ready',
                $fromStatus,
                ItemRequest::STATUS_READY,
                $request->input('prepare_note') ?: 'Obat selesai disiapkan (FEFO/Batch dicatat) dan siap diambil.'
            );
        });

        $this->notifyUser($itemRequest->user, $itemRequest, 'ready');

        return redirect()
            ->route('item-requests.show', $itemRequest->id)
            ->with('success', 'Status diperbarui menjadi Siap Diambil.');
    }

    /**
     * COMPLETE (Serah Terima): Finalisasi mutasi stok fisik & buat record Transaction.
     */
    public function complete(Request $request, ItemRequest $itemRequest): RedirectResponse
    {
        $isOwner = (int) $itemRequest->user_id === (int) auth()->id();
        if (!auth()->user()->isAdmin() && !$isOwner) {
            abort(403);
        }

        $allowedStatuses = [
            ItemRequest::STATUS_APPROVED,
            ItemRequest::STATUS_PARTIALLY_APPROVED,
            ItemRequest::STATUS_READY,
        ];

        if (!in_array($itemRequest->status, $allowedStatuses, true)) {
            return back()->with('error', 'Permintaan belum dapat diserahterimakan pada status saat ini.');
        }

        $request->validate([
            'handover_note' => 'nullable|string|max:500',
        ]);

        $fromStatus = $itemRequest->status;

        try {
            DB::transaction(function () use ($itemRequest, $fromStatus, $request) {
                $itemRequest->load('items');

                foreach ($itemRequest->items as $detail) {
                    $qty = (int) ($detail->approved_qty ?? $detail->requested_qty);
                    if ($qty <= 0) {
                        $detail->update(['fulfilled_qty' => 0]);
                        continue;
                    }

                    $lockedItem = Item::where('id', $detail->item_id)->lockForUpdate()->firstOrFail();

                    if ($itemRequest->type === 'out') {
                        if ($lockedItem->stock < $qty) {
                            throw new \RuntimeException("Stok fisik {$lockedItem->name} tidak mencukupi.");
                        }

                        // Lepas reservasi & potong stok fisik
                        $releaseQty = min((int) $lockedItem->reserved_stock, $qty);
                        if ($releaseQty > 0) {
                            $lockedItem->decrement('reserved_stock', $releaseQty);
                        }
                        $lockedItem->decrement('stock', $qty);
                    } else {
                        $lockedItem->increment('stock', $qty);
                    }

                    $detail->update(['fulfilled_qty' => $qty]);

                    $batchInfo = $detail->batch_number ? " [Batch: {$detail->batch_number}]" : '';
                    $lockedItem->transactions()->create([
                        'user_id' => $itemRequest->user_id,
                        'type' => $itemRequest->type,
                        'quantity' => $qty,
                        'date' => now(),
                        'note' => "Request {$itemRequest->request_code}{$batchInfo} (" . ($itemRequest->type === 'in' ? 'Penambahan' : 'Pengambilan') . ')',
                    ]);
                }

                $itemRequest->update([
                    'status' => ItemRequest::STATUS_COMPLETED,
                    'received_by' => auth()->id(),
                    'received_at' => now(),
                ]);

                $itemRequest->recordLog(
                    'completed',
                    $fromStatus,
                    ItemRequest::STATUS_COMPLETED,
                    $request->input('handover_note') ?: 'Serah terima selesai. Stok dan kartu transaksi telah diperbarui.'
                );
            });

            if (auth()->user()->isAdmin()) {
                $this->notifyUser($itemRequest->user, $itemRequest, 'completed');
            } else {
                $this->notifyAdmins($itemRequest, 'completed');
            }

            return redirect()
                ->route('item-requests.show', $itemRequest->id)
                ->with('success', 'Serah terima selesai! Stok fisik dan riwayat transaksi berhasil diperbarui.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * REJECT: Admin menolak permintaan beserta alasan wajib.
     */
    public function reject(Request $request, ItemRequest $itemRequest): RedirectResponse
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $request->validate([
            'rejection_reason' => 'required|string|max:1000',
        ]);

        if ($itemRequest->status !== ItemRequest::STATUS_PENDING) {
            return back()->with('error', 'Permintaan ini sudah diproses sebelumnya.');
        }

        DB::transaction(function () use ($request, $itemRequest) {
            $itemRequest->update([
                'status' => ItemRequest::STATUS_REJECTED,
                'rejection_reason' => $request->rejection_reason,
                'processed_by' => auth()->id(),
                'processed_at' => now(),
            ]);

            $itemRequest->recordLog(
                'rejected',
                ItemRequest::STATUS_PENDING,
                ItemRequest::STATUS_REJECTED,
                $request->rejection_reason
            );
        });

        $this->notifyUser($itemRequest->user, $itemRequest, 'rejected');

        return redirect()
            ->route('item-requests.show', $itemRequest->id)
            ->with('success', 'Permintaan berhasil ditolak.');
    }

    /**
     * CANCEL: Staff membatalkan permintaannya sendiri selama masih pending.
     */
    public function cancel(Request $request, ItemRequest $itemRequest): RedirectResponse
    {
        $isOwner = (int) $itemRequest->user_id === (int) auth()->id();
        if (!$isOwner && !auth()->user()->isAdmin()) {
            abort(403);
        }

        if ($itemRequest->status !== ItemRequest::STATUS_PENDING) {
            return back()->with('error', 'Hanya permintaan berstatus Menunggu Review yang dapat dibatalkan.');
        }

        $note = $request->input('cancel_reason') ?: 'Dibatalkan oleh pemohon.';

        DB::transaction(function () use ($itemRequest, $note) {
            $itemRequest->update([
                'status' => ItemRequest::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ]);

            $itemRequest->recordLog(
                'cancelled',
                ItemRequest::STATUS_PENDING,
                ItemRequest::STATUS_CANCELLED,
                $note
            );
        });

        $this->notifyAdmins($itemRequest, 'cancelled');

        return redirect()
            ->route('item-requests.show', $itemRequest->id)
            ->with('success', 'Permintaan berhasil dibatalkan.');
    }

    private function notifyAdmins(ItemRequest $itemRequest, string $event): void
    {
        try {
            $admins = User::where('role', 'admin')->get();
            foreach ($admins as $admin) {
                $admin->notify(new ItemRequestStatusNotification($itemRequest, $event));
            }
        } catch (\Throwable) {
            // Jangan gagalkan transaksi utama bila notifikasi gagal dikirim
        }
    }

    private function notifyUser(?User $user, ItemRequest $itemRequest, string $event): void
    {
        if (!$user) {
            return;
        }

        try {
            $user->notify(new ItemRequestStatusNotification($itemRequest, $event));
        } catch (\Throwable) {
            // Jangan gagalkan transaksi utama bila notifikasi gagal dikirim
        }
    }
}
