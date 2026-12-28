<?php

namespace App\Console\Commands;

use App\Support\Variacoes;
use Database\Seeders\CargoSeeder;
use Database\Seeders\CidadeSeeder;
use Database\Seeders\EstadoSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\QuantidadeTipoSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Gera o seed FICTÍCIO das worktrees (database/seed/baseline.sql): nada vem de produção.
 * Roda num banco recém-migrado e vazio (scripts/seed-ficticio.sh cria o schema scratch,
 * roda `migrate`, chama este comando e faz o mysqldump por cima do baseline).
 * Determinístico: sem Faker/random, só listas fixas e aritmética sobre o índice.
 */
class SeedFicticio extends Command
{
    protected $signature = 'seed:ficticio';

    protected $description = 'Popula um banco migrado e vazio com dados 100% fictícios (catálogo em árvore, clientes, pedidos)';

    /** bcrypt de "password" fixo: o dump não muda a cada regeração. */
    private const SENHA = '$2y$10$PEQjdAFbQy5B0k2Tzy1f6eovsfP.aeO0pT42a6yqnGQ/g9pL/7aym';

    private const BASE = '2025-03-10 09:00:00';

    /** Clientes com pedido: id = N do e-mail userN@example.com. user3 tem 6 (a Área do Cliente/E2E dependem dele). */
    private const CLIENTES = [3, 13, 23, 47, 54, 55, 57, 62, 63, 65];

    private const PEDIDOS_USER3 = [12, 15, 21, 24, 27, 29]; // o pedido 27 é usado pelo flow maestro pedido-repetir

    private const PRODUTO_E2E = 765; // o flow maestro carrinho-merge-login depende deste id

    private const NOMES = ['Ana', 'Bruno', 'Carla', 'Diego', 'Elisa', 'Fábio', 'Gabi', 'Hugo', 'Irene', 'Jonas', 'Kátia', 'Leo'];

    private const SOBRENOMES = ['Almeida', 'Barros', 'Cardoso', 'Duarte', 'Esteves', 'Farias', 'Gouveia', 'Holanda', 'Ibiapina', 'Junqueira'];

    private const CORES = [
        'Vermelho' => '#d92828', 'Azul' => '#2367d1', 'Preto' => '#1a1a1a', 'Branco' => '#f5f5f5', 'Dourado' => '#c9a227',
    ];

    /** marca => [modelo => cilindrada]. Marcas inventadas. */
    private const MOTOS = [
        'Aurora' => ['Centauro' => '125', 'Vega' => '150', 'Sirius' => '160'],
        'Tupã' => ['Jaguar' => '110', 'Arara' => '300'],
        'Velox' => ['Falcão' => '150', 'Corisco' => '125'],
    ];

    private array $tipo = [];   // slug => id (nó tipo)

    private array $opcao = [];  // "faceta:slug" => id do nó (grupos moto/cilindrada/ano/cor/acabamento/tema)

    private array $produtos = []; // id => ['title','codigo','tipo','preco']

    public function handle(): int
    {
        if (DB::table('usuarios')->exists()) {
            $this->error('Banco não está vazio: rode num schema recém-migrado.');

            return self::FAILURE;
        }
        Carbon::setTestNow(self::BASE); // created_at/updated_at dos seeders de referência também fixos
        foreach ([StatusSeeder::class, PermissionSeeder::class, CargoSeeder::class, EstadoSeeder::class, CidadeSeeder::class, QuantidadeTipoSeeder::class] as $s) {
            Schema::disableForeignKeyConstraints(); // os seeders de referência fazem truncate() (e o CargoSeeder religa)
            $this->call('db:seed', ['--class' => $s, '--force' => true]);
        }
        Schema::enableForeignKeyConstraints();

        DB::transaction(function () {
            $this->taxonomia();
            $this->tipos();
            $this->catalogo();
            $this->segmentos();
            $this->clientesEPedidos();
            $this->aparelhos();
        });

        // Permissions semeadas por migration levam now(): fixa para o dump ser reproduzível.
        DB::table('permissions')->update(['created_at' => self::BASE, 'updated_at' => self::BASE]);
        Carbon::setTestNow();
        $this->info('Seed fictício gerado.');

        return self::SUCCESS;
    }

