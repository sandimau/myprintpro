<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCabang;
use Illuminate\Database\Eloquent\Model;

class ProdukSewa extends Model
{
    use BelongsToCabang;

    protected $guarded = [];

    protected $casts = [
        'tanggal_mulai' => 'date',
        'waktu_sewa' => 'integer',
        'harga' => 'integer',
        'saldo' => 'integer',
    ];

    public function produk()
    {
        return $this->belongsTo(Produk::class);
    }

    public function kontak()
    {
        return $this->belongsTo(Kontak::class)->withoutGlobalScope('cabang')->withTrashed();
    }

    public function akunDetail()
    {
        return $this->belongsTo(AkunDetail::class)->withTrashed();
    }

    public function details()
    {
        return $this->hasMany(ProdukSewaDetail::class, 'sewa_id');
    }
}
