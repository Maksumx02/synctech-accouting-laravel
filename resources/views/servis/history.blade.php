@extends('layouts.app')

@section('title', 'History Barang Servis')
@section('subtitle', 'Arsip tanda terima yang sudah lunas / selesai atau dibatalkan')

@section('content')
    <form method="GET" class="mb-4 flex gap-2">
        <input type="text" name="q" value="{{ $q }}" placeholder="Cari tiket, pelanggan, atau model..."
               class="w-72 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs">
        <button type="submit" class="cursor-pointer rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-semibold text-white">Cari</button>
    </form>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                <tr>
                    <th class="px-4 py-3">No. Tanda Terima</th>
                    <th class="px-4 py-3">Pelanggan</th>
                    <th class="px-4 py-3">Unit</th>
                    <th class="px-4 py-3">Status Akhir</th>
                    <th class="px-4 py-3">Tanggal</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($tickets as $t)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2.5">
                            <div class="flex items-center gap-2">
                                <img src="{{ route('qr.svg', ['code' => $t->receipt_qr_code ?: $t->ticket_number]) }}" alt="QR" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                <span class="font-mono font-bold">{{ $t->ticket_number }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-2.5">{{ $t->customer?->full_name }}</td>
                        <td class="px-4 py-2.5">{{ $t->brand?->name }} {{ $t->device_model }}</td>
                        <td class="px-4 py-2.5">
                            <span class="rounded-full px-2.5 py-0.5 font-semibold {{ $t->status->value === 'LUNAS' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                {{ $t->status->portalLabel() }}
                            </span>
                        </td>
                        <td class="px-4 py-2.5 text-slate-500">{{ $t->updated_at?->format('d M Y') }}</td>
                        <td class="px-4 py-2.5 text-right"><a href="{{ route('servis.show', $t->id) }}" class="font-semibold text-blue-600 hover:underline">Lihat</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada riwayat servis selesai atau dibatalkan.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="border-t border-slate-100 px-4 py-2">{{ $tickets->links() }}</div>
    </div>
@endsection
