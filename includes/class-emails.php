<?php
/**
 * Mensagens de correio eletrónico com a identidade do CONDU.
 *
 * Só se envia correio a condóminos com canal digital ou que o pediram; os outros
 * recebem a correspondência em papel gerada pela empresa (RN06).
 *
 * Os mesmos momentos geram um aviso push (Condu\Push) para quem ativou as
 * notificações na app, sem valores nem nomes no texto.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Emails {

	public static function init(): void {}

	/**
	 * Envia uma mensagem com o modelo partials/email.
	 *
	 * @param string $rodape Texto do rodapé (por omissão, o das comunicações do condomínio).
	 */
	public static function send( string $to, string $assunto, string $titulo, string $corpo, string $botao = '', string $url = '', string $rodape = '' ): bool {
		if ( ! is_email( $to ) ) {
			return false;
		}
		$html = condu_template(
			'partials/email',
			array(
				'titulo' => $titulo,
				'corpo'  => $corpo,
				'botao'  => $botao,
				'url'    => $url,
				'rodape' => $rodape,
			)
		);
		return (bool) wp_mail( $to, '[CONDU] ' . $assunto, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	private static function p( string ...$paras ): string {
		return implode( '', array_map( static fn( $t ) => '<p>' . esc_html( $t ) . '</p>', $paras ) );
	}

	public static function convite( int $user_id ): bool {
		$u = get_userdata( $user_id );
		if ( ! $u ) {
			return false;
		}
		$key = get_password_reset_key( $u );
		if ( is_wp_error( $key ) ) {
			return false;
		}
		// A ligação abre a vista do CONDU, não o ecrã do wp-login.php.
		$url = Entrada::url_definir( (string) $key, $u->user_login );
		return self::send( $u->user_email, 'Acesso à área do condómino', 'Boas-vindas ao CONDU', self::p( 'A empresa que administra o seu condomínio criou-lhe um acesso à área do condómino.', 'Defina a sua palavra-passe para consultar a conta corrente, pagar quotas, reportar ocorrências e ler os documentos do prédio. A ligação é válida durante 24 horas; depois, use «Esqueceu-se da palavra-passe?» na página de entrada.' ), 'Definir palavra-passe', $url );
	}

	/**
	 * Convite de um funcionário para a equipa da empresa. Com conta nova, leva a
	 * ligação para definir a palavra-passe; com conta já existente, só avisa.
	 */
	public static function convite_funcionario( int $user_id, object $empresa, bool $conta_nova ): bool {
		$u = get_userdata( $user_id );
		if ( ! $u ) {
			return false;
		}
		$intro = 'A empresa ' . $empresa->nome . ' deu a este endereço acesso à sua equipa no CONDU, a plataforma onde gere os condomínios.';
		if ( ! $conta_nova ) {
			return self::send( $u->user_email, 'Acesso à equipa de ' . $empresa->nome, 'Novo acesso a uma equipa', self::p( $intro, 'Entre com a conta que já tem para ver os condomínios a que tem acesso.' ), 'Abrir o CONDU', condu_url() );
		}
		$key = get_password_reset_key( $u );
		if ( is_wp_error( $key ) ) {
			return false;
		}
		$url = Entrada::url_definir( (string) $key, $u->user_login );
		return self::send( $u->user_email, 'Acesso à equipa de ' . $empresa->nome, 'Novo acesso a uma equipa', self::p( $intro, 'Para entrar, defina a sua palavra-passe com a ligação abaixo. A ligação é válida durante 24 horas; depois, use «Esqueceu-se da palavra-passe?» na página de entrada.' ), 'Definir palavra-passe', $url );
	}

	/**
	 * Código de 6 algarismos para confirmar a entrada com palavra-passe. Do
	 * código só fica guardado o hash (Entrada::segundo_fator()).
	 */
	public static function codigo_entrada( \WP_User $u, string $codigo ): bool {
		$minutos = (int) ( Entrada::CODIGO_VALIDADE / MINUTE_IN_SECONDS );
		$corpo   = self::p( 'Para concluir a entrada no CONDU, escreva este código na página de entrada:' )
			. '<p style="margin:16px 0;font-size:32px;line-height:40px;font-weight:700;letter-spacing:8px;color:#1F4E79">' . esc_html( $codigo ) . '</p>'
			. self::p(
				sprintf( 'O código é válido durante %d minutos e só pode ser usado uma vez. Nunca o partilhe: ninguém do CONDU nem da empresa lho vai pedir.', $minutos ),
				'Se não foi você a tentar entrar, alguém sabe a sua palavra-passe. Mude-a já em Definições ou Perfil, ou peça uma nova em «Esqueceu-se da palavra-passe?», na página de entrada.'
			);
		return self::send( $u->user_email, 'Código de entrada', 'Código de entrada', $corpo, '', '', 'Recebe esta mensagem porque alguém entrou no CONDU com o email e a palavra-passe desta conta.' );
	}

	/** Rodapé dos emails do registo de empresa, que não vêm de um condomínio. */
	private const RODAPE_REGISTO = 'Recebe esta mensagem porque este endereço foi indicado no registo de uma empresa gestora no CONDU.';

	/**
	 * Ligação para confirmar o email antes de criar a conta da empresa (RN01).
	 *
	 * @param string $to      Email indicado no registo.
	 * @param string $empresa Nome da empresa.
	 * @param string $url     Ligação de confirmação (válida 24 horas, uso único).
	 */
	public static function confirmar_registo( string $to, string $empresa, string $url ): bool {
		$corpo = self::p(
			'Recebemos um pedido para criar no CONDU a conta da empresa ' . $empresa . ' com este endereço.',
			'Para criar a conta e começar a experiência, abra a ligação abaixo, escolha a palavra-passe e confirme o registo. A ligação é válida durante 24 horas e só pode ser usada uma vez.',
			'Se não fez este pedido, ignore esta mensagem. Sem confirmação, a conta não é criada e os dados são apagados.'
		) . '<p style="font-size:13px;line-height:20px;color:#4E5A67">' . esc_html( 'Se o botão não funcionar, copie este endereço para o navegador:' ) . '<br><span style="word-break:break-all">' . esc_html( $url ) . '</span></p>';
		return self::send( $to, 'Confirme o registo da empresa', 'Confirme o seu email', $corpo, 'Confirmar o registo', $url, self::RODAPE_REGISTO );
	}

	/**
	 * Aviso a quem já tem conta e voltou a registar-se com o mesmo email. O ecrã
	 * do registo mostra a mesma mensagem que num registo novo, para não revelar
	 * que a conta existe (RN01).
	 */
	public static function registo_conta_existente( string $to ): bool {
		$corpo = self::p( 'Recebemos um pedido para registar uma empresa gestora no CONDU com este endereço, mas já existe uma conta com ele. Não criámos nenhuma conta nova.' )
			. '<p>' . esc_html( 'Para continuar, entre com este email e a palavra-passe da conta. Se não se lembra da palavra-passe, ' ) . '<a href="' . esc_url( Entrada::url_recuperar() ) . '" style="color:#1F4E79">' . esc_html( 'peça uma nova' ) . '</a>.</p>'
			. self::p( 'Se não fez este pedido, ignore esta mensagem. A sua conta não foi alterada.' );
		return self::send( $to, 'Pedido de registo com este email', 'Já tem uma conta no CONDU', $corpo, 'Entrar no CONDU', condu_url(), self::RODAPE_REGISTO );
	}

	/**
	 * Ligação para definir a palavra-passe da conta de empresa ativada pelo
	 * administrador sem confirmação do email (RN01). A conta é criada com uma
	 * palavra-passe aleatória: só quem recebe este email a define.
	 */
	public static function acesso_empresa( int $user_id ): bool {
		$u = get_userdata( $user_id );
		if ( ! $u ) {
			return false;
		}
		$key = get_password_reset_key( $u );
		if ( is_wp_error( $key ) ) {
			return false;
		}
		$url = Entrada::url_definir( (string) $key, $u->user_login );
		return self::send( $u->user_email, 'Defina a palavra-passe da conta', 'A conta da empresa foi criada', self::p( 'A administração do CONDU criou a conta da empresa com este endereço.', 'Para entrar, defina a sua palavra-passe com a ligação abaixo. A ligação é válida durante 24 horas; depois, use «Esqueceu-se da palavra-passe?» na página de entrada.' ), 'Definir palavra-passe', $url, self::RODAPE_REGISTO );
	}

	public static function boas_vindas_empresa( int $empresa_id ): bool {
		$e = Db::get( 'empresas', $empresa_id );
		return $e ? self::send( $e->email, 'Conta criada', 'A sua experiência de 30 dias começou', self::p( 'A conta de ' . $e->nome . ' está ativa até ' . condu_date( $e->trial_ends ) . ', sem cartão.', 'Comece por criar o primeiro condomínio e importar as frações.' ), 'Abrir o CONDU', condu_url() ) : false;
	}

	private static function email_fracao( int $fracao_id ): string {
		$c = Condominios::condomino_atual( $fracao_id );
		$f = Db::get( 'fracoes', $fracao_id );
		if ( ! $c || ! $f || 'digital' !== $f->canal ) {
			return '';
		}
		return (string) $c->email;
	}

	private static function email_empresa( int $condominio_id ): string {
		$c = Db::get( 'condominios', $condominio_id );
		$e = $c ? Db::get( 'empresas', (int) $c->empresa_id ) : null;
		return $e ? (string) $e->email : '';
	}

	/**
	 * Aviso push ao condómino atual da fração. Não depende do canal da fração
	 * (RN06): a notificação não é correspondência e só chega a quem a ativou.
	 */
	private static function push_fracao( int $fracao_id, string $titulo, string $texto ): int {
		$c = Condominios::condomino_atual( $fracao_id );
		if ( $c && ! empty( $c->user_id ) ) {
			return Push::enviar( array( (int) $c->user_id ), 'quotas', $titulo, $texto, condu_url( array( 'vista' => 'quotas' ) ) );
		}
		return 0;
	}

	public static function recibo( int $quota_id, int $pagamento_id ): bool {
		$q = Db::get( 'quotas', $quota_id );
		$p = Db::get( 'pagamentos', $pagamento_id );
		if ( $q ) {
			self::push_fracao( (int) $q->fracao_id, 'Pagamento recebido', 'A quota está paga. O recibo fica na conta corrente.' );
		}
		if ( ! $q || ! $p ) {
			return false;
		}
		$to = self::email_fracao( (int) $q->fracao_id );
		// O recibo é gerado antes deste email (Quotas::confirmar_pagamento); se
		// não foi possível gerá-lo, o email não o promete.
		$recibo = Quotas::recibos( array( (int) $q->id ) );
		$nota   = $recibo ? 'O recibo está disponível na conta corrente da fração e nos documentos.' : 'A quota está paga e o pagamento aparece na conta corrente da fração.';
		return $to ? self::send( $to, 'Recibo de quota', 'Pagamento recebido', self::p( 'Recebemos o pagamento da quota de ' . Stripe::periodo_legivel( $q->periodo ) . ', no valor de ' . condu_money( $q->valor_total ) . '.', $nota ), 'Ver conta corrente', condu_url( array( 'vista' => 'quotas' ) ) ) : false;
	}

	public static function lembrete_quota( int $quota_id ): bool {
		$q    = Db::get( 'quotas', $quota_id );
		$push = $q ? self::push_fracao( (int) $q->fracao_id, 'Quota em atraso', 'Tem uma quota por pagar.' ) : 0;
		$to   = $q ? self::email_fracao( (int) $q->fracao_id ) : '';
		// O aviso push também conta como lembrete: sem correio no servidor, o
		// condómino não recebe o mesmo aviso todos os dias, só de 7 em 7.
		return ( $to && self::send( $to, 'Quota por pagar', 'Tem uma quota em atraso', self::p( 'A quota de ' . Stripe::periodo_legivel( $q->periodo ) . ' venceu a ' . condu_date( $q->vencimento ) . ' e ainda não está paga.', 'Se já pagou por transferência, ignore esta mensagem: a empresa vai registar o pagamento.' ), 'Pagar agora', condu_url( array( 'vista' => 'quotas' ) ) ) ) || $push > 0;
	}

	public static function alerta_divida( int $condominio_id, object $d ): bool {
		Push::enviar( Push::equipa( $condominio_id, 'quotas' ), 'quotas', 'Dívida perto dos 90 dias', 'Uma fração está perto do prazo para a ação judicial.', condu_url( array( 'vista' => 'condominio', 'c' => $condominio_id, 'tab' => 'quotas' ) ) );
		$to = self::email_empresa( $condominio_id );
		$f  = Db::get( 'fracoes', (int) $d->fracao_id );
		$c  = Db::get( 'condominios', $condominio_id );
		return $to ? self::send( $to, 'Dívida perto dos 90 dias', 'Prazo para ação judicial', self::p( 'A fração ' . $f->designacao . ' do condomínio ' . $c->nome . ' tem ' . condu_money( $d->divida ) . ' em dívida, a primeira quota com ' . $d->dias . ' dias.', 'O Decreto-Lei n.º 268/94, art. 6.º, obriga a instaurar ação judicial no prazo de 90 dias quando a dívida iguala ou ultrapassa o IAS, salvo deliberação da assembleia em contrário.' ), 'Ver devedores', condu_url( array( 'vista' => 'condominio', 'c' => $condominio_id, 'tab' => 'quotas' ) ) ) : false;
	}

	public static function nova_ocorrencia( int $id ): bool {
		$o  = Db::get( 'ocorrencias', $id );
		if ( $o ) {
			Push::enviar( Push::equipa( (int) $o->condominio_id, 'ocorrencias' ), 'ocorrencias', 'Nova ocorrência', 'Foi reportada uma ocorrência num condomínio que gere.', condu_url( array( 'vista' => 'ocorrencia', 'id' => $id ) ) );
		}
		$to = $o ? self::email_empresa( (int) $o->condominio_id ) : '';
		return $to ? self::send( $to, 'Nova ocorrência', $o->titulo, self::p( $o->descricao ), 'Abrir ocorrência', condu_url( array( 'vista' => 'ocorrencia', 'id' => $id ) ) ) : false;
	}

	public static function estado_ocorrencia( int $id ): bool {
		$o = Db::get( 'ocorrencias', $id );
		if ( ! $o || ! $o->autor_user_id ) {
			return false;
		}
		$u = get_userdata( (int) $o->autor_user_id );
		if ( ! $u || $u->has_cap( 'condu_gerir' ) ) {
			return false;
		}
		Push::enviar( array( (int) $u->ID ), 'ocorrencias', 'Ocorrência atualizada', 'A ocorrência que reportou mudou de estado.', condu_url( array( 'vista' => 'ocorrencia', 'id' => $id ) ) );
		return self::send( $u->user_email, 'Ocorrência atualizada', $o->titulo, self::p( 'A ocorrência que reportou passou ao estado: ' . ( Ocorrencias::ESTADOS[ $o->estado ] ?? $o->estado ) . '.' ), 'Ver ocorrência', condu_url( array( 'vista' => 'ocorrencia', 'id' => $id ) ) );
	}

	public static function convocatoria( int $convocatoria_id ): bool {
		$cv = Db::get( 'convocatorias', $convocatoria_id );
		$cd = $cv ? Db::get( 'condominos', (int) $cv->condomino_id ) : null;
		$a  = $cv ? Db::get( 'assembleias', (int) $cv->assembleia_id ) : null;
		if ( ! $cv || ! $cd || ! $a ) {
			return false;
		}
		$c     = Db::get( 'condominios', (int) $a->condominio_id );
		$local = 'distancia' === $a->modalidade ? 'Reunião por videoconferência.' : 'Local: ' . $a->local . '.';
		return self::send(
			$cd->email,
			'Convocatória de assembleia',
			'Assembleia ' . ( 'extraordinaria' === $a->tipo ? 'extraordinária' : 'ordinária' ) . ' de condóminos',
			self::p( 'Fica convocado para a assembleia do condomínio ' . $c->nome . ', a ' . condu_date( $a->data, true ) . '. ' . $local, 'Ordem de trabalhos:' ) . '<p style="white-space:pre-line">' . esc_html( $a->ordem_trabalhos ) . '</p>' . self::p( 'Ao abrir a ligação abaixo fica registada a receção desta convocatória.' ),
			'Confirmar receção',
			Assembleias::url_rececao( $cv->token )
		);
	}

	public static function pedido_declaracao( int $id ): bool {
		$d  = Db::get( 'declaracoes', $id );
		if ( $d ) {
			Push::enviar( Push::equipa( (int) $d->condominio_id, 'documentos' ), 'documentos', 'Pedido de declaração de encargos', 'Um condómino pediu uma declaração. O prazo é de dez dias.', condu_url( array( 'vista' => 'condominio', 'c' => $d->condominio_id, 'tab' => 'documentos' ) ) );
		}
		$to = $d ? self::email_empresa( (int) $d->condominio_id ) : '';
		return $to ? self::send( $to, 'Pedido de declaração de encargos', 'Prazo: ' . condu_date( $d->prazo ), self::p( 'Um condómino pediu a declaração de encargos da fração. O Código Civil, art. 1424.º-A, fixa o prazo máximo de dez dias.' ), 'Emitir declaração', condu_url( array( 'vista' => 'condominio', 'c' => $d->condominio_id, 'tab' => 'documentos' ) ) ) : false;
	}

	public static function aviso_mural( int $id ): int {
		$m = Db::get( 'mural', $id );
		if ( ! $m || ! empty( $m->removido ) ) {
			return 0;
		}
		$n          = 0;
		$condominos = Condominios::condominos( (int) $m->condominio_id );
		Push::enviar( wp_list_pluck( $condominos, 'user_id' ), 'mural', 'Aviso do condomínio', 'Há um aviso novo no mural do prédio.', condu_url( array( 'vista' => 'mural' ) ) );
		foreach ( $condominos as $c ) {
			$f = Db::get( 'fracoes', (int) $c->fracao_id );
			if ( $c->email && 'digital' === $f->canal && self::send( $c->email, 'Aviso do condomínio', $m->titulo, self::p( $m->texto ), 'Abrir mural', condu_url( array( 'vista' => 'mural' ) ) ) ) {
				++$n;
			}
		}
		return $n;
	}

	public static function nova_mensagem( int $id ): bool {
		$m = Db::get( 'mensagens', $id );
		$u = $m ? get_userdata( (int) $m->para_user_id ) : null;
		if ( $u ) {
			Push::enviar( array( (int) $u->ID ), 'mensagens', 'Nova mensagem', 'Recebeu uma mensagem no CONDU.', condu_url( array( 'vista' => 'mensagens' ) ) );
		}
		return $u ? self::send( $u->user_email, 'Nova mensagem', $m->assunto ?: 'Nova mensagem', self::p( 'Recebeu uma nova mensagem na plataforma.' ), 'Ler mensagem', condu_url( array( 'vista' => 'mensagens' ) ) ) : false;
	}
}
