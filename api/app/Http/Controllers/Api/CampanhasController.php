<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\CampanhaRequest;
use App\Models\Campanha;

class CampanhasController extends ApiController
{
    public $name = 'campanhas';

    public $label = 'Campanhas';

    public $permissions = [
        'create',
        'edit',
        'delete',
        'list',
        'view',
    ];

    public function __construct()
    {
        $this->model = new Campanha();
        $this->searchableColumns = ['titulo'];
        $this->relations = ['cupom'];
    }

    public function index()
    {
        return response()->json(Campanha::orderByDesc('id')->with($this->relations)->get());
    }

    /**
     * Show com o cupom carregado — o `show` base devolve o modelo cru, e o form
     * de edição precisa do cupom resolvido para exibir o vínculo ao abrir a campanha.
     */
    public function show($id)
    {
        $campanha = Campanha::with($this->relations)->find($id);

        abort_if(! $campanha, 404);

        return response()->json($campanha);
    }

    public function store(CampanhaRequest $request)
    {
        // Rascunho apenas (#131): status nasce fixo. Envio/dry-run é #136.
        Campanha::create(array_merge($request->validated(), ['status' => 'rascunho']));

        return response()->json(['message' => 'Campanha criada com sucesso']);
    }

    public function update($id, CampanhaRequest $request)
    {
        $campanha = Campanha::find($id);

        abort_if(! $campanha, 404);

        $campanha->update($request->validated());

        return response()->json(['message' => 'Campanha atualizada com sucesso']);
    }
}
