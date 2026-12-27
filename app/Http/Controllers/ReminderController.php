<?php

namespace App\Http\Controllers;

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

        return view('reminders.index', compact('summary', 'waLinks'));
    }
}
