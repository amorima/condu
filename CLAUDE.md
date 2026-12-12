# CONDU: contexto do projeto

Este ficheiro dá ao Claude Code o contexto necessário para trabalhar no plugin CONDU. Lê-o inteiro antes de mexer no código. A informação sobre o servidor foi recolhida a 29 de novembro de 2026 a partir do relatório de estado do WooCommerce e do registo de erros fatais. Se algo aqui contradisser o código, o código manda; atualiza este ficheiro.

## O que é

O CONDU é um plugin WordPress feito à medida para o protótipo de uma plataforma B2B2C de administração de condomínios. É um trabalho de grupo da UC Negócio Eletrónico e Cibersegurança, da licenciatura em Tecnologias e Desenvolvimento Web (TDW) da FMAD (antiga ESMAD). O grupo é o `wp-group01`.

Há três perfis:

- **Plataforma** (administrador do WordPress, capacidade `condu_admin`): gere as empresas registadas, as subscrições e a faturação (relatório, Quadro 2). Define preços, chaves do Stripe e estados das empresas no wp-admin (CONDU › Definições, Empresas e Faturação) e tem um painel próprio na área CONDU (`templates/admin/`). **Não intervém na gestão dos condomínios**: sem empresa própria, não vê nem altera condomínios, frações, condóminos, quotas, ocorrências nem documentos (RN23, minimização de dados do RGPD).
- **Empresa gestora** (papel `condu_empresa`, capacidade `condu_gerir`): gere os seus condomínios, frações, condóminos, quotas, ocorrências, assembleias e documentos numa área privada no frontend.
- **Condómino** (papel `condu_condomino`, capacidade `condu_condomino`): vê e paga quotas, abre ocorrências, consulta documentos e assembleias, usa o mural, as mensagens e as reservas.

Modelo de negócio: a empresa paga uma subscrição mensal por escalões de frações (com mínimo mensal) e uma comissão de 0,5 % sobre as quotas pagas online. O dinheiro das quotas vai diretamente para a conta Stripe ligada de cada condomínio (Stripe Connect) e nunca passa pela plataforma.

## Repositório

- Pasta local: `C:\condu`
- Remoto: `https://github.com/amorima/condu.git`, ramo `main`
- Autores: António Amorim, Gabriel Paiva e Manuel Teixeira.
- Versões com tags `vX.Y.Z` (versionamento semântico) e registo em `CHANGELOG.md`. Os commits são feitos em nome do utilizador, sem menção ao Claude.
- `.gitattributes` mantém as quebras de linha em LF.
- Sem Composer, sem npm, sem passo de compilação, sem testes automáticos. O CSS e o JS são servidos tal como estão.
- A pasta `languages/` está vazia. Os textos estão escritos diretamente em português, sem ficheiros de tradução.

```
condu.php                 Cabeçalho do plugin, constantes, autoload, ganchos de ativação
uninstall.php             Só apaga tabelas se CONDU_REMOVER_DADOS for true no wp-config
includes/
  functions.php           Auxiliares globais condu_* e componentes do design system
  class-plugin.php        Arranque: inicializa as classes, bloqueia o wp-admin a não editores
  class-install.php       Esquema (23 tabelas), papéis, páginas, pasta privada
  class-db.php            Acesso simples às tabelas (insert, update, get, where, first, count, log)
  class-access.php        Permissões: empresa do utilizador, pode_gerir, pode_escrever, pode_ver
  class-actions.php       Todos os formulários do frontend via admin-post.php
  class-empresas.php      Registo, experiência, subscrição, cancelamento
  class-condominios.php   Condomínios, frações, condóminos, regimes, canais
  class-quotas.php        Emissão, conta corrente, pagamentos, atrasos, tarefa diária
  class-billing.php       Faturação da plataforma às empresas
  class-stripe.php        Stripe Checkout e Connect por API direta, webhook REST
  class-ocorrencias.php   Ocorrências, orçamentos, despesas, sinistros
  class-assembleias.php   Assembleias, convocatórias, receção, atas
  class-documentos.php    Arquivo privado e declarações de encargos
  class-comunicacao.php   Mural, mensagens, contactos, reservas de espaços
  class-emails.php        Correio eletrónico com a identidade do CONDU
  class-export.php        Exportação CSV em ZIP
  class-frontend.php      Shortcodes, recursos, tabelas e componentes de interface
  class-perfil.php        Imagem de perfil (envio, recorte, remoção) e filtro de get_avatar()
  class-entrada.php       Entrada falhada, recuperação e definição da palavra-passe
  class-registos.php      Registos de empresa por confirmar (pedido, ligação, confirmação, wp-admin, limpeza)
  class-equipa.php        Funcionários da empresa: áreas, níveis, perfis, âmbito, convite, suspensão
  class-tutorial.php      Passos do tutorial da primeira entrada (empresa e condómino)
  class-sitemap.php       Limpeza do mapa do site do WordPress (wp-sitemap.xml) segundo as indicações do Rank Math
  class-google.php        Entrada e registo com o Google: validação do ID token, ligação da conta (meta condu_google_sub)
  class-dois-passos.php   Verificação em dois passos com app de autenticação, guardada e validada pelo Wordfence
  class-app.php           App (PWA): manifesto, service worker e página sem ligação, servidos por ?condu_pwa=
  class-push.php          Notificações push: chaves VAPID, subscrições, fila (fim do pedido e WP-Cron), cifra aes128gcm, teste e diagnóstico
  class-lembretes.php     Lembretes push da tarefa diária (assembleia e reserva amanhã, prazos, ata, experiência)
  class-admin.php         Páginas do wp-admin
templates/
  login.php, registo.php, registo-google.php, codigo.php, simulador.php
  empresa/                layout, painel, condominio, conta, definicoes, equipa, mensagens, ocorrencia, tab-*
  condomino/              layout, painel, quotas, ocorrencias, documentos, assembleias, mural, mensagens, reservas, perfil
  admin/                  layout, painel, empresa, registos, definicoes (painel da plataforma)
  partials/               marca, email, mural, mensagens, ocorrencia, declaracao, convocatorias-papel, form-ocorrencia, cartoes-ocorrencia, perfil-dados, perfil-password, perfil-google, perfil-dois-passos, dois-passos-opcao, app-instalar, notificacoes, google-botao, equipa-form
assets/css/               condu.css (design system), admin.css, fontes.css
assets/js/condu.js        Confirmações, autosubmit, simulador, push, lightbox. Sem dependências próprias; carrega o pdf.js só quando há PDF
assets/lib/pdfjs/         pdf.js 6.5.438 (build legacy, Apache 2.0, LEIAME.txt com a integridade do npm), em .js para o Apache o servir como JavaScript
ferramentas/empacotar.sh  Cria o ZIP do plugin com a pasta condu/ (fora do ZIP)
.github/workflows/        pacote.yml: condu.zip em Releases a cada tag (fora do ZIP)
assets/fonts/             Inter e Plus Jakarta Sans (woff2, licenças incluídas)
assets/img/               Ícones da app (192, 512, maskable 512, apple-touch-icon 180) e badge-96 (monocromático, das notificações), gerados a partir do logótipo
```

## Arquitetura e convenções

- **Namespace** `Condu`. O autoload em `condu.php` converte `Condu\Nome_Classe` em `includes/class-nome-classe.php`. Classes novas seguem essa regra.
- **Classes estáticas** com `init()` chamado em `Plugin::__construct()`. `Admin::init()` só corre em `is_admin()`.
- **Base de dados**: tabelas próprias `{$wpdb->prefix}condu_*`, criadas com `dbDelta` em `Install::schema()`. Usa sempre `condu_table()` e a classe `Db`. Para alterar o esquema, muda `schema()` e sobe `CONDU_DB_VERSION` em `condu.php`; `Install::maybe_upgrade()` corre em cada carregamento e reaplica o esquema quando a versão muda.
- **Valores monetários** em `decimal(…,2)`, não em cêntimos.
- **Formulários**: abrem com `condu_form_open( 'acao' )`, que envia para `admin-post.php` com `action=condu_acao`, nonce `_condu_nonce` e o URL de regresso em `_condu_back`. O tratamento está em `Actions::a_acao()`. Para criar uma ação nova:
  1. acrescenta o nome a `Actions::GESTAO` (precisa de `pode_escrever` sobre o condomínio, validado em `dispatch()`) ou a `Actions::GERAIS` (só exige sessão iniciada; as permissões verificam-se dentro do método);
  2. cria `private static function a_acao(): void`;
  3. termina com `self::back( 'Mensagem', 'sucesso|erro|aviso|info', $url_opcional )`. Se o método não sair, `dispatch()` devolve "Guardado.".

  As ações que correm sem sessão (registo, recuperação e definição da palavra-passe, Google e código de entrada) ficam em `Actions::PUBLICAS`. Num erro de validação, usa `self::back( 'Mensagem', 'erro', '', 'nome_do_campo' )` ou um `WP_Error` com `array( 'campo' => … )`: o formulário volta preenchido (transiente `condu_old_<id>`, até 64 KB, sem palavras-passe nem ficheiros), aberto e com o campo assinalado. Só os campos feitos com `condu_field` são repostos; fecha formulários longos com `condu_form_close()` e abre o `<details>` à volta com `condu_form_falhou()`.
- **Mensagens**: `Actions::back()` grava-as num transiente com `condu_flash_url()` e redireciona com `?condu_flash=<id>`. `condu_flash()` mostra-as uma vez e só ao mesmo utilizador.
- **Administrador da plataforma**: `Access::pode_gerir()`, `pode_escrever()` e `condominios_geridos()` dependem só de `Access::empresa()` (dono ou membro); `Access::is_admin()` não dá acesso a nada de condomínio. `is_admin()` serve só o wp-admin, as ações de `Actions::PLATAFORMA` e o detalhe dos erros da base de dados. O papel administrator mantém a capacidade `condu_gerir`, que não dá acesso a nada por si. Não reintroduzas ramos `is_admin()` em permissões de condomínio, documentos, downloads ou exportação.
  - `Frontend::area()` decide por esta ordem: empresa do utilizador (área da empresa), frações do utilizador (área do condómino), `condu_admin` (`Frontend::area_admin()`, painel da plataforma) e, por fim, os ecrãs de bloqueio.
  - Painel da plataforma: `templates/admin/layout.php` com o perfil de shell `plataforma`; vistas `painel`, `empresa` (`&e=ID`), `registos` e `definicoes`; qualquer outra mostra o painel. Só totais, nunca dados de condóminos.
  - Ações em `Actions::PLATAFORMA` (`plataforma_empresa_estado`, `plataforma_registo`); `dispatch()` exige `condu_admin`. A lógica é partilhada com o wp-admin: `Empresas::mudar_estado()` (com `Empresas::ESTADOS`) e `Registos::operar()`, que gravam no registo de auditoria.
  - Totais com `Billing::totais_por_empresa()` (3 consultas agregadas, seja qual for o número de empresas). `Billing::subscricao_do_mes()` aplica as regras de `faturar()`.
  - **Acesso de suporte** (não implementado): se um dia for preciso que o administrador veja um condomínio, o acesso tem de ser temporário, só de leitura, autorizado pela empresa e guardado no registo de auditoria.
