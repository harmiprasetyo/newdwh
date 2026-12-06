<?php

namespace App\Models\NewLplpo;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Master\MasterFaskes;

class Report extends Model
{
    use HasFactory;

    protected $table = 'new_lplpo_reports';

    /*
    |--------------------------------------------------------------------------
    | Jenis LPLPO
    |--------------------------------------------------------------------------
    */

    public const JENIS_REGULER = 'reguler';
    public const JENIS_SUSULAN = 'susulan';

    protected $attributes = [
        'jenis_lplpo' => self::JENIS_REGULER,
    ];

    protected $fillable = [
        'kode_faskes',
        'bulan',
        'tahun',
        'nama_faskes',
        'nomor_lplpo',
        'jenis_lplpo',
        'report_status',
        'lplpo_status',
    ];

    protected $casts = [
        'bulan' => 'integer',
        'tahun' => 'integer',
    ];

    /*
    |--------------------------------------------------------------------------
    | Helper Jenis LPLPO
    |--------------------------------------------------------------------------
    */

    public function isReguler(): bool
    {
        return $this->jenis_lplpo === self::JENIS_REGULER;
    }

    public function isSusulan(): bool
    {
        return $this->jenis_lplpo === self::JENIS_SUSULAN;
    }

    /*
    |--------------------------------------------------------------------------
    | Query Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeReguler($query)
    {
        return $query->where(
            'jenis_lplpo',
            self::JENIS_REGULER
        );
    }

    public function scopeSusulan($query)
    {
        return $query->where(
            'jenis_lplpo',
            self::JENIS_SUSULAN
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function items()
    {
        return $this->hasMany(
            Item::class,
            'report_id'
        );
    }

    public function notes()
    {
        return $this->hasMany(
            ReportNote::class,
            'report_id'
        );
    }

    public function faskes()
    {
        return $this->belongsTo(
            MasterFaskes::class,
            'kode_faskes',
            'kodeFaskes'
        );
    }

    public function kunjungan()
    {
        return $this->hasOne(
            Kunjungan::class,
            'report_id',
            'id'
        );
    }

    public function linkApproval()
    {
        return $this->hasOne(
            InfoLinkApproval::class,
            'reportId',
            'id'
        );
    }
}