    private function ts(int $dias = 0): string
    {
        return date('Y-m-d H:i:s', strtotime(self::BASE) + $dias * 86400);
    }

    /** Nós dos grupos de detalhe (ADR 0022): marca > modelo, cilindrada, ano (intervalo), acabamento, tema. Cor não: vive na variante. */
    private function taxonomia(): void
    {
        $grupo = ['marca_moto' => 'moto', 'modelo_moto' => 'moto', 'cilindrada' => 'cilindrada', 'ano' => 'ano', 'acabamento' => 'acabamento', 'tema' => 'tema'];
        $add = function (string $faceta, string $label, ?int $pai = null, ?array $metadata = null) use ($grupo) {
            $slug = Str::slug($label);
            $this->opcao["$faceta:$slug"] = DB::table('categorias')->insertGetId(['title' => $label, 'slug' => $slug, 'grupo' => $grupo[$faceta], 'parent_id' => $pai,
                'status_id' => 1, 'ordem' => count($this->opcao) + 1, 'metadata' => $metadata ? json_encode($metadata) : null, 'created_at' => $this->ts(), 'updated_at' => $this->ts()]);
        };
        $add('marca_moto', 'Universal');
        foreach (self::MOTOS as $marca => $modelos) {
            $add('marca_moto', $marca);
            foreach ($modelos as $modelo => $cc) {
                $add('modelo_moto', $modelo, $this->opcao['marca_moto:'.Str::slug($marca)]);
            }
        }
        foreach (['110', '125', '150', '160', '300'] as $cc) {
            $add('cilindrada', $cc);
        }
        $add('ano', 'Até 2017', null, ['ano_fim' => 2017]);
        $add('ano', '2018 a 2021', null, ['ano_inicio' => 2018, 'ano_fim' => 2021]);
        $add('ano', '2022 em diante', null, ['ano_inicio' => 2022]);
        foreach (['Resinado', 'Fosco'] as $a) {
            $add('acabamento', $a);
        }
        foreach (['Chamas', 'Geométrico', 'Tribal', 'Listras'] as $t) {
            $add('tema', $t);
        }
    }

    private function tipos(): void
    {
        $ordem = 0;
        $nova = fn (string $title, ?int $pai = null) => DB::table('categorias')->insertGetId(['title' => $title, 'slug' => Str::slug($title), 'status_id' => 1, 'parent_id' => $pai,
            'ordem' => $ordem++, 'destaque' => 1, 'grupo' => 'tipo', 'created_at' => $this->ts(), 'updated_at' => $this->ts()]);
        foreach (['tanque' => 'Adesivos de Tanque', 'faixa' => 'Faixas Adesivas', 'carenagem' => 'Kits de Carenagem', 'emblema' => 'Emblemas Resinados', 'retrovisor' => 'Protetores de Retrovisor'] as $k => $t) {
            $this->tipo[$k] = $nova($t);
        }
        $nova('Linha Clássica', $this->tipo['tanque']);
        $nova('Linha Neon', $this->tipo['tanque']);
    }

