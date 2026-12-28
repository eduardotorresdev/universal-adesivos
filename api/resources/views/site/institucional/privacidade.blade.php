{{-- Texto conferido contra os dados que o sistema trata de fato (models Usuario
     — Cliente e Contato —, UsuarioDado, UsuarioEndereco, UsuarioContaSocial, Pedido,
     CupomUso, Carrinho, Favorito, Preferencia, Consentimento, DeviceToken, CampanhaEnvio,
     Testador, Segmento e os eventos de recomendação/brinde; app: SecureStore, AsyncStorage,
     expo-notifications, login com Google/Apple; terceiros: ViaCEP, Expo/FCM/APNs, Sentry,
     SMTP). Campanhas saem só por notificação no app (WhatsApp não é enviado pelo sistema)
     e viram registro de Consentimento o
     opt-in de WhatsApp e o interruptor de ofertas por notificação (device_tokens.aceite_ofertas_em). A exclusão pelo app, pelo
     site e a feita pelo admin no CMS seguem a mesma rotina App\Actions\ExcluirConta.
     Ao mudar qualquer coleta, revise este texto e a `vigencia_privacidade` em
     config/empresa.php. --}}
@extends('site.institucional.layout')

@section('titulo', 'Política de Privacidade')
@section('eyebrow', 'Institucional')
@section('icone', 'fa-shield-halved')
@section('lead', 'Como coletamos, usamos e protegemos seus dados pessoais, em linguagem direta e de acordo com a LGPD.')
@section('vigencia', \Illuminate\Support\Carbon::parse($empresa['vigencia_privacidade'])->format('d/m/Y'))

@section('texto')
<p>
    Esta Política de Privacidade explica como a {{ $empresa['nome_fantasia'] }} coleta, usa, compartilha e
    protege os dados pessoais de quem usa o site e o aplicativo {{ $empresa['nome_fantasia'] }}
    (juntos, a "Loja"), em conformidade com a Lei Geral de Proteção de Dados Pessoais
    (Lei nº 13.709/2018, "LGPD") e com o Marco Civil da Internet (Lei nº 12.965/2014).
</p>

<h2 id="controlador">1. Quem é o controlador dos seus dados</h2>
<ul>
    <li><strong>Controlador:</strong> {{ $empresa['razao_social'] }}, inscrita no CNPJ sob o nº {{ $empresa['cnpj'] }}.</li>
    <li><strong>Endereço:</strong> {{ $empresa['endereco'] }}.</li>
    <li><strong>Encarregado pelo tratamento de dados (DPO):</strong> {{ $empresa['dpo_nome'] }}, e-mail {{ $empresa['dpo_email'] }}. É o canal para qualquer assunto sobre seus dados pessoais, inclusive pedidos de acesso, correção e exclusão.</li>
</ul>

<h2 id="dados">2. Quais dados coletamos</h2>
<p>Não coletamos dados pessoais sensíveis (como origem racial, religião, saúde ou biometria), nem dados de cartão de pagamento, localização, contatos ou fotos do seu aparelho.</p>

<h3>2.1. Dados que você nos informa</h3>
<ul>
    <li><strong>Cadastro:</strong> nome ou razão social, nome da loja, CPF ou CNPJ, e-mail, senha (armazenada apenas de forma criptografada, com hash irreversível), telefone, WhatsApp e cidade. Você se cadastra pelo site ou pelo aplicativo (no aplicativo, também com Google ou Apple, no lugar da senha) e a loja analisa o cadastro e o aprova ou recusa; guardamos o resultado e, se houver, o motivo da recusa, e avisamos você por e-mail. Nossa equipe também pode criar a conta com as informações que você nos passar. Você pode atualizar a maior parte desses dados depois; para os demais, fale com o atendimento.</li>
    <li><strong>Dados de identificação e faturamento:</strong> tipo de pessoa (física ou jurídica), CPF ou CNPJ, RG ou inscrição estadual e nome da pessoa de contato.</li>
    <li><strong>Endereço:</strong> CEP, logradouro, bairro, número, complemento e cidade.</li>
    <li><strong>Pedidos:</strong> produtos, embalagens e quantidades, observações, nome e telefone informados no pedido, cupom utilizado e histórico de status.</li>
    <li><strong>Pedidos sem conta:</strong> se você fizer um pedido sem estar logado, guardamos o nome e o telefone informados em um registro de contato, para vincular seus pedidos entre si e falar com você sobre eles. Esse registro não dá acesso à Loja.</li>
    <li><strong>Autorização de contato:</strong> se você marcar que aceita receber mensagens pelo WhatsApp, registramos essa escolha.</li>
    <li><strong>Preferências no primeiro acesso ao aplicativo:</strong> os tipos de produto que você marcar como interesse e a resposta sobre receber mensagens pelo WhatsApp, ligados ao identificador do aparelho e, se você estiver logado, também à sua conta.</li>
    <li><strong>Programa de testes do aplicativo:</strong> se você se inscrever para testar o novo aplicativo antes do lançamento, guardamos nome, e-mail (o da conta Google ou Apple usada no celular), WhatsApp (opcional), a plataforma do celular, a data do seu aceite e de onde veio a inscrição. Para liberar o teste, você entra por conta própria em um grupo do Google usado como lista de testadores.</li>