- **Permissões**: nunca confies no ID que vem do formulário. Usa `Access::pode_gerir()`, `pode_escrever()`, `pode_ver()`, `e_condomino_de()`, `e_dono_fracao()`. `Actions::condominio_de_objeto()` deduz o condomínio a partir de todos os objetos enviados (fração, quota, pagamento, publicação, ocorrência, etc.) e recusa se apontarem para condomínios diferentes ou não baterem com o `c` enviado. Um objeto novo que uma ação de `GESTAO` receba tem de entrar nesse mapa.
- **Equipa da empresa** (`Condu\Equipa`, tabela `empresa_membros`):
  - O titular é o `owner_user_id` (`Access::e_titular()`): tem sempre acesso total e é o único que gere a equipa, a subscrição (`empresa_subscrever`), os dados da empresa e a exportação.
  - Os funcionários têm `papel = funcionario`, `estado` (`ativo` ou `suspenso`), `permissoes` (JSON área => nível) e `condominios` (JSON de IDs; vazio é todos). Membros antigos com `permissoes` NULL ficam com `completo`.
  - Áreas em `Equipa::AREAS` (`fracoes`, `quotas`, `ocorrencias`, `sinistros`, `assembleias`, `documentos`, `comunicacao`, `definicoes`), cada uma com os separadores do condomínio que cobre; níveis `nenhum`, `ver`, `gerir`; perfis prontos em `Equipa::PERFIS`.
  - `Access::nivel( $area, $c )`, `pode_area( $area, $c, $nivel )`, `pode_escrever( $c, $area )` e `pode_participar( $c, $area )` juntam a área ao estado da empresa. `pode_gerir()` e `condominios_geridos()` respeitam o âmbito. `pode_criar_condominios()`: titular, ou funcionário com `definicoes = gerir` em todos os condomínios.
  - **Cada ação de `GESTAO` tem a sua área em `Equipa::ACOES`**; `dispatch()` exige `pode_escrever( $c, $area )`. Uma ação que não esteja no mapa fica só para o titular. Uma ação nova entra sempre aí.
  - Documentos: `Equipa::areas_do_documento()` diz que áreas abrem cada documento (por exemplo, apólices para `sinistros`, recibos para `quotas`); sem a área `documentos`, `Documentos::lista()` devolve vazio.
  - Ocorrências: `Ocorrencias::area( $o )` devolve `sinistros` quando o funcionário só gere sinistros e a ocorrência tem sinistro.
  - Suspender destrói as sessões (`WP_Session_Tokens`) e `Frontend::area()` mostra um bloqueio. Retirar apaga só a linha do membro.
  - Templates: escondem o que não se pode ver com `pode_area()` e desativam o que não se pode alterar com `pode_escrever( $c, $area )`. O servidor verifica sempre.
- **Tutorial** (`Condu\Tutorial`): na primeira entrada (vista vazia ou painel), `partials/shell` emite os passos em JSON (`#condu-tour-dados`) e o `condu.js` mostra os balões sobre os elementos com `data-tour` (itens do menu com a chave `tour`). Passos sem alvo no ecrã são ignorados. Há um só botão «Saltar tutorial», fixo no canto inferior direito: `Tutorial::html()` emite-o com `condu_button` num `<template id="condu-tour-saltar">` e o `condu.js` clona-o; o balão nunca o tapa e some no último passo. Saltar ou concluir envia a ação geral `tutorial` por `sendBeacon` e grava a meta `condu_tutorial`. «Ver tutorial» está no cartão `partials/tutorial-rever` (Definições da empresa e Perfil do condómino), escondido até o `condu.js` o mostrar (`data-condu-tour-item`); não volta ao menu do utilizador.
- **Frações desativadas** (`fracoes.ativa = 0`) não contam para quotas, permilagem, subscrição nem acesso: `Access::condominos_do_utilizador()` só junta frações ativas.
- **Plugins de segurança na entrada**: o formulário de `templates/login.php` envia para o `wp-login.php` (endereço filtrado, hoje `/entrar/`) e corre `do_action( 'login_form' )` dentro do formulário, para o Turnstile e outros porem os seus campos. O template troca `data-size="normal"` por `data-size="flexible"` no HTML recolhido, para o Turnstile ocupar a largura do formulário; o CSS limita-o a 380 px, porque acima disso a Cloudflare corta a borda direita dentro do iframe (num shadow root fechado, por isso o CSS não chega ao iframe). Abaixo de 300 px (o mínimo da Cloudflare), o `condu.js` fixa-o em 300 px, encolhe-o com `transform: scale()`, compensa a altura com margem negativa e põe `.condu-auth__extra--escala` (com um `ResizeObserver`). Sem isso, o Turnstile recusa no filtro `authenticate` (prioridade 21) e a entrada falha com a palavra-passe certa. `Entrada::login_falhou()` mostra «Email ou palavra-passe incorretos» só com códigos de credenciais; com outros códigos (por exemplo, `cfturnstile_error`) mostra a mensagem do plugin.
- **Entrada**: `Condu\Entrada` (`includes/class-entrada.php`) trata da entrada falhada, da recuperação e da definição da palavra-passe em vistas do CONDU (`vista=recuperar`, `vista=definir-palavra-passe`). Uma ligação para definir a palavra-passe usa sempre `Entrada::url_definir()`, nunca `wp-login.php?action=rp`. A página de termos fica em `condu_settings` (`pagina_termos`). Para iniciar uma sessão sem palavra-passe (código, Google) usa `Entrada::iniciar_sessao()`, que corre o `wp_login`.
- **Duas formas de entrar** (empresas, titulares e funcionários, e condóminos): Google, ou palavra-passe com código por email.
  - **Regra dos administradores**: as contas com `edit_posts` ou `condu_admin` (`Google::excluido()`) nunca entram pelo Google, não recebem o código e não veem o cartão da verificação em dois passos do CONDU; ficam com a palavra-passe e o 2FA do Wordfence. Se entrarem pelo formulário do CONDU com o 2FA ativo, `Entrada::segundo_fator()` abre a vista do código da app do CONDU (só quando `pedido_do_condu()`; no `wp-login.php` fica a janela do Wordfence). As mensagens de erro nunca dizem que a conta é de administração nem onde se entra (`Google::MSG_ADMIN` é genérica). O Wordfence está ativo desde dezembro de 2026 (estava inativo em novembro); falta confirmar se o 2FA está configurado nas contas de administração. As contas sem `condu_gerir` nem `condu_condomino` (`Google::do_condu()`, por exemplo clientes do WooCommerce) também ficam de fora.
  - **Google** (`Condu\Google`): Google Identity Services no navegador (`gsi/client`, handle `condu-google`, carregado por `Google::botao()` só na entrada, no registo, no convite e no perfil), botão com `renderButton` e ID token enviado no formulário de `partials/google-botao` (campo `credential`). O servidor valida com as chaves de `oauth2/v3/certs` (JWK convertidas em PEM, transiente `condu_google_chaves` pelo `Cache-Control`; sem OpenSSL, `tokeninfo`): `aud` = Client ID, `iss` do Google, `exp` no futuro, `email_verified` e `nonce`. Contra pedidos de outros sítios: nonce do formulário, `mesma_origem()` e o `g_csrf_token` (o `condu.js` escreve um valor aleatório no cookie, no campo e no `nonce` do token; os três têm de ser iguais). Sem fluxo de código OAuth nem segredo do cliente. O Client ID fica em `condu_settings` (`google_client_id`); vazio, nada aparece.
  - **Ações**: públicas `google_entrar` (nunca cria contas), `google_registo`, `google_registo_concluir`, `google_registo_cancelar`, `google_convite` (só com o email do convite; anula a chave com `Entrada::anular_chave()`); gerais `google_ligar` e `google_desligar`.
  - **Metas de utilizador**: `condu_google_sub` (ligação; procura-se sempre primeiro pelo sub, depois pelo email confirmado), `condu_google_email` (só para mostrar) e `condu_password_definida` (`'0'` quando a pessoa nunca escolheu palavra-passe: contas criadas por `Empresas::criar()`, `Condominios::utilizador()` e pela Equipa; passa a `'1'` ao confirmar o registo, definir ou mudar a palavra-passe ou entrar com ela; sem a meta, as contas antigas contam como tendo). Sem palavra-passe, `perfil_password` não pede a atual e `google_desligar` recusa.
  - **Código por email** (`Entrada::segundo_fator()`, filtro `authenticate` com prioridade `PHP_INT_MAX - 1`): com a palavra-passe certa, as contas de empresa e condómino não ficam com sessão. Fica um pedido no transiente `condu_cod_<id>` (utilizador, HMAC do código, validade, tentativas, envios, lembrar, destino), com o `<id>` só no cookie `HttpOnly` `condu_codigo`, e abre-se `vista=codigo` (`templates/codigo.php`). Ações públicas `codigo_confirmar` (só com o código certo chama `wp_set_auth_cookie`) e `codigo_reenviar`. Regras: 10 minutos, 5 tentativas no total por entrada (os reenvios não as repõem), reenvio só ao fim de 60 segundos, até 5 envios, 10 pedidos por hora por conta. Email `Emails::codigo_entrada()`. Abrange o formulário do CONDU, o `wp-login.php` e o `wp_signon()` (por exemplo, a minha conta do WooCommerce), porque intercetar só o formulário do CONDU deixava contorná-lo; ficam de fora o XML-RPC, a REST API, as palavras-passe de aplicação (`application_password_did_authenticate`), o WP-CLI, o cron e os administradores. Em AJAX devolve um erro a mandar usar a página do CONDU. Liga-se em `condu_settings` (`codigo_email`, ligado por omissão) e depende do envio de email.
