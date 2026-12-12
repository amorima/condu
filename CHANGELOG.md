# Registo de alterações

As versões seguem o [versionamento semântico](https://semver.org/lang/pt-PT/): o terceiro número sobe com correções, o segundo com funcionalidades novas e o primeiro com alterações que deixam de ser compatíveis com o que existia. Cada versão tem uma tag no Git (`v1.0.0`, por exemplo).

## [1.0.0] - 2026-12-12

Primeira versão 1.x. Junta à 0.14.0 a identificação da empresa nas conversas e os anexos com miniatura e pré-visualização. Não há alterações à base de dados.

- **Selo da empresa gestora** ao lado do nome de quem escreve em nome da empresa (titular e funcionários), nas mensagens, nas notas das ocorrências e no mural: o nome da empresa, ou «Empresa gestora» quando a conversa já tem o nome da empresa. O selo vem da equipa guardada no servidor, não do nome que cada pessoa escolhe, por isso confirma que quem escreve é mesmo da empresa. A administração da plataforma, se aparecer, tem o selo «CONDU». Na lista de conversas, a conversa com a empresa passa a chamar-se só pelo nome da empresa, com o selo ao lado.
- **Anexos com miniatura** nas notas das ocorrências: as fotografias aparecem reduzidas (criadas no servidor na primeira vez e guardadas na pasta privada) e os PDF mostram a primeira página. Os outros ficheiros (DOCX, XLSX) mostram o tipo e o tamanho e descarregam-se. Um anexo que a pessoa não pode abrir aparece como «Sem acesso a este ficheiro», em vez do número interno do documento.
- **Pré-visualização sem mudar de página.** Ao carregar num anexo, numa fatura ou orçamento da ocorrência, num documento da lista de Documentos ou num recibo, abre-se por cima da página: fotografias, PDF e recibos. Tem «Abrir num separador», «Descarregar» e fechar (também com Esc, com um clique fora ou com o botão Voltar do telemóvel). Os anexos da mesma ocorrência passam-se com as setas, no teclado ou com o dedo.
- **PDF no telemóvel.** No Android e no iPhone, onde o browser não mostra PDF dentro da página, as páginas (até 50) são desenhadas pelo pdf.js da Mozilla, incluído no plugin (`assets/lib/pdfjs`, licença Apache 2.0) e carregado só quando há um PDF no ecrã. Com a poupança de dados ligada, as miniaturas dos PDF não se carregam.

## [0.14.0] - 2026-12-12

Mais notificações push, conversas por pessoa nas mensagens, comentários no mural e respostas, edição e eliminação nas mensagens, nas notas das ocorrências e nos comentários. A base de dados passa à versão 9 (tabela `mural_comentarios` e colunas novas em `mensagens` e `ocorrencia_notas`), atualizada sozinha; as mensagens antigas ficam.

- **Mensagens em conversas por pessoa.** A página das mensagens lista as conversas, com a imagem de perfil (ou as iniciais), a última mensagem e as não lidas. Ao abrir uma conversa, as mensagens aparecem em balões e ficam lidas. O condómino escreve à empresa gestora, ao responsável de prédio e aos vizinhos que autorizaram a partilha de contactos; a empresa, com acesso à comunicação, escreve a todos os condóminos. Quem recebe uma mensagem pode sempre responder a quem lha enviou. As mensagens deixam de ter assunto.
- **Comentários no mural.** Cada publicação tem comentários, com os três mais recentes à vista e «Ver os N comentários». O autor de uma publicação recebe aviso dos comentários; a empresa recebe dos comentários aos avisos oficiais. A empresa pode remover comentários, como já fazia com as publicações.
- **Responder a uma mensagem, nota ou comentário em particular.** «Responder» cita o original por cima da caixa de texto, e a resposta mostra a citação com ligação ao original. Quem escreveu o original recebe «Nova resposta». Um condómino não responde a notas internas, e uma resposta a uma nota interna fica interna.
- **Editar e apagar nos primeiros 5 minutos.** Em mensagens, notas das ocorrências e comentários, o autor altera o texto até 5 minutos depois de o enviar (aparece «editada»). Apagar também é só nesse prazo, exceto nos comentários do mural, que o autor apaga a qualquer momento, como as publicações. O texto apagado sai da base de dados e fica «Mensagem apagada» (ou nota, ou comentário), para as respostas não perderem o sítio. O prazo é contado pelo relógio do servidor.
- **Imagem de perfil** em todas as trocas de mensagens: conversas, notas das ocorrências e comentários do mural.
- **Notificações novas**, além das da 0.13:
  - condómino: quota do mês emitida, pagamento não concluído (Multibanco ou débito direto que falhou), pagamento anulado, ocorrência registada pela empresa na sua fração, nova nota numa ocorrência que acompanha, ata disponível, declaração de encargos emitida, documento novo da fração, publicação removida do mural, reserva cancelada pela empresa, comentários e respostas;
  - responsável de prédio: ocorrência nas partes comuns, obra em curso para confirmar;
  - empresa: nota de um condómino numa ocorrência, trabalho confirmado pelo responsável de prédio, comentários aos avisos oficiais;
  - titular: experiência a terminar, experiência terminada, estado da conta alterado pela plataforma (tipo novo «Conta da empresa», só para o titular).
- **Lembretes da tarefa diária**, uma vez por dia: assembleia amanhã, reserva amanhã, prazo de uma declaração de encargos a terminar, último dia para convocar uma assembleia com a antecedência legal, ata por arquivar e experiência a terminar.
- **As notificações abrem o sítio exato**: a conversa, a ocorrência, a publicação ou o comentário, já no condomínio certo. Avisos repetidos sobre a mesma coisa substituem o anterior no aparelho.
- **Escolher os avisos**: os tipos novos (reservas, conta da empresa) ficam ligados para quem já tinha escolhido; as escolhas antigas mantêm-se.
- **Teste das notificações no wp-admin.** O botão de teste sai do cartão do perfil. Em CONDU › Definições, «Notificações push: teste» envia uma notificação de teste a todos os aparelhos de uma conta (email ou nome de utilizador) e mostra a resposta do serviço de push de cada um.
- Adicionar um orçamento a uma ocorrência passa pela mudança de estado normal, com nota e aviso.

## [0.13.1] - 2026-12-12

Correções às notificações push, que não chegavam aos telemóveis. A cifra e a assinatura estavam certas (testadas com os serviços de push da Google, da Apple e da Mozilla); o problema estava no caminho até lá. Não há alterações à base de dados.

- **Envio logo a seguir ao evento.** Os avisos saíam só pelo WP-Cron, que depende de um pedido do servidor a si próprio e de haver visitas. Agora saem no fim do próprio pedido que os cria, com poucos segundos de limite; o WP-Cron fica para o que sobrar. Cada aviso é reservado antes de sair, para nunca sair duas vezes.
- **«Enviar notificação de teste»** no cartão das notificações, quando estão ativas: envia logo para esse aparelho e mostra a resposta do serviço de push (aceite, subscrição que já não existe, assinatura recusada, servidor sem ligação).
- **Diagnóstico** em CONDU › Definições › Entrada, junto da opção «Notificações»: aparelhos registados, avisos à espera, próxima corrida da tarefa (e se está atrasada), entregues e falhados, último envio e última falha. As falhas ficam também em WooCommerce › Estado › Registos (origem condu).
- **Uma recusa da assinatura deixa de apagar a subscrição.** Com HTTP 403 (o serviço recusou a assinatura do servidor), a subscrição ficava apagada sem aviso enquanto o cartão continuava a dizer «ativas». Só 404 e 410 a apagam.
- **Prioridade alta**: no Android em repouso, os avisos com prioridade normal podiam ficar retidos durante muito tempo.
- **Service worker**: a instalação já não falha por inteiro se um dos ficheiros guardados no aparelho não carregar (por exemplo, com o servidor sem memória). Nesse caso ficava o service worker da 0.12.0, sem suporte para notificações.
- **Cartão**: «Ativar» já não fica preso quando o service worker não arranca (desiste ao fim de 15 segundos e explica). Com a página expirada, pede para a recarregar, e o aparelho não fica com uma subscrição que o servidor não conhece. Corrigido um erro de JavaScript nas páginas sem o cartão.
- **Lembrete de quota em atraso**: sem correio no servidor, o aviso push repetia-se todos os dias; volta a ser de 7 em 7 dias.

## [0.13.0] - 2026-12-11

Notificações push na app, sem plugin e sem serviços pagos. A base de dados ganha duas tabelas (`push` e `push_fila`), criadas sozinhas na atualização.

- **Ativar.** O cartão «Notificações», nas Definições da empresa e no Perfil do condómino, tem «Ativar neste aparelho». O browser pede autorização e, a partir daí, o aparelho recebe os avisos. «Desativar neste aparelho» desliga-os só nesse aparelho.
- **Avisos.** Os mesmos momentos dos emails:
  - condómino: pagamento recebido, quota em atraso, mudança de estado de uma ocorrência que reportou, convocatória de assembleia, aviso no mural, mensagem nova;
  - empresa (titular e funcionários com a área e o condomínio): ocorrência nova, dívida perto dos 90 dias, pedido de declaração de encargos, mensagem nova.

  Quem causa o aviso não o recebe. Em «Escolher os avisos», cada pessoa liga ou desliga cada tipo.
- **Privacidade.** Os avisos aparecem no ecrã bloqueado, por isso não levam valores, nomes nem frações; o clique abre a página certa da área. O conteúdo segue cifrado e o serviço de push do browser (Google, Apple, Mozilla ou Microsoft) não o lê.
- **Aparelhos partilhados.** Ao sair, o aparelho deixa de receber avisos dessa conta. Se outra conta entrar no mesmo browser, a subscrição anterior é anulada; se for a mesma conta, os avisos voltam sozinhos.
- **iPhone e iPad**: só com o CONDU instalado no ecrã principal e com o iOS 16.4 ou mais recente. O cartão explica isso no Safari.
- **Interruptor** em CONDU › Definições › Entrada («Notificações», ligado por omissão). Precisa da app ligada e do OpenSSL do PHP com curvas elípticas; o wp-admin avisa se faltar.
- Os avisos saem por uma tarefa do WP-Cron, em lotes, para um aviso a um prédio inteiro não passar dos 30 segundos do pedido.

## [0.12.0] - 2026-12-11

O CONDU como app no telemóvel e no computador (PWA), sem plugin de PWA. Não há alterações à base de dados.

- **Instalar a app.** As páginas do CONDU passam a ter manifesto, ícones e service worker. No Android e no Chrome ou Edge do computador, o cartão «App CONDU» (Definições da empresa e da plataforma, Perfil do condómino) tem o botão «Instalar a app». No iPhone e no iPad, o cartão explica como adicionar ao ecrã principal no Safari. Dentro da app instalada, o cartão não aparece.
- **Sem ligação**, a app mostra uma página própria com «Tentar de novo».
- **Privacidade.** A cache guarda só o CSS, o JavaScript, as fontes e a página sem ligação, e renova-se a cada versão. As páginas da área, com quotas, condóminos e documentos, vêm sempre do servidor e nunca ficam no aparelho. A app e o service worker ficam limitados à pasta do sítio do grupo, porque o domínio é partilhado com outros grupos.
- **Interruptor** em CONDU › Definições › Entrada («App (PWA)», ligado por omissão). Desligado, o service worker apaga a cache e anula-se na visita seguinte.

## [0.11.2] - 2026-12-11

Correção da entrada das contas de administração com a verificação em dois passos. Não há alterações à base de dados.

- Uma conta de administração com a verificação em dois passos ativa não conseguia entrar pelo formulário do CONDU, a não ser num dispositivo lembrado. Passa a confirmar a entrada no ecrã do código da app do CONDU, como as contas de empresa e de condómino. O Wordfence continua a validar o código.
- As mensagens de erro da entrada deixam de dizer que a conta é de administração e por onde essas contas entram, porque isso dava pistas a quem tenta entrar em contas alheias. Isto vale para a entrada com a palavra-passe e para a entrada com o Google.

## [0.11.1] - 2026-12-11

Correção do Turnstile em ecrãs estreitos. Não há alterações à base de dados.

- Em telemóveis com o formulário de entrada com menos de 300 px, o mínimo da Cloudflare, o desafio do Turnstile saía da caixa e aparecia uma barra de deslocamento. O widget passa a encolher por inteiro até à largura do formulário e acompanha a rotação do ecrã.

## [0.11.0] - 2026-12-11

Lembrar o dispositivo na verificação em dois passos. Não há alterações à base de dados.

- **Lembrar este dispositivo.** O ecrã do código da app tem a opção «Lembrar este dispositivo durante 30 dias», como a entrada do WordPress com o Wordfence. Com ela marcada, as entradas seguintes nesse navegador não pedem o código, com a palavra-passe ou com o Google.
  - A opção só aparece com «Allow remembering device for 30 days» ligado em Wordfence › Login Security › Settings. O prazo é o do Wordfence.
  - O CONDU usa o cookie do Wordfence: um navegador lembrado na entrada do wp-admin também fica lembrado no CONDU, e ao contrário.
  - Desativar e voltar a ativar a verificação anula os dispositivos lembrados.

## [0.10.1] - 2026-12-11

Correção do Turnstile na página de entrada. Não há alterações à base de dados.

- Na 0.10.0, o desafio do Cloudflare Turnstile passou a ocupar a largura do formulário, mas acima de 380 px a Cloudflare corta a borda direita do widget, que parecia sair do formulário. Fica agora com a largura do formulário até 380 px.

## [0.10.0] - 2026-12-11

Verificação em dois passos com uma app de autenticação, ligada ao Wordfence, e o desafio do Turnstile na largura do formulário de entrada. Não há alterações à base de dados.

- **Entrada com a verificação em dois passos do Wordfence.** Até aqui, uma conta com a verificação ativa não conseguia entrar pelo formulário do CONDU: o Wordfence pedia o código numa janela que só existe no wp-login.php. Agora, depois da palavra-passe certa, o CONDU abre o ecrã «Confirme a entrada» e pede o código de 6 algarismos da app de autenticação. Também aceita os códigos de recuperação do Wordfence.
  - Para estas contas, o código da app substitui o código por email.
  - A entrada com o Google, o convite aceite com o Google e a ligação do email para definir a palavra-passe também pedem o código da app quando a verificação está ativa.
  - As recusas do Wordfence passam a aparecer em português.
- **Verificação em dois passos no perfil.** Em Definições (empresa) e em Perfil (condómino), um cartão novo ativa a verificação: mostra o código QR e a chave para escrever na app e só a ativa depois de um código certo. No fim mostra uma vez os 5 códigos de recuperação. Com a verificação ativa, o cartão permite criar códigos de recuperação novos e desativá-la, sempre com um código da app.
  - Quando o Wordfence torna a verificação obrigatória para o papel da conta, não se pode desativar. Durante o período de adaptação, um aviso no topo da área diz até quando a conta tem de a ativar.
  - O cartão só aparece com o Wordfence ativo, com a verificação ligada e com os papéis «Gestor de condomínios (CONDU)» e «Condómino (CONDU)» aceites em Wordfence › Login Security › Settings.
- **Verificação em dois passos no registo.** A confirmação do registo da empresa, o registo com o Google e a página do convite (definir a palavra-passe) têm a opção «Ativar a verificação em dois passos a seguir». Quem a marca entra já com o código QR à vista no perfil.
- **Turnstile na largura do formulário.** O desafio do Cloudflare Turnstile ocupava 300 px e ficava desalinhado do resto do formulário de entrada. Passa a ocupar a largura toda.

## [0.9.3] - 2026-12-09

Correção da entrada com email e palavra-passe. Não há alterações à base de dados.

- Com o Cloudflare Turnstile ativo no WordPress, a entrada pelo formulário do CONDU falhava sempre com «Email ou palavra-passe incorretos», mesmo com a palavra-passe certa. O formulário não mostrava o desafio do Turnstile e o plugin recusava a entrada. O formulário do CONDU passa a mostrar os campos que os plugins de segurança juntam à página de entrada do WordPress.
- Quando um plugin de segurança recusa a entrada (verificação anti-robô, bloqueio por tentativas), a mensagem passa a dizer o motivo. «Email ou palavra-passe incorretos» fica só para credenciais erradas.

## [0.9.2] - 2026-12-08

Nova posição da ligação «Voltar ao site». Não há alterações à base de dados.

- Nas páginas públicas (entrada, registo, simulador, recuperação e definição da palavra-passe, confirmação do registo), **Voltar ao site** passa para a direita da barra superior, antes de «Entrar» e «Registar empresa», com o ícone da casa e um traço a separá-la das ligações de acesso. Em ecrãs estreitos fica só o ícone.
- O logótipo volta ao canto esquerdo, no mesmo sítio em que está depois de entrar. Antes, a seta à esquerda do logótipo empurrava-o e parecia o botão de voltar do navegador, mas levava sempre à página inicial do site.
- No menu do utilizador das páginas públicas, «Área CONDU» passa a ter o ícone do painel, para não repetir o da casa.

## [0.9.1] - 2026-12-08

Correção do botão do Google. Não há alterações à base de dados.

- O botão «Iniciar sessão com o Google» ficava mais largo do que o cartão e o lado direito aparecia cortado. Passa a ocupar exatamente a largura do formulário.
- Ao rodar o telemóvel ou mudar a largura da janela, o botão volta a ajustar-se à largura disponível.

## [0.9.0] - 2026-12-08

Entrada e registo com a conta Google e código por email na entrada com palavra-passe. A versão da base de dados passa a 7: ao atualizar, o plugin acrescenta a coluna da origem à tabela dos registos de empresa por confirmar. Não se perdem dados.

- **Entrada com o Google.** Com o Client ID do Google preenchido em CONDU › Definições, a página de entrada mostra o botão do Google por baixo do formulário. Sem Client ID, os botões não aparecem e tudo funciona como antes.
  - Entra quem já tem conta no CONDU com o email da conta Google. A primeira entrada liga as duas contas; daí em diante, a ligação vale mesmo que o email da conta Google mude.
  - Este caminho nunca cria contas. Sem conta com esse email, a página explica que é preciso registar a empresa ou pedir o acesso à empresa que administra o condomínio.
  - As contas de administração do sítio não entram pelo Google: continuam com a palavra-passe e com a verificação do wp-admin.
  - A entrada com o Google não pede o código por email.
- **Registo de empresa com o Google.** Na página de registo, **Registar com Google** confirma logo o email e mostra o formulário dos dados da empresa (nome, NIF, morada, email de contacto, telefone e plano), com o nome e o email do Google preenchidos. A conta é criada ao enviar esse formulário, em experiência, como no registo normal, e já com sessão iniciada. Quem desistir antes não fica com conta; o registo começado é apagado ao fim de 24 horas ou com «Cancelar o registo com o Google». Em CONDU › Empresas, estes registos aparecem com a origem Google e só se podem apagar.
- **Convite com o Google.** Na página para definir a palavra-passe aberta pelo convite, há **Continuar com o Google**. Só é aceite a conta Google com o email do convite; nesse caso, a conta fica ligada e a sessão iniciada sem palavra-passe.
- **Conta Google no perfil.** Em Definições (empresa) e em Perfil (condómino), um cartão mostra se a conta está ligada ao Google e permite ligar ou desligar. Quem nunca escolheu uma palavra-passe (conta criada com o Google ou convite aceite com o Google) define uma sem a atual e só depois pode desligar o Google.
- **Código por email.** As empresas (titulares e funcionários) e os condóminos que entram com a palavra-passe confirmam a entrada com um código de 6 algarismos enviado por email.
  - O código vale 10 minutos e admite 5 tentativas no total; depois, é preciso entrar de novo. Pode pedir-se outro código 60 segundos depois do anterior. Do código só fica guardado o hash.
  - O email diz a validade e avisa para mudar a palavra-passe se não foi a pessoa a tentar entrar.
  - A opção liga-se e desliga-se em CONDU › Definições, na secção Entrada, e vem ligada. **Depende do envio de email**: se o servidor não enviar correio, ninguém consegue entrar com a palavra-passe (a entrada com o Google continua a funcionar).
  - Não mudam: os administradores do sítio, o XML-RPC, a REST API e as palavras-passe de aplicação (usadas, por exemplo, pelo MCP). As janelas de entrada por AJAX do tema recusam estas contas e mandam usar a página de entrada do CONDU.
- **Registo de auditoria.** Ficam registadas as entradas com o Google, os registos de empresa com o Google, as ligações e desligações da conta Google, os códigos errados e os códigos esgotados.
- **Privacidade.** Quem usa a entrada, o registo ou o convite com o Google passa a partilhar dados com o Google: o Google fica a saber que a pessoa usa o CONDU e envia ao CONDU o nome, o email e o identificador da conta Google. A biblioteca do Google só é carregada nas páginas de entrada, registo, convite e perfil, e só quando há Client ID. As páginas das políticas não foram alteradas.

## [0.8.1] - 2026-12-08

Regresso ao site a partir das páginas do CONDU. Não há alterações à base de dados.

- **Voltar ao site.** Quem abria a entrada, o registo ou o simulador não tinha como voltar à página inicial do site.
  - A barra superior das páginas públicas (entrada, registo, simulador, recuperação e definição da palavra-passe, confirmação do registo) tem uma ligação **Voltar ao site**, à esquerda. Em ecrãs estreitos fica só a seta.
  - Sem sessão iniciada, o logótipo da barra leva à página inicial do site. Antes levava à área CONDU, que para um visitante é a própria página de entrada. Com sessão iniciada, continua a levar ao painel.
  - O logótipo do painel azul das páginas de entrada e registo também leva à página inicial do site.
  - O menu do utilizador, na empresa, no condómino e no painel da plataforma, tem **Ir para o site**.
  - Usa-se uma ligação fixa para a página inicial, e não o «voltar atrás» do navegador, porque quem chega por uma ligação de email não tem para onde voltar.

## [0.8.0] - 2026-12-08

Imagem de cada condomínio e limpeza do mapa do site do WordPress. A versão da base de dados passa a 6: ao atualizar, o plugin acrescenta a coluna da imagem à tabela dos condomínios. Não se perdem dados.

- **Imagem do condomínio.**
  - No separador Definições do condomínio, quem gere as definições pode enviar uma imagem (uma fotografia do prédio ou o logótipo) e removê-la.
  - A imagem aparece no lugar das iniciais do nome: nos cartões do painel da empresa, no cabeçalho do condomínio, no menu lateral da empresa e no menu do condómino, incluindo o seletor de condomínio.
  - Aceita JPG, PNG ou WebP até 2 MB (ou o limite do servidor, se for menor). A imagem é recortada ao centro em 256 × 256 e gravada com um nome aleatório, sem os metadados da fotografia (incluindo a localização). Sem imagem, continuam as iniciais.
  - O envio e a remoção ficam no registo de auditoria do condomínio.
- **Mapa do site.** No servidor da faculdade, os mapas do site do Rank Math devolvem erro 500, e por isso usa-se o mapa do WordPress (`wp-sitemap.xml`), com o módulo do Rank Math desligado. O mapa do WordPress não conhece as indicações do Rank Math e mostrava páginas que não devem ser indexadas. O CONDU passa a retirar do mapa:
  - o mapa de autores, que mostrava o nome da conta e ajudava quem tenta adivinhar utilizadores;
  - as páginas e os artigos marcados no Rank Math para não serem indexados (carrinho, finalizar compra, minha conta, loja, área CONDU e newsletter);
  - os tipos de conteúdo que o Rank Math não indexa por omissão;
  - nas categorias, que o Rank Math não indexa por omissão, todas menos as que têm indicação própria para indexar e artigos publicados (hoje, só Guias). Se nenhuma estiver nessas condições, as categorias saem do mapa. Nas taxonomias indexáveis, saem só os termos marcados para não indexar.
  - Se o mapa do Rank Math voltar a funcionar e o módulo for ligado, o WordPress desliga o seu próprio mapa e esta limpeza deixa de ter efeito.

## [0.7.1] - 2026-12-02

Correção da conta Stripe de teste e ajustes ao tutorial e ao perfil do condómino. Não há alterações à base de dados.

- **Conta Stripe de teste.**
  - Corrigido o erro «You tried to create a connected account with your platform as the losses collector». Acontecia nas plataformas Stripe com o risco gerido pelo Stripe, a configuração habitual de uma plataforma nova.
  - Nesse caso, **Criar conta de teste** cria a conta com o risco e as tarifas do lado do Stripe e abre o formulário de ativação do Stripe. O formulário preenche-se com os dados de teste que aparecem no separador Definições do condomínio (telefone, código por SMS, data de nascimento, morada, número de identificação e IBAN de teste). No fim, o Stripe volta ao CONDU.
  - Se a plataforma aceitar a responsabilidade pelas perdas no perfil de plataforma do Stripe, a conta de teste continua a ficar verificada num clique, como antes.
  - Se o Stripe não deixar fechar uma conta de teste, a mensagem explica como desligá-la do condomínio e onde a fechar no painel do Stripe.
- **Tutorial.**
  - O botão **Saltar tutorial** passa a ser um só, no canto inferior direito, em vez de se repetir em cada balão. Não aparece no último passo, que já tem «Concluir». Nunca fica tapado pelo balão, também no telemóvel.
  - **Ver tutorial** sai do menu do utilizador e passa para um cartão «Tutorial» nas definições: em Definições, na empresa, e em Perfil, no condómino.
  - O primeiro balão diz «Boas-vindas ao CONDU». O email de acesso do condómino também.
- **Perfil do condómino.** A página passa a duas colunas: à esquerda o perfil; à direita a palavra-passe, as comunicações, os contactos visíveis aos vizinhos e o tutorial. A caixa dos contactos deixa de ficar desalinhada e solta por baixo do perfil.

## [0.7.0] - 2026-12-02

Equipa da empresa com níveis de acesso, tutorial na primeira entrada e conta Stripe de teste criada com a API de contas nova do Stripe. A versão da base de dados passa a 5: ao atualizar, o plugin acrescenta as colunas da equipa à tabela dos membros da empresa. Os membros que já existiam mantêm o acesso completo. Não se perdem dados.

- **Equipa.**
  - O titular da conta da empresa tem uma página **Equipa** no menu, onde junta funcionários com o nome e o email. Quem ainda não tem conta recebe um email para definir a palavra-passe. Quem já tem conta de gestão sem empresa recebe um aviso e passa a ver os condomínios da empresa.
  - Para cada funcionário, o titular escolhe um perfil (Gestão completa, Só visualizar, Sinistros, Manutenção, Cobrança, Secretaria) ou define o nível em cada área: frações e condóminos, quotas e pagamentos, ocorrências e despesas, sinistros, assembleias, documentos, comunicação, e dados e definições. Cada área fica sem acesso, só para ver ou para gerir.
  - O acesso pode abranger todos os condomínios da empresa ou só alguns.
  - O menu, os separadores do condomínio, o resumo e o painel só mostram o que o funcionário pode ver. Os botões e formulários das áreas que só pode ver ficam desativados. O servidor recusa qualquer operação fora das permissões, mesmo pedida diretamente.
  - Os documentos seguem a mesma regra. Sem acesso aos Documentos, o funcionário não vê o arquivo, mas continua a abrir os documentos das áreas que trata (por exemplo, as apólices e os anexos das ocorrências no perfil Sinistros).
  - Só o titular gere a equipa, a subscrição, os dados da empresa e a exportação. Só o titular e os funcionários com gestão das definições em todos os condomínios criam condomínios novos.
  - O titular pode suspender um funcionário (as sessões terminam e a área mostra um ecrã de acesso suspenso), reativá-lo ou retirá-lo da equipa. A conta não é apagada.
  - Com a empresa só em consulta, o titular continua a poder suspender e retirar funcionários.
- **Tutorial.** Na primeira entrada na área, a empresa e o condómino veem uma visita guiada em balões pelas funções principais. Pode ser saltada a qualquer momento (botão Saltar ou tecla Esc) e revista em **Ver tutorial**, no menu do utilizador. Funciona com o teclado e segue a preferência de movimento reduzido.
- **Stripe.**
  - O Stripe deixou de aceitar a criação de contas ligadas pela API antiga. **Criar conta de teste** e **Criar conta Stripe do condomínio** passam a usar a API de contas nova (`/v2/core/accounts`). As cobranças, o Checkout e a verificação dos pagamentos continuam iguais.
  - A conta de teste continua a ficar verificada com os dados de teste do Stripe, e as tarifas continuam a ser descontadas ao condomínio, nunca somadas ao condómino.
  - Se o Stripe criar a conta mas recusar os dados de verificação, a conta fica ligada ao condomínio e a mensagem diz o que falhou, em vez de um erro genérico.
  - **Apagar conta de teste** fecha a conta pela API nova; as contas de teste antigas continuam a ser apagadas como antes.
  - As mensagens de erro do Stripe explicam os casos mais comuns (Connect por ativar, chave errada).

## [0.6.1] - 2026-12-02

Atualizar o plugin pelo wp-admin substitui a versão instalada, em vez de instalar uma segunda cópia ao lado.

- **ZIP do plugin.** Cada versão no GitHub (Releases) passa a ter o ficheiro `condu.zip`, criado automaticamente quando a tag é enviada. Dentro dele a pasta chama-se sempre `condu`, por isso o WordPress reconhece o plugin já instalado e oferece «Substituir a atual pelo carregado». Os ZIPs «Code › Download ZIP» e «Source code» do GitHub trazem as pastas `condu-main` ou `condu-X.Y.Z` e instalavam uma cópia nova. Para criar o mesmo ZIP no computador: `ferramentas/empacotar.sh`.
- **Duas cópias instaladas.** Se houver duas pastas do CONDU, a segunda não arranca, em vez de dar erro por funções repetidas. Ao tentar ativá-la, o WordPress mostra qual está ativa e como trocar. Se já estiverem as duas ativas, o wp-admin mostra um aviso com a versão e a pasta de cada uma e qual apagar. Os dados estão na base de dados e não se perdem ao apagar uma das cópias.
- O ZIP deixa de levar os ficheiros de desenvolvimento (CLAUDE.md, ferramentas, configuração do Git e do GitHub).

## [0.6.0] - 2026-12-02

O administrador da plataforma deixa de funcionar como empresa gestora. Gere as empresas, as subscrições e a faturação, mas não entra nos condomínios. Não há alterações à base de dados e nenhum dado existente muda: os condomínios criados pelo administrador em versões anteriores continuam na empresa a que foram associados.

- **Separação de papéis.**
  - O administrador sem empresa própria já não vê nem gere nenhum condomínio, fração, condómino, quota, ocorrência, assembleia ou documento, nem pelo endereço direto nem por pedidos ao servidor. Os documentos privados também não abrem para ele.
  - O formulário de novo condomínio deixa de ter o campo «Empresa gestora». Só a própria empresa, em experiência ou ativa, cria condomínios.
  - Um administrador que seja também dono ou membro de uma empresa gere os condomínios dessa empresa como qualquer outra, com as mesmas regras de estado.
- **Painel da plataforma** na área CONDU, com o mesmo aspeto da área da empresa:
  - Empresas: empresas por estado, frações ativas na plataforma e receita prevista do mês (subscrições a faturar e comissão das quotas pagas online até hoje). A lista mostra NIF, estado, fim da experiência, plano, condomínios, frações ativas, subscrição e comissão do mês.
  - Ficha de cada empresa: dados, totais do mês, faturas e mudança de estado.
  - Registos por confirmar: reenviar o email, ativar sem email ou apagar.
  - Definições: perfil e palavra-passe do administrador.
  - Só mostra totais, nunca dados de condóminos. Tem ligação para CONDU › Definições no wp-admin, na barra superior e no menu do utilizador.
- **Registo de auditoria.** As mudanças de estado das empresas e as operações sobre registos por confirmar ficam registadas, também quando feitas no wp-admin.
- **Alterado.** Voltar uma empresa a experiência, no wp-admin ou no painel, dá um período novo com os dias de experiência das definições (antes eram 30 dias fixos no wp-admin).
- **Desempenho.** CONDU › Empresas e CONDU › Faturação no wp-admin calculam os totais com consultas agregadas, em vez de uma consulta por empresa ou por fatura. O painel da plataforma tem sempre o mesmo número de consultas, seja qual for o número de empresas.

## [0.5.0] - 2026-12-01

Confirmação do email no registo e documentos ligados ao condómino. A versão da base de dados passa a 4: ao atualizar, o plugin cria a tabela dos registos por confirmar e liga os documentos existentes ao condómino da fração na data em que foram criados. Não se perdem dados.

- **Registo com confirmação do email.**
  - O formulário de registo já não cria a conta nem pede a palavra-passe. O CONDU envia uma ligação válida durante 24 horas e de uso único.
  - Quem abre a ligação vê o NIF e o responsável indicados, escolhe a palavra-passe e confirma. Só então a conta é criada e começam os 30 dias de experiência. Abrir a ligação, sem carregar no botão, não cria nada.
  - A resposta ao registo é sempre a mesma, exista ou não conta com o email. Quem já tem conta recebe um email com ligações para entrar e para recuperar a palavra-passe.
  - Um registo enviado por outra pessoa com o mesmo email não lhe dá acesso à conta.
  - Limite de 3 emails de registo por hora para o mesmo endereço. O limite por endereço de rede passa a 10 registos por hora e conta todos os envios.
  - CONDU › Empresas tem a secção «Registos por confirmar», com «Reenviar email», «Ativar sem email» e «Apagar». «Ativar sem email» cria a conta com uma palavra-passe aleatória e envia à empresa uma ligação para definir a sua.
  - A tarefa diária apaga os registos por confirmar com a ligação expirada.
- **Documentos ligados ao condómino.**
  - Recibos, declarações de encargos, anexos de ocorrências e documentos que a empresa arquiva para uma fração ficam ligados ao condómino a quem pertencem, e não só à fração.
  - Depois da venda de uma fração, o comprador não vê os documentos do vendedor (nem pela ficha da ocorrência) e o vendedor deixa de os ver na área. A empresa continua a ver e a exportar tudo.
  - A ligação «Recibo» da conta corrente só aparece nos recibos do próprio condómino.
  - Cada condómino faz o seu pedido de declaração de encargos; um pedido pendente do vendedor não impede o do comprador.
  - No arquivo do condomínio, a empresa vê o condómino de cada documento de fração e um aviso quando só ela o vê (antigo condómino ou fração sem condómino).
  - Arquivar um documento para uma fração de outro condomínio ou desativada é recusado.
- **Segurança.** Os formulários públicos (registo, confirmação do registo, recuperação e definição da palavra-passe) recusam pedidos enviados a partir de outros sítios.

## [0.4.0] - 2026-12-01

Desempenho, cobrança, frações e formulários. A versão da base de dados passa a 3: ao atualizar, o plugin acrescenta as colunas novas e reorganiza os anexos antigos das ocorrências. Não se perdem dados.

- **Desempenho.** O painel da empresa, as quotas, o resumo, os documentos, as convocatórias e o painel do condómino usam consultas agregadas em SQL, sem uma consulta por linha, para caberem nos 128 MB e 30 s do servidor. O painel da empresa passa de 52 consultas para 3. A exportação escreve cada CSV por blocos e o estado da conta Stripe fica guardado 5 minutos. A pesquisa de documentos ignora os acentos.
- **Frações e condóminos.**
  - É possível associar um condómino a uma fração que não tem nenhum.
  - A importação por CSV deixa de duplicar frações: procura cada uma pela designação, atualiza a permilagem, associa o condómino em falta e indica quantas linhas foram criadas, atualizadas e ignoradas, e quais.
  - Uma fração sem quotas por pagar pode ser desativada e reativada mais tarde. Enquanto está desativada não conta para as quotas, a permilagem e a subscrição, nem dá acesso ao condómino.
  - Já não é possível ter duas frações ativas com a mesma designação.
- **Quotas e cobrança.**
  - Quando uma quota fica paga, online ou à mão, é emitido um recibo numerado por condomínio, arquivado nos documentos da fração e com ligação na conta corrente e na lista de quotas. Uma confirmação repetida do mesmo pagamento já não gera um segundo recibo.
  - Os pagamentos registados à mão por engano podem ser anulados; a quota volta a ficar por pagar e o recibo fica marcado como anulado.
  - O pagamento manual não pode passar da dívida da quota, salvo se for marcado como adiantado. Valores como «12.000» passam a ser lidos como doze mil.
- **Assembleias.** As convocatórias por email que falham são reenviadas e passam a papel à segunda falha, com o estado «Falhou o envio». Cada pedido envia no máximo 40 emails. Não é possível marcar assembleias no passado; com menos de 10 dias de antecedência é preciso confirmar, e o envio das convocatórias nessas condições mostra um aviso.
- **Tarefa diária.** A emissão de quotas, os lembretes e os alertas dos 90 dias só correm em condomínios de empresas em experiência ou ativas. A execução manual indica quantos foram ignorados.
- **Ocorrências.** Os anexos deixam de aparecer no arquivo de todo o prédio: numa ocorrência de uma fração ficam nos documentos dessa fração; nas partes comuns só se abrem pela ficha, a quem reportou e à empresa. Só quem reportou, os condóminos da fração, o responsável de prédio e a empresa acrescentam notas. A empresa pode escrever notas internas, que os condóminos não veem.
- **Mural.** Quem publicou pode remover a sua publicação e a empresa pode remover qualquer uma; as removidas ficam registadas, mas deixam de aparecer e de ser enviadas por email. A empresa pode fixar avisos oficiais no topo.
- **Formulários.** Um envio recusado volta preenchido (exceto palavras-passe e ficheiros), aberto e com o foco no campo errado, que fica assinalado e com a mensagem por baixo, também para leitores de ecrã. Os orçamentos são validados antes de gravar o ficheiro.
- **Acessibilidade.** Com o menu lateral recolhido, o nome de cada item aparece numa dica ao passar o rato e ao navegar pelo teclado. O condómino com vários condomínios tem um botão que expande o menu e o leva ao seletor. As colunas de botões das tabelas têm o cabeçalho «Ações».
- **Entrada.** Com o email ou a palavra-passe errados, a página volta à área CONDU com o aviso e o email preenchido. A recuperação e a definição da palavra-passe fazem-se em páginas do CONDU; o email de recuperação e o convite apontam para elas, e quem define a palavra-passe fica logo com sessão iniciada. O pedido de recuperação mostra sempre a mesma mensagem, exista ou não a conta.
- **Registo.** Proteção contra registos automáticos (campo armadilha, tempo mínimo de preenchimento e limite de 5 registos por hora por endereço) e ligações para a política de privacidade e para a página de termos, escolhida em CONDU › Definições.
- **Exportação.** O ZIP passa a incluir as notas das ocorrências e o mural.
- **Segurança.** Um pedido que juntasse objetos de condomínios diferentes (por exemplo, uma fração de um e um pagamento de outro) passava a verificação de permissões. Agora é recusado.

## [0.3.1] - 2026-12-01

Correções de segurança e privacidade.

- **Modo de consulta.** Uma empresa só de consulta ou cancelada já não consegue criar ocorrências, acrescentar notas, publicar no mural nem enviar mensagens. Até aqui, estas ações só exigiam que pudesse ver o condomínio. Os formulários dão lugar a um aviso, e na ficha das frações os campos ficam só de leitura.
- **Email do condómino.** Corrigir o email de um condómino retira o acesso à conta associada antes. A fração passa para a conta do novo email, se houver, e a mudança fica no registo de auditoria.
  - Também são apanhados os registos corrigidos em versões anteriores, que tinham ficado ligados à conta antiga.
  - Se essa conta era a responsável de prédio, o cargo fica vago e a empresa é avisada.
  - A venda de uma fração faz o mesmo com o antigo condómino.
  - Os emails de contas de gestão (empresas e administrador) já não são ligados a frações. A empresa vê um aviso.
- **Mensagens de aviso.** O texto dos avisos que aparecem depois de um formulário já não viaja no endereço. Antes era possível montar uma ligação que mostrava, com o aspeto do CONDU, um aviso escrito por qualquer pessoa. Agora o aviso fica guardado no servidor durante 5 minutos, só para quem o originou, e desaparece depois de lido.

## [0.3.0] - 2026-12-01

- As páginas do CONDU usam um template próprio, sem cabeçalho, rodapé nem barra de administração do WordPress.
- Barra superior com o menu do utilizador e Sair em todos os ecrãs, incluindo os bloqueantes e a página de acesso negado.
- Menu lateral colapsável, com as secções do condomínio; gaveta em ecrãs estreitos.
- Definições de perfil: imagem, nome e palavra-passe. O titular edita os dados da empresa.
- Limpeza visual: sem sublinhados no item ativo, sem faixas laterais nas caixas e sem elevação ao passar o rato.

## [0.2.0] - 2026-11-29

Primeira versão no GitHub.

- Corrige o regresso dos formulários quando o site está numa subpasta. Qualquer erro levava a "Not Found".
- O administrador cria condomínios escolhendo a empresa gestora.
- Conta Stripe de teste por condomínio e confirmação de pagamentos sem webhook.
- Redesenho do frontend e README com os fluxos.

[0.7.1]: https://github.com/amorima/condu/compare/v0.7.0...v0.7.1
[0.7.0]: https://github.com/amorima/condu/compare/v0.6.1...v0.7.0
[0.6.1]: https://github.com/amorima/condu/compare/v0.6.0...v0.6.1
[0.6.0]: https://github.com/amorima/condu/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/amorima/condu/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/amorima/condu/compare/v0.3.1...v0.4.0
[0.3.1]: https://github.com/amorima/condu/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/amorima/condu/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/amorima/condu/releases/tag/v0.2.0