    private function catalogo(): void
    {
        $modelos = [];
        foreach (self::MOTOS as $marca => $ms) {
            foreach ($ms as $modelo => $cc) {
                $modelos[] = [$marca, $modelo, $cc];
            }
        }
        $temas = ['Chamas', 'Geométrico'];
        $cores = array_keys(self::CORES);
        $id = 0;
        $criar = function (string $tipo, string $title, string $cod, float $preco, ?array $moto, array $extraOpcoes = [], array $variantes = [], int $forcaId = 0) use (&$id) {
            $id = $forcaId ?: $id + 1;
            $criado = $this->ts($id % 40);
            DB::table('produtos')->insert(['id' => $id, 'title' => $title, 'description' => "$title: adesivo fictício de demonstração, recorte e aplicação a seco.", 'status_id' => 1,
                'categoria_id' => $this->tipo[$tipo], 'codigo' => $cod, 'variantes' => $variantes ? json_encode($variantes, JSON_UNESCAPED_UNICODE) : null,
                // Cópia derivada que o CMS grava (ProdutosController::variacoesEVariantes): o servidor valida o detalhamento por ela.
                'variacoes' => ($grupos = Variacoes::gruposLegados($variantes)) ? json_encode($grupos, JSON_UNESCAPED_UNICODE) : null,
                'created_at' => $criado, 'updated_at' => $criado]);
            $uuid = substr(md5("foto$id"), 0, 8).'-'.substr(md5("foto$id"), 8, 4).'-'.substr(md5("foto$id"), 12, 4).'-'.substr(md5("foto$id"), 16, 4).'-'.substr(md5("foto$id"), 20, 12);
            DB::table('fotos')->insert(['path' => "produtos/$uuid.jpg", 'thumb_path' => "produtos/thumbs/$uuid.jpg", 'foto_id' => $id, 'foto_type' => 'App\\Models\\Produto', 'created_at' => $criado, 'updated_at' => $criado]);
            DB::table('quantidade_produtos')->insert(['prev_price' => $id % 5 === 0 ? round($preco * 1.25, 2) : null, 'price' => $preco, 'quantidade' => 1, 'quantidade_tipo_id' => 1,
                'produto_id' => $id, 'produto_type' => 'App\\Models\\Produto', 'created_at' => $criado, 'updated_at' => $criado]);
            if ($id % 3 === 0) {
                DB::table('quantidade_produtos')->insert(['prev_price' => null, 'price' => round($preco * 4.2, 2), 'quantidade' => 5, 'quantidade_tipo_id' => 2,
                    'produto_id' => $id, 'produto_type' => 'App\\Models\\Produto', 'created_at' => $criado, 'updated_at' => $criado]);
            }
            $chaves = $extraOpcoes;
            if ($moto) {
                $chaves[] = 'marca_moto:'.Str::slug($moto[0]);
                $chaves[] = 'modelo_moto:'.Str::slug($moto[1]);
                $chaves[] = 'cilindrada:'.$moto[2];
            }
            foreach (array_unique($chaves) as $c) {
                DB::table('categoria_produto')->insert(['produto_id' => $id, 'categoria_id' => $this->opcao[$c], 'origem' => 'manual', 'created_at' => $criado, 'updated_at' => $criado]);
            }
            $this->produtos[$id] = ['title' => $title, 'codigo' => $cod, 'tipo' => $tipo, 'preco' => $preco];
        };

        foreach ($modelos as $i => [$marca, $modelo, $cc]) {
            foreach ($temas as $j => $tema) {
                $criar('tanque', "Adesivo de Tanque $modelo $tema", sprintf('TQ-%03d', $i * 2 + $j + 1), 24.9 + $j * 5, [$marca, $modelo, $cc], ['tema:'.Str::slug($tema), 'ano:'.($j ? '2018-a-2021' : 'ate-2017')]);
            }
            $criar('faixa', "Faixa Adesiva $modelo Esportiva", sprintf('FX-%03d', $i + 1), 39.9 + $i * 2, [$marca, $modelo, $cc], ['acabamento:resinado'], [
                ['versao' => 'Standard', 'cor' => ['nome' => $cores[$i % 5], 'hex' => self::CORES[$cores[$i % 5]]]],
                ['versao' => 'Standard', 'cor' => ['nome' => $cores[($i + 1) % 5], 'hex' => self::CORES[$cores[($i + 1) % 5]]]],
                ['versao' => 'Pro', 'cor' => ['nome' => $cores[($i + 2) % 5], 'hex' => self::CORES[$cores[($i + 2) % 5]]]],
            ]);
            $criar('carenagem', "Adesivo Kit Carenagem $modelo", sprintf('KC-%03d', $i + 1), 69.9 + $i * 3, [$marca, $modelo, $cc], ['acabamento:fosco'], [
                ['versao' => null, 'cor' => ['nome' => 'Preto', 'hex' => '#1a1a1a']],
                ['versao' => null, 'cor' => ['nome' => 'Branco', 'hex' => '#f5f5f5']],
            ]);
        }
        foreach (['Centauro', 'Vega', 'Jaguar', 'Falcão'] as $i => $modelo) {
            $marca = collect(self::MOTOS)->search(fn ($m) => isset($m[$modelo]));
            $criar('emblema', "Emblema Adesivo $modelo", sprintf('EM-%03d', $i + 1), 14.9 + $i, [$marca, $modelo, self::MOTOS[$marca][$modelo]]);
        }
        // Cor única numa variante só (sem seletor; o pedido leva a variante) e um bicolor (aparece no filtro das duas cores).
        $corUnica = fn (string $nome, string $hex) => [['versao' => null, 'cor' => ['nome' => $nome, 'hex' => $hex]]];
        $retrovisores = ['Tribal' => $corUnica('Preto', self::CORES['Preto']), 'Listras' => $corUnica('Vermelho/Branco', self::CORES['Vermelho']),
            'Chamas' => $corUnica('Dourado', self::CORES['Dourado'])];
        foreach (array_keys($retrovisores) as $i => $t) {
            $criar('retrovisor', "Protetor Adesivo de Retrovisor $t", sprintf('PR-%03d', $i + 1), 9.9 + $i, null, ['marca_moto:universal', 'tema:'.Str::slug($t)], $retrovisores[$t]);
        }
        $criar('emblema', 'Kit Emblema Adesivo Sirius', 'EM-765', 29.9, ['Aurora', 'Sirius', '160'], [], [], self::PRODUTO_E2E);
    }

