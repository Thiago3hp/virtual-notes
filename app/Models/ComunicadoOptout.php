<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quem respondeu PARAR ao bot e não quer mais comunicados. */
class ComunicadoOptout extends Model
{
    protected $table = 'comunicado_optouts';

    protected $fillable = ['numero', 'jid'];
}