- **Verificação em dois passos** (`Condu\Dois_Passos`, desde a 0.10.0): TOTP com app de autenticação. Os segredos ficam na tabela do Wordfence; o CONDU usa a API pública das classes `WordfenceLS\Controller_Users` (`can_activate_2fa`, `has_2fa_active`, `requires_2fa`, `deactivate_2fa`, `regenerate_recovery_codes`, `recovery_code_count`) e `WordfenceLS\Controller_TOTP` (`check_code`, `activate_2fa`, `validate_2fa`), sempre atrás de `Dois_Passos::disponivel()` (classes e métodos existem e `is_2fa_enabled()`). Sem Wordfence, tudo isto desaparece e a entrada fica como antes.
  - **Entrada**: `Dois_Passos::guardar_candidato()` (filtro `authenticate`, prioridade 24, entre o Turnstile e o Wordfence) guarda o utilizador com a palavra-passe certa. O Wordfence (25) troca-o por `wfls_twofactor_required` quando falta o código; `Entrada::segundo_fator()` apanha esse erro e chama `Entrada::pedir_app()`, que grava o pedido `condu_cod_<id>` com `tipo = app` e abre `vista=codigo`. A ação `codigo_confirmar` valida com `Dois_Passos::validar()` (código da app ou de recuperação, que o Wordfence marca como usado). Com a verificação ativa, o código por email nunca é enviado.
  - **Dispositivo lembrado**: com «Allow remembering device» no Wordfence (`Dois_Passos::dias_lembrar()` > 0), a vista do código da app mostra a caixa `lembrar_dispositivo`; `a_codigo_confirmar` chama `Dois_Passos::lembrar()` (`Controller_Users::remember_2fa`, cookie `wfls-remembered-*` do Wordfence). `Dois_Passos::lembrado()` (`has_remembered_2fa`) deixa passar sem código em `Entrada::segundo_fator()` e em `Entrada::entrar()`.
  - **Entradas sem palavra-passe** (Google, convite com o Google, ligação para definir a palavra-passe): usam `Entrada::entrar()`, que pede o código da app quando a verificação está ativa e senão chama `iniciar_sessao()`. Uma entrada nova destas usa sempre `entrar()`.
  - **Perfil**: `partials/perfil-dois-passos` (Definições da empresa, Perfil do condómino, âncora `#dois-passos`), ações gerais `dois_passos_iniciar`, `dois_passos_ativar`, `dois_passos_cancelar`, `dois_passos_desativar` e `dois_passos_codigos`. O segredo por confirmar fica 15 minutos no transiente `condu_2p_<user>`; os códigos de recuperação novos ficam em `condu_2p_cod_<user>` e o cartão mostra-os uma vez. O código QR usa o `jquery.qrcode` do Wordfence (`WordfenceLS\Model_Asset::js()`, handle `condu-qr`); sem ele, fica a chave em base32 e a ligação `otpauth://`.
  - **Registo**: `partials/dois-passos-opcao` (campo `dois_passos`) na confirmação do registo, no registo com o Google e na definição da palavra-passe; `Actions::depois_do_registo()` leva ao perfil com o código QR à vista.
  - **Obrigatória**: com o papel em «Required» no Wordfence, não se desativa; no período de adaptação, `Dois_Passos::aviso()` mostra no topo da área a data limite. Depois dela, o Wordfence recusa a entrada (`wfls_additionalauth_blocked`, traduzido em `Entrada::recusa_de_plugin()`).
  - Os papéis `condu_empresa` e `condu_condomino` têm de estar aceites em Wordfence › Login Security › Settings › 2FA Roles.
- **App (PWA)** (`Condu\App`, desde a 0.12.0): sem plugin de PWA, porque o WordPress não escreve ficheiros no servidor e o domínio é partilhado com outros grupos.
  - `App::servir()` (gancho `parse_request`) responde a `home_url( '/?condu_pwa=manifest|sw|offline' )`. O service worker sai com `Service-Worker-Allowed` e âmbito `App::ambito()` (a pasta do sítio), sem cache HTTP.
  - `App::cabecalho()` (`wp_head`, só em `Frontend::e_pagina_app()`) põe o manifesto, as etiquetas da Apple e `<meta name="condu-sw">`, que o `condu.js` usa para registar o service worker.
  - Cache: nome `condu-<md5 do home_url>-<CONDU_VERSION>`; guarda só a página sem ligação e os recursos em `CONDU_URL/assets/` (primeiro da cache). As navegações vêm sempre da rede e, sem ligação, devolvem a página sem ligação. **Nunca guardes HTML da área na cache**: a Cache Storage é da origem inteira, partilhada pelos sítios dos outros grupos.
  - Definição `app` (CONDU › Definições › Entrada). Desligada, o manifesto dá 404 e o `?condu_pwa=sw` serve um service worker que apaga as caches com o prefixo e se anula.
  - Cartão `partials/app-instalar` (Definições da empresa e da plataforma, Perfil do condómino): o `condu.js` mostra-o fora da app instalada, com o botão de `beforeinstallprompt` ou as instruções do Safari.
- **Notificações push** (`Condu\Push`, desde a 0.13.0): Web Push com VAPID, sem bibliotecas.
  - Chaves P-256 geradas uma vez na opção `condu_push_vapid` (sem autoload; a privada em PEM nunca sai do servidor). Cifra RFC 8291 (`aes128gcm`: `openssl_pkey_derive`, `hash_hkdf`, AES-128-GCM) e JWT ES256 (RFC 8292, assinatura DER convertida em R||S). `Push::cifrar()` foi validada com o vetor do anexo A do RFC 8291. `Push::disponivel()` exige o OpenSSL com curvas elípticas.
  - Tabela `push` (uma linha por browser: `endpoint`, `endpoint_hash` único, `p256dh`, `auth`; até 10 por conta). O endpoint só se aceita dos serviços de `Push::ANFITRIOES` (FCM, Apple, Mozilla, Windows), para o servidor não fazer pedidos a endereços arbitrários, e envia-se com `wp_safe_remote_post` e `Urgency: high`. Só 404 e 410 apagam a subscrição: o FCM e a Apple respondem 403 quando recusam o JWT, e apagar nesse caso perdia todas as subscrições por um problema do servidor (desde a 0.13.1).
  - Avisos: `Push::enviar( $user_ids, $tipo, $titulo, $texto, $url, $tag = '' )` põe uma linha por destinatário em `push_fila`, agenda `condu_push_enviar` e regista `Push::processar_no_fim()` no `shutdown`, que envia logo (com `fastcgi_finish_request`, até 15 s; como módulo do Apache, até 4 s, porque atrasa a resposta). O WP-Cron fica de reserva, porque o loopback pode falhar e, sem visitas, a tarefa não corre. `Push::processar( $tempo )` envia lotes de 50 e volta a agendar-se; cada aviso é reservado com um DELETE antes de sair (o cron e o fim de um pedido podem correr ao mesmo tempo). O tempo confere-se antes de cada browser; um aviso que fique a meio volta à fila com a chave `_subs` (IDs dos browsers que faltam), que se retira antes de cifrar.
  - Resultado: `Push::entregar()` devolve `array( codigo, motivo )` e grava o último envio e a última falha na opção `condu_push_estado` (sem autoload, nunca com o endpoint); as falhas vão para o registo do WooCommerce (origem `condu`). `Push::diagnostico()` alimenta o bloco em CONDU › Definições › Entrada. `Push::testar_conta( $uid )` envia logo a todos os aparelhos de uma conta, sem fila nem preferências, e devolve o resultado de cada um; usa-o o bloco «Notificações push: teste» em CONDU › Definições (wp-admin, `Admin::push_testar()`, ação `condu_admin_push_testar`, resultado no transiente `condu_push_teste_<admin>`). Desde a 0.14.0 não há teste no cartão do perfil. Fica de fora o utilizador da sessão, quem não tem subscrições e quem desligou o tipo. As preferências guardam-se como tipos **desligados** (meta `condu_push_desligados`; sem meta, todos ligados), para os tipos novos chegarem ligados; `Push::desligados()` migra a meta antiga `condu_push_tipos` (tipos ligados) na primeira leitura e apaga-a. Avisos com mais de um dia apagam-se.
  - Tipos em `Push::TIPOS`: `quotas`, `ocorrencias`, `assembleias`, `mural`, `mensagens`, `documentos`, `reservas` e `conta` (só o titular: experiência, estado da empresa, por `Empresas::avisar_titular()`). A `$tag` (por exemplo `ocorrencia-<id>`, `mensagens-<de>`, `atraso-<fracao>`) faz o aviso novo substituir o anterior no aparelho. Os URLs levam sempre o `c` e, quando há, a âncora (`#m-<id>`, `#n-<id>`, `#k-<id>`): usa `Emails::url_condomino()` e `Emails::url_ocorrencia()`.
  - Os avisos saem dos métodos de `Condu\Emails` (recibo, quotas emitidas, pagamento não concluído ou anulado, `lembrete_atraso()` (um por fração e por corrida), alerta de dívida, ocorrências, declaração, mural, mensagem), antes da verificação do canal da fração (o push não é correspondência, RN06), de `Assembleias::convocar()` e `arquivar_ata()`, de `Documentos::emitir_declaracao()` e `avisar_documento_fracao()` (só documentos arquivados pela empresa para uma fração, não em `registar()`), de `Comunicacao` (comentários, respostas, publicação removida, reserva cancelada), de `Ocorrencias` (notas, respostas, ocorrência na fração ou nas partes comuns, obra em curso para o responsável de prédio, `Condominios::responsavel_ativo()`) e de `Condu\Lembretes::diario()`. A empresa recebe pela `Push::equipa( $c, $area, $nivel = 'ver' )`: titular e funcionários ativos com a área (no nível pedido) e o condomínio no âmbito; nas ocorrências, `Ocorrencias::equipa( $o, $nivel )` usa a área certa (`sinistros` ou `ocorrencias`) e `Ocorrencias::acompanham( $o )` dá, do lado dos condóminos, quem reportou, os condóminos da fração e quem escreveu notas públicas. Uma notificação nova usa sempre `Push::enviar()` com um texto **sem valores, nomes nem frações** (aparece no ecrã bloqueado).
  - Browser: `App::cabecalho()` põe `<meta name="condu-push">` (chave pública, `admin-post.php`, nonce `condu_push`, hash da conta). Ação geral `push` (JSON, `op` = `subscrever`, `verificar`, `cancelar`) e `push_preferencias` (formulário). Em cada página, o `condu.js` confere a subscrição: `outro` (de outra conta) anula-a; `novo` volta a guardá-la só se a marca `condu-push` do `localStorage` for desta conta. Ao carregar em Sair, cancela-a no servidor. O service worker trata `push`, `notificationclick` (só abre URLs dentro do âmbito) e `pushsubscriptionchange`; o `install` guarda cada recurso à parte e chama sempre `skipWaiting()`, para um pedido falhado não deixar o service worker antigo sem `push`. No `condu.js`, `pronto()` regista o service worker e espera pelo `ready` até 15 s (o `ready` nunca falha sozinho); uma resposta da ação que não seja JSON (nonce ou sessão expirados) conta como erro.
  - Para testar, quem provoca o evento tem de ser outra conta noutro aparelho: `Push::enviar()` exclui o utilizador da sessão (por exemplo, o condómino que paga com cartão não recebe «Pagamento recebido», porque o regresso do Checkout corre na sessão dele). Uma publicação nova do mural só avisa quando é oficial; o email do lembrete de quota só sai nas frações com canal digital, o push sai em todas.
  - Cartão `partials/notificacoes` (Definições da empresa, Perfil do condómino; a plataforma não recebe avisos). Definição `notificacoes` em CONDU › Definições › Entrada, que depende da `app`.
  - A permissão de notificações do browser é da origem inteira, partilhada com os sítios dos outros grupos; só um domínio próprio resolve isso.
