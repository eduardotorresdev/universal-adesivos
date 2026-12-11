{{--
    Autoinscrição de testadores do novo app. O form posta em POST /api/testadores
    (resources/ts/pages/novo-app.ts); os passos (App\Support\NovoApp) já vêm
    renderizados e só aparecem depois da inscrição, sem recarregar a página.
--}}
@extends('site.institucional.layout')

@section('meta_titulo', 'Teste o novo app da Universal Adesivos')
@section('meta_descricao', 'Seja um dos primeiros a testar o novo app da Universal Adesivos no Android: catálogo completo, pedidos e novidades na palma da mão.')

@section('eyebrow', 'Novo app · acesso antecipado')
@section('titulo', 'Seja um dos primeiros a testar o novo app da Universal Adesivos')
@section('icone', 'fa-mobile-screen-button')
@section('lead', 'Inscreva-se, instale no seu Android antes do lançamento e ajude a deixar o app do jeito que você precisa.')

@section('hero')
<ul class="novo-app-beneficios">
    <li><i class="fa-solid fa-bolt"></i> Acesso antes de todo mundo</li>
    <li><i class="fa-solid fa-store"></i> Catálogo completo no celular</li>
    <li><i class="fa-solid fa-box-open"></i> Peça e acompanhe seus pedidos</li>
    <li><i class="fa-solid fa-comments"></i> Sua opinião molda o app</li>
</ul>
@endsection

@section('corpo')
<div class="novo-app">
    <section class="novo-app__card" aria-labelledby="novo-app-form-titulo">
        <form class="novo-app__form" action="{{ url('/api/testadores') }}" method="POST" novalidate data-novo-app-form>
            <h2 id="novo-app-form-titulo" class="novo-app__titulo">Garanta o seu acesso</h2>

            <p class="novo-app__destaque">
                <i class="fa-brands fa-google"></i>
                <span>
                    <strong>Use o mesmo e-mail da conta Google do seu celular Android.</strong>
                    É por essa conta que o Google libera o app para você.
                </span>
            </p>

            <x-text-input name="nome" label="Nome" placeholder="Como podemos te chamar?" :autoComplete="true" :validators="['required']" />
            <x-text-input name="email" type="email" label="E-mail da conta Google" placeholder="voce@gmail.com" :autoComplete="true" :validators="['required', 'email']" />
            <x-text-input name="whatsapp" type="tel" label="WhatsApp (opcional)" placeholder="(99) 99999-9999" classNameInput="telefone" :validators="['telefone']" />

            @if ($iosDisponivel)
            <fieldset class="novo-app__plataformas">
                <legend class="input__label">Seu celular</legend>
                <label class="novo-app__plataforma">
                    <input type="radio" name="plataforma" value="android" checked />
                    <span><i class="fa-brands fa-android"></i> Android</span>
                </label>
                <label class="novo-app__plataforma">
                    <input type="radio" name="plataforma" value="ios" />
                    <span><i class="fa-brands fa-apple"></i> iPhone</span>
                </label>
            </fieldset>
            @endif

            {{-- Honeypot: invisível para pessoas; robô que preencher recebe um 201 falso. --}}
            <div class="novo-app__hp" aria-hidden="true">
                <label for="website">Deixe este campo em branco</label>
                <input type="text" name="website" id="website" tabindex="-1" autocomplete="off" />
            </div>

            <div class="form__field novo-app__consentimento">
                <label class="novo-app__check">
                    <input type="checkbox" name="consentimento" value="1" data-pristine-required data-pristine-required-message="Aceite para participar do teste." />
                    <span>
                        Concordo com o uso do meu nome, e-mail e WhatsApp para participar do teste do app e receber as
                        instruções, conforme a <a href="{{ route('privacidade') }}" target="_blank" rel="noopener">Política de Privacidade</a>.
                    </span>
                </label>
            </div>

            <p class="novo-app__erro" role="alert" hidden data-novo-app-erro></p>

            <x-button type="submit" className="novo-app__enviar">
                Quero testar o app <i class="fa-solid fa-arrow-right"></i>
            </x-button>

            @unless ($iosDisponivel)
            <p class="novo-app__nota"><i class="fa-brands fa-apple"></i> Usa iPhone? A versão para iOS chega em breve.</p>
            @endunless
        </form>

        <div class="novo-app__sucesso" tabindex="-1" hidden data-novo-app-sucesso>
            <p class="novo-app__ok"><i class="fa-solid fa-circle-check"></i> Inscrição confirmada</p>
            <h2 class="novo-app__titulo">Agora é com você, no celular</h2>

            @foreach (['android' => $passos, 'ios' => $passosIos] as $plataforma => $lista)
            @if (count($lista))
            <ol class="passos" data-plataforma="{{ $plataforma }}" @if($plataforma !== 'android') hidden @endif>
                @foreach ($lista as $passo)
                <li class="passo">
                    <span class="passo__numero" aria-hidden="true">{{ $passo['ordem'] }}</span>
                    <div class="passo__corpo">
                        <h3 class="passo__titulo">{{ $passo['titulo'] }}</h3>
                        <p class="passo__descricao">{{ $passo['descricao'] }}</p>
                        @if ($passo['url'])
                        <a href="{{ $passo['url'] }}" target="_blank" rel="noopener" class="button button--primary passo__acao" data-passo="{{ $passo['chave'] }}">
                            {{ $passo['acao'] }} <i class="fa-solid fa-arrow-up-right-from-square"></i>
                        </a>
                        @else
                        <span class="passo__indisponivel">Link disponível em breve</span>
                        @endif
                    </div>
                </li>
                @endforeach
            </ol>
            @endif
            @endforeach

            <p class="novo-app__aviso">
                <i class="fa-solid fa-clock"></i>
                <span>O acesso de testador pode levar alguns minutos para valer. Se a Play Store ainda não mostrar o app, espere um pouco e tente de novo. Também enviamos estes links para o seu e-mail.</span>
            </p>
        </div>
    </section>

    <aside class="novo-app__como" aria-labelledby="novo-app-como-titulo">
        <h2 id="novo-app-como-titulo" class="novo-app__subtitulo">Como funciona</h2>
        <ol class="como">
            <li><strong>Inscreva-se</strong> com o e-mail da conta Google do seu Android.</li>
            <li><strong>Entre no grupo de testadores</strong> com um clique em "Participar do grupo".</li>
            <li><strong>Ative o acesso de testador</strong> no Google Play.</li>
            <li><strong>Baixe o app</strong> pela Play Store, como qualquer outro.</li>
        </ol>
        <p class="novo-app__rodape">
            Dúvidas? <a href="{{ route('atendimento') }}">Fale com o nosso atendimento</a>.
        </p>
    </aside>
</div>
@endsection
