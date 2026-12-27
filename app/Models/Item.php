<?php

namespace App\Models;

use App\Enums\ItemEntityType;
use App\Enums\OperationalSubType;
use App\Models\Concerns\HasUuidAndSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    use HasUuidAndSync;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'entity_type' => ItemEntityType::class,
            'operational_subtype' => OperationalSubType::class,
            'locked_params' => 'array',
            'hpp_average' => 'decimal:2',
            'default_sell_price' => 'decimal:2',
            'default_warranty_days' => 'integer',
            'stock_on_hand' => 'integer',
            'stock_reserved' => 'integer',
            'min_stock_alert' => 'integer',
            'is_active' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(MasterCategory::class, 'category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(MasterBrand::class, 'brand_id');
    }

    public function defaultExpenseAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'default_expense_account_id');
    }

    public function unitQrs(): HasMany
    {
        return $this->hasMany(SparepartUnitQR::class, 'item_id');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'item_id');
    }

    public function getStockAvailableAttribute(): int
    {
        return max(0, (int) $this->stock_on_hand - (int) $this->stock_reserved);
    }

    /**
     * Bentuk nama barang baku sesuai Blueprint Sec 2.1:
     * [Kategori] + [Merk] + [Seri/Spek] + [Parameter 1] + [Parameter 2]
     * Contoh: "Keyboard Asus X441 Tanam +Backlit (Sudah Pasang)"
     *
     * @param  array<string, string>  $lockedParams
     * @param  iterable<int, CategoryParameterDefinition|array<string, mixed>>  $paramDefinitions
     */
    public static function buildStandardizedName(
        string $categoryName,
        string $seriesSpec,
        ?string $brandName = null,
        array $lockedParams = [],
        iterable $paramDefinitions = [],
    ): string {
        $parts = [trim($categoryName)];

        if ($brandName !== null && trim($brandName) !== '' && strtolower(trim($brandName)) !== 'universal') {
            $parts[] = trim($brandName);
        }

        if (trim($seriesSpec) !== '') {
            $parts[] = trim($seriesSpec);
        }

        if (! empty($lockedParams)) {
            $defs = [];
            foreach ($paramDefinitions as $def) {
                $defs[] = $def;
            }

            if (! empty($defs)) {
                usort($defs, function ($a, $b): int {
                    $orderA = is_array($a) ? (int) ($a['param_order'] ?? 0) : (int) $a->param_order;
                    $orderB = is_array($b) ? (int) ($b['param_order'] ?? 0) : (int) $b->param_order;

                    return $orderA <=> $orderB;
                });

                foreach ($defs as $def) {
                    $name = is_array($def) ? (string) $def['param_name'] : (string) $def->param_name;
                    $template = is_array($def)
                        ? (string) ($def['format_template'] ?? '{value}')
                        : (string) ($def->format_template ?: '{value}');

                    if (array_key_exists($name, $lockedParams) && trim((string) $lockedParams[$name]) !== '') {
                        $parts[] = str_replace('{value}', trim((string) $lockedParams[$name]), $template);
                    }
                }
            } else {
                foreach ($lockedParams as $value) {
                    if (trim((string) $value) !== '') {
                        $parts[] = trim((string) $value);
                    }
                }
            }
        }

        return implode(' ', array_filter($parts, fn (string $segment) => $segment !== ''));
    }
}