    private function segmentos(): void
    {
        // Segmento exclusivo: só os clientes ligados a ele enxergam as Faixas Adesivas (ADR 0015).
        $seg = DB::table('segmentos')->insertGetId(['nome' => 'Lojistas de Faixas', 'ativo' => 1, 'created_at' => $this->ts(), 'updated_at' => $this->ts()]);
        DB::table('categoria_segmento')->insert(['categoria_id' => $this->tipo['faixa'], 'segmento_id' => $seg, 'created_at' => $this->ts(), 'updated_at' => $this->ts()]);
        foreach ($this->produtos as $id => $p) {
            if ($p['tipo'] === 'faixa') {
                DB::table('produto_segmento')->insert(['produto_id' => $id, 'segmento_id' => $seg, 'origem' => 'categoria', 'created_at' => $this->ts(), 'updated_at' => $this->ts()]);
            }
        }
        // Recomendação (#121): uma só para os Lojistas de Faixas e uma vencida (não dispara).
        $faixa = collect($this->produtos)->search(fn ($p) => $p['tipo'] === 'faixa');
        $outro = collect($this->produtos)->search(fn ($p) => $p['tipo'] !== 'faixa');
        DB::table('recomendacoes')->insert([
            ['gatilho_tipo' => 'global', 'produto_recomendado_id' => $faixa, 'prioridade' => 10, 'ativo' => 1, 'publico' => 'logado', 'validade' => null, 'segmento_id' => $seg,
                'created_at' => $this->ts(), 'updated_at' => $this->ts()],
            ['gatilho_tipo' => 'global', 'produto_recomendado_id' => $outro, 'prioridade' => 0, 'ativo' => 1, 'publico' => 'ambos', 'validade' => '2026-01-31', 'segmento_id' => null,
                'created_at' => $this->ts(), 'updated_at' => $this->ts()],
        ]);
        // Brinde (#122): só os Lojistas de Faixas ganham, a partir de R$ 300.
        DB::table('brindes')->insert([
            'nome' => 'Faixa grátis para lojistas', 'condicao_tipo' => 'valor_total', 'condicao_valor' => 300, 'brinde_produto_id' => $faixa,
            'brinde_quantidade' => 1, 'publico' => 'logado', 'segmento_id' => $seg, 'prioridade' => 10, 'ativo' => 1,
            'created_at' => $this->ts(), 'updated_at' => $this->ts(),
        ]);
    }

