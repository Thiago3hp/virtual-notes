<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComunicadoDestinatario extends Model
{
    protected $table = 'comunicado_destinatarios';

    protected $fillable = [
        'comunicado_id',
        'numero',
        'nome',
        'mensagem',
        'status',
        'tentativas',
        'erro',
        'enviado_em',
    ];

    protected function casts(): array
    {
        return [
            'enviado_em' => 'datetime',
        ];
    }

    public function comunicado(): BelongsTo
    {
        return $this->belongsTo(Comunicado::class);
    }
}
