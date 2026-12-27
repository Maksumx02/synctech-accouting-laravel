<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Models\PurchaseInvoice;
use App\Services\ServiceReminderManager;
use App\Services\ServiceTicketManager;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReminderController extends Controller
{
    public function index(Request $request, ServiceReminderManager $reminders, ServiceTicketManager $tickets): View
    {
        $summary = $reminders->getSummary($request->user());
        $waLinks = [];
        foreach ($summary['items'] as $item) {
            if (! empty($item['customer_phone'])) {
                $waLinks[$item['ticket_id']] = $tickets->buildWhatsAppLink($item['ticket_id'])['whatsapp_url'];
            }
        }

        $duePurchases = PurchaseInvoice::query()
            ->with('supplier')
            ->where('status', DocumentStatus::POSTED->value)
            ->whereIn('payment_status', ['UNPAID', 'PARTIAL'])
            ->where('payable_amount', '>', 0)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', now()->addDays(3)->toDateString())
            ->orderBy('due_date')
            ->get();

        return view('reminders.index', compact('summary', 'waLinks', 'duePurchases'));
    }
}
