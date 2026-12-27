<?php

namespace App\Http\Controllers;

use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DocumentCodeGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    /**
     * Daftar role yang boleh dibuat/dikelola oleh pengguna saat ini.
     *
     * @return list<UserRole>
     */
    private function assignableRoles(UserRole $actorRole): array
    {
        return match ($actorRole) {
            UserRole::DEVELOPER => UserRole::cases(),
            UserRole::OWNER => [UserRole::TEKNISI, UserRole::ADMIN_KASIR, UserRole::SPV, UserRole::MANAGER, UserRole::OWNER],
            UserRole::MANAGER => [UserRole::TEKNISI, UserRole::ADMIN_KASIR, UserRole::SPV, UserRole::MANAGER],
            default => [],
        };
    }

    public function index(Request $request, DocumentCodeGenerator $codes): View
    {
        $actor = $request->user();
        $allowedRoles = $this->assignableRoles($actor->role);

        $users = User::query()
            ->when($actor->role !== UserRole::DEVELOPER, fn ($q) => $q->where('role', '!=', UserRole::DEVELOPER->value))
            ->orderBy('role')
            ->orderBy('username')
            ->get();

        $previewQrToken = 'SYNCH-CARD-'.$codes->userCardCode();

        return view('settings.users', compact('users', 'allowedRoles', 'previewQrToken'));
    }

    public function store(Request $request, AuditService $audit, DocumentCodeGenerator $codes): RedirectResponse
    {
        $actor = $request->user();
        $allowedValues = array_map(fn (UserRole $r) => $r->value, $this->assignableRoles($actor->role));

        $data = $request->validate([
            'username' => ['required', 'string', 'max:64', 'alpha_dash', Rule::unique('users', 'username')],
            'full_name' => ['required', 'string', 'max:120'],
            'role' => ['required', 'string'],
            'password' => ['nullable', 'string', 'min:6'],
            'pin' => ['nullable', 'digits_between:4,6'],
            'qr_card_token' => ['nullable', 'string', 'max:96', Rule::unique('users', 'qr_card_token')],
        ]);

        $targetRole = strtoupper(trim($data['role']));
        abort_unless(in_array($targetRole, $allowedValues, true), 403, 'Anda tidak memiliki hak untuk membuat akun dengan role '.$targetRole.'.');

        $plainPassword = ! empty($data['password']) ? $data['password'] : '12345678';
        $plainPin = ! empty($data['pin']) ? $data['pin'] : '123456';
        $qrToken = ! empty($data['qr_card_token']) ? trim($data['qr_card_token']) : 'SYNCH-CARD-'.$codes->userCardCode();

        $newUser = User::query()->create([
            'username' => strtolower(trim($data['username'])),
            'full_name' => trim($data['full_name']),
            'role' => $targetRole,
            'password' => Hash::make($plainPassword),
            'pin_hash' => Hash::make($plainPin),
            'qr_card_token' => $qrToken,
            'is_active' => true,
            'node_origin' => config('synchtech.node_origin', 'PC'),
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $audit->log($actor, 'USER_CREATED', 'users', $newUser->id, afterData: [
            'username' => $newUser->username,
            'role' => $newUser->role->value,
        ], ipAddress: $request->ip());

        return back()->with('status', "Akun '{$newUser->username}' ({$newUser->role->label()}) berhasil dibuat dengan QR {$qrToken}.");
    }

    public function toggleActive(Request $request, User $user, AuditService $audit): RedirectResponse
    {
        $actor = $request->user();
        $allowedValues = array_map(fn (UserRole $r) => $r->value, $this->assignableRoles($actor->role));

        abort_if($user->id === $actor->id, 422, 'Anda tidak dapat menonaktifkan akun sendiri.');
        abort_unless(in_array($user->role->value, $allowedValues, true), 403, 'Anda tidak memiliki hak mengubah akun dengan role '.$user->role->label().'.');

        $user->update([
            'is_active' => ! $user->is_active,
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $audit->log($actor, 'USER_STATUS_TOGGLED', 'users', $user->id, afterData: [
            'username' => $user->username,
            'is_active' => $user->is_active,
        ], ipAddress: $request->ip());

        return back()->with('status', "Status akun '{$user->username}' diubah menjadi ".($user->is_active ? 'Aktif' : 'Nonaktif').'.');
    }

    public function resetPassword(Request $request, User $user, AuditService $audit): RedirectResponse
    {
        $actor = $request->user();
        $allowedValues = array_map(fn (UserRole $r) => $r->value, $this->assignableRoles($actor->role));

        abort_unless(in_array($user->role->value, $allowedValues, true), 403, 'Anda tidak memiliki hak mereset kredensial akun dengan role '.$user->role->label().'.');

        $data = $request->validate([
            'password' => ['nullable', 'string', 'min:6'],
            'pin' => ['nullable', 'digits_between:4,6'],
        ]);

        $updates = ['sync_status' => SyncStatus::PENDING->value];
        if (! empty($data['password'])) {
            $updates['password'] = Hash::make($data['password']);
        }
        if (! empty($data['pin'])) {
            $updates['pin_hash'] = Hash::make($data['pin']);
        }
        if (empty($data['password']) && empty($data['pin'])) {
            $updates['password'] = Hash::make('12345678');
        }

        $user->update($updates);

        $audit->log($actor, 'USER_CREDENTIALS_RESET', 'users', $user->id, afterData: [
            'username' => $user->username,
            'reset_password' => ! empty($updates['password']),
            'reset_pin' => ! empty($updates['pin_hash']),
        ], ipAddress: $request->ip());

        return back()->with('status', "Kredensial akun '{$user->username}' berhasil diperbarui.");
    }
}
