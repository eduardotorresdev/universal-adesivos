@extends('site.institucional.layout')

@php
// Texto de apoio e chamada de cada canal (apresentação; os dados vêm de config/empresa.php).
$apresentacao = [
    'whatsapp' => ['descricao' => 'Tire dúvidas, peça orçamentos e acompanhe seus pedidos.', 'cta' => 'Chamar no WhatsApp'],
    'telefone' => ['descricao' => 'Prefere conversar? Ligue e fale direto com a nossa equipe.', 'cta' => 'Ligar agora'],
    'email' => ['descricao' => 'Para assuntos mais detalhados, envio de arquivos ou propostas.', 'cta' => 'Enviar e-mail'],
];
@endphp

@section('eyebrow', 'Atendimento')
@section('titulo', 'Como podemos ajudar?')
@section('icone', 'fa-headset')
@section('lead', 'Tire dúvidas, peça orçamentos ou acompanhe seus pedidos com a nossa equipe. Escolha o canal que preferir.')

@section('corpo')
<section class="canais" aria-label="Canais de atendimento">
    @foreach (config('empresa.canais') as $canal)
    <a href="{{ \App\Support\CanalAtendimento::href($canal) }}" @if($canal['tipo'] === 'whatsapp') target="_blank" rel="noopener" @endif class="canal canal--{{ $canal['tipo'] }}">
        <span class="canal__topo">
            <span class="canal__icone"><i class="{{ \App\Support\CanalAtendimento::icone($canal) }}"></i></span>
            @if ($canal['badge'])
            <span class="canal__badge">{{ mb_strtolower($canal['badge']) }}</span>
            @endif
        </span>
        <span class="canal__tipo">{{ $canal['label'] }}</span>
        <span class="canal__valor">{!! str_replace('@', '<wbr>@', e($canal['valor'])) !!}</span>
        <span class="canal__descricao">{{ $apresentacao[$canal['tipo']]['descricao'] }}</span>
        <span class="canal__cta">
            {{ $apresentacao[$canal['tipo']]['cta'] }} <i class="fa-solid fa-arrow-right"></i>
        </span>
    </a>
    @endforeach
</section>

<section class="atalhos" aria-labelledby="atalhos-titulo">
    <h2 id="atalhos-titulo" class="atalhos__titulo">Talvez você esteja procurando</h2>
    <div class="atalhos__lista">
        <a href="{{ route('area-do-cliente') }}" class="atalho">
            <span class="atalho__icone"><i class="fa-solid fa-box-open"></i></span>
            <span class="atalho__texto">
                <strong>Meus pedidos</strong>
                <span>Acompanhe o status das suas compras</span>
            </span>
            <i class="fa-solid fa-chevron-right atalho__seta"></i>
        </a>
        <a href="{{ route('privacidade') }}" class="atalho">
            <span class="atalho__icone"><i class="fa-solid fa-shield-halved"></i></span>
            <span class="atalho__texto">
                <strong>Política de Privacidade</strong>
                <span>Como tratamos os seus dados</span>
            </span>
            <i class="fa-solid fa-chevron-right atalho__seta"></i>
        </a>
        <a href="{{ route('termos') }}" class="atalho">
            <span class="atalho__icone"><i class="fa-solid fa-file-contract"></i></span>
            <span class="atalho__texto">
                <strong>Termos de Uso</strong>
                <span>Pedidos, trocas e devoluções</span>
            </span>
            <i class="fa-solid fa-chevron-right atalho__seta"></i>
        </a>
    </div>
</section>
@endsection
