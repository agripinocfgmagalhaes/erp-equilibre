<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class InterConta extends Model
{
    protected $fillable = [
        'apelido', 'razao_social', 'cnpj', 'conta_corrente',
        'client_id', 'client_secret', 'cert_path', 'key_path', 'padrao', 'ativo',
    ];

    protected $casts = [
        'client_id'     => 'encrypted',
        'client_secret' => 'encrypted',
        'padrao'        => 'boolean',
        'ativo'         => 'boolean',
    ];

    protected $hidden = ['client_id', 'client_secret'];

    protected static function booted(): void
    {
        static::creating(function (self $c) {
            if (! static::query()->exists()) {
                $c->padrao = true;
            }
        });

        static::saved(function (self $c) {
            if ($c->padrao) {
                static::query()->where('id', '!=', $c->id)->update(['padrao' => false]);
            }
        });
    }

    public static function principal(): ?self
    {
        return static::query()->where('ativo', true)->orderByDesc('padrao')->orderBy('id')->first();
    }

    public function certAbs(): string
    {
        return Storage::disk('local')->path($this->cert_path);
    }

    public function keyAbs(): string
    {
        return Storage::disk('local')->path($this->key_path);
    }

    public function __toString(): string
    {
        return $this->apelido;
    }
}
