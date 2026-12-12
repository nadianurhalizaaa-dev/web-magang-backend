<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AlumniMagang extends Model
{
    use HasFactory;

    protected $table = 'alumni_magang';

    protected $fillable = [
        'user_id',
        'nama',
        'asal_instansi',
        'jurusan',
        'periode_magang',
        'kesan_pesan',
        'status',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
