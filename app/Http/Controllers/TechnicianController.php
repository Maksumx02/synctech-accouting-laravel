<?php

namespace App\Http\Controllers;

use App\Enums\ItemEntityType;
use App\Enums\TicketStatus;
use App\Models\Item;
use App\Models\MasterBrand;
use App\Models\MasterCategory;
use App\Models\ServiceTicket;
use App\Services\ServiceTicketManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TechnicianController extends Controller
{
    public function index(Request $request, ServiceTicketManager $tickets): View
    {
        $user = $request->user();
        $openPool = $tickets->listOpenPool()->load(['customer', 'brand', 'device', 'deviceType']);

        $myTickets = ServiceTicket::query()
            ->with(['customer', 'brand', 'device', 'deviceType', 'partRequests', 'partUsages.item', 'statusHistories.changedBy'])
            ->whereNotIn('status', [TicketStatus::LUNAS->value, TicketStatus::BATAL->value])
            ->when(
                $user->role->value === 'TEKNISI',
                fn ($q) => $q->where('technician_id', $user->id),
                fn ($q) => $q->whereNotNull('technician_id'),
            )
            ->latest('updated_at')
            ->get();

        $deviceIds = $openPool->pluck('device_id')->merge($myTickets->pluck('device_id'))->filter()->unique()->values();
        $deviceHistories = $deviceIds->isNotEmpty()
            ? ServiceTicket::query()
                ->whereIn('device_id', $deviceIds)
                ->latest()
                ->get()
                ->groupBy('device_id')
            : collect();

        $categories = MasterCategory::query()
            ->with('parameterDefinitions')
            ->where('entity_type', ItemEntityType::BARANG_DAGANG->value)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $brands = MasterBrand::query()->where('is_active', true)->orderBy('name')->get();
        $spareparts = Item::query()
            ->where('entity_type', ItemEntityType::BARANG_DAGANG->value)
            ->where('is_active', true)
            ->orderBy('standardized_name')
            ->get();

        $doneTodayCount = ServiceTicket::query()
            ->whereIn('status', [TicketStatus::SELESAI->value, TicketStatus::LUNAS->value])
            ->whereDate('updated_at', today())
            ->when($user->role->value === 'TEKNISI', fn ($q) => $q->where('technician_id', $user->id))
            ->count();

        $techStats = [
            'open_pool_count' => $openPool->count(),
            'my_active_count' => $myTickets->count(),
            'waiting_part_count' => $myTickets->where('status', TicketStatus::MENUNGGU_PART)->count(),
            'done_today_count' => $doneTodayCount,
        ];

        return view('technician.index', compact('openPool', 'myTickets', 'categories', 'brands', 'spareparts', 'techStats', 'deviceHistories'));
    }

    public function claim(Request $request, ServiceTicket $ticket, ServiceTicketManager $tickets): RedirectResponse
    {
        $tickets->claimTicket($ticket->id, $request->user());

        return back()->with('status', "Tiket {$ticket->ticket_number} berhasil diklaim.");
    }

    public function diagnosis(Request $request, ServiceTicket $ticket, ServiceTicketManager $tickets): RedirectResponse
    {
        $data = $request->validate([
            'diagnosis_damage' => ['required', 'string', 'max:255'],
            'diagnosis_action' => ['required', 'string', 'max:255'],
            'diagnosis_ic_location' => ['required', 'string', 'max:120'],
            'diagnosis_notes' => ['nullable', 'string'],
            'estimated_service_fee' => ['nullable', 'numeric', 'min:0'],
            'estimated_part_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $tickets->updateDiagnosis($ticket->id, $data, $request->user());

        return back()->with('status', "Diagnosa {$ticket->ticket_number} tersimpan.");
    }

    public function requestPart(Request $request, ServiceTicket $ticket, ServiceTicketManager $tickets): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'uuid'],
            'brand_id' => ['nullable', 'uuid'],
            'item_id' => ['nullable', 'uuid'],
            'series_spec' => ['required', 'string', 'max:160'],
            'locked_params' => ['nullable', 'array'],
            'quantity' => ['required', 'integer', 'min:1'],
            'estimated_sell_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $req = $tickets->requestPart($ticket->id, $data, $request->user());

        return back()->with('status', "Request part '{$req->standardized_part_name}' dikirim untuk konfirmasi pelanggan & ACC SPV.");
    }

    public function reservePart(Request $request, ServiceTicket $ticket, ServiceTicketManager $tickets): RedirectResponse
    {
        $data = $request->validate([
            'qr_code' => ['nullable', 'string', 'max:80'],
            'item_id' => ['nullable', 'uuid'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        $tickets->reservePartToTicket($ticket->id, $data, $request->user());

        return back()->with('status', 'Sparepart berhasil di-reserve/dipasang pada tiket.');
    }

    public function unreserve(Request $request, string $usage, ServiceTicketManager $tickets): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $tickets->unreservePart($usage, $data['reason'], $request->user());

        return back()->with('status', 'Part dibatalkan dan dikembalikan ke stok gudang.');
    }

    public function runningTest(Request $request, ServiceTicket $ticket, ServiceTicketManager $tickets): RedirectResponse
    {
        $tickets->startRunningTest($ticket->id, $request->user());

        return back()->with('status', "Tiket {$ticket->ticket_number} masuk tahap Running Test (QC).");
    }

    public function finish(Request $request, ServiceTicket $ticket, ServiceTicketManager $tickets): RedirectResponse
    {
        $isInterrupted = $request->boolean('is_interrupted');
        $reason = $request->input('interruption_reason');

        $tickets->finishTicket($ticket->id, $request->user(), $isInterrupted, $reason);

        return back()->with('status', "Tiket {$ticket->ticket_number} selesai dan siap diambil pelanggan.");
    }
}
