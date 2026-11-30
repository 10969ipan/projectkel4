@extends('layouts.backend')

@section('title', 'Manajemen Permintaan Obat')

@section('header')
    <div class="w-full flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Manajemen Permintaan Obat</h1>
            <p class="text-sm text-gray-500 mt-1">Alur pengajuan, persetujuan (penuh/sebagian), penyiapan batch FEFO, dan serah terima.</p>
        </div>
        <div class="flex items-center gap-3">
            @if (auth()->user()->isStaff())
                <a href="{{ route('item-requests.create') }}"
                    class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 transition-all">
                    <i class="fas fa-plus mr-2"></i> Permintaan Baru
                </a>
            @endif
        </div>
    </div>
@endsection

@section('content')
    {{-- Filter Bar --}}
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4 mt-4">
        <form action="{{ route('item-requests.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div>
                <input type="text" name="search" value="{{ request('search') }}"
                    placeholder="Cari kode / obat / unit / peminta..."
                    class="block w-full py-2 px-3 border border-gray-300 rounded-md text-sm focus:ring-primary-500 focus:border-primary-500">
            </div>
            <div>
                <select name="status"
                    class="block w-full py-2 px-3 border border-gray-300 bg-white rounded-md text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">Semua Status</option>
                    <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>Menunggu Review</option>
                    <option value="approved" {{ request('status') == 'approved' ? 'selected' : '' }}>Disetujui Penuh</option>
                    <option value="partially_approved" {{ request('status') == 'partially_approved' ? 'selected' : '' }}>Disetujui Sebagian</option>
                    <option value="ready" {{ request('status') == 'ready' ? 'selected' : '' }}>Siap Diambil</option>
                    <option value="completed" {{ request('status') == 'completed' ? 'selected' : '' }}>Selesai</option>
                    <option value="rejected" {{ request('status') == 'rejected' ? 'selected' : '' }}>Ditolak</option>
                    <option value="cancelled" {{ request('status') == 'cancelled' ? 'selected' : '' }}>Dibatalkan</option>
                </select>
            </div>
            <div>
                <select name="priority"
                    class="block w-full py-2 px-3 border border-gray-300 bg-white rounded-md text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">Semua Prioritas</option>
                    <option value="urgent" {{ request('priority') == 'urgent' ? 'selected' : '' }}>Urgent / Cito</option>
                    <option value="normal" {{ request('priority') == 'normal' ? 'selected' : '' }}>Normal</option>
                </select>
            </div>
            <div>
                <select name="type"
                    class="block w-full py-2 px-3 border border-gray-300 bg-white rounded-md text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">Semua Tipe</option>
                    <option value="out" {{ request('type') == 'out' ? 'selected' : '' }}>Pengambilan (Keluar)</option>
                    <option value="in" {{ request('type') == 'in' ? 'selected' : '' }}>Penambahan (Restock)</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit"
                    class="flex-1 inline-flex justify-center items-center px-3 py-2 border border-transparent rounded-md text-sm font-medium text-white bg-primary-600 hover:bg-primary-700">
                    <i class="fas fa-filter mr-1"></i> Filter
                </button>
                <a href="{{ route('item-requests.index') }}"
                    class="inline-flex justify-center items-center px-3 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
                    Reset
                </a>
            </div>
        </form>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-lg shadow-md overflow-hidden mt-4">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Kode & Prioritas</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Obat / Item</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tipe</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Peminta & Unit</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tanggal</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aksi</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($requests as $req)
                        <tr class="hover:bg-gray-50 {{ $req->priority === 'urgent' && in_array($req->status, ['pending', 'approved', 'partially_approved', 'ready']) ? 'bg-red-50/40' : '' }}">
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <div class="font-bold text-gray-900">{{ $req->request_code ?? '#' . $req->id }}</div>
                                @if ($req->priority === 'urgent')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-bold bg-red-100 text-red-700 mt-1">
                                        <i class="fas fa-bolt mr-1"></i> CITO
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-600 mt-1">
                                        Normal
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-900">
                                @if ($req->items->count() > 1)
                                    <div class="font-semibold">{{ $req->items->count() }} Jenis Obat</div>
                                    <div class="text-xs text-gray-500">
                                        {{ $req->items->take(2)->map(fn($d) => optional($d->item)->name)->filter()->implode(', ') }}
                                        @if ($req->items->count() > 2)
                                            , +{{ $req->items->count() - 2 }} lainnya
                                        @endif
                                    </div>
                                    <div class="text-xs text-primary-700 font-medium mt-0.5">
                                        Total Diminta: {{ $req->total_requested_qty }}
                                        @if ($req->total_approved_qty > 0 && $req->status !== 'pending')
                                            | Disetujui: {{ $req->total_approved_qty }}
                                        @endif
                                    </div>
                                @else
                                    @php
                                        $firstDetail = $req->items->first();
                                        $itemModel = $firstDetail?->item ?? $req->item;
                                        $qty = $firstDetail?->requested_qty ?? $req->quantity;
                                    @endphp
                                    <div class="font-semibold">{{ optional($itemModel)->name ?? 'Item Terhapus' }}</div>
                                    <div class="text-xs text-gray-500">
                                        Qty: {{ $qty }} {{ optional($itemModel?->unit)->symbol ?? '' }}
                                        @if ($firstDetail && $firstDetail->approved_qty !== null && $firstDetail->approved_qty != $qty)
                                            <span class="text-indigo-600 font-semibold">(Disetujui: {{ $firstDetail->approved_qty }})</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold {{ $req->type === 'in' ? 'bg-blue-100 text-blue-800' : 'bg-orange-100 text-orange-800' }}">
                                    <i class="fas {{ $req->type === 'in' ? 'fa-plus-circle' : 'fa-minus-circle' }} mr-1"></i>
                                    {{ $req->type === 'in' ? 'Penambahan' : 'Pengambilan' }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                <div class="font-medium">{{ optional($req->user)->name ?? 'User Terhapus' }}</div>
                                @if ($req->department)
                                    <div class="text-xs text-gray-500"><i class="fas fa-clinic-medical mr-1"></i>{{ $req->department }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $req->status_badge_class }}">
                                    {{ $req->status_label }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <div>{{ $req->created_at->format('d M Y') }}</div>
                                <div class="text-xs text-gray-400">{{ $req->created_at->format('H:i') }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('item-requests.show', $req->id) }}"
                                        class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                                        <i class="fas fa-eye mr-1"></i> Detail & Proses
                                    </a>
                                    @if (auth()->user()->isAdmin() && $req->status === 'pending')
                                        <form action="{{ route('item-requests.approve', $req->id) }}" method="POST" class="inline"
                                            onsubmit="return confirm('Setujui penuh semua item pada permintaan {{ $req->request_code }}?')">
                                            @csrf
                                            <button type="submit"
                                                class="inline-flex items-center px-3 py-1.5 border border-green-500 rounded-md text-xs font-medium text-green-700 bg-green-50 hover:bg-green-100">
                                                <i class="fas fa-check mr-1"></i> Setujui Penuh
                                            </button>
                                        </form>
                                    @endif
                                    @if ($req->status === 'pending' && (auth()->id() === $req->user_id || auth()->user()->isAdmin()))
                                        <form action="{{ route('item-requests.cancel', $req->id) }}" method="POST" class="inline"
                                            onsubmit="return confirm('Batalkan permintaan {{ $req->request_code }}?')">
                                            @csrf
                                            <button type="submit"
                                                class="inline-flex items-center px-2.5 py-1.5 border border-gray-300 rounded-md text-xs font-medium text-gray-600 bg-gray-50 hover:bg-gray-100">
                                                <i class="fas fa-ban mr-1"></i> Batal
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-10 text-center text-sm text-gray-500">
                                Belum ada data permintaan obat.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($requests->hasPages())
            <div class="px-6 py-3 border-t border-gray-200 bg-gray-50">
                {{ $requests->links() }}
            </div>
        @endif
    </div>
@endsection
