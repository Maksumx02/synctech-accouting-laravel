<?php

namespace Database\Seeders;

use App\Enums\AccountType;
use App\Enums\ItemEntityType;
use App\Enums\NormalBalance;
use App\Enums\OperationalSubType;
use App\Enums\SyncStatus;
use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\CategoryParameterDefinition;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\Item;
use App\Models\MasterBrand;
use App\Models\MasterCategory;
use App\Models\MasterDeviceType;
use App\Models\RecurringExpenseSchedule;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $users = $this->seedUsers();
        $owner = $users['owner'];
        $spv = $users['spv'];

        $accounts = $this->seedChartOfAccounts();
        $brands = $this->seedBrands($owner);
        $deviceTypes = $this->seedDeviceTypes($spv);
        $categories = $this->seedCategoriesAndParams($spv);
        $this->seedConsumables($categories, $accounts);
        $this->seedRoutineExpenses($categories, $accounts);
        $this->seedSampleSpareparts($categories, $brands);
        $this->seedAccessories($categories, $brands);
        $this->seedServices($categories);
        $this->seedSuppliers();
        $this->seedCustomers();
        $this->seedCustomerDevices($brands, $deviceTypes);
        $this->seedAppSettings($owner);
        $this->seedInitialAuditLog($owner);
    }

    /**
     * @return array<string, User>
     */
    private function seedUsers(): array
    {
        $rows = [
            [
                'username' => 'developer',
                'full_name' => 'Developer Audit',
                'role' => UserRole::DEVELOPER,
                'password' => '12345678',
                'pin' => '123456',
                'qr_card_token' => 'SYNCH-CARD-DEV-001',
            ],
            [
                'username' => 'owner',
                'full_name' => 'Owner SynchTech',
                'role' => UserRole::OWNER,
                'password' => '12345678',
                'pin' => '901234',
                'qr_card_token' => 'SYNCH-CARD-OWNER-DEV01',
            ],
            [
                'username' => 'manager',
                'full_name' => 'Manager Operasional',
                'role' => UserRole::MANAGER,
                'password' => '12345678',
                'pin' => '801234',
                'qr_card_token' => 'SYNCH-CARD-MGR-DEV01',
            ],
            [
                'username' => 'spv',
                'full_name' => 'Supervisor Bengkel',
                'role' => UserRole::SPV,
                'password' => '12345678',
                'pin' => '701234',
                'qr_card_token' => 'SYNCH-CARD-SPV-DEV01',
            ],
            [
                'username' => 'kasir',
                'full_name' => 'Admin Kasir Depan',
                'role' => UserRole::ADMIN_KASIR,
                'password' => '12345678',
                'pin' => '601234',
                'qr_card_token' => 'SYNCH-CARD-KASIR-DEV01',
            ],
            [
                'username' => 'teknisi1',
                'full_name' => 'Teknisi Board A',
                'role' => UserRole::TEKNISI,
                'password' => '12345678',
                'pin' => '112233',
                'qr_card_token' => 'SYNCH-CARD-TEK1-DEV01',
            ],
            [
                'username' => 'teknisi2',
                'full_name' => 'Teknisi Board B',
                'role' => UserRole::TEKNISI,
                'password' => '12345678',
                'pin' => '223344',
                'qr_card_token' => 'SYNCH-CARD-TEK2-DEV01',
            ],
        ];

        $result = [];
        foreach ($rows as $row) {
            $user = User::query()->firstOrCreate(
                ['username' => $row['username']],
                [
                    'full_name' => $row['full_name'],
                    'role' => $row['role'],
                    'password' => Hash::make($row['password']),
                    'qr_card_token' => $row['qr_card_token'],
                    'pin_hash' => Hash::make($row['pin']),
                    'is_active' => true,
                    'sync_status' => SyncStatus::SYNCED->value,
                ]
            );
            $result[$row['username']] = $user;
        }

        return $result;
    }

    /**
     * @return array<string, ChartOfAccount>
     */
    private function seedChartOfAccounts(): array
    {
        $rows = [
            ['1-101', 'Kas Tunai (Laci Kasir)', AccountType::ASSET, NormalBalance::DEBIT, true],
            ['1-102', 'Rekening Bank Utama (Transfer)', AccountType::ASSET, NormalBalance::DEBIT, true],
            ['1-103', 'QRIS Bank', AccountType::ASSET, NormalBalance::DEBIT, true],
            ['1-104', 'QRIS DANA', AccountType::ASSET, NormalBalance::DEBIT, true],
            ['1-105', 'E-Wallet / Dompet Digital', AccountType::ASSET, NormalBalance::DEBIT, true],
            ['1-201', 'Piutang Usaha Pelanggan', AccountType::ASSET, NormalBalance::DEBIT, false],
            ['1-202', 'Piutang Karyawan (Potongan Part)', AccountType::ASSET, NormalBalance::DEBIT, false],
            ['1-301', 'Persediaan Sparepart & Unit Jual', AccountType::ASSET, NormalBalance::DEBIT, false],
            ['1-401', 'PPN Masukan', AccountType::ASSET, NormalBalance::DEBIT, false],
            ['2-101', 'Hutang Usaha Supplier', AccountType::LIABILITY, NormalBalance::CREDIT, false],
            ['2-104', 'PPN Keluaran (PKP)', AccountType::LIABILITY, NormalBalance::CREDIT, false],
            ['2-201', 'Uang Muka Pelanggan (DP Servis)', AccountType::LIABILITY, NormalBalance::CREDIT, false],
            ['3-101', 'Modal Pemilik', AccountType::EQUITY, NormalBalance::CREDIT, false],
            ['3-201', 'Laba Ditahan', AccountType::EQUITY, NormalBalance::CREDIT, false],
            ['4-101', 'Pendapatan Jasa Servis', AccountType::REVENUE, NormalBalance::CREDIT, false],
            ['4-102', 'Pendapatan Penjualan Sparepart', AccountType::REVENUE, NormalBalance::CREDIT, false],
            ['4-103', 'Pendapatan Jasa Cek / Diagnosa', AccountType::REVENUE, NormalBalance::CREDIT, false],
            ['4-104', 'Retur & Potongan Penjualan', AccountType::REVENUE, NormalBalance::DEBIT, false],
            ['5-101', 'Harga Pokok Penjualan (HPP) Sparepart', AccountType::COGS, NormalBalance::DEBIT, false],
            ['5-102', 'Beban Garansi Servis (RMA)', AccountType::COGS, NormalBalance::DEBIT, false],
            ['6-101', 'Beban Consumables Bengkel', AccountType::EXPENSE, NormalBalance::DEBIT, false],
            ['6-102', 'Beban Internet / WiFi', AccountType::EXPENSE, NormalBalance::DEBIT, false],
            ['6-103', 'Beban Listrik PLN', AccountType::EXPENSE, NormalBalance::DEBIT, false],
            ['6-104', 'Beban Air PDAM', AccountType::EXPENSE, NormalBalance::DEBIT, false],
            ['6-105', 'Beban Sewa Tempat', AccountType::EXPENSE, NormalBalance::DEBIT, false],
            ['6-106', 'Beban Kerusakan & Selisih Servis', AccountType::EXPENSE, NormalBalance::DEBIT, false],
            ['6-201', 'Beban Gaji Karyawan', AccountType::EXPENSE, NormalBalance::DEBIT, false],
            ['6-202', 'Beban Honor Magang & Junior', AccountType::EXPENSE, NormalBalance::DEBIT, false],
            ['6-203', 'Beban Uang Makan & Transport', AccountType::EXPENSE, NormalBalance::DEBIT, false],
        ];

        $result = [];
        foreach ($rows as [$code, $name, $type, $normal, $isCash]) {
            $result[$code] = ChartOfAccount::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'account_type' => $type,
                    'normal_balance' => $normal,
                    'is_system_account' => true,
                    'is_cash_or_bank' => $isCash,
                    'opening_balance' => 0.00,
                    'is_active' => true,
                    'sync_status' => SyncStatus::SYNCED->value,
                ]
            );
        }

        return $result;
    }

    /**
     * @return array<string, MasterBrand>
     */
    private function seedBrands(User $creator): array
    {
        $names = ['Asus', 'Lenovo', 'Acer', 'HP', 'Dell', 'Apple', 'MSI', 'Axioo', 'Toshiba', 'Universal'];
        $result = [];

        foreach ($names as $name) {
            $result[$name] = MasterBrand::query()->firstOrCreate(
                ['name' => $name],
                [
                    'is_active' => true,
                    'created_by_id' => $creator->id,
                    'sync_status' => SyncStatus::SYNCED->value,
                ]
            );
        }

        return $result;
    }

    /**
     * @return array<string, MasterDeviceType>
     */
    private function seedDeviceTypes(User $creator): array
    {
        $names = ['Laptop', 'CPU', 'Printer', 'Proyektor'];
        $result = [];

        foreach ($names as $name) {
            $result[$name] = MasterDeviceType::query()->firstOrCreate(
                ['name' => $name],
                [
                    'is_active' => true,
                    'created_by_id' => $creator->id,
                    'sync_status' => SyncStatus::SYNCED->value,
                ]
            );
        }

        return $result;
    }

    /**
     * @return array<string, MasterCategory>
     */
    private function seedCategoriesAndParams(User $creator): array
    {
        $rows = [
            [
                'name' => 'Keyboard',
                'entity_type' => ItemEntityType::BARANG_DAGANG,
                'operational_subtype' => null,
                'is_sparepart' => true,
                'params' => [
                    [
                        'param_order' => 1,
                        'param_name' => 'Fitur',
                        'allowed_values' => ['+Backlit', 'Non-Backlit'],
                        'format_template' => '{value}',
                    ],
                    [
                        'param_order' => 2,
                        'param_name' => 'Status',
                        'allowed_values' => ['Sudah Pasang', 'Belum Pasang'],
                        'format_template' => '({value})',
                    ],
                ],
            ],
            [
                'name' => 'LCD',
                'entity_type' => ItemEntityType::BARANG_DAGANG,
                'operational_subtype' => null,
                'is_sparepart' => true,
                'params' => [
                    [
                        'param_order' => 1,
                        'param_name' => 'Panel',
                        'allowed_values' => ['IPS', 'TN', 'OLED'],
                        'format_template' => '{value}',
                    ],
                    [
                        'param_order' => 2,
                        'param_name' => 'Pin',
                        'allowed_values' => ['30-Pin', '40-Pin'],
                        'format_template' => '({value})',
                    ],
                ],
            ],
            [
                'name' => 'Baterai',
                'entity_type' => ItemEntityType::BARANG_DAGANG,
                'operational_subtype' => null,
                'is_sparepart' => true,
                'params' => [
                    [
                        'param_order' => 1,
                        'param_name' => 'Kondisi',
                        'allowed_values' => ['Original', 'OEM'],
                        'format_template' => '({value})',
                    ],
                ],
            ],
            [
                'name' => 'RAM',
                'entity_type' => ItemEntityType::BARANG_DAGANG,
                'operational_subtype' => null,
                'is_sparepart' => true,
                'params' => [
                    [
                        'param_order' => 1,
                        'param_name' => 'Tipe',
                        'allowed_values' => ['DDR3L', 'DDR4', 'DDR5'],
                        'format_template' => '{value}',
                    ],
                ],
            ],
            [
                'name' => 'SSD',
                'entity_type' => ItemEntityType::BARANG_DAGANG,
                'operational_subtype' => null,
                'is_sparepart' => true,
                'params' => [
                    [
                        'param_order' => 1,
                        'param_name' => 'Interface',
                        'allowed_values' => ['SATA 2.5"', 'M.2 SATA', 'M.2 NVMe'],
                        'format_template' => '{value}',
                    ],
                ],
            ],
            [
                'name' => 'IC / Komponen Board',
                'entity_type' => ItemEntityType::BARANG_DAGANG,
                'operational_subtype' => null,
                'is_sparepart' => true,
                'params' => [],
            ],
            [
                'name' => 'Unit Laptop Jual',
                'entity_type' => ItemEntityType::BARANG_DAGANG,
                'operational_subtype' => null,
                'is_sparepart' => false,
                'params' => [],
            ],
            [
                'name' => 'Consumables Bengkel',
                'entity_type' => ItemEntityType::BARANG_OPERASIONAL,
                'operational_subtype' => OperationalSubType::CONSUMABLE,
                'is_sparepart' => false,
                'params' => [],
            ],
            [
                'name' => 'Utilitas & Rutin Bulanan',
                'entity_type' => ItemEntityType::BARANG_OPERASIONAL,
                'operational_subtype' => OperationalSubType::RUTIN_BULANAN,
                'is_sparepart' => false,
                'params' => [],
            ],
            [
                'name' => 'Jasa Servis',
                'entity_type' => ItemEntityType::BARANG_SERVIS,
                'operational_subtype' => null,
                'is_sparepart' => false,
                'params' => [],
            ],
            [
                'name' => 'Aksesoris',
                'entity_type' => ItemEntityType::BARANG_DAGANG,
                'operational_subtype' => null,
                'is_sparepart' => false,
                'params' => [],
            ],
        ];

        $result = [];
        foreach ($rows as $row) {
            $category = MasterCategory::query()->firstOrCreate(
                ['name' => $row['name']],
                [
                    'entity_type' => $row['entity_type'],
                    'operational_subtype' => $row['operational_subtype'],
                    'is_sparepart' => $row['is_sparepart'],
                    'is_active' => true,
                    'created_by_id' => $creator->id,
                    'sync_status' => SyncStatus::SYNCED->value,
                ]
            );
            $result[$row['name']] = $category;

            foreach ($row['params'] as $param) {
                CategoryParameterDefinition::query()->firstOrCreate(
                    [
                        'category_id' => $category->id,
                        'param_order' => $param['param_order'],
                    ],
                    [
                        'param_name' => $param['param_name'],
                        'allowed_values' => $param['allowed_values'],
                        'is_required' => true,
                        'format_template' => $param['format_template'],
                        'sync_status' => SyncStatus::SYNCED->value,
                    ]
                );
            }
        }

        return $result;
    }

    /**
     * @param  array<string, MasterCategory>  $categories
     * @param  array<string, ChartOfAccount>  $accounts
     */
    private function seedConsumables(array $categories, array $accounts): void
    {
        $rows = [
            ['sku' => 'OP-CON-001', 'series_spec' => 'Timah Solder 0.8mm', 'unit' => 'roll'],
            ['sku' => 'OP-CON-002', 'series_spec' => 'Fluks Pasta BGA', 'unit' => 'tube'],
            ['sku' => 'OP-CON-003', 'series_spec' => 'Cairan Pembersih PCB', 'unit' => 'botol'],
            ['sku' => 'OP-CON-004', 'series_spec' => 'Lakban Kapton', 'unit' => 'roll'],
            ['sku' => 'OP-CON-005', 'series_spec' => 'Thermal Paste', 'unit' => 'syringe'],
        ];

        $category = $categories['Consumables Bengkel'];
        $expenseAccount = $accounts['6-101'];

        foreach ($rows as $row) {
            Item::query()->firstOrCreate(
                ['sku' => $row['sku']],
                [
                    'entity_type' => ItemEntityType::BARANG_OPERASIONAL,
                    'operational_subtype' => OperationalSubType::CONSUMABLE,
                    'category_id' => $category->id,
                    'brand_id' => null,
                    'series_spec' => $row['series_spec'],
                    'locked_params' => [],
                    'standardized_name' => $row['series_spec'],
                    'unit' => $row['unit'],
                    'hpp_average' => 0.00,
                    'default_sell_price' => 0.00,
                    'default_warranty_days' => 0,
                    'stock_on_hand' => 0,
                    'stock_reserved' => 0,
                    'min_stock_alert' => 0,
                    'default_expense_account_id' => $expenseAccount->id,
                    'is_active' => true,
                    'sync_status' => SyncStatus::SYNCED->value,
                ]
            );
        }
    }

    /**
     * @param  array<string, MasterCategory>  $categories
     * @param  array<string, ChartOfAccount>  $accounts
     */
    private function seedRoutineExpenses(array $categories, array $accounts): void
    {
        $rows = [
            [
                'sku' => 'OP-RTN-001',
                'series_spec' => 'WiFi Internet',
                'standardized_name' => 'Tagihan WiFi Internet',
                'account_code' => '6-102',
                'schedule_name' => 'Tagihan WiFi Bulanan',
                'due_day' => 20,
                'estimated_amount' => 350000.00,
            ],
            [
                'sku' => 'OP-RTN-002',
                'series_spec' => 'Listrik PLN',
                'standardized_name' => 'Tagihan Listrik PLN',
                'account_code' => '6-103',
                'schedule_name' => 'Tagihan Listrik PLN Bulanan',
                'due_day' => 18,
                'estimated_amount' => 600000.00,
            ],
            [
                'sku' => 'OP-RTN-003',
                'series_spec' => 'Air PDAM',
                'standardized_name' => 'Tagihan Air PDAM',
                'account_code' => '6-104',
                'schedule_name' => 'Tagihan Air PDAM Bulanan',
                'due_day' => 15,
                'estimated_amount' => 120000.00,
            ],
            [
                'sku' => 'OP-RTN-004',
                'series_spec' => 'Sewa Tempat',
                'standardized_name' => 'Sewa Tempat Workshop',
                'account_code' => '6-105',
                'schedule_name' => 'Sewa Tempat Workshop Bulanan',
                'due_day' => 1,
                'estimated_amount' => 2500000.00,
            ],
        ];

        $category = $categories['Utilitas & Rutin Bulanan'];

        foreach ($rows as $row) {
            $expenseAccount = $accounts[$row['account_code']];
            $item = Item::query()->firstOrCreate(
                ['sku' => $row['sku']],
                [
                    'entity_type' => ItemEntityType::BARANG_OPERASIONAL,
                    'operational_subtype' => OperationalSubType::RUTIN_BULANAN,
                    'category_id' => $category->id,
                    'brand_id' => null,
                    'series_spec' => $row['series_spec'],
                    'locked_params' => [],
                    'standardized_name' => $row['standardized_name'],
                    'unit' => 'bulan',
                    'hpp_average' => 0.00,
                    'default_sell_price' => 0.00,
                    'default_warranty_days' => 0,
                    'stock_on_hand' => 0,
                    'stock_reserved' => 0,
                    'min_stock_alert' => 0,
                    'default_expense_account_id' => $expenseAccount->id,
                    'is_active' => true,
                    'sync_status' => SyncStatus::SYNCED->value,
                ]
            );

            RecurringExpenseSchedule::query()->firstOrCreate(
                ['name' => $row['schedule_name']],
                [
                    'due_day_of_month' => $row['due_day'],
                    'reminder_days_before' => 3,
                    'estimated_amount' => $row['estimated_amount'],
                    'item_id' => $item->id,
                    'expense_account_id' => $expenseAccount->id,
                    'is_active' => true,
                    'sync_status' => SyncStatus::SYNCED->value,
                ]
            );
        }
    }

    /**
     * @param  array<string, MasterCategory>  $categories
     * @param  array<string, MasterBrand>  $brands
     */
    private function seedSampleSpareparts(array $categories, array $brands): void
    {
        $rows = [
            [
                'sku' => 'SP-KBD-ASUS-X441-BL-SP',
                'category_name' => 'Keyboard',
                'brand_name' => 'Asus',
                'series_spec' => 'X441 Tanam',
                'locked_params' => ['Fitur' => '+Backlit', 'Status' => 'Sudah Pasang'],
                'unit' => 'pcs',
                'hpp_average' => 185000.00,
                'default_sell_price' => 325000.00,
                'default_warranty_days' => 30,
                'min_stock_alert' => 2,
            ],
            [
                'sku' => 'SP-SSD-UNIV-256-NVME',
                'category_name' => 'SSD',
                'brand_name' => 'Universal',
                'series_spec' => '256GB',
                'locked_params' => ['Interface' => 'M.2 NVMe'],
                'unit' => 'pcs',
                'hpp_average' => 275000.00,
                'default_sell_price' => 425000.00,
                'default_warranty_days' => 90,
                'min_stock_alert' => 3,
            ],
        ];

        foreach ($rows as $row) {
            if (Item::query()->where('sku', $row['sku'])->exists()) {
                continue;
            }

            $category = $categories[$row['category_name']];
            $brand = $brands[$row['brand_name']];
            $paramDefs = $category->parameterDefinitions()->get();

            $stdName = Item::buildStandardizedName(
                categoryName: $category->name,
                seriesSpec: $row['series_spec'],
                brandName: $brand->name,
                lockedParams: $row['locked_params'],
                paramDefinitions: $paramDefs,
            );

            Item::query()->create([
                'sku' => $row['sku'],
                'entity_type' => ItemEntityType::BARANG_DAGANG,
                'operational_subtype' => null,
                'category_id' => $category->id,
                'brand_id' => $brand->id,
                'series_spec' => $row['series_spec'],
                'locked_params' => $row['locked_params'],
                'standardized_name' => $stdName,
                'unit' => $row['unit'],
                'hpp_average' => $row['hpp_average'],
                'default_sell_price' => $row['default_sell_price'],
                'default_warranty_days' => $row['default_warranty_days'],
                'stock_on_hand' => 0,
                'stock_reserved' => 0,
                'min_stock_alert' => $row['min_stock_alert'],
                'is_active' => true,
                'sync_status' => SyncStatus::SYNCED->value,
            ]);
        }
    }

    /**
     * @param  array<string, MasterCategory>  $categories
     * @param  array<string, MasterBrand>  $brands
     */
    private function seedAccessories(array $categories, array $brands): void
    {
        $rows = [
            [
                'sku' => 'ACC-PC-MOUSE',
                'brand_name' => 'Universal',
                'series_spec' => 'Mouse Wireless Optical',
                'unit' => 'pcs',
                'default_sell_price' => 85000.00,
                'default_warranty_days' => 30,
                'min_stock_alert' => 3,
            ],
            [
                'sku' => 'ACC-PC-ADAPT',
                'brand_name' => 'Universal',
                'series_spec' => 'Adaptor Charger Universal 65W',
                'unit' => 'pcs',
                'default_sell_price' => 185000.00,
                'default_warranty_days' => 30,
                'min_stock_alert' => 2,
            ],
            [
                'sku' => 'ACC-PC-HDMI',
                'brand_name' => 'Universal',
                'series_spec' => 'Kabel HDMI 1.5m',
                'unit' => 'pcs',
                'default_sell_price' => 45000.00,
                'default_warranty_days' => 7,
                'min_stock_alert' => 5,
            ],
        ];

        $category = $categories['Aksesoris'];
        foreach ($rows as $row) {
            Item::query()->firstOrCreate(
                ['sku' => $row['sku']],
                [
                    'entity_type' => ItemEntityType::BARANG_DAGANG,
                    'operational_subtype' => null,
                    'category_id' => $category->id,
                    'brand_id' => $brands[$row['brand_name']]->id ?? null,
                    'series_spec' => $row['series_spec'],
                    'locked_params' => [],
                    'standardized_name' => $row['series_spec'],
                    'unit' => $row['unit'],
                    'hpp_average' => 0.00,
                    'default_sell_price' => $row['default_sell_price'],
                    'default_warranty_days' => $row['default_warranty_days'],
                    'stock_on_hand' => 0,
                    'stock_reserved' => 0,
                    'min_stock_alert' => $row['min_stock_alert'],
                    'is_active' => true,
                    'sync_status' => SyncStatus::SYNCED->value,
                ]
            );
        }
    }

    /**
     * @param  array<string, MasterCategory>  $categories
     */
    private function seedServices(array $categories): void
    {
        $rows = [
            [
                'sku' => 'JSA-PC-INSTAL',
                'series_spec' => 'Instalasi OS & Driver',
                'standardized_name' => 'Jasa Instalasi OS & Driver',
                'unit' => 'jasa',
                'default_sell_price' => 100000.00,
                'default_warranty_days' => 30,
            ],
            [
                'sku' => 'JSA-PC-BOARD',
                'series_spec' => 'Servis Motherboard',
                'standardized_name' => 'Jasa Servis Motherboard',
                'unit' => 'jasa',
                'default_sell_price' => 350000.00,
                'default_warranty_days' => 30,
            ],
        ];

        $category = $categories['Jasa Servis'];
        foreach ($rows as $row) {
            Item::query()->firstOrCreate(
                ['sku' => $row['sku']],
                [
                    'entity_type' => ItemEntityType::BARANG_SERVIS,
                    'operational_subtype' => null,
                    'category_id' => $category->id,
                    'brand_id' => null,
                    'series_spec' => $row['series_spec'],
                    'locked_params' => [],
                    'standardized_name' => $row['standardized_name'],
                    'unit' => $row['unit'],
                    'hpp_average' => 0.00,
                    'default_sell_price' => $row['default_sell_price'],
                    'default_warranty_days' => $row['default_warranty_days'],
                    'stock_on_hand' => 0,
                    'stock_reserved' => 0,
                    'min_stock_alert' => 0,
                    'is_active' => true,
                    'sync_status' => SyncStatus::SYNCED->value,
                ]
            );
        }
    }

    private function seedSuppliers(): void
    {
        $rows = [
            [
                'supplier_code' => 'SUP-001',
                'name' => 'CV Nusantara Part Laptop',
                'phone' => '081200001001',
                'address' => 'Pusat Elektronik Mangga Dua, Jakarta',
                'bank_account' => 'BCA 1234567890 a/n CV Nusantara Part Laptop',
            ],
            [
                'supplier_code' => 'SUP-002',
                'name' => 'Toko Komponen Board Jaya',
                'phone' => '081200001002',
                'address' => 'Jl. Teknologi Raya No. 12, Bandung',
                'bank_account' => 'Mandiri 9876543210 a/n Toko Komponen Board Jaya',
            ],
        ];

        foreach ($rows as $row) {
            Supplier::query()->firstOrCreate(
                ['supplier_code' => $row['supplier_code']],
                [...$row, 'is_active' => true, 'sync_status' => SyncStatus::SYNCED->value]
            );
        }
    }

    private function seedCustomers(): void
    {
        $rows = [
            [
                'customer_code' => 'CUST-WALKIN',
                'full_name' => 'Pelanggan Umum (Walk-In)',
                'phone' => '080000000000',
                'address' => '-',
                'is_corporate' => false,
                'credit_limit' => 0.00,
                'notes' => 'Template pelanggan non-tempo untuk penjualan langsung.',
            ],
            [
                'customer_code' => 'CUST-CORP-001',
                'full_name' => 'PT Contoh Korporat Sejahtera',
                'phone' => '081299990001',
                'address' => 'Jl. Bisnis Utama No. 88',
                'is_corporate' => true,
                'credit_limit' => 10000000.00,
                'notes' => 'Akun korporat terdaftar (berhak pembayaran tempo / Piutang Usaha).',
            ],
        ];

        foreach ($rows as $row) {
            Customer::query()->firstOrCreate(
                ['customer_code' => $row['customer_code']],
                [...$row, 'is_active' => true, 'sync_status' => SyncStatus::SYNCED->value]
            );
        }
    }

    /**
     * @param  array<string, MasterBrand>  $brands
     * @param  array<string, MasterDeviceType>  $deviceTypes
     */
    private function seedCustomerDevices(array $brands, array $deviceTypes): void
    {
        $corp = Customer::query()->where('customer_code', 'CUST-CORP-001')->first();
        $lenovo = $brands['Lenovo'] ?? null;
        $laptop = $deviceTypes['Laptop'] ?? null;

        if (! $corp || ! $lenovo) {
            return;
        }

        $samples = [
            [
                'device_code' => 'DEV-PC-FCT001',
                'device_model' => 'ThinkPad T14 Gen 2',
                'serial_number' => 'PF2-FCT-001',
                'asset_label' => 'Pabrik Line A #01',
                'notes' => 'Unit laptop produksi identik (tempel stiker QR untuk riwayat servis).',
            ],
            [
                'device_code' => 'DEV-PC-FCT002',
                'device_model' => 'ThinkPad T14 Gen 2',
                'serial_number' => 'PF2-FCT-002',
                'asset_label' => 'Pabrik Line A #02',
                'notes' => 'Unit laptop produksi identik (tempel stiker QR untuk riwayat servis).',
            ],
        ];

        foreach ($samples as $row) {
            CustomerDevice::query()->firstOrCreate(
                ['device_code' => $row['device_code']],
                [
                    ...$row,
                    'customer_id' => $corp->id,
                    'brand_id' => $lenovo->id,
                    'device_type_id' => $laptop?->id,
                    'is_active' => true,
                    'sync_status' => SyncStatus::SYNCED->value,
                ]
            );
        }
    }

    private function seedAppSettings(User $owner): void
    {
        $defaults = [
            'company_profile' => [
                'name' => 'Synctech Solution',
                'address' => 'Jl Arif Rahman Hakim No122B, Gresik',
                'cp1' => '089528053990',
                'cp2' => '089699810815',
                'tagline' => 'Spesialis Servis Laptop, Komputer & Sparepart',
            ],
            'invoice_design' => [
                'paper_size' => 'A5',
                'show_warranty_qr' => true,
                'show_payment_qris' => true,
                'footer_terms' => 'Barang yang sudah dibeli tidak dapat dikembalikan kecuali klaim garansi sesuai masa berlaku. Harap sertakan nota / QR garansi saat klaim.',
            ],
            'ui_preferences' => [
                'sidebar_compact' => false,
                'accent' => 'blue',
            ],
        ];

        foreach ($defaults as $key => $value) {
            AppSetting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => $value,
                    'updated_by_id' => $owner->id,
                ]
            );
        }
    }

    private function seedInitialAuditLog(User $owner): void
    {
        $exists = AuditLog::query()
            ->where('action', 'SYSTEM_SEED_COMPLETED')
            ->where('entity_type', 'SYSTEM')
            ->exists();

        if ($exists) {
            return;
        }

        AuditLog::query()->create([
            'actor_id' => $owner->id,
            'actor_role' => 'SYSTEM',
            'action' => 'SYSTEM_SEED_COMPLETED',
            'entity_type' => 'SYSTEM',
            'reason' => 'Inisialisasi akun RBAC dan master data awal sesuai Blueprint Final v2.0.',
            'after_data' => [
                'users' => User::query()->count(),
                'chart_of_accounts' => ChartOfAccount::query()->count(),
                'items' => Item::query()->count(),
            ],
            'sync_status' => SyncStatus::SYNCED->value,
        ]);
    }
}