</ul>

<h3>2.2. Dados gerados pelo uso da Loja</h3>
<ul>
    <li><strong>Carrinho e favoritos:</strong> os produtos que você adiciona ao carrinho ou marca como favoritos.</li>
    <li><strong>Registro de consentimentos:</strong> quando você aceitou ou recusou receber mensagens pelo WhatsApp ou ofertas por notificação e em que ponto da Loja fez a escolha. Guardamos o histórico para comprovar sua escolha, como exige a LGPD.</li>
    <li><strong>Notificações no aplicativo:</strong> o identificador (token) de notificação do seu aparelho e a plataforma (Android ou iOS), gerados apenas se você permitir notificações, e o registro das notificações de campanha enviadas a ele. Se você ligar “Ofertas por notificação”, guardamos também esse aceite e a data.</li>
    <li><strong>Identificador do aparelho no aplicativo:</strong> um código aleatório criado pelo próprio aplicativo na instalação. Não é o identificador de publicidade do aparelho e não é usado para rastrear você em outros apps ou sites.</li>
    <li><strong>Interações com ofertas:</strong> exibições de recomendações de produtos e brindes, e as compras e os brindes resgatados a partir deles, ligados à sua conta ou ao identificador do aparelho, usados para medir o que é relevante para você.</li>
    <li><strong>Segmento de cliente:</strong> nossa equipe pode classificar sua conta em segmentos comerciais (por exemplo, por ramo de atividade), o que define quais produtos e condições aparecem para você.</li>
    <li><strong>Dados técnicos e de acesso:</strong> endereço IP, data e hora de acesso, navegador ou aparelho e registros de erro, gerados automaticamente quando você usa o site ou o aplicativo.</li>
</ul>

<h3>2.3. Dados recebidos de terceiros</h3>
<ul>
    <li><strong>Login com Google ou Apple, no aplicativo (com Apple, só no iPhone e no iPad):</strong> se você escolher entrar ou se cadastrar com essas contas, recebemos o identificador da sua conta nesses serviços, o e-mail associado e, quando o serviço informa, seu nome (para preencher o cadastro). Usamos esses dados para criar a sua conta ou vinculá-la à que já existe. No caso da Apple, guardamos também, de forma criptografada, uma credencial que serve para revogar o acesso quando você exclui a conta. Não recebemos sua senha.</li>
    <li><strong>Consulta de CEP:</strong> ao informar o CEP, buscamos o endereço correspondente no serviço público ViaCEP. Enviamos apenas o CEP.</li>
</ul>

<h2 id="finalidades">3. Para que usamos seus dados e com qual base legal</h2>
<ul>
    <li><strong>Analisar seu cadastro, criar e manter sua conta, receber e atender seus pedidos, combinar pagamento e entrega e enviar avisos sobre a conta (análise do cadastro, ativação, recuperação de senha) e falar com você sobre seus pedidos:</strong> execução de contrato e de procedimentos preliminares a ele (art. 7º, V, da LGPD).</li>
    <li><strong>Emitir documentos fiscais e cumprir obrigações contábeis e tributárias (inclusive guardar CPF ou CNPJ e dados dos pedidos):</strong> cumprimento de obrigação legal ou regulatória (art. 7º, II).</li>
    <li><strong>Guardar registros de acesso ao site e ao aplicativo:</strong> cumprimento de obrigação legal (art. 15 do Marco Civil da Internet).</li>
    <li><strong>Atendimento, prevenção a fraudes, segurança da conta e correção de erros:</strong> legítimo interesse (art. 7º, IX) e exercício regular de direitos (art. 7º, VI).</li>
    <li><strong>Inscrever você no teste do novo aplicativo e enviar as instruções de acesso:</strong> consentimento (art. 7º, I), dado ao se inscrever. Você pode pedir a exclusão da inscrição a qualquer momento pelos canais desta política.</li>
    <li><strong>Enviar ofertas, cupons e novidades por WhatsApp ou por notificações no aplicativo:</strong> consentimento (art. 7º, I). Só enviamos se você autorizar (no caso das notificações, ligando “Ofertas por notificação” em “Minha conta” no aplicativo, desligado por padrão), e você pode retirar a autorização a qualquer momento, sem custo e sem prejuízo dos seus pedidos.</li>
    <li><strong>Personalizar a vitrine e as recomendações, definir segmentos de cliente e medir resultados de ofertas:</strong> legítimo interesse (art. 7º, IX, e art. 10), usando apenas dados que você esperaria que usássemos (compras, favoritos, carrinho e interações na Loja). Você pode se opor a esse uso.</li>
