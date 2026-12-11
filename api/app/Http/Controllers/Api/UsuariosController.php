<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\UsuarioRequest;
use App\Mail\AtivacaoConta;
use App\Models\Usuario;
use App\Models\UsuarioToken;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class UsuariosController extends ApiController
{
    public $name = 'usuarios';

    public $label = 'Usuários';

    public $permissions = [
        'create',
        'edit',
        'delete',
        'list',
        'view',
    ];

    const TOKEN_TTL = 3; // horas

    public function __construct()
    {
        $this->model = new Usuario();
        $this->relations = ['Status'];
        $this->where = ['tipo_id', 1];
        $this->searchableColumns = ['nome'];
    }

    protected function beforeShow(Model $model)
    {
        $model->where('tipo_id', 1);
        $model->cargo_id = $model->roles[0]->id;

        return $model;
    }

    public function index()
    {
        $usuarios = Usuario::where('tipo_id', 2)->get();

        return response()->json($usuarios);
    }

    public function store(UsuarioRequest $request)
    {
        $dados = $request->validated();

        // Registros + e-mail de ativação numa transação: sem o e-mail o usuário fica sem
        // senha e sem como ativar (não há reenvio), e o e-mail duplicado impede recriar.
        // SMTP falhou → nada é gravado e o admin tenta de novo.
        try {
            DB::transaction(function () use ($dados) {
                $usuario = Usuario::create([
                    'tipo_id' => 1,
                    'status_id' => $dados['status_id'],
                    'nome' => $dados['nome'],
                    'email' => $dados['email'],
                    'senha' => null,
                ]);

                $role = Role::find($dados['cargo_id']);

                $usuario->assignRole($role);

                $token = UsuarioToken::create([
                    'status_id' => 1,
                    'tipo' => 'activation',
                    'token' => md5(Hash::make($dados['email'].date('hmYHis'))),
                    'data_validade' => Carbon::now()->addHours(self::TOKEN_TTL),
                    'usuario_id' => $usuario->id,
                ]);

                Mail::to($usuario)->send(new AtivacaoConta($token->token, 'admin'));
            });
        } catch (TransportExceptionInterface $e) {
            report($e);

            return response()->json([
                'message' => 'Não foi possível enviar o e-mail de ativação, então o usuário não foi cadastrado. Tente novamente.',
            ], 503);
        }

        return response()->json([
            'message' => 'Usuário cadastrado com sucesso! Um e-mail para cadastro da senha e ativação da conta foi enviado para o usuário. Essa operação terá uma validade de '.self::TOKEN_TTL.' horas.',
        ]);
    }

    public function update($id, UsuarioRequest $request)
    {
        $dados = $request->validated();
        $usuario = Usuario::find($id);

        abort_if(! $usuario, 404);

        $usuario->update([
            'status_id' => $dados['status_id'] ?? $usuario->status_id,
            'nome' => $dados['nome'],
            'email' => $dados['email'],
        ]);

        if (isset($dados['cargo_id'])) {
            $role = Role::find($dados['cargo_id']);

            $usuario->assignRole($role);
        }

        $response = [
            'message' => 'Usuário atualizado com sucesso',
        ];

        if (! isset($dados['status_id'])) {
            $response['user'] = [
                'id' => $usuario->id,
                'name' => $usuario->nome,
                'email' => $usuario->email,
            ];
        }

        return response()->json($response);
    }
}