- **Conversas, notas e comentários** (desde a 0.14.0, `CONDU_DB_VERSION` 9):
  - **Mensagens** (`Comunicacao`, tabela `mensagens` com `resposta_a`, `editado_em`, `apagado_em`; o `assunto` fica só nas antigas): conversas por pessoa dentro do condomínio. `Comunicacao::destinatarios( $c )` (uma consulta) dá a empresa gestora (o titular), o responsável de prédio e os vizinhos com a partilha de contactos (RN22); quem gere com a área `comunicacao` escreve a todos os condóminos. `pode_conversar()` deixa também responder a quem já escreveu. `conversas()`, `fio( $c, $com )` (`FIO` mensagens por página) e `marcar_lidas( $c, $com )`. Vista `vista=mensagens&c=…&com=<user_id>`; o `partials/mensagens` usa `condu_preparar_utilizadores()` (cache dos utilizadores e das imagens de perfil numa consulta).
  - **Notas das ocorrências** (`ocorrencia_notas` com `resposta_a`, `editado_em`, `apagado_em`): `Ocorrencias::comentar()` grava e avisa (`avisar_nota()`, `destinatarios()`). Uma resposta a uma nota interna fica interna; um condómino não responde a notas internas (`nota_para_resposta()`). Os anexos continuam na linha da nota (`sem_anexos()`, `linhas_anexo()`); uma nota só com anexo cita-se como «Anexo».
  - **Comentários do mural** (tabela `mural_comentarios`: `publicacao_id`, `condominio_id`, `autor_user_id`, `texto`, `resposta_a`, `editado_em`, `apagado_em`, `removido`, `removido_por`, `removido_em`): `Comunicacao::comentar()`, `comentarios_resumo( $ids )` (os `COMENTARIOS_RESUMO` mais recentes de cada publicação e o total, numa consulta com `ROW_NUMBER()`, que o MariaDB 11 tem) e `comentarios( $pid )` (até `COMENTARIOS_MAX`). A publicação aberta usa o parâmetro `publicacao`, nunca `p`, que o WordPress interpreta como o ID de um artigo. Avisa o autor da publicação; nos avisos oficiais, a equipa com a área `comunicacao`.
  - **Responder**: o parâmetro `responder=<id>` no endereço põe a citação por cima do formulário (`condu_citacao()`) e o campo `resposta_a`; o servidor confirma que o original é do mesmo fio. Quem escreveu o original recebe «Nova resposta». Uma citação de algo removido não mostra o autor.
  - **Editar e apagar**: só o autor, até `Comunicacao::PRAZO` (5 minutos), com UPDATE condicional que confere o autor e o prazo na própria gravação (`no_prazo()`, `limite_prazo()`, relógio de `condu_now()`). Os comentários do mural apagam-se a qualquer momento; a empresa remove-os (`pode_remover_comentario()`, `remover_comentario()`, exclusão lógica). Apagar limpa o texto (minimização) e deixa a linha, para as respostas. No JS, `data-condu-prazo` esconde os botões quando o prazo acaba, com `data-condu-agora` (hora do servidor), para não depender do relógio do aparelho.
  - Ações gerais: `mensagem_enviar` (`c`, `com`, `texto`, `resposta_a`), `mensagem_editar` e `mensagem_apagar` (`mensagem`), `ocorrencia_nota_editar` e `ocorrencia_nota_apagar` (`nota_id`), `mural_comentar` (`publicacao`, `texto`, `resposta_a`), `mural_comentario_editar`, `mural_comentario_apagar` e `mural_comentario_remover` (`comentario`). Todas exigem `pode_participar()` para escrever. `TEXTO_MAX` = 5000 caracteres.
- **Selo da empresa** (desde a 1.0.0): `Access::organizacao( $user_id, $c )` devolve `array( 'tipo' => 'empresa'|'plataforma', 'nome' )` para o titular e os funcionários não suspensos da empresa que gere o condomínio (uma consulta por condomínio e pedido) ou para quem tem `condu_admin` sem empresa. `condu_selo( $user_id, $c, $nome )` desenha-o; quando `$nome` é o próprio nome da empresa, diz «Empresa gestora». Usa-se nas mensagens (lista, cabeçalho e balões), nas notas das ocorrências, em «Reportada por» e no mural. Nunca o deduzas do nome de apresentação: é isso que o torna fiável. `Comunicacao::destinatarios()` dá ao titular só o nome da empresa, sem «(empresa gestora)».
- **Anexos e pré-visualização** (desde a 1.0.0):
  - `Documentos::url( $id, $modo )`: `''` (abre no browser quando `Documentos::previsao()` o permite), `'mini'` (miniatura das imagens) ou `'descarregar'` (sempre `attachment`). O nonce é o mesmo; `download()` confere sempre `pode_abrir()`.
  - `Documentos::previsao( $doc )`: `imagem` (JPG, PNG), `pdf` ou `html` (recibos e declarações); vazio nos outros.
  - Miniatura das imagens: `Documentos::miniatura()` cria com `wp_get_image_editor()` um JPEG de 480 px em `condu-private/miniaturas/<id>-<md5 do ficheiro>.jpg` no primeiro pedido (sem EXIF); imagens pequenas ou com mais de 25 MP servem o original. Cache `private, max-age=86400` (o endereço muda com o nonce).
  - Apresentação: `condu_anexo( $doc, $grupo )` (cartão com miniatura), `condu_ligacao_documento( $doc, $texto, $grupo )` (ligação de texto) e `condu_atributos_previsao()` (`data-condu-ver`, `data-condu-titulo`, `data-condu-descarregar`, `data-condu-galeria`). O documento já tem de ter passado por `pode_abrir()`. As notas das ocorrências guardam os anexos como linhas «Anexo: documento #N»; o template mostra `Ocorrencias::sem_anexos()` e os cartões por baixo.
  - `condu.js`: as miniaturas dos PDF (`data-condu-pdf`) desenham-se com o pdf.js quando a caixa aparece no ecrã (IntersectionObserver sobre a caixa, porque a do canvas fica escondida enquanto vazia), duas de cada vez, e não com a poupança de dados. O pdf.js carrega-se com `import()` dentro de `new Function`, para um browser sem módulos não deixar de correr o resto do ficheiro; os endereços vêm de `conduCfg.pdfjs`. No pdf.js 6 um documento fecha-se com `pdf.loadingTask.destroy()` (`fecharPdf()`).
  - Lightbox: `<dialog>` com `showModal()` dentro de `.condu`, galeria pelo `data-condu-galeria`, setas, Esc, clique fora, deslizar o dedo nas imagens e `history.pushState` para o Voltar do telemóvel a fechar. PDF num iframe quando `navigator.pdfViewerEnabled` e o ponteiro não é tátil; senão, páginas do pdf.js (até 50). Recibos num iframe com `sandbox`.
  - Ao mudar o `condu.js`, sobe sempre `CONDU_VERSION`: o service worker serve os recursos de `assets/` da cache pelo endereço com `?ver=`.
- **Listas e consultas**: para não fazer uma consulta por linha, usa `Quotas::pagos()`, `Quotas::recibos()`, `Condominios::condominos_atuais()`, os contadores agregados (`Condominios::contar_fracoes`, `Ocorrencias::contar_por_condominio`, `Quotas::dividas_por_condominio`) e `Db::por_blocos()` para percorrer muitas linhas. `Db::count()` faz `SELECT COUNT(*)`.
- **Recibos**: `Quotas::confirmar_pagamento()` usa um UPDATE condicional e só a primeira confirmação chama `Documentos::emitir_recibo()`, que numera por condomínio e arquiva um HTML na pasta privada. `Quotas::anular_pagamento()` só serve para pagamentos manuais.
- **Estados da empresa**: `experiencia` (30 dias, sem cartão), `ativa`, `consulta` (só leitura, depois da experiência), `cancelada`. Só `experiencia` e `ativa` podem escrever.
- **Frontend**: tudo vive em três shortcodes, `[condu_area]`, `[condu_registo]` e `[condu_simulador]`, criados como páginas na ativação. Os IDs das páginas ficam em `condu_settings` (`pagina_area`, `pagina_registo`, `pagina_simulador`). A navegação usa `condu_url( array( 'vista' => …, 'c' => …, 'tab' => … ) )`.
- **Documento próprio e shell**: nas páginas com os shortcodes, `Frontend::template_app()` (filtro `template_include`) troca o template do tema por `templates/app.php`, sem cabeçalho nem rodapé do tema; a barra de administração fica escondida e as folhas de estilo que não começam por `condu` são retiradas (exceções no filtro `condu_estilos_permitidos`). Todas as vistas usam `Frontend::shell()` (`partials/shell`, `shell-barra`, `shell-nav`, `shell-utilizador`): barra superior com o menu do utilizador e Sair, menu lateral recolhível (estado em `localStorage` `condu-nav`) e gaveta em ecrãs estreitos. Os ecrãs bloqueantes usam `Frontend::bloqueio()`.
  - **Regresso ao site**: `condu_url_site()` devolve `home_url( '/' )` (filtro `condu_url_site`), ou vazio na própria página inicial. Na barra do perfil `publico` há a ligação «Voltar ao site» (`.condu-bar__voltar`, ícone `inicio`, à direita, antes das ligações de acesso e separada delas por `.condu-bar__sep`; só o ícone abaixo de 520 px). Não a ponhas à esquerda do logótipo: aí a seta lê-se como o «voltar» do navegador e o logótipo muda de sítio entre as páginas públicas e as da área; sem sessão, o logótipo da barra e o do painel da marca (`auth-marca`) levam a essa página; com sessão, o da barra leva a `condu_url()`. Os outros perfis têm «Ir para o site» no menu do utilizador. Não uses `history.back()`: quem chega por uma ligação de email não tem histórico.
  - `Access::deny()` mostra uma página completa do CONDU (`templates/documento.php`) fora do wp-admin. Para acrescentar uma vista à empresa, junta a chave a `$vistas` e um item a `$grupos` em `templates/empresa/layout.php`; as secções do condomínio estão em `Frontend::seccoes_condominio()`.
- **Templates** carregados com `condu_template( 'pasta/nome', $vars )`, que faz `extract()` e devolve HTML.
- **Design system** (versão 0.2.0, estilo SaaS com o azul-marinho da marca). Usa estes componentes em vez de HTML solto. Correspondem ao Figma do projeto, mas os tokens novos da 0.2.0 ainda não foram passados para lá.
  - `condu_button( $texto, $estilo, $attrs )`: estilos `primario`, `secundario`, `fantasma`, `perigo` e `claro` (para fundos escuros). Chaves `icon` e `icon_fim`.
  - `condu_field( array )`: chaves `sufixo` ('€', '%') e `largo`. Os ids saem de um contador e são únicos no pedido.
  - `condu_alert`, com ícone por tipo; `condu_badge`, incluindo `urgente`.
  - `condu_empty( $titulo, $texto, $ilustracao, $acao_html, $compacto )`, para estados vazios com ilustração SVG (`templates/partials/ilustracao.php`).
  - `condu_icon( $nome, $tam )`, com ícones SVG de traço em `Condu\Icons` (`includes/class-icons.php`).
  - `condu_count( $n, $texto_sr )` e `condu_iniciais( $nome )`.
  - `Frontend::hero( array )`: cabeçalho com gradiente, saudação, progresso, ações e indicadores (`templates/partials/hero.php`).
  - `Frontend::stat( …, array( 'icone', 'tom' ) )`, com tom `vidro` para o hero; `Frontend::table( …, array( 'num' => índices ) )`; `Frontend::tabs( …, $icones )`.
  - A entrada e o registo usam `condu--auth` com `templates/partials/auth-marca.php`.
  - Os tokens semânticos estão dentro de `.condu` e a marca fica fixa em navy. `.condu--tema` faz seguir a paleta do Blocksy.
  - Na página da área, no Blocksy, convém pôr a largura total e desligar o título da página.
  - Depois de mudar CSS ou JS, sobe `CONDU_VERSION` para os browsers não usarem a versão em cache.
