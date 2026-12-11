<?php

namespace App\Console\Commands;

use App\Models\PedidoProduto;
use App\Models\Produto;
use Illuminate\Console\Command;

class FixIdPedidoProdutos extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fix:id:pedido-produtos';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $pedidoProdutos = PedidoProduto::get();

        $bar = $this->output->createProgressBar(count($pedidoProdutos));

        $bar->start();

        foreach ($pedidoProdutos as $produto) {
            $produtoOriginal = Produto::where('title', $produto->title)
                ->where('categoria_id', $produto->categoria_id)
                ->first();

            if ($produtoOriginal) {
                $produto->original_id = $produtoOriginal->id;
                $produto->save();
            }

            $bar->advance();
        }

        $bar->finish();

        return 0;
    }
}
