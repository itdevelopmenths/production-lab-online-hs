<?php

namespace App\Traits;

use App\Models\Bom;
use App\Models\MasterDataAudit;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

trait AuditableMasterData
{
    public static function bootAuditableMasterData(): void
    {
        static::created(function ($model) {
            $user = Auth::user();
            $newValues = $model->sanitizeAuditValues($model->attributesToArray());

            MasterDataAudit::create([
                'auditable_type' => get_class($model),
                'auditable_id' => $model->getKey(),
                'user_id' => $user?->id,
                'user_name' => $user?->name ?? 'Sistem',
                'item_name' => $model->getAuditItemName(),
                'event' => 'created',
                'old_values' => null,
                'new_values' => $newValues,
                'changed_fields' => array_keys($newValues),
                'ip_address' => Request::ip(),
                'user_agent' => Request::userAgent(),
            ]);
        });

        static::updated(function ($model) {
            $changes = $model->sanitizeAuditValues($model->getChanges());

            if (empty($changes)) {
                return;
            }

            $user = Auth::user();
            $oldValues = [];
            $newValues = [];
            $changedFields = [];

            foreach ($changes as $field => $newValue) {
                $oldValue = $model->getOriginal($field);
                if ($oldValue != $newValue) {
                    $oldValues[$field] = $oldValue;
                    $newValues[$field] = $newValue;
                    $changedFields[] = $field;
                }
            }

            if (empty($changedFields)) {
                return;
            }

            MasterDataAudit::create([
                'auditable_type' => get_class($model),
                'auditable_id' => $model->getKey(),
                'user_id' => $user?->id,
                'user_name' => $user?->name ?? 'Sistem',
                'item_name' => $model->getAuditItemName(),
                'event' => 'updated',
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'changed_fields' => $changedFields,
                'ip_address' => Request::ip(),
                'user_agent' => Request::userAgent(),
            ]);
        });

        static::deleted(function ($model) {
            $user = Auth::user();
            $oldValues = $model->sanitizeAuditValues($model->attributesToArray());

            MasterDataAudit::create([
                'auditable_type' => get_class($model),
                'auditable_id' => $model->getKey(),
                'user_id' => $user?->id,
                'user_name' => $user?->name ?? 'Sistem',
                'item_name' => $model->getAuditItemName(),
                'event' => 'deleted',
                'old_values' => $oldValues,
                'new_values' => null,
                'changed_fields' => array_keys($oldValues),
                'ip_address' => Request::ip(),
                'user_agent' => Request::userAgent(),
            ]);
        });
    }

    /**
     * Buang kolom waktu dan kolom yang tidak boleh masuk log (mis. password).
     * Model mengisinya lewat properti `$auditExclude`.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function sanitizeAuditValues(array $values): array
    {
        $buang = array_merge(['created_at', 'updated_at'], $this->auditExclude ?? []);

        return array_diff_key($values, array_flip($buang));
    }

    public function audits(): MorphMany
    {
        return $this->morphMany(MasterDataAudit::class, 'auditable')->latest();
    }

    public function getAuditItemName(): string
    {
        if (isset($this->nama) && isset($this->sku)) {
            return "{$this->nama} ({$this->sku})";
        }

        if (isset($this->nama)) {
            return (string) $this->nama;
        }

        if (isset($this->kode)) {
            return (string) $this->kode;
        }

        if (isset($this->name)) {
            return (string) $this->name;
        }

        if ($this instanceof Bom) {
            $produk = $this->produkJadi?->nama ?? "Produk #{$this->produk_jadi_id}";
            $bahan = $this->bahan?->nama ?? "Bahan #{$this->bahan_id}";

            return "BOM {$produk} &rarr; {$bahan}";
        }

        return class_basename($this)." #{$this->getKey()}";
    }
}