- **Definições** em `condu_settings()`, opção `condu_settings`, com valores por omissão no próprio código.
- **Tarefa diária** `condu_diario` (WP-Cron, 06:00) faz, por esta ordem:
  1. aplica as mudanças de canal;
  2. emite as quotas do mês;
  3. marca os atrasos e envia os alertas de 90 dias;
  4. fatura o mês anterior, trata do fim das experiências e apaga os registos de empresa por confirmar expirados (`Registos::limpar_expirados`);
  5. envia os lembretes push (`Lembretes::diario()`, chave `lembretes` no resultado): assembleia amanhã, reserva amanhã, prazo da declaração de encargos (RN20), último dia para convocar, ata por arquivar e experiência a terminar. Cada lembrete usa uma janela de um dia exato e a opção `condu_lembretes_dia` (sem autoload) impede que saiam duas vezes no mesmo dia, por exemplo ao correr a tarefa à mão; se o cron falhar um dia, os lembretes desse dia perdem-se;
  6. verifica no Stripe os pagamentos pendentes dos últimos 14 dias (`Quotas::verificar_pagamentos_stripe`, `LIMIT 50`, até 15 s). Fica em último lugar para um Stripe lento não travar o resto.

  Pode correr-se à mão em CONDU › Definições, no wp-admin.
- **Documentos privados** em `wp-content/uploads/condu-private/`, protegidos por `.htaccess`, servidos por `admin-post.php?action=condu_download` depois de verificar quem pede.
- **Perfil e definições**: a empresa tem a vista `vista=definicoes` (`templates/empresa/definicoes.php`) e o condómino a vista `vista=perfil`; ambas usam `partials/perfil-dados` (imagem e nomes) e `partials/perfil-password`. Ações em `Actions::GERAIS`, sempre sobre o utilizador da sessão:
  - `perfil_guardar` (nome a apresentar, nome próprio, apelido, com `wp_update_user`);
  - `perfil_avatar` (multipart, campo `avatar`) e `perfil_avatar_remover`;
  - `perfil_password` (confirma a atual com `wp_check_password`, mínimo de 10 caracteres, termina as outras sessões e renova o cookie com `wp_set_auth_cookie`);
  - `empresa_dados_guardar` (nome, NIF, morada, email de contacto e telefone da tabela `empresas`; só o `owner_user_id` e só em `experiencia` ou `ativa`).

  A imagem de perfil fica em `wp-content/uploads/condu-avatares/` (pasta pública, nome aleatório, recortada a 256 × 256 por `Perfil::enviar_avatar()`) e na meta de utilizador `condu_avatar` = `array( 'url' => …, 'file' => 'condu-avatares/<nome>' )`. JPG, PNG ou WebP até `Perfil::limite()` (2 MB ou menos, se o servidor aceitar menos). `condu_avatar_utilizador()` e `get_avatar()` (filtro `pre_get_avatar_data`) usam essa imagem; sem ela aparecem as iniciais, sem Gravatar. Ao apagar o utilizador, o ficheiro também é apagado. O processamento (validação, recorte, nome aleatório, sem EXIF) está em `Perfil::guardar_imagem()`, partilhado com a imagem do condomínio. No JS, `data-formatos` num campo de ficheiro substitui a lista de formatos da validação geral de `data-maxbytes`.
- **Imagem do condomínio**: coluna `condominios.imagem` (caminho relativo `condu-avatares/<nome>`, na mesma pasta pública das imagens de perfil), desde a 0.8.0 (`CONDU_DB_VERSION` 6). Ações de `GESTAO` `condominio_imagem` (multipart, campo `imagem`) e `condominio_imagem_remover`, na área `definicoes`, com o formulário no cartão «Dados do condomínio» de `tab-definicoes`. `Condominios::guardar_imagem()` apaga a anterior; `Condominios::imagem_url()` devolve vazio se o ficheiro faltar. Para mostrar o condomínio usa sempre `condu_avatar_condominio( $cond, $opcoes )`, que cai nas iniciais de `condu_avatar()` sem imagem; nunca `condu_avatar( $cond->nome )`.
- **Pedidos acima do `post_max_size`**: o PHP descarta o formulário inteiro e o `admin-post.php` chama o gancho genérico `admin_post`; `Actions::pedido_grande()` regressa à página anterior com uma mensagem em vez de uma página em branco.
- **Registo de empresa** (RN01): `Actions::a_registo_empresa` valida com `Empresas::validar()` e chama `Registos::pedir()`, que não cria conta nem recebe palavra-passe.
  - Guarda uma linha em `{prefix}condu_registos_pendentes` (uma por email; do token só o HMAC com `wp_salt('auth')`; 24 horas) e envia `Emails::confirmar_registo()`. Se o email já tem conta, envia `Emails::registo_conta_existente()`. O ecrã é sempre o mesmo (`Frontend::registo` com `condu_enviado`).
  - A ligação `vista=confirmar-registo&chave=…` (em `Entrada::VISTAS`, sem cache, `Referrer-Policy: no-referrer`) mostra os dados e pede a palavra-passe; abri-la não cria nada. A ação pública `registo_confirmar` chama `Registos::confirmar( $chave, $pass, $confirmar )`, que apaga o pendente de forma atómica e chama `Empresas::criar( $dados, wp_hash_password( $pass ) )`.
  - Limites: 10 por hora por IP e 3 por hora por email (`excede_limite/contar_limite` com `$quem`).
  - wp-admin: CONDU › Empresas › Registos por confirmar (`Admin::registo`, nonce `condu_admin_registo_<id>`). «Ativar sem email» usa uma palavra-passe aleatória e envia `Emails::acesso_empresa()`.
  - **Registo com o Google** (coluna `origem` = `google`, desde a 0.9.0): `Registos::pedir_google()` grava nome, email e sub (em `dados`), sem conta; o token fica só no cookie `HttpOnly` `condu_registo_google` e `Frontend::registo()` mostra `templates/registo-google.php`. `Registos::concluir_google()` apaga o pendente de forma atómica, chama `Empresas::criar()` com palavra-passe aleatória, grava morada e email de contacto e liga o sub. Se o email já tiver conta, o ecrã é o do registo normal (`Registos::url_enviado()`) e sai `Emails::registo_conta_existente()`. `por_chave()` filtra pela origem; os pendentes Google não se reenviam nem se ativam no wp-admin, só se apagam.
- **Documentos de cada condómino** (RN08, RN20, RN23): os documentos de uma fração têm `condomino_id` (registo da tabela `condominos`).
  - `Documentos::registar/upload( …, $condomino_id = -1 )`: -1 é o condómino atual; sem fração fica 0. `Documentos::condomino_para( $fracao, array( $user_ids ) )` escolhe o registo de quem envia.
  - Para quem não gere, `pode_abrir()` e `lista()` exigem que `condomino_id` seja um registo ativo do utilizador nessa fração (`Access::registos_no_condominio()`), também na ficha da ocorrência. Um documento de fração com `condomino_id = 0` só a empresa o vê.
  - `Quotas::recibos( $ids, $condominos )` filtra a ligação «Recibo» na área do condómino. As declarações têm `condomino_id` (quem pediu) e `Documentos::declaracao_pendente( $fracao, $condomino )`.
  - A migração `Install::migrar_documentos_condomino()` corre uma só vez (opção `condu_docs_condomino`).
- **Segurança**: sanitiza tudo com os auxiliares `Actions::str/text/int/num/bool/file`, escapa à saída (`esc_html`, `esc_attr`, `esc_url`), usa `$wpdb->prepare`. Os `// phpcs:ignore` existentes marcam pontos já revistos; não acrescentes mais sem razão. As ações de `Actions::PUBLICAS` passam por `Actions::mesma_origem()` em `dispatch()` (com `Sec-Fetch-Site` só aceita `same-origin` e `none`; sem ele recusa um Origin de outro anfitrião; aceita `Origin: null` por causa das páginas `no-referrer`). Não acrescentes ações que iniciem sessão fora de `PUBLICAS`.
- **Estilo de código**: WordPress Coding Standards (tabs, espaços dentro de parênteses, `array()`), PHP 8.0 no mínimo, tipos nos parâmetros e retornos.

## Regras de negócio

As regras vêm do relatório do projeto e estão citadas no código como RN01 a RN23. Antes de alterar comportamento, procura a RN correspondente com `grep -rn "RNxx"`.

| RN | Regra | Onde |
|---|---|---|
| RN01 | Registo da empresa gestora | `Empresas::registar`, `templates/registo.php` |
| RN02 | 30 dias de experiência sem cartão; depois só consulta; exportação sempre disponível | `Empresas`, `Access::pode_escrever`, `Export` |
| RN03 | Subscrição por escalões (0,30 € até 500 frações, 0,20 € até 2000, 0,15 € acima) com mínimo mensal de 19 € | `Billing::subscricao` |
| RN04 | Cancelamento deixa a conta só de consulta, dados exportáveis | `Empresas::cancelar`, `Export` |
| RN05 | Regime de serviço deliberado em assembleia, com ata | `Condominios::impedimentos_regime` |
| RN06 | Correio eletrónico só com consentimento registado em ata; os outros recebem carta | `Assembleias::convocar`, `Emails` |
| RN07 | Mudança de canal produz efeito no mês seguinte | `Condominios::pedir_canal`, `aplicar_canais_pendentes` |
| RN08 | Venda da fração termina o condómino anterior e passa a fração ao papel | `Condominios::transmitir` |
| RN09 | Regimes digital e híbrido exigem responsável de prédio | `Condominios::impedimentos_regime` |
| RN10 | Assembleia à distância só se todos tiverem meios ou a empresa os assegurar | `Assembleias::criar`, `Condominios::pode_reuniao_distancia` |
| RN11 | Fundo comum de reserva de pelo menos 10 % | `Actions::dados_condominio`, `Quotas::calcular` |
| RN12 | Dinheiro liquidado na conta Stripe do condomínio, nunca na plataforma | `Stripe` |
| RN13 | Tarifa do Stripe descontada ao condomínio, nunca somada ao condómino | `Stripe` |
| RN14 | Pagamentos online só depois de aprovados em assembleia | `Actions::a_condominio_pagamentos`, `Stripe::disponivel` |
| RN15 | Quota paga só com confirmação do Stripe | `Stripe::aplicar_sessao`, `Quotas::confirmar_pagamento` |
| RN16 | Comissão de 0,5 % sobre quotas pagas online | `Quotas::confirmar_pagamento`, `Billing::comissao` |
| RN17 | Aviso à empresa quando a dívida se aproxima dos 90 dias, considerando o IAS | `Quotas::alertas_90_dias` |
| RN18 | Despesa ligada a ocorrência, contrato ou rubrica | `Ocorrencias::despesa` |
| RN19 | Obras extraordinárias e de inovação exigem três orçamentos, salvo dispensa | `Ocorrencias::mudar_estado` |
| RN20 | Arquivo de documentos e declaração de encargos (art. 1424.º-A do Código Civil, prazo de 10 dias) | `Documentos` |
| RN21 | Ata assinada com declarações de voto fecha a assembleia | `Assembleias::arquivar_ata` |
| RN22 | Contactos visíveis aos vizinhos só com autorização | `Comunicacao` |
| RN23 | Cada utilizador só vê o seu condomínio | `Access`, `templates/condomino/layout.php` |

