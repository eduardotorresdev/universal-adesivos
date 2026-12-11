<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TestadorRequest;
use App\Mail\TestadorInscrito;
use App\Models\Testador;
use App\Support\NovoApp;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Autoinscrição de testadores do novo app (/novo-app). O POST é público: grava o
 * lead (upsert pelo e-mail), manda os links por e-mail e devolve os passos para a
 * página exibir na hora. O GET é do CMS (grupo `admin`).
 */
class TestadoresController extends Controller
{
    private const ATRIBUICAO = ['origem', 'utm_source', 'utm_medium', 'utm_campaign'];

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $busca = trim((string) $request->query('search', ''));

        $testadores = Testador::query()
            ->when($busca !== '', fn ($query) => $query->where(function ($query) use ($busca) {
                $query->where('nome', 'like', "%{$busca}%")->orWhere('email', 'like', "%{$busca}%");
            }))
            ->when($request->query('plataforma'), fn ($query, $plataforma) => $query->where('plataforma', $plataforma))
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json($testadores);
    }

    public function store(TestadorRequest $request): JsonResponse
    {
        $plataforma = $request->input('plataforma') === 'ios' && NovoApp::iosDisponivel() ? 'ios' : 'android';

        // Honeypot preenchido: robô. Resposta idêntica à de sucesso, sem gravar nada.
        if ($request->honeypotPreenchido()) {
            return $this->resposta($plataforma, 201);
        }

        $dados = $request->validated();

        try {
            $novo = $this->gravar($dados);
        } catch (QueryException $e) {
            // Dois POSTs concorrentes do mesmo e-mail novo: o segundo INSERT bate na
            // UNIQUE. Reconverge atualizando a linha vencedora.
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }

            $this->gravar($dados);
            $novo = false;
        }

        $this->enviarEmail($dados['email'], $dados['nome'], $dados['plataforma']);

        return $this->resposta($dados['plataforma'], $novo ? 201 : 200);
    }

    /** Upsert pelo e-mail. A atribuição (origem/utm) é a da primeira inscrição. */
    private function gravar(array $dados): bool
    {
        $testador = Testador::firstOrNew(['email' => $dados['email']]);

        $testador->fill([
            'nome' => $dados['nome'],
            'plataforma' => $dados['plataforma'],
            'consentimento_em' => now(),
        ]);

        if (filled($dados['whatsapp'] ?? null)) {
            $testador->whatsapp = $dados['whatsapp'];
        }

        foreach (self::ATRIBUICAO as $campo) {
            if (blank($testador->{$campo}) && filled($dados[$campo] ?? null)) {
                $testador->{$campo} = $dados[$campo];
            }
        }

        $novo = ! $testador->exists;
        $testador->save();

        return $novo;
    }

    /**
     * Falha no envio não desfaz a inscrição: os passos já voltam na resposta. O log
     * leva só a classe da exceção (a mensagem do Mailer costuma citar o destinatário).
     */
    private function enviarEmail(string $email, string $nome, string $plataforma): void
    {
        try {
            Mail::to($email)->send(new TestadorInscrito($nome, $plataforma));
        } catch (Throwable $e) {
            Log::error('Testadores: falha ao enviar o e-mail com os links do novo app', [
                'erro' => get_class($e),
            ]);
        }
    }

    private function resposta(string $plataforma, int $status): JsonResponse
    {
        return response()->json([
            'message' => 'Inscrição confirmada! Siga os passos para instalar o app.',
            'data' => [
                'plataforma' => $plataforma,
                'passos' => NovoApp::passos($plataforma),
                'links' => NovoApp::links(),
            ],
        ], $status);
    }
}
