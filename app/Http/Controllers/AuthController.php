<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    private function homeRouteFor(User $user): string
    {
        return $user->role === UserRole::TEKNISI
            ? route('technician.index')
            : route('dashboard');
    }

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function loginPassword(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()
            ->where('username', trim($credentials['username']))
            ->where('is_active', true)
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => 'Username atau password salah.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        if ($user->role === UserRole::DEVELOPER) {
            $request->session()->put('developer_audit_id', $user->id);
        } else {
            $request->session()->forget('developer_audit_id');
        }
        $user->forceFill(['last_login_at' => now()])->save();

        AuditLog::query()->create([
            'actor_id' => $user->id,
            'actor_role' => $user->role->value,
            'action' => 'LOGIN_PASSWORD',
            'entity_type' => 'USER',
            'entity_id' => $user->id,
            'ip_address' => $request->ip(),
        ]);

        return redirect()->intended($this->homeRouteFor($user));
    }

    public function lookupQrCard(Request $request): JsonResponse
    {
        $data = $request->validate([
            'qr_card_token' => ['required', 'string', 'max:96'],
        ]);

        $user = User::query()
            ->where('qr_card_token', trim($data['qr_card_token']))
            ->where('is_active', true)
            ->first();

        if (! $user) {
            return response()->json([
                'found' => false,
                'message' => 'Kartu QR tidak dikenali atau akun tidak aktif.',
            ], 404);
        }

        return response()->json([
            'found' => true,
            'full_name' => $user->full_name,
            'username' => $user->username,
            'role_label' => $user->role->label(),
        ]);
    }

    public function loginQrPin(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'qr_card_token' => ['required', 'string', 'max:96'],
            'pin' => ['required', 'digits_between:4,6'],
        ]);

        $user = User::query()
            ->where('qr_card_token', trim($data['qr_card_token']))
            ->where('is_active', true)
            ->first();

        if (! $user || ! Hash::check($data['pin'], $user->pin_hash)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Kartu QR atau PIN tidak valid.',
                ], 401);
            }

            return back()
                ->withInput($request->only('qr_card_token'))
                ->withErrors(['pin' => 'Kartu QR atau PIN tidak valid.'])
                ->with('login_tab', 'qr');
        }

        Auth::login($user);
        $request->session()->regenerate();
        if ($user->role === UserRole::DEVELOPER) {
            $request->session()->put('developer_audit_id', $user->id);
        } else {
            $request->session()->forget('developer_audit_id');
        }
        $user->forceFill(['last_login_at' => now()])->save();

        AuditLog::query()->create([
            'actor_id' => $user->id,
            'actor_role' => $user->role->value,
            'action' => 'LOGIN_QR_PIN',
            'entity_type' => 'USER',
            'entity_id' => $user->id,
            'ip_address' => $request->ip(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'redirect' => $this->homeRouteFor($user),
            ]);
        }

        return redirect()->intended($this->homeRouteFor($user));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function auditSwitchRole(Request $request): RedirectResponse
    {
        $currentUser = $request->user();
        $developerAuditId = $request->session()->get('developer_audit_id');
        $allowed = ($currentUser && $currentUser->role === UserRole::DEVELOPER) || ! empty($developerAuditId);

        abort_unless(
            $allowed,
            403,
            'Mode Audit ganti role hanya tersedia khusus saat login dengan akun Developer.'
        );

        $data = $request->validate([
            'role' => ['required', 'string'],
        ]);

        $targetRole = UserRole::tryFrom(strtoupper(trim($data['role'])));
        abort_if($targetRole === null, 422, 'Role tujuan tidak valid.');

        $targetUser = User::query()
            ->where('role', $targetRole->value)
            ->where('is_active', true)
            ->orderBy('username')
            ->first();

        abort_if($targetUser === null, 404, 'Akun aktif untuk role '.$targetRole->label().' tidak ditemukan.');

        $savedDevId = $developerAuditId ?: ($currentUser?->role === UserRole::DEVELOPER ? $currentUser->id : null);

        Auth::login($targetUser);
        $request->session()->regenerate();
        if ($savedDevId) {
            $request->session()->put('developer_audit_id', $savedDevId);
        }

        AuditLog::query()->create([
            'actor_id' => $savedDevId ?? $currentUser?->id ?? $targetUser->id,
            'actor_role' => UserRole::DEVELOPER->value,
            'action' => 'AUDIT_SWITCH_ROLE',
            'entity_type' => 'USER',
            'entity_id' => $targetUser->id,
            'reason' => sprintf(
                'Developer audit pindah tampilan dari %s ke %s (%s).',
                $currentUser?->username ?? '-',
                $targetUser->username,
                $targetRole->label()
            ),
            'ip_address' => $request->ip(),
        ]);

        return redirect()->to($this->homeRouteFor($targetUser))
            ->with('status', 'Mode Audit Developer aktif — sekarang melihat tampilan sebagai '.$targetRole->label().' ('.$targetUser->username.').');
    }
}
