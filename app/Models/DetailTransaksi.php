<?php

namespace App\Models;

use App\Models\DetailProduk;
use App\Models\Transaksi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetailTransaksi extends Model
{
    protected $table = 'tb_detail_transaksi';

    protected $primaryKey = 'id_detail_transaksi';

    public $timestamps = false;

    protected $fillable = [
        'id_transaksi',
        'id_detail',
        'jumlah_beli',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_beli' => 'integer',
            'subtotal' => 'decimal:2',
        ];
    }

    public function transaksi(): BelongsTo
    {
        return $this->belongsTo(Transaksi::class, 'id_transaksi', 'id_transaksi');
    }

    public function detailProduk(): BelongsTo
    {
        return $this->belongsTo(DetailProduk::class, 'id_detail', 'id_detail');
    }
}
