<?php

namespace App\Models;

use App\Models\DetailProduk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Produk extends Model
{
    protected $table = 'tb_produk';

    protected $primaryKey = 'id_produk';

    public $timestamps = false;

    protected $fillable = [
        'nama_produk',
        'harga_produk',
    ];

    protected function casts(): array
    {
        return [
            'harga_produk' => 'decimal:2',
        ];
    }

    public function detailProduk(): HasMany
    {
        return $this->hasMany(DetailProduk::class, 'id_produk', 'id_produk');
    }
}
