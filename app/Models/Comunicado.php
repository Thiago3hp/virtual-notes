<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Comunicado extends Model
{
    protected $table = 'comunicados';

    protected $fillable = [
        'user_id',
        'tipo',
        'mensagem',
        'personalizar',
        'total',
        'status',
        'concluido_em',
        'cancelado_em',
    ];

    protected function casts(): array
    {
        return [
            'personalizar' => 'boolean',
            'total' => 'integer',
            'concluido_em' => 'datetime',
            'cancelado_em' => 'datetime',
        ];
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function destinatarios(): HasMany
    {
        return $this->hasMany(ComunicadoDestinatario::class);
    }
}
