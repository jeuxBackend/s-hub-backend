<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ManagerInvoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'manager_id',
        'institution_id',
        'created_by',
        'invoice_number',
        'number_of_instutes',
        'price_per_instute',
        'currency',
        'total_amount',
        'due_date',
        'status',
        'payment_note',
        'payment_method',
        'payment_proof',
        'paid_submitted_at',
        'confirmed_by',
        'confirmed_at',
    ];

    protected $casts = [
        'paid_submitted_at' => 'datetime',
        'confirmed_at' => 'datetime',
    ];

    /**
     * Invoices a scoped admin (country admin / assigned schools) may see: an invoice
     * for a school in scope, or a manager-level invoice (no school) of a manager whose
     * schools are ALL in scope. $ids === null means unrestricted.
     */
    public function scopeInScope($query, ?array $ids)
    {
        if ($ids === null) {
            return $query;
        }

        return $query->where(function ($w) use ($ids) {
            $w->whereIn('institution_id', $ids)
                ->orWhere(function ($x) use ($ids) {
                    $x->whereNull('institution_id')
                        ->whereHas('manager.institutions', fn ($i) => $i->whereIn('institutions.id', $ids))
                        ->whereDoesntHave('manager.institutions', fn ($i) => $i->whereNotIn('institutions.id', $ids));
                });
        });
    }

    public function isInScope(?array $ids): bool
    {
        return $ids === null || static::whereKey($this->getKey())->inScope($ids)->exists();
    }

    public function manager()
    {
        return $this->belongsTo(Admin::class, 'manager_id');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }

    public function creator()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function confirmedBy()
    {
        return $this->belongsTo(Admin::class, 'confirmed_by');
    }
}
