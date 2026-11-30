@extends('layouts.backend')

@section('title', 'Detail Permintaan ' . ($itemRequest->request_code ?? '#' . $itemRequest->id))

@section('header')
    <div class="w-full flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl font-bold text-gray-900">{{ $itemRequest->request_code ?? 'Permintaan #' . $itemRequest->id }}</h1>
                <span class="inline-flex items-center px-3 py-0.5 rounded-full text-xs font-semibold {{ $itemRequest->status_badge_class }}">
                    {{ $itemRequest->status_label }}
                </span>
                @if ($itemRequest->priority === 'urgent')
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-bold bg-red-100 text-red-700">
                        <i class="fas fa-bolt mr-1"></i> CITO / URGENT
                    </span>
                @endif
            </div>
            <p class="text-sm text-gray-500 mt-1">Diajukan oleh {{ optional($itemRequest->user)->name ?? 'User Terhapus' }} pada {{ $itemRequest->created_at->format('d M Y, H:i') }}</p>
        </div>
        <a href="{{ route('item-requests.index') }}"
            class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
            <i class="fas fa-arrow-left mr-2"></i> Kembali
        </a>
    </div>
@endsection

@section('content')
    <div class="space-y-6 mt-4">
        {{-- Progress Stepper --}}
        @if (!in_array($itemRequest->status, ['rejected', 'cancelled']))
            @php
                $step = match ($itemRequest->status) {
                    'pending' => 1,
                    'approved', 'partially_approved' => 2,
                    'ready' => 3,
                    'completed' => 4,
                    default => 1,
                };
            @endphp
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-5">
                <div class="grid grid-cols-4 gap-2 text-center">
                    @foreach ([
                        1 => ['label' => '1. Pengajuan', 'icon' => 'fa-file-alt'],
                        2 => ['label' => '2. Persetujuan', 'icon' => 'fa-check-double'],
                        3 => ['label' => '3. Penyiapan (FEFO)', 'icon' => 'fa-box-open'],
                        4 => ['label' => '4. Serah Terima', 'icon' => 'fa-clipboard-check'],
                    ] as $idx => $s)
                        <div class="flex flex-col items-center">
                            <div class="w-9 h-9 rounded-full flex items-center justify-center text-sm font-bold {{ $step >= $idx ? 'bg-primary-600 text-white' : 'bg-gray-200 text-gray-500' }}">
                                <i class="fas {{ $s['icon'] }}"></i>
                            </div>
                            <span class="mt-2 text-xs font-medium {{ $step >= $idx ? 'text-primary-700 font-semibold' : 'text-gray-500' }}">{{ $s['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Informasi Dokumen --}}
        <div class="bg-white rounded-lg shadow-md overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
                <h3 class="text-base font-semibold text-gray-900">Informasi Permintaan</h3>
            </div>
            <div class="p-6 grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                <div>
                    <span class="block text-gray-500">Tipe Permintaan</span>
                    <span class="font-semibold text-gray-900">{{ $itemRequest->type === 'in' ? 'Penambahan Obat (Restock)' : 'Pengambilan Obat (Keluar)' }}</span>
                </div>
                <div>
                    <span class="block text-gray-500">Unit / Ruangan Tujuan</span>
                    <span class="font-semibold text-gray-900">{{ $itemRequest->department ?: '-' }}</span>
                </div>
                <div>
                    <span class="block text-gray-500">Tanggal Dibutuhkan</span>
                    <span class="font-semibold text-gray-900">{{ $itemRequest->needed_by ? $itemRequest->needed_by->format('d M Y') : '-' }}</span>
                </div>
                <div class="md:col-span-3">
                    <span class="block text-gray-500">Alasan / Keperluan</span>
                    <div class="mt-1 p-3 bg-gray-50 rounded-md text-gray-900">{{ $itemRequest->reason }}</div>
                </div>
                @if ($itemRequest->approval_note)
                    <div class="md:col-span-3">
                        <span class="block text-gray-500">Catatan Persetujuan Admin</span>
                        <div class="mt-1 p-3 bg-blue-50 border border-blue-200 rounded-md text-blue-900">{{ $itemRequest->approval_note }}</div>
                    </div>
                @endif
                @if ($itemRequest->rejection_reason)
                    <div class="md:col-span-3">
                        <span class="block text-red-600 font-medium">Alasan Penolakan</span>
                        <div class="mt-1 p-3 bg-red-50 border border-red-200 rounded-md text-red-900">{{ $itemRequest->rejection_reason }}</div>
                    </div>
                @endif
            </div>
        </div>

        {{-- Daftar Obat & Aksi Workflow --}}
        <div class="bg-white rounded-lg shadow-md overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
                <h3 class="text-base font-semibold text-gray-900">Daftar Obat</h3>
            </div>

            {{-- MODE 1: ADMIN REVIEW (PENDING -> APPROVE / PARTIAL APPROVE) --}}
            @if (auth()->user()->isAdmin() && $itemRequest->status === 'pending')
                <form action="{{ route('item-requests.approve', $itemRequest->id) }}" method="POST">
                    @csrf
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nama Obat</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Stok Tersedia</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Diminta</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase w-40">Jumlah Disetujui</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Catatan Staff</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach ($itemRequest->items as $detail)
                                    <tr>
                                        <td class="px-6 py-4 font-semibold text-gray-900">{{ optional($detail->item)->name ?? 'Item Terhapus' }}</td>
                                        <td class="px-6 py-4 text-gray-700">{{ optional($detail->item)->available_stock ?? 0 }} {{ optional($detail->item?->unit)->symbol ?? '' }}</td>
                                        <td class="px-6 py-4 font-medium">{{ $detail->requested_qty }} {{ optional($detail->item?->unit)->symbol ?? '' }}</td>
                                        <td class="px-6 py-4">
                                            <input type="number" name="approved_quantities[{{ $detail->id }}]"
                                                min="0" max="{{ $detail->requested_qty }}" value="{{ $detail->requested_qty }}" required
                                                class="block w-full py-1.5 px-2.5 border border-gray-300 rounded-md text-sm focus:ring-primary-500 focus:border-primary-500">
                                        </td>
                                        <td class="px-6 py-4 text-gray-500">{{ $detail->notes ?: '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="p-6 bg-gray-50 border-t border-gray-200 space-y-4">
                        <div>
                            <label for="approval_note" class="block text-sm font-medium text-gray-700 mb-1">Catatan Persetujuan / Penyesuaian (Opsional)</label>
                            <input type="text" name="approval_note" id="approval_note" placeholder="Contoh: Sebagian disesuaikan karena stok gudang terbatas"
                                class="block w-full py-2 px-3 border border-gray-300 rounded-md text-sm">
                        </div>
                        <div class="flex flex-wrap justify-end gap-3">
                            <button type="submit"
                                class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-green-600 hover:bg-green-700">
                                <i class="fas fa-check mr-2"></i> Setujui (Penuh / Sebagian)
                            </button>
                        </div>
                    </div>
                </form>

                {{-- Form Penolakan --}}
                <div class="p-6 border-t border-gray-200 bg-red-50/30">
                    <form action="{{ route('item-requests.reject', $itemRequest->id) }}" method="POST" class="flex flex-col sm:flex-row gap-3 items-end">
                        @csrf
                        <div class="flex-1 w-full">
                            <label for="rejection_reason" class="block text-sm font-medium text-red-700 mb-1">Atau Tolak Permintaan (Wajib Alasan)</label>
                            <input type="text" name="rejection_reason" id="rejection_reason" required placeholder="Alasan penolakan..."
                                class="block w-full py-2 px-3 border border-red-300 rounded-md text-sm">
                        </div>
                        <button type="submit"
                            class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-red-600 hover:bg-red-700">
                            <i class="fas fa-times mr-2"></i> Tolak Permintaan
                        </button>
                    </form>
                </div>

            {{-- MODE 2: ADMIN PREPARE / FEFO (APPROVED / PARTIALLY_APPROVED -> READY) --}}
            @elseif (auth()->user()->isAdmin() && in_array($itemRequest->status, ['approved', 'partially_approved']))
                <form action="{{ route('item-requests.prepare', $itemRequest->id) }}" method="POST">
                    @csrf
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nama Obat</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Diminta</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Disetujui</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nomor Batch (FEFO)</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Expired Date</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach ($itemRequest->items as $detail)
                                    <tr>
                                        <td class="px-6 py-4 font-semibold text-gray-900">{{ optional($detail->item)->name ?? 'Item Terhapus' }}</td>
                                        <td class="px-6 py-4">{{ $detail->requested_qty }}</td>
                                        <td class="px-6 py-4 font-bold text-primary-700">{{ $detail->approved_qty ?? $detail->requested_qty }}</td>
                                        <td class="px-6 py-4">
                                            <input type="text" name="batches[{{ $detail->id }}][batch_number]"
                                                value="{{ $detail->batch_number }}" placeholder="Contoh: B-2026-01"
                                                class="block w-full py-1.5 px-2.5 border border-gray-300 rounded-md text-sm">
                                        </td>
                                        <td class="px-6 py-4">
                                            <input type="date" name="batches[{{ $detail->id }}][expired_at]"
                                                value="{{ $detail->expired_at?->format('Y-m-d') }}"
                                                class="block w-full py-1.5 px-2.5 border border-gray-300 rounded-md text-sm">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="p-6 bg-gray-50 border-t border-gray-200 flex flex-wrap justify-between items-center gap-3">
                        <input type="text" name="prepare_note" placeholder="Catatan penyiapan gudang (opsional)"
                            class="flex-1 min-w-[240px] py-2 px-3 border border-gray-300 rounded-md text-sm">
                        <button type="submit"
                            class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-purple-600 hover:bg-purple-700">
                            <i class="fas fa-box-open mr-2"></i> Tandai Siap Diambil
                        </button>
                    </div>
                </form>

                {{-- Fast-track Serah Terima langsung jika tidak perlu step prepare terpisah --}}
                <div class="px-6 py-4 border-t border-gray-200 bg-white flex justify-end">
                    <form action="{{ route('item-requests.complete', $itemRequest->id) }}" method="POST"
                        onsubmit="return confirm('Konfirmasi serah terima sekarang? Stok fisik akan langsung diperbarui.')">
                        @csrf
                        <button type="submit"
                            class="inline-flex items-center px-4 py-2 border border-green-600 rounded-md text-sm font-medium text-green-700 bg-green-50 hover:bg-green-100">
                            <i class="fas fa-clipboard-check mr-2"></i> Langsung Serah Terima (Selesai)
                        </button>
                    </form>
                </div>

            {{-- MODE 3: READ-ONLY TABLE + HANDOVER / CANCEL --}}
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nama Obat</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Diminta</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Disetujui</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Diserahkan</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Batch / Expired</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @foreach ($itemRequest->items as $detail)
                                <tr>
                                    <td class="px-6 py-4 font-semibold text-gray-900">{{ optional($detail->item)->name ?? 'Item Terhapus' }}</td>
                                    <td class="px-6 py-4">{{ $detail->requested_qty }} {{ optional($detail->item?->unit)->symbol ?? '' }}</td>
                                    <td class="px-6 py-4 font-semibold text-primary-700">{{ $detail->approved_qty ?? '-' }}</td>
                                    <td class="px-6 py-4 font-semibold text-green-700">{{ $detail->fulfilled_qty ?? '-' }}</td>
                                    <td class="px-6 py-4 text-gray-600">
                                        @if ($detail->batch_number || $detail->expired_at)
                                            {{ $detail->batch_number ?: '-' }}
                                            @if ($detail->expired_at)
                                                <span class="text-xs text-gray-400">(Exp: {{ $detail->expired_at->format('d M Y') }})</span>
                                            @endif
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-gray-500">{{ $detail->notes ?: '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($itemRequest->status === 'ready' && (auth()->user()->isAdmin() || auth()->id() === $itemRequest->user_id))
                    <div class="p-6 bg-purple-50 border-t border-purple-200">
                        <form action="{{ route('item-requests.complete', $itemRequest->id) }}" method="POST" class="flex flex-col sm:flex-row gap-3 items-end">
                            @csrf
                            <div class="flex-1 w-full">
                                <label for="handover_note" class="block text-sm font-medium text-purple-900 mb-1">Konfirmasi Serah Terima Obat</label>
                                <input type="text" name="handover_note" id="handover_note" placeholder="Catatan penerimaan (opsional)"
                                    class="block w-full py-2 px-3 border border-purple-300 rounded-md text-sm">
                            </div>
                            <button type="submit"
                                class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-green-600 hover:bg-green-700">
                                <i class="fas fa-clipboard-check mr-2"></i> Konfirmasi Terima & Selesaikan
                            </button>
                        </form>
                    </div>
                @endif

                @if ($itemRequest->status === 'pending' && (auth()->id() === $itemRequest->user_id || auth()->user()->isAdmin()))
                    <div class="p-6 bg-gray-50 border-t border-gray-200 flex justify-end">
                        <form action="{{ route('item-requests.cancel', $itemRequest->id) }}" method="POST"
                            onsubmit="return confirm('Yakin ingin membatalkan permintaan ini?')">
                            @csrf
                            <button type="submit"
                                class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-100">
                                <i class="fas fa-ban mr-2"></i> Batalkan Permintaan
                            </button>
                        </form>
                    </div>
                @endif
            @endif
        </div>

        {{-- Audit Log / Timeline --}}
        <div class="bg-white rounded-lg shadow-md overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
                <h3 class="text-base font-semibold text-gray-900">
                    <i class="fas fa-history mr-2 text-gray-500"></i> Riwayat Proses (Audit Trail)
                </h3>
            </div>
            <div class="p-6">
                @forelse ($itemRequest->logs as $log)
                    <div class="flex items-start gap-4 pb-4 mb-4 border-b border-gray-100 last:border-b-0 last:pb-0 last:mb-0">
                        <div class="w-2.5 h-2.5 rounded-full bg-primary-600 mt-1.5 flex-shrink-0"></div>
                        <div class="flex-1 text-sm">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-semibold text-gray-900">
                                    {{ optional($log->user)->name ?? 'Sistem' }}
                                    <span class="font-normal text-gray-500">mengubah status ke</span>
                                    <span class="font-semibold text-primary-700">{{ strtoupper($log->to_status) }}</span>
                                </span>
                                <span class="text-xs text-gray-400">{{ $log->created_at?->format('d M Y, H:i') }}</span>
                            </div>
                            @if ($log->note)
                                <p class="text-gray-600 mt-1">{{ $log->note }}</p>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">Belum ada catatan riwayat proses.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
