@extends('layouts.app')

@section('title', 'Detail Tanda Terima ' . $ticket->ticket_number)
@section('subtitle', ($ticket->customer?->full_name ?? '-') . ' • ' . ($ticket->brand?->name ?? '') . ' ' . $ticket->device_model)

@section('content')
    <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('servis.index') }}" class="text-xs font-semibold text-slate-600 hover:text-slate-900">← Kembali ke Daftar</a>
        <div class="flex flex-wrap gap-2 text-xs">
            <a href="{{ $whatsapp['whatsapp_url'] }}" target="_blank" class="rounded-lg bg-emerald-600 px-3 py-1.5 font-semibold text-white hover:bg-emerald-700">1-Klik WhatsApp</a>
            <a href="{{ route('public.track', $ticket->public_qr_token) }}" target="_blank" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-semibold text-slate-700 hover:bg-slate-50">Portal Publik</a>
            <a href="{{ route('servis.sticker', $ticket->id) }}" target="_blank" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-semibold text-slate-700 hover:bg-slate-50">Stiker QR Unit</a>
            <button type="button" onclick="window.print()" class="cursor-pointer rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-semibold text-slate-700 hover:bg-slate-50">Cetak</button>
            <a href="{{ route('servis.pdf', $ticket->id) }}" target="_blank" class="rounded-lg bg-slate-800 px-3 py-1.5 font-semibold text-white hover:bg-slate-900">Export PDF</a>
            @if ($ticket->status->value === 'SELESAI' && \App\Services\RbacPolicy::canCreateInvoice(auth()->user()->role))
                <a href="{{ route('sales.index', ['new' => 1, 'ticket_id' => $ticket->id]) }}" class="rounded-lg bg-emerald-600 px-3 py-1.5 font-semibold text-white hover:bg-emerald-700">Bayar / Terbitkan Nota</a>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-5">
            {{-- Info Utama & QR --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-3 text-xs">
                <div class="flex items-center gap-3 pb-3 border-b border-slate-100">
                    <img src="{{ route('qr.svg', ['code' => $publicUrl]) }}" alt="QR Tracking" class="h-14 w-14 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-base font-bold text-slate-900">{{ $ticket->ticket_number }}</span>
                            <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-[11px] font-bold text-blue-800">{{ $ticket->status->portalLabel() }}</span>
                            @if ($ticket->ticket_type->value === 'GARANSI_RMA')
                                <span class="rounded-full bg-purple-100 px-2.5 py-0.5 text-[11px] font-bold text-purple-800">RMA {{ $ticket->is_under_warranty ? '(Aktif)' : '(Lewat)' }}</span>
                            @endif
                        </div>
                        <div class="font-mono text-[10px] text-slate-500 mt-0.5">QR Tanda Terima: {{ $ticket->receipt_qr_code }}</div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="flex items-center gap-2.5 rounded-lg bg-slate-50 p-2.5">
                        @if ($ticket->customer?->customer_code)
                            <img src="{{ route('qr.svg', ['code' => $ticket->customer->customer_code]) }}" alt="QR Pelanggan" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                        @endif
                        <div class="min-w-0">
                            <div class="text-[10px] font-semibold uppercase text-slate-500">Pelanggan</div>
                            <div class="font-semibold text-slate-900 truncate">{{ $ticket->customer?->full_name }}</div>
                            <div class="text-[10px] text-slate-500 font-mono">{{ $ticket->customer?->customer_code }} • {{ $ticket->customer?->phone }}</div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2.5 rounded-lg bg-slate-50 p-2.5">
                        @php $unitCode = $ticket->device?->device_code ?? $ticket->unit_qr_code; @endphp
                        @if ($unitCode)
                            <img src="{{ route('qr.svg', ['code' => $unitCode]) }}" alt="QR Unit" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                        @endif
                        <div class="min-w-0">
                            <div class="text-[10px] font-semibold uppercase text-slate-500">Perangkat / Stiker Unit</div>
                            <div class="font-semibold text-slate-900 truncate">{{ $ticket->deviceType?->name ?? 'Perangkat' }} • {{ $ticket->brand?->name }} {{ $ticket->device_model }}</div>
                            <div class="text-[10px] text-slate-500 font-mono">{{ $unitCode }} • SN: {{ $ticket->serial_number ?: '-' }}</div>
                        </div>
                    </div>
                </div>

                <div class="space-y-1">
                    <p><strong>Kelengkapan:</strong> {{ $ticket->accessories_included ?: '-' }}</p>
                    <p><strong>Keluhan Awal:</strong> {{ $ticket->initial_complaint }}</p>
                    <p><strong>Kondisi Fisik:</strong> {{ $ticket->physical_condition_notes ?: '-' }}</p>
                    <p><strong>Estimasi:</strong> {{ $ticket->estimated_duration ?: '-' }}
                        @if ($ticket->estimated_due_at)
                            (Tenggat: {{ $ticket->estimated_due_at->format('d M Y H:i') }})
                        @endif
                        • Jasa {{ \App\Support\Money::formatRp($ticket->estimated_service_fee) }} • Part {{ \App\Support\Money::formatRp($ticket->estimated_part_cost) }}
                    </p>
                </div>

                @if ($ticket->status->value === 'BATAL')
                    <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs text-amber-950 space-y-1">
                        <div class="font-bold">Pengembalian Unit &amp; Kelengkapan (Servis Batal)</div>
                        <div>Pastikan unit <strong>{{ $ticket->brand?->name }} {{ $ticket->device_model }}</strong> (<span class="font-mono">{{ $ticket->device?->device_code ?? $ticket->unit_qr_code }}</span>) beserta kelengkapan: <strong>{{ $ticket->accessories_included ?: '-' }}</strong> sudah dikembalikan ke pelanggan.</div>
                    </div>
                @endif

                @if (!$ticket->unit_left_at_shop && !in_array($ticket->status->value, ['LUNAS','BATAL']))
                    <form method="POST" action="{{ route('servis.unit-arrived', $ticket->id) }}" class="no-print mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 flex items-center justify-between text-xs">
                        <span><strong>Mode Indent Part:</strong> unit belum berada di toko.</span>
                        <button type="submit" class="cursor-pointer rounded bg-amber-600 px-3 py-1.5 font-semibold text-white hover:bg-amber-700">Tandai Unit Sudah Tiba</button>
                    </form>
                @endif
            </div>

            {{-- Diagnosa & Part --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs text-xs space-y-3">
                <h2 class="text-sm font-bold text-slate-900">Diagnosa &amp; Pemakaian Sparepart</h2>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 rounded-lg bg-slate-50 p-3">
                    <div><span class="text-slate-500">Kerusakan:</span> <div class="font-semibold">{{ $ticket->diagnosis_damage ?: '-' }}</div></div>
                    <div><span class="text-slate-500">Tindakan:</span> <div class="font-semibold">{{ $ticket->diagnosis_action ?: '-' }}</div></div>
                    <div><span class="text-slate-500">Kode Lokasi IC:</span> <div class="font-mono font-semibold">{{ $ticket->diagnosis_ic_location ?: '-' }}</div></div>
                </div>
                @if ($ticket->partUsages->isNotEmpty())
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="text-left text-slate-500"><tr><th class="py-1.5">Sparepart</th><th class="py-1.5">Qty</th><th class="py-1.5">Harga Jual</th><th class="py-1.5">Status</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($ticket->partUsages as $u)
                                <tr>
                                    <td class="py-1.5">
                                        <div class="flex items-center gap-2">
                                            @if ($u->item?->sku)
                                                <img src="{{ route('qr.svg', ['code' => $u->item->sku]) }}" alt="QR" class="h-6 w-6 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                            @endif
                                            <div>
                                                <div class="font-medium text-slate-900">{{ $u->item?->standardized_name }}</div>
                                                @if ($u->item?->sku)
                                                    <div class="font-mono text-[10px] text-slate-500">{{ $u->item->sku }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-1.5">{{ $u->quantity }}</td>
                                    <td class="py-1.5">{{ \App\Support\Money::formatRp($u->unit_sell_price) }}</td>
                                    <td class="py-1.5">{{ $u->usage_status->value }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="text-slate-500">Belum ada sparepart yang dipasang.</p>
                @endif

                {{-- Order Part / Permintaan PO --}}
                <div class="border-t border-slate-200 pt-3 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-bold text-slate-900">Order Part / Permintaan PO</h3>
                        <a href="{{ route('purchases.po') }}" class="no-print text-[11px] font-semibold text-blue-600 hover:underline">Buka Antrean Pembelian &amp; PO →</a>
                    </div>

                    @if ($ticket->partRequests->isNotEmpty())
                        <div class="space-y-1.5">
                            @foreach ($ticket->partRequests as $pr)
                                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-amber-200 bg-amber-50/60 px-3 py-2">
                                    <div>
                                        <div class="font-semibold text-slate-900">{{ $pr->standardized_part_name }} <span class="text-slate-500">(Qty: {{ $pr->quantity }})</span></div>
                                        <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                            @if ($pr->cost_bearer)
                                                <span class="rounded border px-1.5 py-0.5 text-[9px] font-bold {{ $pr->cost_bearer->badgeClass() }}">{{ $pr->cost_bearer->shortLabel() }}</span>
                                            @endif
                                            @if ($pr->purchaseOrder)
                                                <span class="font-mono text-[10px] text-slate-600">PO: {{ $pr->purchaseOrder->po_number }} ({{ $pr->purchaseOrder->status->value }})</span>
                                            @endif
                                        </div>
                                    </div>
                                    <span class="rounded-full bg-white border border-amber-300 px-2 py-0.5 text-[10px] font-bold text-amber-900">{{ $pr->status->value }}</span>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-slate-500">Belum ada order part / permintaan PO untuk unit ini.</p>
                    @endif

                    @if (!in_array($ticket->status->value, ['SELESAI', 'LUNAS', 'BATAL']))
                        <form method="POST" action="{{ route('servis.part-order', $ticket->id) }}" class="no-print rounded-lg border border-slate-200 bg-slate-50 p-3 grid grid-cols-1 sm:grid-cols-12 gap-2 items-end">
                            @csrf
                            <div class="sm:col-span-3">
                                <label class="mb-0.5 block text-[10px] font-semibold text-slate-600">Katalog Sparepart</label>
                                <select name="item_id" class="w-full rounded border border-slate-300 bg-white px-2 py-1.5">
                                    <option value="">-- Ketik Manual --</option>
                                    @foreach ($spareparts as $sp)
                                        <option value="{{ $sp->id }}">{{ $sp->standardized_name }} (Stok: {{ $sp->stock_available }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sm:col-span-3">
                                <label class="mb-0.5 block text-[10px] font-semibold text-slate-600">Nama / Spesifikasi Part</label>
                                <input type="text" name="part_name" placeholder="Mis. LCD 14 Slim 30 Pin" class="w-full rounded border border-slate-300 bg-white px-2.5 py-1.5">
                            </div>
                            <div class="sm:col-span-1">
                                <label class="mb-0.5 block text-[10px] font-semibold text-slate-600">Qty</label>
                                <input type="number" name="quantity" value="1" min="1" class="w-full rounded border border-slate-300 bg-white px-2 py-1.5">
                            </div>
                            <div class="sm:col-span-3">
                                <label class="mb-0.5 block text-[10px] font-semibold text-slate-600">Pembebanan Biaya</label>
                                <select name="cost_bearer" class="w-full rounded border border-slate-300 bg-white px-2 py-1.5">
                                    <option value="">-- Default (Pelanggan) --</option>
                                    @foreach (\App\Enums\PartCostBearer::cases() as $cb)
                                        <option value="{{ $cb->value }}">{{ $cb->shortLabel() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <button type="submit" class="w-full cursor-pointer rounded bg-amber-600 hover:bg-amber-700 px-2.5 py-1.5 font-semibold text-white">Order Part</button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>

            {{-- Nota DP & Penyelesaian Batal --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs text-xs space-y-3">
                <h2 class="text-sm font-bold text-slate-900">Uang Muka (DP)</h2>
                @foreach ($ticket->downPaymentNotes as $dp)
                    <div class="rounded-lg border border-slate-200 p-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="font-mono font-bold">{{ $dp->dp_number }} — {{ \App\Support\Money::formatRp($dp->amount) }}</div>
                            <div class="text-slate-500">Status: <strong>{{ $dp->status->value }}</strong> • {{ $dp->payment_method->value }}</div>
                        </div>
                        @if ($ticket->status->value === 'BATAL' && $dp->status->value === 'ACTIVE')
                            <form method="POST" action="{{ route('servis.dp.settle', [$ticket->id, $dp->id]) }}" class="flex flex-wrap items-center gap-1.5">
                                @csrf
                                <input type="number" name="refund_amount" placeholder="Refund" value="{{ (int)$dp->amount }}" min="0" class="w-24 rounded border border-slate-300 px-2 py-1">
                                <input type="number" name="check_fee_amount" placeholder="Biaya Cek" value="0" min="0" class="w-24 rounded border border-slate-300 px-2 py-1">
                                <select name="refund_method" class="rounded border border-slate-300 px-2 py-1">
                                    <option value="CASH">Tunai</option><option value="BANK_TRANSFER">Bank</option><option value="QRIS">QRIS</option>
                                </select>
                                <button type="submit" class="cursor-pointer rounded bg-amber-600 px-3 py-1 font-semibold text-white">Selesaikan DP</button>
                            </form>
                        @endif
                    </div>
                @endforeach

                @if (!in_array($ticket->status->value, ['LUNAS','BATAL']))
                    <form method="POST" action="{{ route('servis.dp.store', $ticket->id) }}" class="no-print grid grid-cols-1 sm:grid-cols-4 gap-2 pt-2 border-t border-slate-100">
                        @csrf
                        <input type="number" name="amount" required min="1" placeholder="Nominal DP (Rp)" class="rounded border border-slate-300 px-2.5 py-1.5">
                        <select name="payment_method" required class="rounded border border-slate-300 px-2 py-1.5">
                            <option value="">-- Pilih Metode --</option>
                            <option value="CASH">Tunai</option><option value="BANK_TRANSFER">Transfer</option><option value="QRIS">QRIS</option>
                        </select>
                        <select name="account_id" required class="rounded border border-slate-300 px-2 py-1.5">
                            <option value="">-- Pilih Akun --</option>
                            @foreach ($cashAccounts as $acct)
                                <option value="{{ $acct->id }}">{{ $acct->code }} {{ $acct->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="cursor-pointer rounded bg-emerald-600 px-3 py-1.5 font-semibold text-white">+ Catat DP</button>
                    </form>
                @endif
            </div>

            @if (!in_array($ticket->status->value, ['LUNAS','BATAL']))
                <div class="no-print rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs">
                    <form method="POST" action="{{ route('servis.cancel', $ticket->id) }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <span class="font-bold text-rose-900">Batalkan Servis:</span>
                        <input type="text" name="reason" required placeholder="Alasan pembatalan wajib..." class="flex-1 rounded border border-rose-300 bg-white px-2.5 py-1.5">
                        <button type="submit" class="cursor-pointer rounded bg-rose-600 px-3 py-1.5 font-semibold text-white hover:bg-rose-700">Batal Servis</button>
                    </form>
                </div>
            @endif
        </div>

        {{-- Sidebar Kanan: Timeline & Riwayat Unit --}}
        <div class="space-y-5">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
                <h2 class="text-sm font-bold text-slate-900 mb-3">Timeline Status Kronologis</h2>
                <ol class="relative border-l-2 border-blue-200 pl-4 space-y-3 text-xs">
                    @foreach ($history as $h)
                        <li>
                            <div class="font-bold text-slate-900">{{ $h['to_status_label'] }}</div>
                            <div class="text-slate-600">{{ $h['notes'] ?: '-' }}</div>
                            <div class="text-[10px] text-slate-400">{{ $h['changed_by_name'] }} • {{ \Carbon\Carbon::parse($h['changed_at'])->format('d M Y H:i') }}</div>
                        </li>
                    @endforeach
                </ol>
            </div>

            @if ($deviceHistory->isNotEmpty())
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs text-xs">
                    <h2 class="text-sm font-bold text-slate-900 mb-2">Riwayat Servis Sebelumnya (Unit Ini)</h2>
                    <div class="space-y-2">
                        @foreach ($deviceHistory as $prev)
                            <a href="{{ route('servis.show', $prev->id) }}" class="block rounded border border-slate-200 p-2 hover:bg-slate-50">
                                <div class="font-mono font-semibold">{{ $prev->ticket_number }}</div>
                                <div class="text-slate-500">{{ $prev->initial_complaint }} • {{ $prev->status->portalLabel() }}</div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($canViewAuditLog ?? false)
                <div class="no-print rounded-xl border border-amber-200 bg-white p-5 shadow-xs text-xs">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 class="text-sm font-bold text-slate-900">Log Perubahan &amp; Audit</h2>
                        <span class="rounded bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900">Khusus SPV+</span>
                    </div>
                    <div class="max-h-96 overflow-y-auto divide-y divide-slate-100 space-y-2">
                        @forelse ($auditLogs as $log)
                            <div class="pt-2 first:pt-0 space-y-0.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-800">{{ $log->action }}</span>
                                    <span class="text-[10px] text-slate-400 whitespace-nowrap">{{ $log->created_at?->format('d M Y H:i:s') }}</span>
                                </div>
                                <div class="text-[11px] font-semibold text-slate-800">
                                    {{ $log->actor?->full_name ?? $log->actor?->username ?? 'SYSTEM' }}
                                    <span class="font-normal text-slate-500">({{ $log->actor_role }})</span>
                                </div>
                                @if ($log->reason)
                                    <div class="text-[11px] text-slate-600">{{ $log->reason }}</div>
                                @endif
                                @if (!empty($log->before_data))
                                    <div class="rounded bg-rose-50 px-2 py-1 font-mono text-[10px] text-rose-800 break-all">Sebelum: {{ json_encode($log->before_data, JSON_UNESCAPED_UNICODE) }}</div>
                                @endif
                                @if (!empty($log->after_data))
                                    <div class="rounded bg-emerald-50 px-2 py-1 font-mono text-[10px] text-emerald-800 break-all">Sesudah: {{ json_encode($log->after_data, JSON_UNESCAPED_UNICODE) }}</div>
                                @endif
                            </div>
                        @empty
                            <p class="text-slate-400">Belum ada log perubahan tercatat untuk tanda terima ini.</p>
                        @endforelse
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