## Pagamentos

- O `class-stripe.php` fala diretamente com `https://api.stripe.com/v1/` por `wp_remote_request`, com `Stripe-Version: 2024-06-20`. **Não usa o WooCommerce nem o WooCommerce Stripe Gateway.**
- **Contas ligadas pela API v2.** O Stripe deixou de aceitar `POST /v1/accounts`. `Stripe::request_v2()` fala com `https://api.stripe.com/v2/` (corpo JSON, `Stripe-Version: 2026-11-18.endive`, `Idempotency-Key`). Só a criação e o fecho das contas usam a v2; as cobranças, o Checkout, os `account_links` e o `GET` da conta continuam na v1, que aceita os IDs das contas v2.
- Meios: cartão, Multibanco e débito direto SEPA. As tarifas usadas nas estimativas estão em `Stripe::TARIFAS`.
- Chaves e segredo do webhook ficam na opção `condu_settings`, preenchidos no wp-admin. **Nunca escrevas chaves no código nem as ponhas no Git.**
- Modo de teste por omissão (`stripe_modo = teste`). Sem conta ligada, em teste, cobra na conta da plataforma para se poder experimentar o fluxo.
- **Conta ligada de teste**: `Stripe::criar_conta_teste()` só corre em modo de teste e com uma chave `sk_test_`. Devolve `array( 'acct', 'ativacao' )`. Há dois caminhos, conforme o perfil de plataforma no Stripe:
  1. **Plataforma responsável pelas perdas** (verificada num clique): `POST /v2/core/accounts` com `dashboard none`, `fees_collector` e `losses_collector` = `application`, as capacidades de `configuracao_conta()` (cartão, Multibanco, SEPA e `stripe_transfers`) e a aceitação dos termos pela plataforma; depois `POST /v1/accounts/{id}` com os dados de teste oficiais (`dob 1901-01-01`, `address_full_match`, `file_identity_document_success`, IBAN de teste). Se este segundo pedido falhar, devolve `condu_stripe_parcial`, que aparece como aviso. Nesta combinação o Stripe cobra as tarifas das cobranças diretas à plataforma; como é só em teste, não afeta a RN13.
  2. **Risco gerido pelo Stripe** (o Stripe recusa o caminho 1 com «Set `defaults.responsibilities.losses_collector` to `stripe`», detetado por `perdas_so_stripe()`): `criar_conta_gerida()` cria a mesma conta de produção (`dashboard full`, `fees_collector` e `losses_collector` = `stripe`) com `metadata[condu_teste]=1`, e a ação redireciona para `ligacao_ativacao()`. Aqui o Stripe não deixa a plataforma aceitar os termos (`tos_acceptance_on_behalf_not_allowed`) nem entregar a verificação: preenche-se o formulário do Stripe com os dados de teste que `tab-definicoes` mostra enquanto as cobranças não estão ativas. É a plataforma de teste do grupo, em dezembro de 2026.
  - A conta fica sempre guardada no condomínio logo que o Stripe a cria, mesmo que um passo seguinte falhe.
  - Só serve para testes. Em produção usa-se `ligar_conta()`, que usa os mesmos `criar_conta_gerida()` e `ligacao_ativacao()` (`account_links` v1, com recurso à v2). Aí as tarifas são descontadas ao condomínio (RN13).
  - `apagar_conta_teste()` só fecha contas com `metadata[condu_teste]=1` e em modo de teste: v2 `close`, ou `DELETE` v1 nas contas antigas. Se o Stripe recusar as duas, a mensagem manda limpar o campo «Conta Stripe ligada» e fechar a conta no painel do Stripe.
  - Se o Stripe recusar a v2 na plataforma, a alternativa é ativar o suporte às contas v1 nas definições do Connect, no painel do Stripe.
  - O botão está no separador Definições do condomínio, em `#pagamentos`.
- **Confirmação sem webhook**: há três caminhos, que passam todos por `Stripe::verificar_pagamento()` (RN15).
  - o regresso do Checkout (`regresso()`);
  - o botão «Verificar estado» do condómino (ação `pagamento_verificar`);
  - a tarefa diária.
- **Sessões de Checkout**: `Stripe::expirar_sessao()` fecha a sessão anterior antes de abrir outra e também quando o condómino cancela, para nunca haver duas sessões pagáveis da mesma quota.
- **Webhook**: rota REST `condu/v1/stripe`. O endereço `https://trabalhos.esmad.ipp.pt/~tdw/26-27/nec/wp-group01/index.php?rest_route=/condu/v1/stripe` funciona com qualquer estrutura de ligações; com as ligações `/%postname%/` também responde em `…/wp-group01/wp-json/condu/v1/stripe`. Se o endpoint no painel do Stripe foi criado com o primeiro, não é preciso mudá-lo.
  - Ainda não se confirmou se o servidor aceita pedidos vindos de fora da rede da faculdade. Se não aceitar, usa a Stripe CLI (`stripe listen --forward-to … --forward-connect-to …`) numa máquina dentro da rede, ou confia nos três caminhos acima.
  - Só há um segredo de webhook: chega para a CLI, mas não para dois endpoints configurados no painel.
- **Testar ligação**: em CONDU › Definições, o botão «Testar ligação ao Stripe» faz `GET balance`. A mesma página tem o guia de preparação e os dados de teste. A versão para o grupo está no README.
- `a_empresa_subscrever` passa a empresa a `ativa` sem cobrar nada. É uma simplificação do protótipo.

**Regra de faturação por decidir**: uma empresa em `consulta` (experiência terminada sem subscrever) continua a pagar a subscrição, o escalão ou o mínimo de 19 €. `Billing::subscricao_do_mes()` só isenta `experiencia`, `cancelada` e o plano anual ativo, e `faturar_mes_anterior()` emite a fatura; o painel da plataforma conta-a na receita prevista. Isto contraria a leitura de «depois só consulta» da RN02. A correção está descrita no docblock da função; não a apliques sem o grupo decidir.

**Divergência por decidir**: o relatório do grupo (Quadro 12) prevê WooCommerce para as subscrições e Dokan para os painéis das empresas. O código não usa nenhum dos dois. No servidor, o WooCommerce e o WooCommerce Stripe Gateway estão ativos e o Dokan está inativo. Não alinhes um com o outro sem o grupo decidir; assinala a divergência quando for relevante.

## Ambiente de produção (servidor da faculdade)

- URL: `https://trabalhos.esmad.ipp.pt/~tdw/26-27/nec/wp-group01`
- Caminho no servidor: `/home/tdw/public_html/26-27/nec/wp-group01/`
- **O site está numa subpasta.** Qualquer URL tem de partir de `home_url()`, `get_permalink()` ou `condu_url()`, nunca de `home_url( $_SERVER['REQUEST_URI'] )`.
- Ligações permanentes `/%postname%/` (antes eram simples). A área CONDU é a página 1502 (`/area/`); `?page_id=1502` continua a funcionar. O código não pode depender da estrutura: usa sempre `condu_url()`, `get_permalink()` ou `rest_url()`, que funcionam com as duas.
- Apache 2.4.69 (Debian), PHP 8.4.27, MariaDB 11.8.6
- WordPress 7.1.5, idioma `pt_PT_ao90`, `WP_ENVIRONMENT_TYPE=production`, depuração desligada
- WooCommerce 11.3.1 com HPOS, IVA incluído nos preços, loja em Portugal
- Tema Blocksy 2.1.63 com tema-filho Blocksy Child (tema clássico)
- Plugins ativos: Blocksy Companion, CONDU, Rank Math (com o módulo de mapa do site desligado, ver abaixo), Stackable 3.20.3, WooCommerce, WooCommerce Stripe Gateway 11.2.0 (modo de teste), WPForms Lite
- Desde dezembro de 2026 estão também ativos o Wordfence (sem CAPTCHA na entrada), o Simple Cloudflare Turnstile (na entrada do WordPress) e um plugin que muda o endereço de entrada: `site_url( 'wp-login.php', 'login_post' )` devolve `…/entrar/` e o `wp-login.php` direto dá 404. Confirmado pelo HTML público a 9 de dezembro de 2026.
- Plugins inativos (lista de novembro de 2026): Dokan, GreenShift, Loco Translate, Safe SVG, Payment Gateway Based Fees and Discounts, Site Kit, Newsletter, Easy WP SMTP, Google for WooCommerce, NIF field, WP Consent API, Disable Admin Notices
- **Mapa do site**: todos os mapas do Rank Math (`sitemap_index.xml`, `page-sitemap.xml`, `post-sitemap.xml`, `category-sitemap.xml`) devolvem erro 500; o `llms.txt` e o `main-sitemap.xsl` do Rank Math funcionam. A causa provável é o ambiente (sistema de ficheiros em FTP sem credenciais e 128 MB de memória nos pedidos públicos); não há registos para confirmar. Decisão: módulo de mapa do site do Rank Math desligado e `wp-sitemap.xml` do WordPress, limpo por `Condu\Sitemap` só com filtros do núcleo:
  - `wp_sitemaps_add_provider` retira o fornecedor `users` (o mapa de autores mostrava o nome da conta);
  - `wp_sitemaps_post_types` retira os tipos noindex por omissão (`pt_{tipo}_custom_robots` ligado e `noindex` em `pt_{tipo}_robots`, na opção `rank-math-options-titles`);
  - `wp_sitemaps_posts_query_args` junta a `post__not_in` os IDs com `"noindex"` na meta `rank_math_robots` (uma consulta por pedido, em cache estática);
  - nas taxonomias noindex por omissão (`tax_{taxonomia}_custom_robots` e `tax_{taxonomia}_robots`), `wp_sitemaps_taxonomies_query_args` deixa só os termos com `"index"` na meta de termo `rank_math_robots` e artigos publicados, e `wp_sitemaps_taxonomies` retira a taxonomia se não houver nenhum; nas indexáveis, exclui os termos com `"noindex"`.
  - Se o módulo do Rank Math voltar a funcionar, o WordPress desliga o mapa nativo e a classe deixa de ter efeito.
