# Registo de alterações

As versões seguem o [versionamento semântico](https://semver.org/lang/pt-PT/): o terceiro número sobe com correções, o segundo com funcionalidades novas. Enquanto o primeiro for 0, o plugin é um protótipo. Cada versão tem uma tag no Git (`v0.3.1`, por exemplo).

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

[0.3.1]: https://github.com/amorima/condu/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/amorima/condu/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/amorima/condu/releases/tag/v0.2.0
