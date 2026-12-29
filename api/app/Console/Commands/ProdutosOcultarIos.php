<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Marca (ou desmarca, com --mostrar) `oculto_ios` nos produtos listados num arquivo de ids. A lista não é versionada. */
class ProdutosOcultarIos extends Command
{
    protected $signature = 'produtos:ocultar-ios {arquivo : ids separados por linha, espaço, vírgula ou ponto e vírgula}
        {--mostrar : desfaz (volta a mostrar no app do iPhone)}
        {--simular : só conta, não grava}';

    protected $description = 'Esconde produtos no app do iPhone a partir de um arquivo de ids';

    public function handle(): int
    {
        $arquivo = $this->argument('arquivo');
        if (! is_file($arquivo)) {
            $this->error("Arquivo não encontrado: {$arquivo}");

            return self::FAILURE;
        }
        $partes = preg_split('/[\s,;]+/', (string) file_get_contents($arquivo), -1, PREG_SPLIT_NO_EMPTY);
        // Recusa o arquivo inteiro: um CSV com outras colunas marcaria produto errado.
        $invalidos = array_filter($partes, fn ($p) => ! ctype_digit($p));
        if (! $partes || $invalidos) {
            $this->error($partes ? 'Só ids são aceitos. Exemplo do que não é id: '.reset($invalidos) : 'Arquivo sem ids.');

            return self::FAILURE;
        }

        $ids = array_values(array_unique(array_map('intval', $partes)));
        $valor = ! $this->option('mostrar');
        $achados = DB::table('produtos')->whereIn('id', $ids)->pluck('oculto_ios', 'id');
        $mudar = $achados->filter(fn ($atual) => (bool) $atual !== $valor)->keys();
        $faltam = array_diff($ids, $achados->keys()->all());

        $this->line('Ids no arquivo: '.count($ids));
        $this->line('Já estavam assim: '.($achados->count() - $mudar->count()));
        $this->line(($this->option('simular') ? 'Mudariam: ' : 'Mudados: ').$mudar->count());
        if ($faltam) {
            $this->warn('Sem produto ('.count($faltam).'): '.implode(', ', $faltam));
        }

        if (! $this->option('simular') && $mudar->isNotEmpty()) {
            DB::table('produtos')->whereIn('id', $mudar)->update(['oculto_ios' => $valor]);
        }
        $this->line('Total escondido no app do iPhone agora: '.DB::table('produtos')->where('oculto_ios', true)->whereNull('deleted_at')->count());

        return self::SUCCESS;
    }
}