- O Royal MCP foi removido mas deixou tabelas `wp_royal_mcp_*`. O estado do MCP Adapter oficial está por confirmar.

**Limites do servidor que afetam o código:**

- **Memória PHP de 128 MB nos pedidos públicos, REST e cron.** O painel mostra 256 MB porque o WordPress sobe o limite sozinho no wp-admin. Os pedidos fora do wp-admin esgotam a memória com frequência (registo de erros com `Allowed memory size of 134217728 bytes exhausted`). Evita carregar tabelas inteiras para memória; filtra em SQL.
- Upload máximo de 2 MB e `post_max_size` de 8 MB. `Documentos::limite()` devolve o menor entre `MAX_BYTES` (10 MB) e `wp_max_upload_size()`. Os campos de ficheiro usam-no em `data-maxbytes` e na ajuda (`Documentos::limite_texto()`), por isso mostram o limite real do servidor. Verifica sempre `$_FILES[...]['error']`.
- Tempo máximo de execução de 30 s e `max_input_vars` de 1000 (formulários grandes de frações podem perder campos).
- **O WordPress não escreve diretamente nos ficheiros** (o sistema de ficheiros cai para FTP sem credenciais). As atualizações automáticas falham. Não escrevas código que dependa de `WP_Filesystem` com método direto. O carregamento de um ZIP em Plugins › Adicionar novo funciona: é assim que o grupo publica (ver «Publicação»).
- O grupo **não tem acesso ao servidor** (sem SSH, sem FTP, sem `wp-config.php`). Mudanças de configuração só através do administrador do servidor. Foi pedido aumento do `memory_limit`, correção de permissões e atualização do WordPress (já está na 7.1.5).
- **Publicação**: o grupo carrega o ZIP do plugin em Plugins › Adicionar novo › Carregar plugin.
  - O ZIP tem de ter a pasta `condu/` na raiz. Só assim o WordPress oferece «Substituir a atual pelo carregado»; com outro nome (`condu-main`, `condu-0.6.0`, como nos ZIPs automáticos do GitHub) instala uma segunda cópia.
  - Em cada tag `v*`, `.github/workflows/pacote.yml` cria a versão em Releases com `condu.zip` (`git archive --prefix=condu/`) e as notas da secção do CHANGELOG. No computador, `ferramentas/empacotar.sh [ref]` cria `dist/condu-X.Y.Z.zip`.
  - O `.gitattributes` marca com `export-ignore` o que não vai no ZIP (CLAUDE.md, `ferramentas/`, `.github/`, `.gitignore`, `.gitattributes`). Ficheiros novos de desenvolvimento entram aí.
  - `condu.php` tem uma proteção para duas cópias: se `CONDU_FILE` já estiver definido, a segunda cópia não arranca; ao ativá-la, `wp_die` explica (só durante `WP_SANDBOX_SCRAPING`); se já estiver ativa, há um aviso no wp-admin. Mantém este bloco antes dos `define`.

**Diagnóstico**: os erros fatais aparecem em WooCommerce › Estado › Registos (`fatal-errors-AAAA-MM-DD.log`). O relatório de estado está em WooCommerce › Estado.

## Problemas conhecidos

1. **Resolvido na 0.2.0: redirecionamentos com a subpasta duplicada.** `condu_current_url()` juntava o `REQUEST_URI` (que já traz `/~tdw/26-27/nec/wp-group01/`) a `home_url()`, e qualquer erro de formulário acabava em "Not Found". Agora junta-o só ao esquema, ao anfitrião e à porta. Além disso, os erros de `a_condominio_criar` regressam sempre ao painel. Ainda falta testar um formulário em cada área no servidor real.

2. **Resolvido na 0.2.0 e revisto na 0.6.0: criação de condomínios.**
   - Na 0.2.0, o administrador sem empresa passou a escolher a empresa gestora no formulário. **Na 0.6.0 isso foi retirado**: o administrador não gere condomínios e só a própria empresa, em experiência ou ativa, os cria. Os condomínios criados antes pelo administrador continuam na empresa escolhida.
   - Na página de registo, o administrador vê uma explicação em vez de "Já tem uma conta de empresa".
   - Empresas em consulta ou canceladas deixam de ver o formulário.
   - Se `Db::insert` falhar, aparece uma mensagem; o administrador vê também o erro da base de dados, que fica ainda em WooCommerce › Estado › Registos (origem `condu`, através de `Db::last_error()`).
   - `CONDU_DB_VERSION` subiu para `'2'`, para repor colunas que faltem (esteve em `'5'` desde a 0.7.0, com as colunas da equipa, em `'6'` desde a 0.8.0, com a imagem do condomínio, em `'7'` desde a 0.9.0, com a origem dos registos por confirmar, em `'8'` desde a 0.13.0, com as tabelas `push` e `push_fila`, e está em `'9'` desde a 0.14.0, com as conversas, as respostas e os comentários do mural).

3. **Memória.** O `admin-post.php` também corre com 128 MB, porque só o `wp-admin/admin.php` sobe o limite. Não foi aplicado nenhum remendo.
   - Se o registo `fatal-errors-*` mostrar `Allowed memory size` em `admin-post.php`, o remendo menos frágil é, no topo de `condu.php`, `if ( function_exists( 'wp_raise_memory_limit' ) ) { wp_raise_memory_limit( 'condu' ); }`. Sobe até `WP_MAX_MEMORY_LIMIT` e é preferível a `@ini_set`.
   - A correção certa é o administrador do servidor subir o `memory_limit`.

4. **Resolvido na 0.4.0: consultas por linha.** `Db::count()` usa `SELECT COUNT(*)` e `Billing::fracoes_ativas()` faz uma só consulta. Ainda fazem uma consulta por devedor ou quota `Quotas::alertas_90_dias` e `lembretes`; `tab-despesas`, `tab-sinistros` e as listas de ocorrências carregam todas as ocorrências do condomínio.

5. Não há tradução: `languages/` está vazia e os textos estão escritos diretamente. Não é prioritário.

6. **Pagamentos.**
   - O gestor ainda não tem um botão «Verificar estado» em `tab-quotas.php`, embora a ação `pagamento_verificar` já o aceite.
   - O MCC 6513 usado na conta de teste está por validar.
   - As quotas pagas antes da 0.4.0 não têm recibo, e os reembolsos no Stripe não anulam o recibo.

7. **Decisões do grupo depois da revisão da 0.4.0.**
   - Resolvido na 0.5.0: o registo deixava perceber se um email já tinha conta. Agora confirma-se o email antes de criar a conta (ver Registo de empresa).
   - Resolvido na 0.5.0: depois de uma venda, o novo condómino abria os recibos e anexos do anterior. Os documentos ficam ligados ao condómino (ver Documentos de cada condómino).
   - **Aceite pelo grupo, fica como está:** o responsável de prédio comenta ocorrências das partes comuns, mas não abre os anexos enviados por outros; qualquer condómino lê a descrição e as notas públicas de ocorrências de outras frações (RN23).
   - **Aceite pelo grupo, fica como está:** uma linha do CSV com a designação de uma fração desativada cria uma fração nova; depois, reativar a antiga é recusado.
   - **Aceite pelo grupo, fica como está:** os limites por IP do registo (10 por hora) e da recuperação (10 por hora) são partilhados por quem está atrás do NAT da faculdade.

8. **Em aberto depois da 0.5.0.**
   - `Actions::mesma_origem()` não distingue os outros sítios do mesmo anfitrião (`trabalhos.esmad.ipp.pt`) e aceita `Origin: null` sem `Sec-Fetch-Site` (navegadores antigos). Falta uma cookie aleatória ligada aos formulários públicos (double-submit). Confirmar também que nenhum proxy da faculdade retira esses cabeçalhos.
   - Coproprietários: se uma fração tiver mais de um registo de condómino ativo, cada documento fica só com um. Hoje o frontend não permite um segundo registo.
   - O responsável de prédio que junta um anexo a uma ocorrência de uma fração que não é dele deixa de o abrir (o anexo fica com o condómino da fração).
   - O comprador de uma fração vê na conta corrente as quotas antigas da fração (mês, valor, estado), sem os recibos.
   - Os documentos migrados de uma fração que nunca teve condómino, e os arquivados para uma fração sem condómino, ficam só para a empresa mesmo depois de a fração ter condómino.
   - Na migração, um recibo emitido no próprio dia da venda fica com o vendedor (desempate pelo registo mais antigo); só a empresa o vê. Não há fuga de dados, mas o comprador não o vê.

## Como testar

1. No wp-admin, em CONDU › Definições, confirma o modo de teste do Stripe e as chaves de teste.
2. Numa janela anónima, abre a página "Registo de empresa" e regista uma empresa. Abre a ligação do email, escolhe a palavra-passe (10 ou mais caracteres) e confirma. Sem correio no servidor, usa «Ativar sem email» em CONDU › Empresas › Registos por confirmar e define a palavra-passe pela ligação enviada ou em «Esqueceu-se da palavra-passe?». Fica em experiência durante 30 dias.
3. Na área CONDU, cria um condomínio (fundo de reserva de pelo menos 10 %), acrescenta frações à mão ou por CSV (`designação; permilagem; nome; email; telefone; NIF`, até 1 MB) e emite as quotas do mês.
4. Para testar a área do condómino, associa um email a uma fração com convite e entra com essa conta noutra janela.
5. Para pagamentos online, segue o guia de CONDU › Definições (ou do README):
   1. põe as chaves de teste;
   2. no condomínio, ativa os pagamentos com a referência da ata (RN14) e carrega em «Criar conta de teste»;
   3. paga com `4242 4242 4242 4242`, com o IBAN SEPA `PT50000201231234567890154` ou com Multibanco usando um email com `succeed_immediately`.
6. Para mudar o estado de uma empresa (por exemplo, simular o fim da experiência), usa CONDU › Empresas no wp-admin.
7. Para correr a tarefa diária sem esperar pelo cron, usa o botão em CONDU › Definições.
8. Como administrador da plataforma (sem empresa): abre `?page_id=1502` (painel da plataforma), a ficha de uma empresa e os registos por confirmar; muda o estado de uma empresa; tenta `?page_id=1502&vista=condominio&c=<id>` e o download de um documento: tem de cair no painel ou ser recusado.
9. Desde a 0.4.0:
   - cria um condomínio com um NIF de 8 algarismos: o formulário volta preenchido, aberto e com o foco no NIF;
   - importa duas vezes o mesmo CSV: a segunda vez atualiza, não duplica;
   - desativa uma fração sem quotas por pagar e reativa-a;
   - regista um pagamento manual: o recibo aparece na lista de quotas e em Documentos; depois anula-o;
   - numa janela anónima, entra com a palavra-passe errada: volta à área com o email preenchido; experimenta «Esqueceu-se da palavra-passe?»;
   - envia o registo em menos de 3 segundos: tem de ser recusado.
