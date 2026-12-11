<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\BannerRequest;
use App\Models\Banner;
use App\Models\Foto;
use Illuminate\Database\Eloquent\Model;

class BannersController extends ApiController
{
    public $name = 'banners';

    public $label = 'Banners';

    public $permissions = [
        'create',
        'edit',
        'delete',
        'list',
        'view',
    ];

    public function __construct()
    {
        $this->model = new Banner();
        $this->relations = ['Foto', 'Status'];
        $this->searchableColumns = ['titulo'];
    }

    protected function beforeShow(Model $model)
    {
        $model->Foto;

        return $model;
    }

    public function store(BannerRequest $request)
    {
        $dados = $request->validated();

        $banner = Banner::create([
            'status_id' => $dados['status_id'],
            'link' => $dados['link'],
        ]);

        $foto = Foto::find($dados['foto_id']);

        $banner->foto()->save($foto);

        return response()->json(['message' => 'Banner criado com sucesso']);
    }

    public function update($id, BannerRequest $request)
    {
        $dados = $request->validated();

        $banner = Banner::find($id);

        abort_if(! $banner, 404);

        $banner->update([
            'status_id' => $dados['status_id'],
            'link' => $dados['link'],
        ]);

        $foto = Foto::find($dados['foto_id']);

        $banner->foto()->save($foto);

        return response()->json(['message' => 'Banner atualizado com sucesso']);
    }
}
