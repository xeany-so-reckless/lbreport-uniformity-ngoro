<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LbPenerimaan extends Model
{
    protected $table = 'lb_penerimaan';

    protected $fillable = [
        'tanggal', 'jam_kedatangan', 'no_po', 'no_rit', 'area', 'farm', 'size',
        'ekspedisi', 'no_polisi', 'no_dta', 'no_sppa', 'kg_dta', 'ekor_dta',
        'kg_netto', 'ekor_netto', 'ayam_mati', 'susut_percent', 'kg_undersize',
        'ekor_undersize', 'berat_reject', 'kg_rphu', 'kg_basah', 'keterangan', 'status',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date'];
    }
}
