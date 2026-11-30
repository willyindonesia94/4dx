<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class MasterLm extends Model
{
    use HasFactory, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logUnguarded()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'is_approved' => 'boolean',
        'is_delete_pending' => 'boolean',
        'bulan_mulai' => 'integer',
        'bulan_nonaktif' => 'integer',
    ];

    /**
     * Cek apakah agregasi realisasi UP3 & UID untuk LM ini menggunakan Average (Rata-rata).
     * Jika false, maka menggunakan SUM (Penjumlahan).
     */
    public function isAverage(): bool
    {
        if (!empty($this->tipe_agregasi)) {
            return strtolower(trim($this->tipe_agregasi)) === 'average';
        }

        // Fallback default sebelum disetting
        $wigOfLm = $this->relationLoaded('wig') ? $this->wig : $this->wig()->first();
        $wigDiv = is_array($wigOfLm->divisi ?? null) ? implode(' ', $wigOfLm->divisi) : (string)($wigOfLm->divisi ?? '');
        $isWig4 = $wigOfLm && preg_match('/(wig\s*[-_]?\s*(4|iv)\b|frequency\s*rate|accident|k3|keselamatan)/i', ($wigOfLm->judul ?? '') . ' ' . $wigDiv);
        $isLm1 = preg_match('/LM\s*[-.]?\s*1\b/i', $this->judul_lm ?? '') || str_contains(strtolower($this->judul_lm ?? ''), 'safety patrol');
        if ($isWig4 && $isLm1) {
            return false;
        }

        return in_array($this->satuan_id, [1, 2, 14]);
    }

    /**
     * Cek apakah agregasi realisasi UP3 & UID untuk LM ini menggunakan SUM (Penjumlahan).
     */
    public function isSum(): bool
    {
        return !$this->isAverage();
    }

    public function scopeActiveInMonth($query, $bulan)
    {
        $bulan = (int)$bulan;
        return $query->where('is_approved', true)
            ->where(function($q) use ($bulan) {
                $q->whereNull('bulan_mulai')
                  ->orWhere('bulan_mulai', '<=', $bulan);
            })
            ->where(function($q) use ($bulan) {
                $q->where('is_active', true)
                  ->orWhere(function($sub) use ($bulan) {
                      $sub->where('is_active', false)
                          ->whereNotNull('bulan_nonaktif')
                          ->where('bulan_nonaktif', '>', $bulan);
                  });
            });
    }

    public function isActiveInMonth($bulan): bool
    {
        $bulan = (int)$bulan;
        if (!$this->is_approved) {
            return false;
        }

        $bulanMulai = $this->bulan_mulai ?? 1;
        if ($bulan < $bulanMulai) {
            return false;
        }

        if (!$this->is_active) {
            if ($this->bulan_nonaktif) {
                if ($bulan >= $this->bulan_nonaktif) {
                    return false;
                }
            } else {
                return false;
            }
        }

        return true;
    }

    public function deleteRequestedBy()
    {
        return $this->belongsTo(User::class, 'delete_requested_by');
    }

    public function wig()
    {
        return $this->belongsTo(MasterWig::class, 'wig_id');
    }

    public function satuan()
    {
        return $this->belongsTo(MasterSatuan::class, 'satuan_id');
    }

    public function sesiWigs()
    {
        return $this->hasMany(SesiWig::class, 'lm_id');
    }

    public function realisasis()
    {
        return $this->hasMany(Realisasi::class, 'lm_id');
    }

    public function breakdowns()
    {
        return $this->hasMany(BreakdownLm::class, 'lm_id');
    }
}