10. Desde a 0.5.0:
   - regista uma empresa com um email que já tem conta: o ecrã é igual ao de um email novo e chega um email a dizer que a conta existe;
   - abre a ligação de confirmação sem carregar no botão: não pode ser criada nenhuma conta;
   - regista a venda de uma fração com recibos e anexos e confirma, com as contas do vendedor e do comprador, que nenhum vê os documentos do outro e que a empresa vê todos.
11. Desde a 0.7.0:
   - num condomínio em modo de teste, carrega em «Criar conta de teste»: com o risco gerido pelo Stripe, preenche o formulário do Stripe com os dados de teste e confirma, no regresso, que as cobranças ficam ativas; depois apaga a conta;
   - como titular, junta um funcionário com o perfil «Só visualizar» e outro com «Sinistros» limitado a um condomínio; entra com cada um e confirma o menu, os separadores, os botões desativados e que o outro condomínio não abre;
   - suspende um funcionário com sessão aberta: a página seguinte mostra o acesso suspenso;
   - numa conta nova (empresa e condómino), confirma que o tutorial aparece só na primeira entrada, com um só «Saltar tutorial» no canto inferior direito, que saltar o fecha de vez e que «Ver tutorial», nas Definições ou no Perfil, o volta a abrir.

12. Desde a 0.8.0:
   - no separador Definições de um condomínio, envia uma imagem e confirma que aparece no painel, no cabeçalho, no menu da empresa e na área do condómino; remove-a e confirma que voltam as iniciais; com um funcionário que só vê as definições, o formulário não aparece;
   - abre `wp-sitemap.xml`: não pode haver `wp-sitemap-users-1.xml`; o mapa das páginas não pode ter carrinho, finalizar compra, minha conta, loja, área nem newsletter; o das categorias só pode ter Guias.

13. Desde a 0.9.0 (com o Client ID do Google em CONDU › Definições › Entrada):
   - entra com o Google numa conta existente de empresa e de condómino: a sessão fica iniciada sem código e a conta fica ligada;
   - tenta com uma conta Google cujo email não tem conta no CONDU: volta à entrada com a explicação e nada é criado;
   - tenta com uma conta de administrador: é recusada com uma mensagem genérica, sem falar de administração nem do wp-admin;
   - começa o pré-registo de uma empresa com o Google e desiste antes de enviar os dados da empresa (ou carrega em «Cancelar»): não pode ficar conta criada, só o registo por confirmar, com origem Google;
   - completa o pré-registo: a conta fica em experiência, com sessão iniciada, ligada ao Google e com o email de contacto e a morada guardados;
   - aceita um convite de condómino com o Google, com o email certo (entra sem palavra-passe) e com outro email (é recusado);
   - entra com a palavra-passe numa conta de empresa ou de condómino e confirma com o código do email;
   - erra o código 5 vezes: o código deixa de valer e é preciso entrar de novo;
   - pede um código novo antes dos 60 segundos: é recusado com o tempo que falta;
   - confirma que o MCP e as palavras-passe de aplicação continuam a funcionar e que um administrador entra no wp-admin sem o código.

14. Desde a 0.10.0 (com o Wordfence ativo, a verificação em dois passos ligada e os papéis do CONDU aceites):
   - no perfil, ativa a verificação com uma app, guarda os códigos de recuperação e confirma que não voltam a aparecer ao recarregar;
   - termina a sessão e entra com a palavra-passe: tem de aparecer o ecrã do código da app, sem email; entra também com um código de recuperação (só serve uma vez);
   - entra com o Google numa conta com a verificação ativa: tem de pedir o código da app;
   - erra o código 5 vezes: o pedido deixa de valer;
   - cria códigos de recuperação novos e desativa a verificação, sempre com um código da app;
   - com o papel em «Required» e um período de adaptação, confirma o aviso no topo da área e que o cartão não deixa desativar;
   - na página de entrada, o Turnstile ocupa a largura do formulário.

15. Desde a 0.11.0 (com «Allow remembering device for 30 days» ligado no Wordfence):
   - entra com a palavra-passe e o código da app com «Lembrar este dispositivo» marcado; termina a sessão e entra de novo: não pode pedir código nem enviar email;
   - faz o mesmo com o Google;
   - numa janela anónima, a mesma conta volta a pedir o código;
   - desativa e volta a ativar a verificação: o navegador lembrado volta a pedir o código.

16. Desde a 0.11.2: entra pelo formulário do CONDU com uma conta de administração com a verificação ativa, num navegador não lembrado: tem de aparecer o ecrã do código da app e, com o código certo, o painel da plataforma.

17. Desde a 0.12.0:
   - no Chrome do Android, abre a área e as Definições: o cartão «App CONDU» tem «Instalar a app»; instala e confirma que abre na área, sem a barra do browser, com o ícone do CONDU;
   - no iPhone, o cartão mostra as instruções do Safari; adiciona ao ecrã principal e confirma o ícone;
   - com a app aberta, liga o modo de avião e muda de página: aparece «Sem ligação à internet»;
   - em Chrome › DevTools › Application › Cache Storage, só há o CSS, o JS, as fontes e a página sem ligação;
   - desliga «App (PWA)» em CONDU › Definições e visita a área duas vezes: o service worker e a cache desaparecem.

18. Desde a 0.13.0:
   - em CONDU › Definições › Entrada, «Notificações» está ligada e sem aviso de OpenSSL;
   - no Chrome do computador e na app do Android, ativa as notificações no cartão; de outra conta, envia uma mensagem a esta: chega o aviso «Nova mensagem» e o clique abre as mensagens;
   - no iPhone, no Safari, o cartão explica que é preciso instalar; na app instalada, ativa e repete o teste;
   - como condómino, abre uma ocorrência: o titular e um funcionário com a área das ocorrências recebem o aviso; um funcionário sem essa área ou sem esse condomínio não recebe; quem a abriu também não;
   - em «Escolher os avisos», desliga «Mensagens» e repete: não chega nada;
   - carrega em Sair e envia outra mensagem: não chega; volta a entrar com a mesma conta, abre uma página e envia de novo: chega;
   - entra com outra conta no mesmo browser: a subscrição anterior desaparece da tabela `push`.
19. Desde a 0.13.1:
   - em CONDU › Definições (wp-admin), «Notificações push: teste» com o email de uma conta com as notificações ativas: chega a notificação de teste e cada aparelho aparece como aceite (desde a 0.14.0, o teste já não está no cartão do perfil);
   - em CONDU › Definições › Entrada, o diagnóstico mostra o aparelho, a fila a 0 e o último envio com HTTP 201;
   - com a empresa no computador, envia uma mensagem ao condómino com a app aberta no telemóvel: o aviso chega em segundos, sem esperar pelo WP-Cron.
20. Desde a 0.14.0:
   - nas mensagens, o condómino vê as conversas com a empresa, o responsável de prédio e os vizinhos que partilham o contacto; abre uma, responde a uma mensagem em particular e confirma a citação e o aviso «Nova resposta» no outro aparelho;
   - edita e apaga uma mensagem logo a seguir; passados 5 minutos, os botões desaparecem e o servidor recusa;
   - numa ocorrência, o condómino comenta (a empresa recebe aviso), a empresa responde (o condómino recebe «Nova resposta»), e uma nota interna não aparece ao condómino nem pode ser respondida por ele;
   - no mural, comenta uma publicação de outra pessoa (o autor recebe aviso), abre «Ver os N comentários», apaga um comentário próprio e, como empresa, remove um comentário;
   - a empresa muda uma ocorrência para «Em curso»: o responsável de prédio recebe «Obra para confirmar»;
   - corre a tarefa diária duas vezes no mesmo dia: os lembretes só saem na primeira;
   - uma conta que tinha escolhido os avisos na 0.13 mantém as escolhas e fica com «Reservas de espaços» ligado.
21. Desde a 1.0.0:
   - numa conversa com um funcionário, o nome tem ao lado o selo com o nome da empresa; na conversa com a empresa, o selo diz «Empresa gestora»; um condómino não tem selo, mesmo que mude o nome de apresentação para o da empresa;
   - numa ocorrência, junta uma fotografia e um PDF: aparecem as miniaturas (a do PDF com a primeira página); clica: abre por cima da página, as setas passam de um para o outro, o Esc e o Voltar do telemóvel fecham sem sair da ficha;
   - no telemóvel, abre o PDF: aparecem as páginas desenhadas, sem descarregar;
   - «Descarregar» guarda o ficheiro; um XLSX descarrega-se logo;
   - em Documentos, um PDF e uma fotografia abrem da mesma forma; na conta corrente, «Recibo» abre o recibo por cima da página.

Não existe ambiente local configurado. Se for preciso, propõe um (por exemplo, wp-env ou LocalWP) **instalado numa subpasta**, para reproduzir o problema dos URLs.

## Regras para o Claude Code

- Escreve todo o texto da interface, comentários e mensagens de commit em português europeu, com a ortografia do Acordo Ortográfico de 1990 (o site usa `pt_PT_ao90`). Tom direto, sem pontos de exclamação nem emojis.
- Antes de cada alteração de comportamento, confirma a RN em causa e mantém a referência no comentário do código ou na mensagem de commit.
- **Os códigos RN01 a RN23 nunca aparecem na interface**: nem no frontend, nem no wp-admin, nem nos emails, nem nas mensagens de erro. A regra explica-se por palavras e o código fica só no comentário ao lado.
- Depois de editar PHP, corre `php -l` nos ficheiros alterados, se o PHP estiver disponível.
- Não mexas em ficheiros fora desta pasta e não tentes alterar o servidor.
- Não faças commits nem push sem pedido explícito. Nunca incluas chaves do Stripe, palavras-passe de aplicação ou dados de condóminos reais.
- Quando uma correção depender do servidor (memória, permissões, limites de upload), diz isso claramente em vez de contornar com código frágil.
- Mantém este ficheiro atualizado quando resolveres um dos problemas conhecidos ou mudares a arquitetura.
- **Em cada versão** (o utilizador pediu-o): sobe `Version` e `CONDU_VERSION`, acrescenta a entrada ao `CHANGELOG.md` (com o cabeçalho `## [X.Y.Z] - data`, que o GitHub usa para as notas da versão), atualiza o `README.md` com o que mudou para quem usa o plugin, faz o commit e a tag `vX.Y.Z` e envia com `git push --follow-tags`. O `condu.zip` aparece sozinho em Releases; diz ao utilizador para carregar esse ficheiro.
- **Permissões de escrita**:
  - Nas ações gerais que escrevem (ocorrências, notas, mural, mensagens), usa `Access::pode_participar()`, com `Actions::exigir_participacao()` no servidor e a mesma condição no template.
  - `pode_ver()` serve só para ler.
- **Mensagens depois de um formulário**:
  - Passam sempre por `Actions::back()` ou por `condu_flash_url()`.
  - O texto fica num transiente, nunca no endereço, e `condu_flash()` só aceita `condu_flash=<id>`. Não reintroduzas `condu_msg` no endereço.