    private function clientesEPedidos(): void
    {
        $senha = self::SENHA;
        $cidades = DB::table('cidades')->orderBy('id')->limit(40)->pluck('id')->all();
        $usuarios = [[1, 'Admin', 'admin@local.test', 1], [2, 'Gerente Demo', 'user2@example.com', 1]];
        foreach (array_merge(self::CLIENTES, [4, 5]) as $n) {
            $usuarios[] = [$n, self::NOMES[$n % 12].' '.self::SOBRENOMES[$n % 10], "user$n@example.com", 2];
        }
        // Cadastro com aprovação: 80–82 aguardando, 83 recusado (sem pedidos); os demais, aprovados.
        $aprovacao = [80 => 'pendente', 81 => 'pendente', 82 => 'pendente', 83 => 'recusado'];
        foreach (array_keys($aprovacao) as $n) {
            $usuarios[] = [$n, self::NOMES[$n % 12].' '.self::SOBRENOMES[$n % 10], "user$n@example.com", 2];
        }
        $roleId = DB::table('roles')->value('id');
        foreach ($usuarios as $k => [$id, $nome, $email, $tipo]) {
            $t = $this->ts(-$k);
            $fone = sprintf('(11) 99%03d-%04d', $id, 1000 + $id);
            DB::table('usuarios')->insert(['id' => $id, 'nome' => $nome, 'email' => $email, 'senha' => $senha, 'telefone' => $fone, 'telefone_normalizado' => preg_replace('/\D/', '', $fone),
                'status_id' => 1, 'tipo_id' => $tipo, 'aprovacao' => $aprovacao[$id] ?? 'aprovado',
                'aprovacao_motivo' => ($aprovacao[$id] ?? null) === 'recusado' ? 'Vendemos só para lojas com CNPJ.' : null, 'created_at' => $t, 'updated_at' => $t]);
            DB::table('usuario_dados')->insert(['tipo_pessoa' => 1, 'cpf_cnpj' => $this->cpf($id), 'whatsapp' => $fone, 'telefone' => $fone, 'contato' => $nome, 'usuario_id' => $id, 'created_at' => $t, 'updated_at' => $t,
                // Autocadastro (aguardando/recusado): loja e cidade, como vêm do formulário.
                'nome_loja' => isset($aprovacao[$id]) ? 'Moto Peças '.self::SOBRENOMES[$id % 10] : null, 'cidade_id' => isset($aprovacao[$id]) ? $cidades[$id % count($cidades)] : null]);
            DB::table('usuario_enderecos')->insert(['cep' => sprintf('01%03d-000', $id), 'logradouro' => 'Rua das Palmeiras', 'bairro' => 'Centro', 'numero' => (string) (10 + $id),
                'complemento' => null, 'cidade_id' => $cidades[$id % count($cidades)], 'usuario_id' => $id, 'created_at' => $t, 'updated_at' => $t]);
            if ($tipo === 1) {
                DB::table('model_has_roles')->insert(['role_id' => $roleId, 'model_type' => 'App\\Models\\Usuario', 'model_id' => $id]);
            }
        }

        DB::table('segmento_usuario')->insert(['segmento_id' => DB::table('segmentos')->value('id'), 'usuario_id' => 13, 'created_at' => $this->ts(), 'updated_at' => $this->ts()]);

        $livres = array_values(array_diff(range(10, 29), self::PEDIDOS_USER3));
        $donos = [];
        foreach (array_slice(self::CLIENTES, 1) as $i => $uid) { // 9 outros clientes: 5 com 2 pedidos, 4 com 1 = 14
            for ($p = 0; $p < ($i < 5 ? 2 : 1); $p++) {
                $donos[] = $uid;
            }
        }
        $pedidos = array_merge(array_map(fn ($id) => [$id, 3], self::PEDIDOS_USER3), array_map(null, $livres, $donos));
        $todos = array_keys($this->produtos);
        $abertos = array_values(array_filter($todos, fn ($i) => $this->produtos[$i]['tipo'] !== 'faixa'));
        $status = ['entregue', 'entregue', 'separado', 'em_separacao', 'confirmado', 'cancelado'];
        foreach ($pedidos as $k => [$pid, $uid]) {
            $t = $this->ts(10 + $pid);
            $u = collect($usuarios)->firstWhere(0, $uid);
            $st = $status[$k % count($status)];
            DB::table('pedidos')->insert(['id' => $pid, 'nome' => $u[1], 'telefone' => sprintf('(11) 99%03d-%04d', $uid, 1000 + $uid), 'usuario_id' => $uid, 'status' => $st, 'desconto' => 0,
                'created_at' => $t, 'updated_at' => $t]);
            DB::table('pedido_status_eventos')->insert(['pedido_id' => $pid, 'de' => null, 'para' => 'confirmado', 'autor_id' => null, 'created_at' => $t]);
            if ($st !== 'confirmado') {
                DB::table('pedido_status_eventos')->insert(['pedido_id' => $pid, 'de' => 'confirmado', 'para' => $st, 'autor_id' => 1, 'created_at' => $this->ts(11 + $pid)]);
            }
            foreach (range(0, 1 + $pid % 3) as $j) {
                // Faixas são exclusivas do segmento: só o user13 (membro) as pede; os demais, itens abertos.
                $lista = $uid === 13 ? $todos : $abertos;
                $prod = $lista[($pid * 3 + $j * 7) % count($lista)];
                $item = DB::table('pedido_produtos')->insertGetId(['title' => $this->produtos[$prod]['title'], 'quantidade' => 1 + ($pid + $j) % 5, 'categoria_id' => $this->tipo[$this->produtos[$prod]['tipo']],
                    'pedido_id' => $pid, 'original_id' => $prod, 'brinde' => 0, 'codigo' => $this->produtos[$prod]['codigo'], 'created_at' => $t, 'updated_at' => $t]);
                $this->snapshot($item, $prod, $t, $pid === 27 && $j === 0);
            }
        }
    }

