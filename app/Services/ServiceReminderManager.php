<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\ServiceTicket;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * ServiceReminderManager — Pengingat Servis Proaktif 3-Kategori:
 * 1. BELUM_DIGARAP : Status == MASUK (belum diklaim teknisi).
 * 2. TERLAMBAT     : Status aktif (DIKERJAKAN/DIAGNOSA/PERBAIKAN/RUNNING_TEST) & now > estimated_due_at.
 * 3. BELUM_DIAMBIL : Status == SELESAI & belum diambil > 7 hari sejak selesai.
 */
class ServiceReminderManager
{
    public const ACTIVE_WORK_STATUSES = [
        TicketStatus::DIKERJAKAN,
        TicketStatus::DIAGNOSA,
        TicketStatus::PERBAIKAN,
        TicketStatus::RUNNING_TEST,
    ];

    private const SORT_PRIORITY = [
        'TERLAMBAT' => 0,
        'BELUM_DIAMBIL' => 1,
        'BELUM_DIGARAP' => 2,
    ];

    /**
     * @return array<string, mixed>|null
     */
    public static function evaluateTicketReminder(
        ServiceTicket $ticket,
        CarbonInterface $now,
        string $customerName,
        ?string $customerPhone,
        string $brandName,
    ): ?array {
        $nowCarbon = Carbon::instance($now);
        $created = Carbon::instance($ticket->created_at ?? $nowCarbon);
        $deviceLabel = trim("{$brandName} {$ticket->device_model}");
        $deviceCode = $ticket->device?->device_code;

        if (in_array($ticket->status, [TicketStatus::LUNAS, TicketStatus::BATAL, TicketStatus::MENUNGGU_PART], true)) {
            return null;
        }

        if ($ticket->status === TicketStatus::MASUK) {
            $daysWaiting = max(0, (int) $created->diffInDays($nowCarbon));
            $msg = $daysWaiting > 0
                ? "Menunggu antrean pengerjaan ({$daysWaiting} hari)"
                : 'Unit baru masuk hari ini, belum digarap';

            return [
                'ticket_id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'device_code' => $deviceCode,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'device_label' => $deviceLabel,
                'status' => $ticket->status->value,
                'kind' => 'BELUM_DIGARAP',
                'kind_label' => 'Belum Digarap',
                'days_elapsed' => $daysWaiting,
                'estimated_due_at' => $ticket->estimated_due_at?->toIso8601String(),
                'message' => $msg,
            ];
        }

        if (in_array($ticket->status, self::ACTIVE_WORK_STATUSES, true)) {
            $dueAt = $ticket->estimated_due_at
                ?? ServiceTicketManager::parseDurationToDueAt($ticket->estimated_duration, $created);

            if ($dueAt !== null && $nowCarbon->greaterThan($dueAt)) {
                $lateDays = max(0, (int) $dueAt->diffInDays($nowCarbon));
                $msg = $lateDays > 0
                    ? "Melewati estimasi selesai ({$lateDays} hari terlambat)"
                    : 'Melewati batas waktu estimasi selesai hari ini';

                return [
                    'ticket_id' => $ticket->id,
                    'ticket_number' => $ticket->ticket_number,
                    'device_code' => $deviceCode,
                    'customer_name' => $customerName,
                    'customer_phone' => $customerPhone,
                    'device_label' => $deviceLabel,
                    'status' => $ticket->status->value,
                    'kind' => 'TERLAMBAT',
                    'kind_label' => 'Terlambat',
                    'days_elapsed' => $lateDays,
                    'estimated_due_at' => $dueAt->toIso8601String(),
                    'message' => $msg,
                ];
            }

            return null;
        }

        if ($ticket->status === TicketStatus::SELESAI) {
            $doneRef = Carbon::instance($ticket->completed_at ?? $ticket->updated_at ?? $nowCarbon);
            if ($doneRef->diffInSeconds($nowCarbon, false) > 7 * 86400) {
                $daysDone = (int) $doneRef->diffInDays($nowCarbon);

                return [
                    'ticket_id' => $ticket->id,
                    'ticket_number' => $ticket->ticket_number,
                    'device_code' => $deviceCode,
                    'customer_name' => $customerName,
                    'customer_phone' => $customerPhone,
                    'device_label' => $deviceLabel,
                    'status' => $ticket->status->value,
                    'kind' => 'BELUM_DIAMBIL',
                    'kind_label' => 'Belum Diambil (>7 Hari)',
                    'days_elapsed' => $daysDone,
                    'estimated_due_at' => $ticket->estimated_due_at?->toIso8601String(),
                    'message' => "Selesai {$daysDone} hari lalu, belum diambil pelanggan",
                ];
            }
        }

        return null;
    }

    /**
     * @return array{total: int, belum_digarap_count: int, terlambat_count: int, belum_diambil_count: int, items: list<array<string, mixed>>}
     */
    public function getSummary(User $actor, ?CarbonInterface $now = null): array
    {
        $refNow = $now ? Carbon::instance($now) : now();
        $tickets = ServiceTicket::query()
            ->with(['customer', 'brand', 'device'])
            ->whereNotIn('status', [
                TicketStatus::LUNAS->value,
                TicketStatus::BATAL->value,
                TicketStatus::MENUNGGU_PART->value,
            ])
            ->orderBy('created_at')
            ->get();

        $isTech = $actor->role === UserRole::TEKNISI;
        $items = [];

        foreach ($tickets as $ticket) {
            if ($isTech) {
                if ($ticket->status === TicketStatus::SELESAI) {
                    continue;
                }
                if (in_array($ticket->status, self::ACTIVE_WORK_STATUSES, true) && $ticket->technician_id !== $actor->id) {
                    continue;
                }
            }

            $eval = self::evaluateTicketReminder(
                ticket: $ticket,
                now: $refNow,
                customerName: $ticket->customer?->full_name ?? '-',
                customerPhone: $isTech ? null : ($ticket->customer?->phone),
                brandName: $ticket->brand?->name ?? '',
            );

            if ($eval !== null) {
                $items[] = $eval;
            }
        }

        usort($items, function (array $a, array $b): int {
            $prioA = self::SORT_PRIORITY[$a['kind']] ?? 9;
            $prioB = self::SORT_PRIORITY[$b['kind']] ?? 9;
            if ($prioA !== $prioB) {
                return $prioA <=> $prioB;
            }

            return $b['days_elapsed'] <=> $a['days_elapsed'];
        });

        $wait = count(array_filter($items, fn (array $i) => $i['kind'] === 'BELUM_DIGARAP'));
        $late = count(array_filter($items, fn (array $i) => $i['kind'] === 'TERLAMBAT'));
        $old = count(array_filter($items, fn (array $i) => $i['kind'] === 'BELUM_DIAMBIL'));

        return [
            'total' => count($items),
            'belum_digarap_count' => $wait,
            'terlambat_count' => $late,
            'belum_diambil_count' => $old,
            'items' => $items,
        ];
    }
}
