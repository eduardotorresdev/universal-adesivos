<?php

namespace App\Models;

use App\Models\Traits\SessoesPorAparelho;
use App\Support\Nome;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class Usuario extends Authenticatable
{
    use HasApiTokens, HasRoles, Notifiable, SessoesPorAparelho, SoftDeletes;

    /** Admin do painel. */
    const TIPO_ADMIN = 1;

    /** Cliente da loja (loga, tem email/senha). */
    const TIPO_CLIENTE = 2;

    /** Contato (ADR 0016): pessoa mensageável sem acesso, nasce no guest checkout. */
    const TIPO_CONTATO = 3;

    /** Cadastro com aprovação: só `aprovado` vê preço com a trava `aprovacao.preco` (App\Support\Preco). */
    const APROVACAO_PENDENTE = 'pendente';

    const APROVACAO_APROVADO = 'aprovado';

    const APROVACAO_RECUSADO = 'recusado';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'tipo_id',
        'nome',
        'email',
        'senha',
        'telefone',
        'telefone_normalizado',
        'status_id',
        'aprovacao',
        'usuario_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'senha',
        'email_ativo',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    protected $appends = ['nome_curto'];

    /**
     * Get the short name.
     */
    protected function nomeCurto(): Attribute
    {
        return Attribute::make(
            get: fn () => Nome::curto($this->nome),
        );
    }

    public function getAuthPassword()
    {
        return $this->senha;
    }

    public function setSenhaAttribute($value)
    {
        // Sem senha (cliente criado no painel antes de ativar, cadastro pelo login social) fica null, não o hash de ''.
        $this->attributes['senha'] = $value === null || $value === '' ? null : bcrypt($value);
    }

    public function segmentos()
    {
        return $this->belongsToMany(Segmento::class, 'segmento_usuario', 'usuario_id', 'segmento_id')
            ->withTimestamps();
    }

    public function Dados()
    {
        return $this->hasOne(UsuarioDado::class);
    }

    public function Endereco()
    {
        return $this->hasOne(UsuarioEndereco::class);
    }

    public function Cidade()
    {
        return $this->hasOneThrough(
            Cidade::class,
            UsuarioEndereco::class,
            'usuario_id',
            'id',
            'id',
            'cidade_id'
        );
    }

    public function ContaTokens()
    {
        return $this->hasMany(UsuarioToken::class);
    }

    public function Pedidos()
    {
        return $this->hasMany(Pedido::class);
    }

    public function ContasSociais()
    {
        return $this->hasMany(UsuarioContaSocial::class);
    }

    public function Status()
    {
        return $this->belongsTo(Status::class);
    }

    /**
     * Trilha append-only de consentimento de marketing (ADR 0016 §5).
     */
    public function consentimentos()
    {
        return $this->hasMany(Consentimento::class);
    }

    /**
     * Estado atual de um canal = a ÚLTIMA linha por (usuario_id, canal). Devolve
     * o Consentimento mais recente (optin/optout) ou null se nunca houve registro.
     */
    public function consentimentoAtual(string $canal): ?Consentimento
    {
        return $this->consentimentos()
            ->where('canal', $canal)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }
}