</ul>

<h2 id="compartilhamento">4. Com quem compartilhamos</h2>
<p>Não vendemos seus dados pessoais. Compartilhamos apenas o necessário com:</p>
<ul>
    <li><strong>HostGator Brasil</strong>, empresa de hospedagem onde o site, o aplicativo e o banco de dados funcionam, com servidores no Brasil. Ela também fornece o serviço de e-mail usado pela Loja.</li>
    <li><strong>Expo, Google (Firebase Cloud Messaging) e Apple (Apple Push Notification service)</strong>, para entregar notificações ao aplicativo. Eles recebem o token do aparelho e o conteúdo da notificação.</li>
    <li><strong>Google Fonts</strong>, de onde o site carrega a fonte das páginas; o Google recebe o endereço IP do seu navegador.</li>
    <li><strong>Sentry</strong>, serviço de monitoramento de erros, que pode receber dados técnicos quando uma falha acontece.</li>
    <li><strong>Google e Apple</strong>, quando você escolhe entrar ou se cadastrar com essas contas, e como lojas de onde você baixa o aplicativo, conforme as políticas delas.</li>
    <li><strong>Meta (WhatsApp)</strong>, quando conversamos com você ou enviamos mensagens pelo WhatsApp.</li>
    <li><strong>Correios ou transportadora</strong>, somente quando a entrega combinada com você for feita por eles, com o nome, telefone e endereço necessários para entregar o pedido.</li>
    <li><strong>Autoridades públicas</strong>, quando houver obrigação legal ou ordem judicial.</li>
</ul>
<p>
    Esses fornecedores tratam os dados em nosso nome e segundo nossas instruções (operadores),
    ou conforme suas próprias políticas de privacidade quando você usa diretamente os serviços deles,
    como o WhatsApp e as contas Google e Apple.
</p>

<h2 id="transferencia">5. Transferência internacional</h2>
<p>
    Alguns desses fornecedores (como Expo, Google, Apple, Meta e Sentry) armazenam ou processam dados
    fora do Brasil, principalmente nos Estados Unidos. Nesses casos, a transferência segue as hipóteses
    do art. 33 da LGPD, como cláusulas contratuais que garantem proteção equivalente à brasileira ou
    a necessidade de executar o serviço que você contratou.
</p>

<h2 id="retencao">6. Por quanto tempo guardamos</h2>
<ul>
    <li>Os dados da conta ficam guardados enquanto ela estiver ativa.</li>
    <li>Pedidos e dados fiscais ficam guardados pelo prazo exigido pela legislação fiscal, tributária e de defesa do consumidor (em regra, 5 anos).</li>
    <li>Registros de acesso (IP, data e hora) ficam guardados por 6 meses, como exige o Marco Civil da Internet, ou por mais tempo se uma autoridade pedir.</li>
    <li>O histórico de consentimentos fica guardado enquanto for necessário para comprovar sua escolha.</li>
    <li>Tokens de notificação ficam guardados enquanto forem válidos para o seu aparelho. Se você desativar as notificações ou desinstalar o aplicativo, o token deixa de funcionar.</li>
    <li>Quando você exclui a conta, seus dados pessoais são excluídos ou anonimizados. Mantemos apenas o que a lei nos obriga a guardar (como pedidos e dados fiscais), e somente pelo prazo exigido.</li>
</ul>

