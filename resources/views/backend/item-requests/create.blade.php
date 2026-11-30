@extends('layouts.backend')

@section('title', 'Buat Permintaan Obat Baru')

@section('header')
    <div class="w-full flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Buat Permintaan Obat Baru</h1>
            <p class="text-sm text-gray-500 mt-1">Ajukan satu atau beberapa obat sekaligus dalam satu nomor dokumen permintaan.</p>
        </div>
        <a href="{{ route('item-requests.index') }}"
            class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
            <i class="fas fa-arrow-left mr-2"></i> Kembali
        </a>
    </div>
@endsection

@section('content')
    <div class="bg-white rounded-lg shadow-md overflow-hidden mt-4">
        <div class="p-6">
            <form action="{{ route('item-requests.store') }}" method="POST" id="request-form">
                @csrf
                <div class="space-y-6">
                    {{-- Informasi Header Permintaan --}}
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div>
                            <label for="type" class="block text-sm font-medium text-gray-700 mb-1">Jenis Permintaan <span class="text-red-500">*</span></label>
                            <select name="type" id="type" required
                                class="block w-full py-2 px-3 border border-gray-300 bg-white rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                                <option value="out" {{ old('type', 'out') == 'out' ? 'selected' : '' }}>Pengambilan Obat (Keluar)</option>
                                <option value="in" {{ old('type') == 'in' ? 'selected' : '' }}>Penambahan Obat (Restock)</option>
                            </select>
                            @error('type')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="priority" class="block text-sm font-medium text-gray-700 mb-1">Prioritas <span class="text-red-500">*</span></label>
                            <select name="priority" id="priority" required
                                class="block w-full py-2 px-3 border border-gray-300 bg-white rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                                <option value="normal" {{ old('priority', 'normal') == 'normal' ? 'selected' : '' }}>Normal</option>
                                <option value="urgent" {{ old('priority') == 'urgent' ? 'selected' : '' }}>Urgent / Cito</option>
                            </select>
                            @error('priority')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="department" class="block text-sm font-medium text-gray-700 mb-1">Unit / Tujuan</label>
                            <input type="text" name="department" id="department" list="department-list"
                                value="{{ old('department') }}" placeholder="Contoh: Etalase Depan"
                                class="block w-full py-2 px-3 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                            <datalist id="department-list">
                                <option value="Etalase Depan">
                                <option value="Ruang Racik">
                                <option value="Klinik / Poli">
                                <option value="Gudang Farmasi">
                            </datalist>
                            @error('department')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="needed_by" class="block text-sm font-medium text-gray-700 mb-1">Tanggal Dibutuhkan</label>
                            <input type="date" name="needed_by" id="needed_by"
                                min="{{ date('Y-m-d') }}" value="{{ old('needed_by') }}"
                                class="block w-full py-2 px-3 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                            @error('needed_by')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    {{-- Daftar Obat Multi-Item --}}
                    <div class="border border-gray-200 rounded-lg overflow-hidden">
                        <div class="bg-gray-50 px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                            <h3 class="text-sm font-semibold text-gray-800">
                                <i class="fas fa-pills mr-2 text-primary-600"></i> Daftar Obat yang Diminta
                            </h3>
                            <button type="button" id="add-item-row"
                                class="inline-flex items-center px-3 py-1.5 border border-primary-600 rounded-md text-xs font-medium text-primary-700 bg-primary-50 hover:bg-primary-100">
                                <i class="fas fa-plus mr-1"></i> Tambah Obat
                            </button>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200" id="items-table">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Obat</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase w-32">Stok Tersedia</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase w-32">Jumlah</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Catatan Item</th>
                                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase w-16">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200" id="items-tbody">
                                    @php
                                        $oldItems = old('items', [['item_id' => request('item_id'), 'quantity' => 1, 'notes' => '']]);
                                    @endphp
                                    @foreach ($oldItems as $idx => $oldItem)
                                        <tr class="item-row">
                                            <td class="px-4 py-3">
                                                <select name="items[{{ $idx }}][item_id]" required
                                                    class="item-select block w-full py-2 px-3 border border-gray-300 bg-white rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                                                    <option value="">-- Pilih Obat --</option>
                                                    @foreach ($items as $item)
                                                        <option value="{{ $item->id }}"
                                                            data-available="{{ $item->available_stock }}"
                                                            data-unit="{{ optional($item->unit)->symbol ?? '' }}"
                                                            {{ ($oldItem['item_id'] ?? '') == $item->id ? 'selected' : '' }}>
                                                            {{ $item->name }} (Tersedia: {{ $item->available_stock }} {{ optional($item->unit)->symbol ?? '' }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td class="px-4 py-3 text-sm font-semibold text-gray-700 available-cell">-</td>
                                            <td class="px-4 py-3">
                                                <input type="number" name="items[{{ $idx }}][quantity]" min="1" required
                                                    value="{{ $oldItem['quantity'] ?? 1 }}"
                                                    class="qty-input block w-full py-2 px-3 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                                                <p class="text-xs text-red-600 mt-1 hidden stock-warning">Melebihi stok tersedia!</p>
                                            </td>
                                            <td class="px-4 py-3">
                                                <input type="text" name="items[{{ $idx }}][notes]"
                                                    value="{{ $oldItem['notes'] ?? '' }}" placeholder="Opsional"
                                                    class="block w-full py-2 px-3 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                                            </td>
                                            <td class="px-4 py-3 text-center">
                                                <button type="button" class="remove-row-btn text-red-500 hover:text-red-700 p-1" title="Hapus baris">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @error('items')
                            <p class="px-4 py-2 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Alasan Permintaan --}}
                    <div>
                        <label for="reason" class="block text-sm font-medium text-gray-700 mb-1">Alasan / Keperluan Permintaan <span class="text-red-500">*</span></label>
                        <textarea name="reason" id="reason" rows="3" required
                            placeholder="Jelaskan keperluan permintaan obat ini..."
                            class="mt-1 focus:ring-primary-500 focus:border-primary-500 block w-full shadow-sm sm:text-sm border-gray-300 rounded-md px-3 py-2 border">{{ old('reason') }}</textarea>
                        @error('reason')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex justify-end gap-3">
                        <a href="{{ route('item-requests.index') }}"
                            class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
                            Batal
                        </a>
                        <button type="submit" id="submit-btn"
                            class="inline-flex items-center px-5 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                            <i class="fas fa-paper-plane mr-2"></i> Kirim Permintaan
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <template id="item-row-template">
        <tr class="item-row">
            <td class="px-4 py-3">
                <select name="items[__INDEX__][item_id]" required
                    class="item-select block w-full py-2 px-3 border border-gray-300 bg-white rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                    <option value="">-- Pilih Obat --</option>
                    @foreach ($items as $item)
                        <option value="{{ $item->id }}"
                            data-available="{{ $item->available_stock }}"
                            data-unit="{{ optional($item->unit)->symbol ?? '' }}">
                            {{ $item->name }} (Tersedia: {{ $item->available_stock }} {{ optional($item->unit)->symbol ?? '' }})
                        </option>
                    @endforeach
                </select>
            </td>
            <td class="px-4 py-3 text-sm font-semibold text-gray-700 available-cell">-</td>
            <td class="px-4 py-3">
                <input type="number" name="items[__INDEX__][quantity]" min="1" required value="1"
                    class="qty-input block w-full py-2 px-3 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                <p class="text-xs text-red-600 mt-1 hidden stock-warning">Melebihi stok tersedia!</p>
            </td>
            <td class="px-4 py-3">
                <input type="text" name="items[__INDEX__][notes]" placeholder="Opsional"
                    class="block w-full py-2 px-3 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
            </td>
            <td class="px-4 py-3 text-center">
                <button type="button" class="remove-row-btn text-red-500 hover:text-red-700 p-1" title="Hapus baris">
                    <i class="fas fa-trash"></i>
                </button>
            </td>
        </tr>
    </template>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const tbody = document.getElementById('items-tbody');
            const addBtn = document.getElementById('add-item-row');
            const template = document.getElementById('item-row-template').innerHTML;
            const typeSelect = document.getElementById('type');
            const submitBtn = document.getElementById('submit-btn');
            let rowIndex = tbody.querySelectorAll('.item-row').length;

            function validateAllRows() {
                let hasError = false;
                const isOut = typeSelect.value === 'out';

                tbody.querySelectorAll('.item-row').forEach(row => {
                    const select = row.querySelector('.item-select');
                    const qtyInput = row.querySelector('.qty-input');
                    const availableCell = row.querySelector('.available-cell');
                    const warning = row.querySelector('.stock-warning');
                    const selected = select.options[select.selectedIndex];

                    if (selected && selected.value) {
                        const avail = parseInt(selected.getAttribute('data-available') || '0', 10);
                        const unit = selected.getAttribute('data-unit') || '';
                        availableCell.textContent = avail + (unit ? ' ' + unit : '');

                        const qty = parseInt(qtyInput.value || '0', 10);
                        if (isOut && qty > avail) {
                            warning.classList.remove('hidden');
                            qtyInput.classList.add('border-red-500');
                            hasError = true;
                        } else {
                            warning.classList.add('hidden');
                            qtyInput.classList.remove('border-red-500');
                        }
                    } else {
                        availableCell.textContent = '-';
                        warning.classList.add('hidden');
                        qtyInput.classList.remove('border-red-500');
                    }
                });

                submitBtn.disabled = hasError;
                submitBtn.classList.toggle('opacity-50', hasError);
                submitBtn.classList.toggle('cursor-not-allowed', hasError);
            }

            addBtn.addEventListener('click', function() {
                const html = template.replace(/__INDEX__/g, rowIndex++);
                tbody.insertAdjacentHTML('beforeend', html);
                validateAllRows();
            });

            tbody.addEventListener('click', function(e) {
                const btn = e.target.closest('.remove-row-btn');
                if (!btn) return;
                if (tbody.querySelectorAll('.item-row').length > 1) {
                    btn.closest('.item-row').remove();
                    validateAllRows();
                } else {
                    alert('Minimal harus ada 1 baris obat.');
                }
            });

            tbody.addEventListener('change', function(e) {
                if (e.target.classList.contains('item-select')) {
                    validateAllRows();
                }
            });

            tbody.addEventListener('input', function(e) {
                if (e.target.classList.contains('qty-input')) {
                    validateAllRows();
                }
            });

            typeSelect.addEventListener('change', validateAllRows);
            validateAllRows();
        });
    </script>
@endsection
