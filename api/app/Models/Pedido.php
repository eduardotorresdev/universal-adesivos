<?php

namespace App\Models;

use App\Enums\PedidoStatus;
use App\Events\PedidoStatusAlterado;
use App\Support\Nome;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pedido extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'nome',
        'telefone',
        'observacoes',
        'status',
        'usuario_id',
        'cupom_codigo',
        'desconto',
        'cupom_id',
    ];

    protected $casts = [
        'status' => PedidoStatus::class,
        'desconto' => 'decimal:2',
    ];

    protected $appends = ['nome_curto', 'nome_completo', 'valor', 'total_unitario', 'volumes', 'economia', 'subtotal', 'total', 'status_label', 'status_class'];

    public function transicionarPara(PedidoStatus $novo, ?int $autorId = null): void
    {
        $de = $this->status;
        if ($de === $novo) {
            return;
        }
        $this->status = $novo;
        $this->save();
        $this->statusEventos()->create(['de' => $de?->value, 'para' => $novo->value, 'autor_id' => $autorId]);
        if ($de !== null) {
            PedidoStatusAlterado::dispatch($this, $de, $novo, $autorId);
        }
    }

    public function registrarNascimento(): void
    {
        $this->statusEventos()->create(['de' => null, 'para' => $this->status->value, 'autor_id' => null]);
    }

    protected function nomeCurto(): Attribute
    {
        $nome = $this->nome;
        $usuario = $this->Usuario;

        if ($usuario) {
            $nome = $usuario->nome;
        }

        return Attribute::make(
            get: fn () => Nome::curto($nome),
        );
    }

    protected function nomeCompleto(): Attribute
    {
        $nome = $this->nome;
        $usuario = $this->Usuario;

        if ($usuario) {
            $nome = $usuario->nome;
        }

        return Attribute::make(
            get: fn () => $nome,
        );
    }

    protected function volumes(): Attribute
    {
        $produtos = $this->Produtos()->get();
        $volumes = 0;

        foreach ($produtos as $produto) {
            $volumes += $produto->quantidade;
        }

        return Attribute::make(
            get: fn () => $volumes,
        );
    }

    protected function totalUnitario(): Attribute
    {
        $produtos = $this->Produtos()->get();
        $price = 0;

        foreach ($produtos as $produto) {
            if ($produto->brinde) {
                continue;
            } // brinde fica fora dos totais (D2)
            if ($produto->quantidades) {
                $price += $produto->quantidades->price;
            }
        }

        return Attribute::make(
            get: fn () => round($price, 2),
        );
    }

    protected function valor(): Attribute
    {
        $produtos = $this->Produtos()->get();
        $price = 0;

        foreach ($produtos as $produto) {
            if ($produto->brinde) {
                continue;
            } // brinde fica fora dos totais (D2)
            if ($produto->quantidades === null) {
                continue;
            }
            $price += ($produto->quantidades->price * $produto->quantidade);
        }

        return Attribute::make(
            get: fn () => round($price, 2), // dinheiro com 2 casas: 3 × 56,77 não pode sair 170.29999999999998
        );
    }

    protected function economia(): Attribute
    {
        $produtos = $this->Produtos()->get();
        $total = 0.0;

        foreach ($produtos as $produto) {
            if ($produto->brinde) {
                continue;
            } // brinde fica fora dos totais (D2)
            $q = $produto->quantidades;
            if (! $q) {
                continue;
            }
            $prevPrice = $q->prev_price ?? 0;
            $total += max(0, ($prevPrice - $q->price) * $produto->quantidade);
        }

        return Attribute::make(
            get: fn () => round($total, 2),
        );
    }

    /**
     * Σ price·qtd atual dos produtos congelados no pedido — antes do desconto do cupom.
     */
    protected function subtotal(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->valor,
        );
    }

    /**
     * Total cobrado: subtotal − desconto (cupom), nunca negativo. Ver ADR 0010.
     */
    protected function total(): Attribute
    {
        return Attribute::make(
            get: fn () => max(0.0, round($this->subtotal - (float) $this->desconto, 2)),
        );
    }

    protected function statusLabel(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->status?->label(),
        );
    }

    protected function statusClass(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->status?->badgeClass(),
        );
    }

    public function Produtos()
    {
        return $this->hasMany(PedidoProduto::class);
    }

    public function Usuario()
    {
        return $this->belongsTo(Usuario::class);
    }

    public function statusEventos()
    {
        return $this->hasMany(PedidoStatusEvento::class)->orderBy('created_at');
    }
}