<h2 id="direitos">7. Seus direitos</h2>
<p>Pelo art. 18 da LGPD, você pode, a qualquer momento e de graça:</p>
<ul>
    <li>confirmar se tratamos seus dados e acessá-los;</li>
    <li>corrigir dados incompletos, inexatos ou desatualizados (você mesmo pode fazer isso em "Meus dados", no site, ou em "Minha conta", no aplicativo);</li>
    <li>pedir a anonimização, o bloqueio ou a eliminação de dados desnecessários, excessivos ou tratados em desconformidade com a lei;</li>
    <li>pedir a portabilidade dos seus dados;</li>
    <li>pedir a eliminação dos dados tratados com base no seu consentimento;</li>
    <li>saber com quem compartilhamos seus dados;</li>
    <li>ser informado sobre a possibilidade de não consentir e sobre as consequências disso;</li>
    <li>revogar o consentimento;</li>
    <li>se opor a tratamentos feitos com base em legítimo interesse.</li>
</ul>
<p>
    Para exercer esses direitos, fale com o encarregado pelo e-mail {{ $empresa['dpo_email'] }}
    ou pelos nossos <a href="{{ route('atendimento') }}">canais de atendimento</a>. Podemos pedir
    informações para confirmar que o pedido é seu. Respondemos em até 15 dias. Para deixar de
    receber notificações no aplicativo, você também pode desligar só as ofertas em “Minha conta” ou desativar todas as notificações nas configurações do aparelho.
    Você também pode reclamar à Autoridade Nacional de Proteção de Dados (ANPD).
</p>

<h2 id="excluir-conta">8. Exclusão da conta</h2>
<p>
    Você pode excluir sua conta e os dados associados a qualquer momento, sem precisar justificar.
    No aplicativo, acesse "Minha conta" e toque em "Excluir conta".
    No site, acesse "Meus dados" e use "Excluir conta" no fim da página; o passo a passo está em
    <a href="{{ route('exclusao-de-conta') }}">Exclusão de conta</a>.
    Você também pode enviar o pedido ao encarregado pelo e-mail {{ $empresa['dpo_email'] }}, a partir
    do e-mail cadastrado na conta, ou pelos nossos <a href="{{ route('atendimento') }}">canais de atendimento</a>.
    Ao excluir a conta, seus dados de cadastro, endereço, carrinho, favoritos, preferências do primeiro acesso,
    logins com Google ou Apple e tokens de notificação são apagados, seu nome e e-mail são anonimizados, todas as sessões são
    encerradas e você perde o acesso à Loja. Enviamos uma confirmação para o e-mail cadastrado. Os pedidos
    já feitos são mantidos sem o seu nome, telefone e observações, apenas pelo prazo legal descrito na seção anterior,
    e o histórico de consentimentos é mantido para comprovar suas escolhas, como exige a LGPD.
</p>

<h2 id="cookies">9. Cookies e armazenamento local</h2>
<p>
    O site usa cookies essenciais para manter sua sessão (login) e proteger formulários contra
    fraudes, e guarda o conteúdo do carrinho no armazenamento local do navegador. O aplicativo guarda
    no aparelho os dados de sessão (de forma criptografada), seu perfil, o carrinho, os favoritos, o
    cupom aplicado, as respostas do primeiro acesso, as buscas recentes e o identificador do aparelho. As buscas recentes ficam só no
    aparelho. Não usamos cookies de publicidade nem de análise de terceiros.
</p>

<h2 id="seguranca">10. Segurança e incidentes</h2>
<p>
    Adotamos medidas técnicas e administrativas para proteger seus dados, como conexão criptografada
    (HTTPS), senhas armazenadas com hash, sessão do aplicativo guardada de forma criptografada no aparelho
    e acesso restrito aos sistemas, apenas por pessoas autorizadas. Nenhum sistema é totalmente seguro.
    Se houver um incidente de segurança que possa causar risco ou dano relevante, avisaremos você e a ANPD
    nos prazos da regulamentação, informando o que aconteceu e o que fizemos a respeito.
</p>

<h2 id="menores">11. Crianças e adolescentes</h2>
<p>
    A Loja é destinada a maiores de 18 anos e a empresas. Não coletamos intencionalmente dados de
    menores de idade. Se identificarmos que coletamos dados de uma criança ou adolescente, vamos
    eliminá-los.
</p>

<h2 id="alteracoes">12. Alterações desta política</h2>
<p>
    Podemos atualizar esta política. A data de vigência no topo da página sempre indica a versão
    atual. Se a mudança for relevante, avisaremos pelo site, pelo aplicativo ou por e-mail e, quando
    o tratamento depender do seu consentimento, pediremos uma nova autorização.
</p>
@endsection
