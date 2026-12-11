<?php

namespace App\Services\Cupom;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sinaliza cupom inválido (não encontrado, inativo, expirado, abaixo do mínimo,
 * limite atingido, ou exige login). Renderiza o próprio 422 (Handler chama
 * render() automaticamente) — cada chamador de CupomResolver::resolve() não
 * precisa de try/catch só para formatar a resposta.
 */
class CupomInvalidoException extends Exception
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
        ], 422);
    }
}
