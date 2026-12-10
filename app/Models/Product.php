<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'category_id',
        'name',
        'description',
        'price',
        'stock',
        'image_url',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'stock' => 'integer',
        'is_active' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Relación N:M con etiquetas (tabla puente product_tag).
     * La tabla puente guarda tenant_id para que RLS también la proteja.
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->withPivot('tenant_id')->orderBy('tags.name');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Filtra por slug de etiqueta: Product::withTag('vegano') */
    public function scopeWithTag(Builder $query, string $slug): Builder
    {
        return $query->whereHas('tags', fn (Builder $q) => $q->where('tags.slug', $slug));
    }

    /** Sincroniza etiquetas copiando el tenant_id del producto a la tabla puente. */
    public function syncTags(array $tagIds): void
    {
        $this->tags()->syncWithPivotValues($tagIds, ['tenant_id' => $this->tenant_id]);
    }

    /**
     * stock NULL = sin control de stock; >0 = disponible; 0 = agotado.
     */
    public function hasStock(int $quantity = 1): bool
    {
        return $this->stock === null || $this->stock >= $quantity;
    }
}