    /** Aparelhos com o app (#102): tokens Expo inventados (a Expo responde DeviceNotRegistered), com e sem login. */
    private function aparelhos(): void
    {
        foreach ([[3, 'android'], [3, 'ios'], [13, 'android'], [null, 'android'], [null, 'ios']] as $i => [$uid, $plataforma]) {
            DB::table('device_tokens')->insert(['usuario_id' => $uid, 'token' => sprintf('ExponentPushToken[ficticio-%02d]', $i + 1), 'plataforma' => $plataforma,
                // Os pares aceitaram ofertas: há quem receba a campanha e quem não.
                'aceite_ofertas_em' => $i % 2 ? null : $this->ts($i),
                'created_at' => $this->ts($i), 'updated_at' => $this->ts($i)]);
        }
    }

    /**
     * Snapshot do checkout (PedidosController): foto e embalagem/preço copiados do produto para o item.
     * $mudou: no pedido 27 um item guarda uma embalagem que o produto vivo não tem ("Qtd. mudou" do repetir pedido).
     */
    private function snapshot(int $item, int $prod, string $t, bool $mudou): void
    {
        $foto = DB::table('fotos')->where('foto_id', $prod)->where('foto_type', 'App\\Models\\Produto')->first();
        DB::table('fotos')->insert(['hash' => $foto->hash, 'path' => $foto->path, 'thumb_path' => $foto->thumb_path, 'foto_id' => $item, 'foto_type' => 'App\\Models\\PedidoProduto', 'created_at' => $t, 'updated_at' => $t]);
        $q = DB::table('quantidade_produtos')->where('produto_id', $prod)->where('produto_type', 'App\\Models\\Produto')->orderBy('id')->first();
        DB::table('quantidade_produtos')->insert(['prev_price' => $q->prev_price, 'price' => $q->price, 'quantidade' => $mudou ? 10 : $q->quantidade,
            'quantidade_tipo_id' => $mudou ? 3 : $q->quantidade_tipo_id, 'produto_id' => $item, 'produto_type' => 'App\\Models\\PedidoProduto', 'created_at' => $t, 'updated_at' => $t]);
    }

    /** CPF com dígitos verificadores válidos, derivado do índice (nunca de uma pessoa real: base 900.000.xxx). */
    private function cpf(int $n): string
    {
        $d = array_map('intval', str_split(sprintf('900000%03d', $n)));
        foreach ([10, 11] as $peso) {
            $soma = 0;
            foreach ($d as $i => $x) {
                $soma += $x * ($peso - $i);
            }
            $d[] = ($r = $soma * 10 % 11) === 10 ? 0 : $r;
        }

        return implode('', $d);
    }
}
