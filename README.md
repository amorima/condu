# CONDU

Plugin WordPress para administrar condomínios. A empresa gestora trata dos prédios numa área privada do site. Os condóminos usam a mesma área para pagar quotas, reportar avarias e ver os documentos do prédio.

É o protótipo do trabalho de grupo da UC Negócio Eletrónico e Cibersegurança, na licenciatura em Tecnologias e Desenvolvimento Web da FMAD (grupo `wp-group01`). Não está pronto para produção: há simplificações assumidas, assinaladas ao longo deste documento.

Autores: António Amorim, Gabriel Paiva e Manuel Teixeira.

- Versão 0.13.0 ([registo de alterações](CHANGELOG.md)), licença GPL-2.0-or-later
- WordPress 6.4 ou mais recente, PHP 8.0 ou mais recente
- Sem Composer, sem npm e sem passo de compilação. O CSS e o JS são servidos tal como estão.

## Índice

1. [Quem usa o quê](#quem-usa-o-quê)
2. [Instalação](#instalação)
3. [Fluxos](#fluxos)
4. [Pagamentos de teste com o Stripe](#pagamentos-de-teste-com-o-stripe)
5. [Organização do código](#organização-do-código)
6. [Versões](#versões)
7. [Limitações conhecidas](#limitações-conhecidas)

## Quem usa o quê

| Perfil | Quem é | Onde trabalha |
|---|---|---|
| Plataforma | Administrador do WordPress | Painel da plataforma na área CONDU e wp-admin (CONDU › Definições, Empresas e Faturação). Gere empresas, subscrições e faturação; não entra nos condomínios |
| Empresa gestora | Quem administra os prédios: o titular da conta e os funcionários que junta à equipa | Área CONDU, no frontend |
| Condómino | Proprietário de uma fração | Área CONDU, no frontend |

De qualquer página do CONDU volta-se à página inicial do site. Nas páginas públicas, pela ligação «Voltar ao site» (à direita da barra superior, com o ícone da casa) ou pelo logótipo. Depois de entrar, por «Ir para o site», no menu do utilizador.

O modelo de negócio é simples. A empresa paga à plataforma uma subscrição mensal, calculada pelo número de frações, e uma comissão de 0,5 % sobre as quotas pagas online. O dinheiro das quotas vai diretamente para a conta Stripe de cada condomínio e não passa pela plataforma.

## Instalação

1. Descarregar o `condu.zip` da [página de versões](https://github.com/amorima/condu/releases/latest) e carregá-lo em Plugins › Adicionar novo › Carregar plugin. Depois, ativar o plugin. Em alternativa, copiar a pasta para `wp-content/plugins/condu`.
2. A ativação cria:
   - as tabelas `{prefixo}condu_*`;
   - os papéis "Gestor de condomínios" e "Condómino";
   - a pasta privada `uploads/condu-private/`;
   - três páginas: "Área CONDU" (`[condu_area]`), "Registo de empresa" (`[condu_registo]`) e "Simulador de custos" (`[condu_simulador]`).
3. Em CONDU › Definições, rever os preços e, se for para testar pagamentos, pôr as chaves de teste do Stripe.
4. Para a entrada com o Google, preencher o Client ID em CONDU › Definições › Entrada (ver «Entrada, Google e verificação em dois passos»). Sem ele, os botões do Google não aparecem.
5. Para a verificação em dois passos, ligá-la no Wordfence e aceitar os papéis do CONDU (ver a mesma secção).

Para atualizar, carrega-se o `condu.zip` da versão nova da mesma forma. O WordPress mostra a versão instalada e a carregada e oferece «Substituir a atual pelo carregado»; o plugin fica ativo e os dados mantêm-se. Isto só acontece porque dentro do `condu.zip` a pasta se chama `condu`.

- Não serve o «Code › Download ZIP» nem os ficheiros «Source code» do GitHub: trazem as pastas `condu-main` ou `condu-X.Y.Z`, e o WordPress instala-os como um plugin novo, ao lado do anterior.
- Se já houver duas cópias, o wp-admin mostra um aviso a dizer qual está a funcionar. Em Plugins, desativar e apagar a cópia antiga (se for a que está a funcionar, desativá-la primeiro e ativar a nova). Apagar uma cópia não apaga os dados.

Para desinstalar sem perder dados, basta apagar o plugin: as tabelas ficam. Só são apagadas se o `wp-config.php` tiver `define( 'CONDU_REMOVER_DADOS', true );`.

## Fluxos

Cada regra de negócio tem um código, de RN01 a RN23, que aparece também nos comentários do código. Para encontrar onde uma regra é aplicada:

```
grep -rn "RN14" includes templates
```

### 1. A empresa adere e experimenta

```mermaid
stateDiagram-v2
    [*] --> experiencia: registo e confirmação do email (RN01)
    experiencia --> ativa: subscreve
    experiencia --> consulta: passam 30 dias (RN02)
    consulta --> ativa: subscreve
    ativa --> cancelada: cancela (RN04)
    cancelada --> ativa: subscreve
```

1. A empresa regista-se na página "Registo de empresa", com o nome, o NIF, o responsável e o email. Não é preciso cartão nem palavra-passe nesta fase.
   - O formulário tem proteção contra registos automáticos: um envio feito em menos de 3 segundos é recusado, cada endereço de rede faz no máximo 10 registos por hora e cada email recebe no máximo 3 ligações por hora.
   - As ligações para a política de privacidade e para os termos aparecem na caixa de aceitação; a página dos termos escolhe-se em CONDU › Definições.
2. A empresa recebe um email com uma ligação válida durante 24 horas. Ao abri-la, vê os dados indicados, escolhe uma palavra-passe de pelo menos 10 caracteres e carrega em «Confirmar e criar conta». A conta só é criada nesse momento.
   - O ecrã depois do registo diz sempre o mesmo, exista ou não conta com o email. Quem já tem conta recebe um email com ligações para entrar e para recuperar a palavra-passe.
   - Se o email não chegar (o servidor da faculdade pode não enviar correio), o administrador usa CONDU › Empresas › Registos por confirmar: «Reenviar email», «Ativar sem email» ou «Apagar». Com «Ativar sem email», a empresa recebe uma ligação para definir a palavra-passe, ou pede-a em «Esqueceu-se da palavra-passe?».
   - Os registos não confirmados são apagados pela tarefa diária ao fim de 24 horas.
3. Durante 30 dias está em **experiência** e pode fazer tudo. Um alerta no topo da área mostra quantos dias faltam.
4. Se não subscrever, a tarefa diária passa a conta a **só consulta**: vê tudo, não altera nada. Isto inclui o mural, as mensagens e as notas nas ocorrências.
5. Ao subscrever (mensal ou anual), passa a **ativa**. No protótipo, este passo não cobra nada.
6. Ao cancelar, a conta volta a só consulta.

Em qualquer estado, a empresa pode exportar os seus dados em CSV dentro de um ZIP. A exportação nunca fica bloqueada (RN02, RN04).

### 2. Montar um condomínio

1. No painel, a empresa abre «Novo condomínio» e preenche:
   - nome, morada, NIF e IBAN;
   - orçamento anual;
   - fundo comum de reserva, com um mínimo de 10 % (RN11);
   - dia de vencimento e forma de repartição (permilagem ou partes iguais).
2. Acrescenta as frações à mão ou importa um CSV com uma fração por linha: `designação;permilagem;nome;email;telefone;NIF`.
   - Importar de novo o mesmo ficheiro não duplica frações. Cada linha é procurada pela designação: a permilagem é atualizada e o condómino só é associado se a fração ainda não tiver nenhum.
   - A mensagem final diz quantas linhas foram criadas, atualizadas e ignoradas, e quais.
   - Não pode haver duas frações ativas com a mesma designação.
3. Em Definições, no condomínio, pode juntar-se uma imagem (fotografia do prédio ou logótipo; JPG, PNG ou WebP, até 2 MB, recortada em quadrado). Aparece no lugar das iniciais, para a empresa e para os condóminos.
4. Cada fração pode ter um condómino. A uma fração sem condómino associa-se um no separador Frações, com «Associar condómino». Se tiver email, a empresa pode enviar-lhe um convite de acesso. O condómino define a palavra-passe numa página do CONDU e entra logo na sua área.
5. Uma fração criada por engano pode ser **desativada**, desde que não tenha quotas por pagar. Enquanto está desativada não conta para as quotas, para a permilagem nem para a subscrição, e não dá acesso ao condómino. Pode ser reativada na lista «Frações desativadas».

Quando um formulário é recusado (um NIF com 8 algarismos, por exemplo), volta preenchido com o que foi escrito, aberto e com o foco no campo errado, que fica assinalado com a mensagem por baixo. As palavras-passe e os ficheiros não são repostos.

Só a própria empresa, em experiência ou ativa, cria condomínios. O administrador da plataforma não cria nem gere condomínios (ver «Painel da plataforma»).

### 3. Regimes de serviço e canais

Cada condomínio tem um regime, que define como se fala com os condóminos.

| Regime | Como funciona | Exige |
|---|---|---|
| Tradicional | Papel e balcão para todos | Nada |
| Híbrido | Cada fração escolhe digital ou papel | Ata e responsável de prédio |
| 100 % digital | Tudo pela área CONDU e por email | Ata, responsável de prédio e consentimento de cada condómino em ata |

- A mudança de regime é decidida em assembleia, por isso pede a referência da ata (RN05).
- Os regimes digital e híbrido exigem um responsável de prédio (RN09).
- O email só é canal oficial quando o consentimento ficou registado em ata. Quem não deu consentimento recebe carta (RN06).
- Uma fração que muda de canal só muda no mês seguinte. A tarefa diária aplica a mudança no início do mês (RN07).
- Quando uma fração é vendida, o condómino anterior perde o acesso. A fração volta ao papel até o novo dono dar consentimento (RN08).

### 4. Quotas

```mermaid
flowchart LR
    A[Orçamento anual] --> B[Quota mensal por fração]
    B --> C{Vencimento}
    C -->|paga| D[Paga]
    C -->|passou a data| E[Em atraso]
    E -->|perto dos 90 dias| F[Alerta à empresa]
    E -->|paga| D
```

- **Cálculo** (RN11): a parte base é o orçamento anual a dividir por 12, repartido pela permilagem ou em partes iguais. Soma-se a parcela do fundo de reserva, que é pelo menos 10 % da base.
- **Emissão**: a tarefa diária emite as quotas do mês em todos os condomínios ativos e ignora as que já existem. A empresa também as pode emitir à mão no separador Quotas.
- **Vencimento e atraso**: a quota vence no dia escolhido para o condomínio. Depois dessa data passa a "Em atraso".
- **Alerta dos 90 dias** (RN17): quando a dívida de uma fração se aproxima dos 90 dias, a empresa recebe um aviso. O aviso tem em conta o valor do IAS definido nas definições.
- **Pagamento ao balcão**: a empresa regista pagamentos em numerário ou transferência à mão. Ficam na conta corrente da fração como qualquer outro.
  - O valor não pode passar da dívida da quota, salvo se for marcado como adiantado.
  - Os valores aceitam o formato português: «12.000» são doze mil e «1.234,50» são mil duzentos e trinta e quatro euros e cinquenta.
  - Um pagamento registado por engano anula-se no separador Quotas. A quota volta a ficar por pagar e o recibo fica marcado como anulado.
- **Recibo**: quando uma quota fica paga, online ou à mão, é emitido um recibo numerado por condomínio. Fica arquivado nos documentos da fração (Faturas e recibos), com ligação na conta corrente do condómino e na lista de quotas da empresa. As quotas pagas antes da versão 0.4.0 não têm recibo.

### 5. Pagamento online

Os pagamentos online só ficam disponíveis depois de aprovados em assembleia. A empresa ativa-os no separador Definições do condomínio e indica a ata (RN14).

```mermaid
sequenceDiagram
    participant C as Condómino
    participant W as CONDU
    participant S as Stripe
    C->>W: Pagar quota
    W->>S: Cria sessão de Checkout na conta do condomínio
    S-->>C: Página de pagamento (cartão, Multibanco, SEPA)
    C->>S: Paga
    S-->>W: Webhook, regresso ao site ou "Verificar estado"
    W->>S: Confirma o estado da sessão
    W->>W: Marca a quota como paga e regista a comissão
```

- **Meios**: cartão, referência Multibanco e débito direto SEPA.
- **Para onde vai o dinheiro** (RN12): a cobrança é feita na conta Stripe ligada do condomínio.
- **Tarifas** (RN13): a tarifa do Stripe é descontada ao condomínio e nunca somada ao valor que o condómino paga.
- **Quando a quota fica paga** (RN15): só quando o Stripe confirma.
  - O cartão confirma na hora.
  - O Multibanco confirma quando a referência é paga, até 7 dias depois.
  - O SEPA confirma cerca de 5 dias úteis depois.
  - Até lá, a quota aparece como pendente.
- **Como chega a confirmação**: há três caminhos.
  - O webhook (`?rest_route=/condu/v1/stripe`).
  - O regresso do Checkout ao site.
  - O botão "Verificar estado". A tarefa diária também verifica os pagamentos pendentes dos últimos 14 dias, para o caso de o servidor não receber webhooks.
- **Comissão** (RN16): cada pagamento online confirmado regista 0,5 % de comissão, faturada depois à empresa.

### 6. Ocorrências, orçamentos e despesas

O condómino reporta uma avaria ou um problema, com fotografias se quiser. A empresa classifica a ocorrência e acompanha-a até ao fim.

```mermaid
stateDiagram-v2
    [*] --> aberta
    aberta --> em_analise
    em_analise --> aprovada: obra corrente
    em_analise --> orcamentos
    orcamentos --> aprovada: obra corrente
    orcamentos --> assembleia: obra extraordinária ou inovação
    assembleia --> aprovada
    aprovada --> em_curso
    em_curso --> concluida
    concluida --> em_curso: reaberta
    concluida --> fechada
    aberta --> fechada
    em_analise --> fechada
    assembleia --> fechada
```

- As obras de conservação extraordinária e de inovação precisam de três orçamentos de fornecedores diferentes antes de irem a assembleia. A exceção é a dispensa pelo regulamento ou pela assembleia, que fica registada (RN19).
- A empresa escolhe um dos orçamentos.
- Cada despesa fica ligada a uma ocorrência, a um contrato ou a uma rubrica do orçamento (RN18).
- Os sinistros com a seguradora têm um circuito próprio: participado, peritagem, aceite ou recusado, indemnizado.

O condómino vê o estado das suas ocorrências e recebe um email quando o estado muda.

- **Anexos com miniatura**: nas notas, as fotografias aparecem reduzidas e os PDF mostram a primeira página; DOCX e XLSX mostram o tipo e o tamanho. Um clique abre o anexo por cima da página (ver «Pré-visualização» em Documentos), e os anexos da mesma ocorrência passam-se com as setas.
- **Anexos**: as fotografias de uma ocorrência de uma fração ficam nos documentos dessa fração. As das partes comuns só se abrem pela ficha da ocorrência, a quem a reportou e à empresa. Não aparecem no arquivo de todo o prédio.
- **Notas**: acrescentam-nas quem reportou, os condóminos da fração, o responsável de prédio e a empresa. A empresa pode escrever **notas internas**, que os condóminos não veem.

### 7. Assembleias

1. **Marcar**: a empresa marca a assembleia, presencial ou à distância. Só pode ser à distância se todos os condóminos tiverem meios para participar ou se a empresa os assegurar (RN10).
   - Não se aceitam datas passadas.
   - Com menos de 10 dias de antecedência (art. 1432.º do Código Civil), é preciso marcar uma confirmação. O mesmo aviso aparece se as convocatórias forem enviadas com menos de 10 dias de folga.
2. **Convocar**: o plugin separa os condóminos em dois grupos (RN06).
   - Quem tem consentimento em ata e canal digital recebe a convocatória por email, com uma ligação que regista a receção.
   - Os outros ficam numa lista para carta. A empresa imprime as convocatórias e as etiquetas e depois marca cada carta como entregue.
   - Cada pedido envia no máximo 40 emails, para caber no tempo do servidor. As que faltam seguem com «Enviar convocatórias em falta».
   - Um email que falha fica como «Falhou o envio» e é reenviado no pedido seguinte. À segunda falha, a convocatória passa a papel.
3. **Fechar**: a assembleia só fecha quando a empresa arquiva a ata assinada, com as declarações de voto anexas (RN21).

### 8. Documentos e declaração de encargos

- Os documentos (atas, contratos, apólices, orçamentos, recibos) ficam numa pasta privada, protegida por `.htaccess`. O download passa sempre pelo plugin, que confirma se quem pede pode ver o ficheiro (RN23).
- **Documentos de cada condómino.** Os recibos, as declarações de encargos, as fotografias das ocorrências e os documentos que a empresa arquiva para uma fração ficam ligados ao condómino dessa fração, e só ele os vê.
  - Quando a fração é vendida, o novo condómino começa sem esses documentos (vê só os gerais do prédio) e o anterior deixa de ver os seus.
  - A empresa vê todos no separador Documentos do condomínio, com o nome do condómino de cada um, e exporta-os.
  - Um documento arquivado para uma fração sem condómino fica só para a empresa, mesmo que a fração venha a ter condómino. Para o passar ao novo condómino, a empresa volta a arquivá-lo.
- **Pré-visualização.** Fotografias, PDF e recibos abrem por cima da página, sem sair dela, com «Abrir num separador», «Descarregar» e fechar (Esc, clique fora ou o botão Voltar do telemóvel). No telemóvel, onde o browser não mostra PDF dentro da página, as páginas são desenhadas pelo pdf.js, incluído no plugin. As miniaturas das fotografias são criadas no servidor na primeira vez que alguém as vê e ficam na pasta privada.
- O condómino pode pedir a declaração de encargos da sua fração (art. 1424.º-A do Código Civil), por exemplo antes de uma venda.
  - O pedido tem um prazo de 10 dias (RN20).
  - A empresa emite a declaração a partir da conta corrente.
  - A declaração fica arquivada como documento da fração.

### 9. Comunicação entre vizinhos

- **Mural**: avisos do prédio. Os avisos marcados como oficiais vão também por email a quem tem esse canal.
  - Quem publicou pode remover a sua publicação; a empresa pode remover qualquer uma. As publicações removidas deixam de aparecer, mas ficam registadas.
  - A empresa pode fixar avisos oficiais no topo.
  - Cada publicação tem comentários: aparecem os três mais recentes e «Ver os N comentários» abre a publicação com todos. O autor apaga o seu comentário a qualquer momento; a empresa remove qualquer um.
- **Mensagens**: conversas por pessoa, dentro do condomínio. A lista mostra cada conversa com a imagem de perfil, a última mensagem e as não lidas; ao abrir, as mensagens aparecem em balões e ficam lidas.
  - O condómino escreve à empresa gestora (chega ao titular), ao responsável de prédio e aos vizinhos que autorizaram a partilha de contactos. A empresa, com acesso à comunicação, escreve a todos os condóminos.
  - Quem recebe uma mensagem pode sempre responder a quem a enviou. Quem deixa de estar no condomínio fica com a conversa só de leitura.
- **Responder, editar e apagar** (mensagens, notas das ocorrências e comentários do mural):
  - «Responder» cita a mensagem original; a resposta mostra a citação com ligação ao original e o autor do original recebe «Nova resposta». Um condómino não responde a notas internas da empresa.
  - O autor altera o texto até 5 minutos depois de o enviar (fica «editada») e apaga no mesmo prazo. O texto apagado sai da base de dados e fica «Mensagem apagada» no lugar. Os comentários do mural apagam-se a qualquer momento.
  - Todas mostram a imagem de perfil de quem escreve, ou as iniciais.
  - **Selo da empresa**: quem escreve em nome da empresa gestora (titular ou funcionário) tem ao lado do nome um selo com o nome da empresa (ou «Empresa gestora», quando o nome já é o da empresa). O selo vem da equipa da empresa guardada no CONDU, e não do nome que a pessoa escolhe no perfil, por isso um vizinho não o consegue imitar.
- **Contactos**: cada condómino decide se o seu contacto fica visível aos vizinhos. Sem autorização, não aparece (RN22).
- **Reservas**: marcação de espaços comuns, como a sala do condomínio, com verificação de sobreposições.

Cada pessoa só vê o condomínio ou os condomínios onde tem fração (RN23). Se a empresa corrigir o email de um condómino, a conta antiga perde o acesso à fração.

### 10. Faturação da plataforma às empresas

A subscrição é calculada por escalões progressivos (RN03):

| Frações | Preço por fração e por mês |
|---|---|
| 1 a 500 | 0,30 € |
| 501 a 2000 | 0,20 € |
| Acima de 2000 | 0,15 € |

- Há um mínimo de 19 € por mês.
- O plano anual é faturado de uma vez e equivale a dez meses.
- A fatura de cada mês junta a subscrição e a comissão de 0,5 % sobre as quotas pagas online nesse mês (RN16).
- As faturas aparecem em CONDU › Faturação, no wp-admin, e em «Conta e subscrição», na área da empresa.

O "Simulador de custos" mostra estas contas a quem ainda está a decidir se adere.

### 11. Painel da plataforma

O administrador da plataforma gere as empresas registadas, as subscrições e a faturação. Não intervém na gestão dos condomínios: não vê condomínios, condóminos, quotas, ocorrências nem documentos, nem pelo endereço direto. Na área CONDU tem um painel próprio:

- **Empresas**: empresas por estado (experiência, ativa, só consulta, cancelada), frações ativas na plataforma e receita prevista do mês (subscrições e comissões). A lista mostra NIF, estado, fim da experiência, plano, número de condomínios, frações ativas, subscrição e comissão do mês.
- **Ficha da empresa**: dados da empresa, totais do mês, faturas e mudança de estado. Só totais, sem dados de condóminos.
- **Registos por confirmar**: reenviar o email, ativar sem email ou apagar.
- **Definições**: perfil e palavra-passe. A ligação «CONDU › Definições» leva às definições do wp-admin (preços, Stripe, tarefa diária).

As mudanças de estado e as operações sobre registos ficam no registo de auditoria. Um administrador que seja também dono de uma empresa vê a área da empresa e gere só os condomínios dela.

### 12. Equipa da empresa

O titular da conta (quem registou a empresa) junta funcionários em «Equipa», no menu da área. Indica o nome e o email: quem ainda não tem conta recebe um email para definir a palavra-passe.

- **Perfis**: Gestão completa, Só visualizar, Sinistros, Manutenção, Cobrança e Secretaria. Ao escolher um perfil, a grelha de permissões preenche-se; mudar a grelha passa o perfil a «Personalizado».
- **Áreas**: frações e condóminos, quotas e pagamentos, ocorrências e despesas, sinistros, assembleias, documentos, comunicação e «dados e definições». Cada uma fica sem acesso, só para ver ou para gerir.
- **Condomínios**: todos os da empresa ou só os escolhidos.
- **Estado**: suspender termina as sessões do funcionário e bloqueia a entrada até ser reativado. Retirar da equipa tira o acesso sem apagar a conta.

O funcionário só vê no menu, nos separadores e no painel o que pode ver, e o servidor recusa o resto. A equipa, a subscrição, os dados da empresa e a exportação são só do titular. Os condomínios novos são criados pelo titular ou por quem gere as definições de todos os condomínios.

### 13. Tutorial

Na primeira entrada na área, a empresa e o condómino veem uma visita guiada em balões pelas funções principais (condomínios, mensagens, equipa e conta, no caso da empresa; quotas, ocorrências, documentos, assembleias, mural, mensagens e reservas, no caso do condómino). Salta-se com «Saltar tutorial», no canto inferior direito, ou com Esc. Revê-se em «Ver tutorial», no cartão «Tutorial» das Definições (empresa) ou do Perfil (condómino).

### 14. Tarefa diária

O WP-Cron corre `condu_diario` todos os dias às 06:00. A tarefa:

1. aplica as mudanças de canal pedidas no mês anterior (RN07);
2. emite as quotas do mês;
3. marca as quotas em atraso e envia os alertas dos 90 dias (RN17);
4. fatura o mês anterior às empresas, passa a só consulta as empresas cuja experiência terminou (RN02) e apaga os registos de empresa por confirmar que expiraram;
5. envia os lembretes por notificação (assembleia ou reserva amanhã, prazo de uma declaração de encargos, último dia para convocar, ata por arquivar, experiência a terminar), uma só vez por dia, mesmo que a tarefa corra à mão;
6. verifica no Stripe os pagamentos pendentes dos últimos 14 dias. Fica em último lugar para um Stripe lento não atrasar o resto.

A emissão de quotas, os lembretes e os alertas dos 90 dias só correm nos condomínios de empresas em experiência ou ativas. A execução manual indica quantos condomínios foram ignorados.

O WP-Cron depende de visitas ao site. Num site com pouco tráfego, a tarefa pode atrasar-se. Para a correr à mão, há um botão em CONDU › Definições.

### 15. Perfil e definições

Cada utilizador altera só a própria conta. A empresa usa «Definições», no menu lateral ou no menu do utilizador; o condómino usa «Perfil».

- **Perfil**: nome a apresentar, nome próprio, apelido e imagem de perfil (JPG, PNG ou WebP, até 2 MB, recortada em quadrado). Sem imagem, aparecem as iniciais. O email da conta só se vê; para o mudar, fala-se com a empresa ou com o administrador da plataforma.
- **Palavra-passe**: muda-se com a palavra-passe atual. As sessões noutros dispositivos terminam.
- **Conta Google**: um cartão mostra se a conta está ligada ao Google e permite ligar ou desligar. Quem nunca escolheu uma palavra-passe define uma sem a atual, e só depois pode desligar o Google.
- **Verificação em dois passos**: um cartão ativa-a com uma app de autenticação, cria códigos de recuperação novos e desativa-a (ver a secção seguinte).
- **Dados da empresa**: nome, NIF, morada, email de contacto e telefone. Só o titular da conta os altera, e só em experiência ou com a conta ativa. Os outros membros veem-nos só para leitura. O plano, as faturas e a exportação continuam em «Conta e subscrição».

Com o email ou a palavra-passe errados, a página volta à área CONDU com o aviso e o email preenchido, sem passar pelo ecrã do WordPress. «Esqueceu-se da palavra-passe?» abre uma página do CONDU, e o email de recuperação leva a outra, onde se define a palavra-passe nova. A mensagem do pedido é sempre a mesma, exista ou não a conta.

Com o menu lateral recolhido, o nome de cada item aparece numa dica ao passar o rato e ao percorrer o menu com o teclado.

### 16. Entrada, Google e verificação em dois passos

As empresas (titulares e funcionários) e os condóminos entram de uma de duas formas:

- Com o Google, pelo botão por baixo do formulário de entrada. Entra quem já tem conta com o email da conta Google; este caminho nunca cria contas e não pede o código por email.
- Com o email e a palavra-passe, confirmados com um código de 6 algarismos enviado por email. O código vale 10 minutos e admite 5 tentativas; pode pedir-se outro ao fim de 60 segundos.

A empresa também se pode registar com o Google (o email fica confirmado e pedem-se logo os dados da empresa), e o condómino pode aceitar o convite com a conta Google do email do convite.

As contas de administração do sítio não entram pelo Google nem recebem o código: continuam com a palavra-passe e com a verificação do wp-admin.

**Verificação em dois passos.** Quem a ativa passa a confirmar cada entrada com o código de 6 algarismos de uma app de autenticação (Google Authenticator, Microsoft Authenticator, 2FAS ou outra). O código da app substitui o código por email e também é pedido depois da entrada com o Google e das ligações do email. Sem o telemóvel, entra-se com um dos 5 códigos de recuperação, e cada um serve uma vez.

- Ativa-se no cartão «Verificação em dois passos» das Definições (empresa) ou do Perfil (condómino): lê-se o código QR com a app (ou escreve-se a chave) e confirma-se com o primeiro código. Só depois fica ativa, e os códigos de recuperação aparecem uma única vez.
- No registo da empresa, no registo com o Google e no convite, a opção «Ativar a verificação em dois passos a seguir» leva logo ao código QR.
- Para criar códigos de recuperação novos ou desativar a verificação, pede-se um código da app.
- No ecrã do código, a opção «Lembrar este dispositivo durante 30 dias» dispensa o código nas entradas seguintes nesse navegador, também com o Google. Só aparece com «Allow remembering device for 30 days» ligado no Wordfence, e usa o mesmo cookie da entrada do wp-admin. O prazo segue o do Wordfence. Desativar e voltar a ativar a verificação anula os dispositivos lembrados.
- Quem perde o telemóvel e os códigos de recuperação pede ao administrador da plataforma que desative a verificação na conta (wp-admin › Utilizadores, ou Wordfence › Login Security).

Os segredos ficam guardados pelo Wordfence, não pelo CONDU. Para o cartão aparecer, em Wordfence › Login Security › Settings:

1. ligar a verificação em dois passos;
2. em «2FA Roles», pôr «Gestor de condomínios (CONDU)» e «Condómino (CONDU)» em «Optional» (cada um decide) ou em «Required» (obrigatória);
3. com «Required», dar um período de adaptação (grace period). O Wordfence só aplica «Required» quando pelo menos uma conta de administração tem a verificação ativa. Durante o período de adaptação, a área mostra um aviso com a data limite. Depois dela, o Wordfence recusa a entrada a quem não ativou a verificação, e essas pessoas já não a conseguem ativar sozinhas.

O ecrã do código da app é do CONDU e o Wordfence continua a validar o código. As contas de administração com a verificação ativa que entram pelo formulário do CONDU também confirmam o código nesse ecrã. Na entrada do WordPress, fica a janela do Wordfence.

**Configurar o Client ID do Google** (uma vez, por alguém do grupo):

1. Na [Google Cloud Console](https://console.cloud.google.com/), criar ou escolher um projeto.
2. Em «Ecrã de consentimento OAuth» (Google Auth Platform), escolher o tipo **Externo**, preencher o nome da aplicação e o email de suporte, e acrescentar os âmbitos `openid`, `email` e `profile`. **Publicar** a aplicação: em teste, só entram os utilizadores de teste indicados.
3. Em «Clientes» (Credenciais), criar um ID de cliente OAuth do tipo **Aplicação Web**, com a origem JavaScript autorizada `https://trabalhos.esmad.ipp.pt`. Não é preciso URI de redirecionamento nem segredo do cliente.
4. Copiar o Client ID (termina em `.apps.googleusercontent.com`) para CONDU › Definições › Entrada.

O site está atrás da VPN da faculdade, mas isso não impede a entrada com o Google: o Google nunca contacta o servidor. É o navegador que recebe a confirmação do Google e o servidor que a valida, pedindo as chaves públicas ao Google.

**Plugins de segurança na entrada.** O formulário de entrada do CONDU envia para a página de entrada do WordPress (no servidor, `/entrar/`) e mostra os campos que os plugins de segurança lá põem, como o desafio do Cloudflare Turnstile, na largura do formulário. Acima de 380 px, o Turnstile fica com 380 px, porque a Cloudflare corta-lhe a borda direita. Em ecrãs estreitos, onde o formulário tem menos de 300 px (o mínimo da Cloudflare), o widget encolhe por inteiro até caber. Se um desses plugins recusar a entrada, a mensagem diz o motivo em vez de «Email ou palavra-passe incorretos».

**O código por email depende do envio de email.** Se o servidor não enviar correio, nenhuma empresa nem nenhum condómino consegue entrar com a palavra-passe. Nesse caso, desligue o código em CONDU › Definições › Entrada até o correio funcionar.

### 17. App no telemóvel e no computador

O CONDU instala-se como app (PWA): abre a área CONDU com o ícone próprio e sem a barra do browser. Não é preciso nenhum plugin de PWA.

- **Android, Chrome e Edge no computador**: o cartão «App CONDU», nas Definições (empresa e plataforma) e no Perfil (condómino), tem o botão «Instalar a app». O browser também oferece a instalação no menu ou na barra de endereço.
- **iPhone e iPad**: no Safari, Partilhar › Adicionar ao ecrã principal. O cartão mostra estas instruções.
- **Sem ligação**: a app mostra uma página a dizer que é preciso internet. Os dados do condomínio nunca ficam guardados no aparelho. A cache guarda só o CSS, o JavaScript e as fontes, e renova-se em cada versão do plugin.
- **Desligar**: em CONDU › Definições › Entrada, a opção «App (PWA)». Desligada, a app deixa de se poder instalar, e os browsers onde já estava instalada apagam a cache na visita seguinte.

O domínio `trabalhos.esmad.ipp.pt` é partilhado com os sítios de outros grupos. Por isso, a app fica limitada à pasta do sítio do grupo e não guarda páginas com dados.

### 18. Notificações

A app avisa no telemóvel ou no computador sempre que há algo a ver ou a fazer.

| Quem | Avisos |
|---|---|
| Condómino | Quota do mês emitida, pagamento recebido, não concluído ou anulado, quota em atraso; ocorrência que reportou ou acompanha atualizada, nova nota, ocorrência registada pela empresa na sua fração; convocatória, assembleia amanhã, ata disponível; aviso no mural, comentário a uma publicação sua, publicação removida pela empresa; mensagem nova; declaração de encargos emitida, documento novo da fração; reserva amanhã ou cancelada pela empresa; respostas ao que escreveu |
| Responsável de prédio | Ocorrência nas partes comuns, obra em curso para confirmar |
| Empresa (titular e funcionários com acesso à área e ao condomínio) | Ocorrência nova, nota de um condómino numa ocorrência, trabalho confirmado pelo responsável de prédio; dívida perto dos 90 dias; pedido de declaração de encargos e prazo a terminar; último dia para convocar, ata por arquivar; comentários aos avisos oficiais; mensagem nova; respostas |
| Titular da empresa | Experiência a terminar ou terminada, estado da conta alterado pela plataforma |

Os lembretes (amanhã, prazos) saem com a tarefa diária. O clique abre o sítio exato: a conversa, a ocorrência ou o comentário, no condomínio certo.

- **Ativar**: no cartão «Notificações» (Definições da empresa, Perfil do condómino), «Ativar neste aparelho», e aceitar o pedido do browser. Cada aparelho ativa-se à parte. Em «Escolher os avisos» desligam-se os tipos que não interessam.
- **iPhone e iPad**: primeiro instala-se a app pelo Safari (Partilhar › Adicionar ao ecrã principal) e só depois se ativam as notificações, dentro da app. Precisa do iOS 16.4 ou mais recente.
- **O que aparece**: só um título e uma frase, sem valores nem nomes, porque a notificação aparece no ecrã bloqueado. O clique abre a página certa da área.
- **Testar**: em CONDU › Definições (wp-admin), «Notificações push: teste» envia logo uma notificação de teste a todos os aparelhos de uma conta, pelo email ou nome de utilizador, e mostra a resposta do serviço de push de cada aparelho.
- **Quem causa o aviso não o recebe**: para testar, a outra conta (empresa ou vizinho) tem de agir noutro aparelho. Por exemplo, a empresa muda o estado de uma ocorrência do condómino, envia-lhe uma mensagem, publica um aviso oficial no mural ou regista um pagamento manual. Quando é o próprio condómino a pagar com cartão, não recebe «Pagamento recebido», porque já está a ver a confirmação.
- **Sair** da conta faz o aparelho deixar de receber os avisos dessa conta. Voltando a entrar com a mesma conta, os avisos voltam. Se entrar outra conta no mesmo aparelho (no Android, a app e o Chrome partilham a sessão), as notificações da primeira são anuladas e é preciso ativá-las de novo.
- **Desligar para todos**: em CONDU › Definições › Entrada, a opção «Notificações». Por baixo da opção está o estado dos envios: aparelhos registados, avisos à espera, último envio e última falha.

A autorização de notificações do browser vale para o domínio inteiro (`trabalhos.esmad.ipp.pt`). Quem a der ao CONDU dá-a também aos sítios dos outros grupos, que passam a poder mostrar notificações sem perguntar. Não conseguem enviar avisos do CONDU, porque isso exige a chave privada guardada no nosso WordPress. Só um domínio próprio resolve isto.

## Pagamentos de teste com o Stripe

O plugin fala diretamente com a API do Stripe e não usa o WooCommerce. As contas ligadas criam-se com a API de contas nova (`/v2/core/accounts`, `Stripe-Version: 2026-11-18.endive`), porque o Stripe deixou de aceitar a antiga; o Checkout e a verificação dos pagamentos usam a API habitual (`Stripe-Version: 2024-06-20`). Por omissão está em modo de teste.

O plugin não consegue arranjar sozinho uma conta Stripe. Alguém do grupo cria uma conta gratuita, uma vez, e o plugin trata do resto.

**Uma vez, à mão**

1. Criar uma conta em [stripe.com](https://stripe.com), com Portugal como país, e abrir uma sandbox. Os colegas podem ser convidados para a sandbox, o que evita partilhar chaves.
2. Na sandbox, iniciar o Connect (perfil de plataforma).
3. Ativar o Multibanco e o débito direto SEPA nos métodos de pagamento.
4. Copiar a `pk_test_…` e a `sk_test_…` para CONDU › Definições e carregar em **Testar ligação ao Stripe**. A mesma página tem este guia e os dados de teste.

**Em cada condomínio**

1. No separador Definições, ativar os pagamentos online com uma referência de ata (RN14).
2. Carregar em **Criar conta de teste**. O dinheiro de teste passa a ir para essa conta. O que acontece depende do perfil de plataforma no Stripe (Definições › Connect › Perfil de plataforma):
   - **Risco gerido pelo Stripe** (o habitual numa plataforma nova): o CONDU cria a conta e abre o formulário de ativação do Stripe. Preenche-se com os dados de teste que o separador Definições mostra: telefone `000 000 0000`, código por SMS `000000`, data de nascimento `01/01/1901`, morada `address_full_match`, número de identificação `000000000` e IBAN `PT50000201231234567890154`. Nos documentos, escolhe-se a opção de teste do Stripe. No fim, o Stripe volta ao CONDU; se a ativação ficar a meio, retoma-se em **Continuar a ativação no Stripe**.
   - **Plataforma responsável pelas perdas**: a conta fica logo verificada, sem formulário. Se o Stripe criar a conta mas recusar os dados de verificação, aparece um aviso com o motivo: nesse caso, apagar a conta e tentar de novo.
3. Quando já não for precisa, carregar em **Apagar conta de teste**.

**Dados de teste**

| Meio | Valor | Resultado |
|---|---|---|
| Cartão | `4242 4242 4242 4242`, qualquer data futura e CVC | Pago |
| Cartão | `4000 0025 0000 3155` | Pede 3D Secure |
| Cartão | `4000 0000 0000 0002` | Recusado |
| SEPA | `PT50000201231234567890154` | Pago (passa por "a processar") |
| SEPA | `PT23000201231234567890155` | Falha |
| Multibanco | email com `succeed_immediately`, por exemplo `ana.succeed_immediately@exemplo.test` | Pago em segundos |
| Multibanco | qualquer outro email | Pago ao fim de cerca de 3 minutos |

No Multibanco, o Checkout não devolve o condómino ao site. A confirmação chega pelo webhook, pelo botão "Verificar estado" ou pela tarefa diária.

**Webhook**

O endereço é `https://<site>/index.php?rest_route=/condu/v1/stripe`. Se o servidor não aceitar pedidos de fora da rede da faculdade, pode usar-se a Stripe CLI numa máquina dentro da rede:

```
stripe listen --forward-to "https://<site>/index.php?rest_route=/condu/v1/stripe" --forward-connect-to "https://<site>/index.php?rest_route=/condu/v1/stripe"
```

O segredo `whsec_…` que a CLI mostra vai para CONDU › Definições.

As chaves e o segredo do webhook ficam só na base de dados. Não vão para o código nem para o Git.

## Organização do código

```
condu.php            Cabeçalho, constantes, autoload e ativação
includes/            Uma classe por área (Condu\Quotas -> class-quotas.php)
  class-actions.php  Todos os formulários, via admin-post.php
  class-access.php   Quem pode ver e alterar o quê
  class-stripe.php   Checkout, Connect e webhook
  class-install.php  Esquema das tabelas, papéis e páginas
  class-entrada.php  Entrada, recuperação e definição da palavra-passe
  class-registos.php Registos de empresa por confirmar
  class-equipa.php   Funcionários da empresa, perfis e níveis de acesso
  class-tutorial.php Passos do tutorial da primeira entrada
  class-sitemap.php  Limpeza do mapa do site do WordPress (wp-sitemap.xml)
  class-google.php   Entrada e registo com o Google (validação do ID token)
  class-dois-passos.php  Verificação em dois passos com a app (Wordfence)
  class-app.php      App (PWA): manifesto, service worker e página sem ligação
  class-push.php     Notificações push: chaves VAPID, subscrições, fila e cifra
  class-lembretes.php  Lembretes push da tarefa diária
  functions.php      Auxiliares condu_* e componentes do design system
templates/           Ecrãs da empresa, do condómino e partes comuns
assets/              CSS do design system, JS, fontes locais e ícones da app
  lib/pdfjs/         pdf.js 6.5.438 da Mozilla (Apache 2.0), só para as miniaturas e as páginas dos PDF
```

Algumas convenções:

- **Formulários**: abrem com `condu_form_open( 'acao' )` e são tratados em `Actions::a_acao()`. Num erro de validação, `self::back( 'Mensagem', 'erro', '', 'campo' )` devolve o formulário preenchido e assinala o campo.
- **Listas**: para não fazer uma consulta por linha, usam-se os auxiliares agregados (`Quotas::pagos`, `Condominios::condominos_atuais`, os contadores por condomínio) e `Db::por_blocos` para percorrer muitas linhas.
- **Permissões**: verificam-se sempre no servidor, com a classe `Access`. Nunca se confia no ID que vem do formulário. Cada ação de gestão pertence a uma área da equipa (`Equipa::ACOES`); uma ação nova tem de entrar nessa lista.
- **Valores monetários**: ficam em `decimal(…,2)`.
- **Esquema da base de dados**: para o alterar, muda-se `Install::schema()` e sobe-se `CONDU_DB_VERSION`.
- **Interface**: usa os componentes `condu_button`, `condu_field`, `condu_alert`, `condu_badge`, `condu_empty`, `condu_icon` e `Frontend::hero/stat/table/tabs`, que correspondem ao Figma do projeto.

O [CLAUDE.md](CLAUDE.md) tem o contexto técnico completo: arquitetura, ambiente do servidor e problemas conhecidos.

## Versões

As versões seguem o versionamento semântico e cada uma tem uma tag no Git. O que mudou em cada versão está no [CHANGELOG.md](CHANGELOG.md).

Para publicar uma versão nova:

1. Subir `Version` e `CONDU_VERSION` em `condu.php`. Isto obriga os browsers a carregar o CSS e o JS novos.
2. Acrescentar a entrada ao `CHANGELOG.md` e atualizar este README.
3. Fazer o commit e criar a tag `vX.Y.Z`. Depois, `git push --follow-tags`.
4. Ao receber a tag, o GitHub (`.github/workflows/pacote.yml`) cria a versão em Releases com o `condu.zip` e as notas do CHANGELOG. É esse ficheiro que se carrega no WordPress.

Para criar o ZIP no computador, sem passar pelo GitHub: `ferramentas/empacotar.sh` (ou `ferramentas/empacotar.sh v0.6.1` para uma tag). O ficheiro fica em `dist/condu-X.Y.Z.zip`, com a pasta `condu` dentro. O ZIP sai do Git: leva só o que está no commit e deixa de fora o que o `.gitattributes` marca com `export-ignore`.

## Limitações conhecidas

- **Subscrição**: ao subscrever, a empresa passa a ativa sem pagar nada. É uma simplificação do protótipo.
- **Limites do servidor da faculdade**: o envio de ficheiros está limitado a 2 MB e a memória a 128 MB fora do wp-admin. A correção destes limites depende do administrador do servidor.
- **Notificações**: saem no fim do pedido que as cria. Num aviso a um prédio inteiro, o que não couber em poucos segundos sai pelo WP-Cron, que só corre quando alguém abre o sítio.
- **Email**: os convites, a recuperação da palavra-passe, o código de entrada e as convocatórias dependem do `mail()` do servidor, porque o Easy WP SMTP está inativo. As ligações de convite e de recuperação expiram ao fim de 24 horas.
- **Mapa do site**: os mapas do Rank Math (`sitemap_index.xml` e os outros) dão erro 500 no servidor da faculdade. O módulo de mapa do site do Rank Math fica desligado e usa-se o `wp-sitemap.xml` do WordPress, que o CONDU limpa: sem o mapa de autores e sem as páginas, tipos de conteúdo e categorias que o Rank Math marca para não indexar.
- **Traduções**: não há. Os textos estão escritos diretamente em português europeu.
- **Testes automáticos**: não há. Antes de publicar, testa-se à mão um formulário em cada área, no servidor real, que está numa subpasta.
