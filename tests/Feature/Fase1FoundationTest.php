<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\Item;
use App\Models\MasterBrand;
use App\Models\MasterCategory;
use App\Models\MasterDeviceType;
use App\Models\RecurringExpenseSchedule;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\RbacPolicy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class Fase1FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_is_complete_and_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(7, User::query()->count());
        $this->assertSame(29, ChartOfAccount::query()->count());
        $this->assertSame(10, MasterBrand::query()->count());
        $this->assertSame(4, MasterDeviceType::query()->count());
        $this->assertSame(11, MasterCategory::query()->count());
        $this->assertSame(5, Item::query()->where('operational_subtype', 'CONSUMABLE')->count());
        $this->assertSame(4, Item::query()->where('operational_subtype', 'RUTIN_BULANAN')->count());
        $this->assertSame(4, RecurringExpenseSchedule::query()->count());
        $this->assertSame(2, Item::query()->where('sku', 'like', 'SP-%')->count());
        $this->assertSame(3, Item::query()->where('sku', 'like', 'ACC-%')->count());
        $this->assertSame(2, Item::query()->where('sku', 'like', 'JSA-%')->count());
        $this->assertSame(2, Supplier::query()->count());
        $this->assertSame(2, Customer::query()->count());
        $this->assertSame(2, CustomerDevice::query()->count());
        $this->assertSame(3, AppSetting::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'SYSTEM_SEED_COMPLETED')->count());
    }

    public function test_item_standardized_name_builder(): void
    {
        $this->seed(DatabaseSeeder::class);

        $category = MasterCategory::query()->where('name', 'Keyboard')->firstOrFail();
        $defs = $category->parameterDefinitions()->get();

        $name = Item::buildStandardizedName(
            categoryName: $category->name,
            seriesSpec: 'X441 Tanam',
            brandName: 'Asus',
            lockedParams: ['Fitur' => '+Backlit', 'Status' => 'Sudah Pasang'],
            paramDefinitions: $defs,
        );

        $this->assertSame('Keyboard Asus X441 Tanam +Backlit (Sudah Pasang)', $name);
    }

    public function test_append_only_models_prevent_mutation_and_deletion(): void
    {
        $this->seed(DatabaseSeeder::class);

        $log = AuditLog::query()->firstOrFail();

        // Update sync_status diperbolehkan
        $log->sync_status = SyncStatus::SYNCED->value;
        $log->save();
        $this->assertSame(SyncStatus::SYNCED->value, $log->fresh()->sync_status);

        // Update kolom bisnis wajib ditolak
        try {
            $log->action = 'TAMPERED';
            $log->save();
            $this->fail('AuditLog seharusnya menolak perubahan kolom action.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        // Delete wajib ditolak
        try {
            $log->fresh()->delete();
            $this->fail('AuditLog seharusnya menolak delete.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $item = Item::query()->where('sku', 'SP-KBD-ASUS-X441-BL-SP')->firstOrFail();
        $movement = StockMovement::query()->create([
            'item_id' => $item->id,
            'movement_type' => StockMovementType::PURCHASE_IN,
            'qty_delta' => 1,
            'reserved_delta' => 0,
            'unit_cost_hpp' => 185000,
            'reference_type' => 'TEST',
            'created_by_id' => $owner->id,
        ]);

        try {
            $movement->qty_delta = 99;
            $movement->save();
            $this->fail('StockMovement seharusnya menolak perubahan kolom qty_delta.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }
    }

    public function test_password_login_success_and_failure(): void
    {
        $this->seed(DatabaseSeeder::class);

        $fail = $this->post('/login', [
            'username' => 'owner',
            'password' => 'WrongPassword',
        ]);
        $fail->assertSessionHasErrors('username');
        $this->assertGuest();

        $ok = $this->post('/login', [
            'username' => 'owner',
            'password' => '12345678',
        ]);
        $ok->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertSame('owner', auth()->user()->username);
    }

    public function test_two_step_qr_pin_login(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Step 1: lookup kartu QR valid
        $lookup = $this->postJson('/login/qr-lookup', [
            'qr_card_token' => 'SYNCH-CARD-KASIR-DEV01',
        ]);
        $lookup->assertOk()
            ->assertJson([
                'found' => true,
                'username' => 'kasir',
                'role_label' => 'Admin / Kasir',
            ]);

        // Step 2a: PIN salah -> 401
        $badPin = $this->postJson('/login/qr-pin', [
            'qr_card_token' => 'SYNCH-CARD-KASIR-DEV01',
            'pin' => '000000',
        ]);
        $badPin->assertStatus(401);
        $this->assertGuest();

        // Step 2b: PIN benar -> 200 & authenticated
        $goodPin = $this->postJson('/login/qr-pin', [
            'qr_card_token' => 'SYNCH-CARD-KASIR-DEV01',
            'pin' => '601234',
        ]);
        $goodPin->assertOk()->assertJson(['ok' => true]);
        $this->assertAuthenticated();
        $this->assertSame('kasir', auth()->user()->username);
    }

    public function test_rbac_isolation_and_policy(): void
    {
        $this->seed(DatabaseSeeder::class);

        $teknisi = User::query()->where('username', 'teknisi1')->firstOrFail();
        $owner = User::query()->where('username', 'owner')->firstOrFail();

        $this->assertFalse(RbacPolicy::canViewHpp(UserRole::TEKNISI));
        $this->assertTrue(RbacPolicy::canViewHpp(UserRole::OWNER));
        $this->assertFalse(RbacPolicy::canManageCoaOrUsers(UserRole::MANAGER));
        $this->assertTrue(RbacPolicy::canManageCoaOrUsers(UserRole::OWNER));

        $this->actingAs($teknisi)->get(route('settings.coa'))->assertForbidden();
        $this->actingAs($owner)->get(route('settings.coa'))->assertOk()->assertSee('1-101');
    }

    public function test_audit_switch_role_is_strictly_locked_to_developer_account(): void
    {
        $this->seed(DatabaseSeeder::class);

        $developer = User::query()->where('username', 'developer')->firstOrFail();
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();

        // Kasir kembali ke role murni (tidak setara SPV, tidak bisa kelola user)
        $this->assertFalse(RbacPolicy::canManageMasterTaxonomy(UserRole::ADMIN_KASIR));
        $this->assertFalse(RbacPolicy::canManageUsers(UserRole::ADMIN_KASIR));
        $this->actingAs($kasir)->get(route('settings.users'))->assertForbidden();

        // Owner & Kasir ditolak memakai mode audit ganti role
        $this->actingAs($owner)
            ->post(route('audit.switch-role'), ['role' => 'TEKNISI'])
            ->assertForbidden();
        $this->actingAs($kasir)
            ->post(route('audit.switch-role'), ['role' => 'OWNER'])
            ->assertForbidden();

        // Developer login (logout sesi kasir dulu karena /login memakai middleware guest)
        auth()->logout();
        $this->post('/login', ['username' => 'developer', 'password' => '12345678'])
            ->assertRedirect(route('dashboard'));
        $this->assertTrue(auth()->user()->role === UserRole::DEVELOPER);

        $this->post(route('audit.switch-role'), ['role' => 'TEKNISI'])
            ->assertRedirect(route('technician.index'));
        $this->assertSame(UserRole::TEKNISI, auth()->user()->role);

        $this->post(route('audit.switch-role'), ['role' => 'DEVELOPER'])
            ->assertRedirect(route('dashboard'));
        $this->assertSame(UserRole::DEVELOPER, auth()->user()->role);
    }

    public function test_user_management_restricted_to_manager_up_with_role_guard(): void
    {
        $this->seed(DatabaseSeeder::class);

        $spv = User::query()->where('username', 'spv')->firstOrFail();
        $manager = User::query()->where('username', 'manager')->firstOrFail();

        // SPV ditolak membuka & membuat akun
        $this->actingAs($spv)->get(route('settings.users'))->assertForbidden();

        // Manager bisa membuka & membuat akun KASIR/TEKNISI
        $this->actingAs($manager)->get(route('settings.users'))->assertOk();
        $this->actingAs($manager)->post(route('settings.users.store'), [
            'username' => 'kasir_trial',
            'full_name' => 'Kasir Trial Baru',
            'role' => 'ADMIN_KASIR',
            'password' => '12345678',
            'pin' => '123456',
        ])->assertRedirect();
        $this->assertDatabaseHas('users', ['username' => 'kasir_trial', 'role' => 'ADMIN_KASIR']);

        // Manager ditolak membuat akun OWNER atau DEVELOPER
        $this->actingAs($manager)->post(route('settings.users.store'), [
            'username' => 'fake_owner',
            'full_name' => 'Fake Owner',
            'role' => 'OWNER',
        ])->assertForbidden();
        $this->actingAs($manager)->post(route('settings.users.store'), [
            'username' => 'fake_dev',
            'full_name' => 'Fake Dev',
            'role' => 'DEVELOPER',
        ])->assertForbidden();
    }

    public function test_technician_isolated_from_admin_and_kasir_isolated_from_technician(): void
    {
        $this->seed(DatabaseSeeder::class);

        $teknisi = User::query()->where('username', 'teknisi1')->firstOrFail();
        $kasir = User::query()->where('username', 'kasir')->firstOrFail();

        // Teknisi dialihkan ke Dashboard Teknisi & tidak melihat menu/KPI administrasi
        $this->actingAs($teknisi)->get(route('dashboard'))
            ->assertRedirect(route('technician.index'));

        $this->actingAs($teknisi)->get(route('technician.index'))
            ->assertOk()
            ->assertSee('Dashboard &amp; Lembar Kerja Teknisi', false)
            ->assertSee('Bursa Pengambilan Pekerjaan')
            ->assertDontSee('Utang Pembelian')
            ->assertDontSee('Tanda Terima Baru')
            ->assertDontSee('Kas &amp; Bank', false);

        // Teknisi diblokir dari seluruh rute administrasi & keuangan
        $this->actingAs($teknisi)->get(route('servis.index'))->assertForbidden();
        $this->actingAs($teknisi)->get(route('sales.index'))->assertForbidden();
        $this->actingAs($teknisi)->get(route('purchases.index'))->assertForbidden();
        $this->actingAs($teknisi)->get(route('contacts.index'))->assertForbidden();
        $this->actingAs($teknisi)->get(route('finance.accounts'))->assertForbidden();
        $this->actingAs($teknisi)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($teknisi)->get(route('settings.index'))->assertForbidden();

        // Teknisi tetap bisa membaca stok sparepart gudang (tanpa Harga Jual)
        $this->actingAs($teknisi)->get(route('catalog.index'))
            ->assertOk()
            ->assertSee('Stok Sparepart Gudang')
            ->assertDontSee('Harga Jual');

        // Kasir & Owner tidak melihat link 'Lembar Kerja Teknisi' di sidebar dashboard
        $owner = User::query()->where('username', 'owner')->firstOrFail();
        $this->actingAs($kasir)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Lembar Kerja Teknisi');
        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Lembar Kerja Teknisi');

        // Kasir diblokir dari Workspace Teknisi dan Transfer Antar Bank
        $this->actingAs($kasir)->get(route('technician.index'))->assertForbidden();
        $this->actingAs($kasir)->post(route('finance.transfer'), [
            'from_account_id' => '00000000-0000-0000-0000-000000000001',
            'to_account_id' => '00000000-0000-0000-0000-000000000002',
            'amount' => 10000,
        ])->assertForbidden();
    }
}
