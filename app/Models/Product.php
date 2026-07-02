<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Product extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant, LogsActivity;

    protected $fillable = [
        'company_id',
        'category_id',
        'brand_id',
        'name',
        'slug',
        'description',
        'sku',
        'barcode',
        'image',
        'buy_price',
        'sell_price',
        'tax_rate',
        'stock_alert_threshold',
        'stock_quantity',
        'allow_negative_stock',
        'has_variants',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'buy_price' => 'decimal:2',
            'sell_price' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'is_active' => 'boolean',
            'has_variants' => 'boolean',
            'allow_negative_stock' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'sell_price', 'buy_price', 'is_active'])
            ->logOnlyDirty()
            ->useLogName('products');
    }

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (!$product->slug) {
                $product->slug = Str::slug($product->name);
            }
            if (!$product->barcode) {
                $product->barcode = self::generateBarcode();
            }
        });
    }

    public static function generateBarcode(): string
    {
        do {
            $barcode = '200' . str_pad(mt_rand(0, 9999999999), 10, '0', STR_PAD_LEFT);
        } while (self::withoutGlobalScopes()->where('barcode', $barcode)->exists());

        return $barcode;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeLowStock($query)
    {
        return $query->whereColumn('stock_quantity', '<=', 'stock_alert_threshold')
            ->where('is_active', true);
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/' . $this->image) : null;
    }

    public function getMarginAttribute(): float
    {
        if ($this->buy_price <= 0) return 0;
        return round((($this->sell_price - $this->buy_price) / $this->buy_price) * 100, 2);
    }

    public function getPriceWithTaxAttribute(): float
    {
        return round($this->sell_price * (1 + $this->tax_rate / 100), 2);
    }
}
