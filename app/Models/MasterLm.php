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

    /**
     * Cek apakah LM ini menggunakan format dan perhitungan desimal (maksimal 2 angka di belakang koma).
     * Ketentuan:
     * - WIG 1 LM 1 & LM 2
     * - WIG 2 LM 1
     * - WIG 4 LM 3
     * - Satuan MVA, kWh, GWh, % (satuan_id: 1, 7, 8, 13)
     * - Judul atau satuan yang mengandung unsur decimal (mva, kwh, gwh, %, daya tersambung, smart p2tl)
     */
    public function isDecimal(): bool
    {
        $satuanId = (int)($this->satuan_id ?? 0);
        $satuanName = strtolower(trim($this->satuan->name ?? ''));
        $judul = strtolower(trim($this->judul_lm ?? ''));

        // 1. Cek satuan
        if (in_array($satuanId, [1, 7, 8, 13])
            || $satuanName === '%'
            || str_contains($satuanName, 'mva')
            || str_contains($satuanName, 'kwh')
            || str_contains($satuanName, 'gwh')
            || str_contains($satuanName, 'persen')) {
            return true;
        }

        // 2. Cek kata kunci pada judul
        if (str_contains($judul, 'mva')
            || str_contains($judul, 'kwh')
            || str_contains($judul, 'gwh')
            || str_contains($judul, 'daya tersambung')
            || str_contains($judul, 'smart p2tl')
            || str_contains($judul, '%')) {
            return true;
        }

        // 3. Cek spesifik sesuai WIG dan nomor LM:
        // WIG 1 LM1 & LM2, WIG 2 LM 1, WIG 4 LM3
        $wigOfLm = $this->relationLoaded('wig') ? $this->wig : $this->wig()->first();
        $wigJudul = strtolower($wigOfLm->judul ?? '');
        $wigId = (int)($wigOfLm->id ?? $this->wig_id ?? 0);
        $wigDiv = is_array($wigOfLm->divisi ?? null) ? implode(' ', $wigOfLm->divisi) : (string)($wigOfLm->divisi ?? '');

        $isWig1 = ($wigId === 1) || preg_match('/(wig\s*[-_]?\s*(1|i)\b|penjualan)/i', $wigJudul);
        $isWig2 = ($wigId === 2) || preg_match('/(wig\s*[-_]?\s*(2|ii)\b|piutang)/i', $wigJudul);
        $isWig4 = ($wigId === 4) || preg_match('/(wig\s*[-_]?\s*(4|iv)\b|keandalan|k3|keselamatan)/i', $wigJudul) || str_contains(strtolower($wigDiv), 'k3l');

        preg_match('/LM-?\s*(\d+)/i', $this->judul_lm ?? '', $m);
        $lmNum = isset($m[1]) ? (int)$m[1] : 0;

        if ($isWig1 && in_array($lmNum, [1, 2])) {
            return true;
        }
        if ($isWig2 && $lmNum === 1) {
            return true;
        }
        if ($isWig4 && $lmNum === 3) {
            return true;
        }

        return false;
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
