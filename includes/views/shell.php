<?php
defined( 'ABSPATH' ) || exit;
/** @var string $page shield|server */

$wpbl_tabs = 'license' === $page ? array() : ( 'shield' === $page
	? array(
		'overview' => array( __( 'Resumen', 'bots-lab-pro-bot-traffic-analyzer' ), 'grid' ),
		'threats'  => array( __( 'Control de amenazas', 'bots-lab-pro-bot-traffic-analyzer' ), 'alert' ),
		'dossier'  => array( __( 'Expedientes', 'bots-lab-pro-bot-traffic-analyzer' ), 'target' ),
		'ai'       => array( __( 'Bots de IA', 'bots-lab-pro-bot-traffic-analyzer' ), 'sparkle' ),
		'woo'      => array( __( 'WooCommerce', 'bots-lab-pro-bot-traffic-analyzer' ), 'cart' ),
		'visitors' => array( __( 'Visitantes', 'bots-lab-pro-bot-traffic-analyzer' ), 'users' ),
		'traffic'  => array( __( 'Tráfico en vivo', 'bots-lab-pro-bot-traffic-analyzer' ), 'activity' ),
		'rules'    => array( __( 'Reglas', 'bots-lab-pro-bot-traffic-analyzer' ), 'sliders' ),
		'lists'    => array( __( 'Listas IP', 'bots-lab-pro-bot-traffic-analyzer' ), 'list' ),
		'logs'     => array( __( 'Analizar logs', 'bots-lab-pro-bot-traffic-analyzer' ), 'file' ),
		'reports'  => array( __( 'Informes y alertas', 'bots-lab-pro-bot-traffic-analyzer' ), 'report' ),
		'agency'   => array( __( 'Agencia', 'bots-lab-pro-bot-traffic-analyzer' ), 'layers' ),
		'diagnostics' => array( __( 'Diagnóstico', 'bots-lab-pro-bot-traffic-analyzer' ), 'check' ),
		'settings' => array( __( 'Ajustes', 'bots-lab-pro-bot-traffic-analyzer' ), 'cog' ),
	)
	: array(
		'overview' => array( __( 'Resumen', 'bots-lab-pro-bot-traffic-analyzer' ), 'grid' ),
		'history'  => array( __( 'Histórico y consumo', 'bots-lab-pro-bot-traffic-analyzer' ), 'chart' ),
		'database' => array( __( 'Base de datos y WordPress', 'bots-lab-pro-bot-traffic-analyzer' ), 'db' ),
		'alerts'   => array( __( 'Alertas', 'bots-lab-pro-bot-traffic-analyzer' ), 'bell' ),
		'settings' => array( __( 'Ajustes', 'bots-lab-pro-bot-traffic-analyzer' ), 'cog' ),
	) );

$wpbl_icons = array(
	'check'    => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4 12 14.01l-3-3"/>',
	'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
	'users'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
	'activity' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
	'sparkle'  => '<path d="M12 3l1.9 5.8L20 11l-6.1 2.2L12 19l-1.9-5.8L4 11l6.1-2.2z"/>',
	'cart'     => '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>',
	'target'   => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
	'sliders'  => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
	'list'     => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
	'file'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 13h6M9 17h6"/>',
	'cog'      => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
	'alert'    => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M12 8v4M12 16h.01"/>',
	'chart'    => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 6-7"/>',
	'db'       => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/><path d="M3 12c0 1.66 4 3 9 3s9-1.34 9-3"/>',
	'bell'     => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
	'report'   => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 18v-3M12 18v-6M16 18v-4"/>',
	'layers'   => '<path d="M12 2 2 7l10 5 10-5-10-5z"/><path d="m2 17 10 5 10-5"/><path d="m2 12 10 5 10-5"/>',
);
?>
<div class="srm" id="wpbl-app" data-page="<?php echo esc_attr( $page ); ?>">
	<header class="wpbl-bar">
		<div class="wpbl-brand">
			<span class="wpbl-mark" aria-hidden="true">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>
			</span>
			<span class="wpbl-brand-text">
				<strong>Bots Lab Pro</strong>
				<small>WP Pro Lab · v<?php echo esc_html( defined( 'WPBL_FREE_VERSION' ) ? WPBL_FREE_VERSION : WPBL_VERSION ); ?></small>
			</span>
		</div>

		<nav class="wpbl-switch" aria-label="<?php esc_attr_e( 'Sección', 'bots-lab-pro-bot-traffic-analyzer' ); ?>">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpbl-shield' ) ); ?>" class="<?php echo 'shield' === $page ? 'is-active' : ''; ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
				<?php esc_html_e( 'Bots y seguridad', 'bots-lab-pro-bot-traffic-analyzer' ); ?>
			</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpbl-server' ) ); ?>" class="<?php echo 'server' === $page ? 'is-active' : ''; ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="8" rx="2"/><rect x="2" y="13" width="20" height="8" rx="2"/><path d="M6 7h.01M6 17h.01"/></svg>
				<?php esc_html_e( 'Servidor', 'bots-lab-pro-bot-traffic-analyzer' ); ?>
			</a>
		</nav>

		<a class="wpbl-unlock-btn wpbl-gopro" href="<?php echo esc_url( WPBL_PRO_URL ); ?>" target="_blank" rel="noopener" title="<?php esc_attr_e( 'Bloqueo real, piloto automático, informes, alertas y panel de agencia', 'bots-lab-pro-bot-traffic-analyzer' ); ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/></svg><?php esc_html_e( 'Desbloquear protección completa', 'bots-lab-pro-bot-traffic-analyzer' ); ?></a>

		<div class="wpbl-bar-right" id="wpbl-bar-right"></div>
	</header>

	<?php
	// The WooCommerce section only exists on sites that run WooCommerce.
	if ( isset( $wpbl_tabs['woo'] ) && ! WPBL_Woo::active() ) {
		unset( $wpbl_tabs['woo'] );
	}
	?>
	<?php if ( $wpbl_tabs ) : ?>
	<nav class="wpbl-tabs" role="tablist">
		<?php foreach ( $wpbl_tabs as $wpbl_key => $wpbl_t ) : ?>
			<button type="button" class="wpbl-tab" role="tab" data-tab="<?php echo esc_attr( $wpbl_key ); ?>">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?php echo $wpbl_icons[ $wpbl_t[1] ]; // phpcs:ignore -- static SVG ?></svg>
				<span><?php echo esc_html( $wpbl_t[0] ); ?></span>
				<?php if ( 'threats' === $wpbl_key ) : $wpbl_badge = WPBL_Threats::badge_count(); ?>
					<span class="wpbl-tabcount" data-badge title="<?php esc_attr_e( 'Amenazas sin bloquear en las últimas 24 horas', 'bots-lab-pro-bot-traffic-analyzer' ); ?>"<?php echo $wpbl_badge ? '' : ' hidden'; ?>><?php echo esc_html( $wpbl_badge > 999 ? '999+' : number_format_i18n( $wpbl_badge ) ); ?></span>
				<?php endif; ?>
			</button>
		<?php endforeach; ?>
	</nav>
	<?php endif; ?>

	<main class="wpbl-main">
		<noscript><div class="wpbl-callout is-warning"><?php esc_html_e( 'Este panel necesita JavaScript.', 'bots-lab-pro-bot-traffic-analyzer' ); ?></div></noscript>
		<?php foreach ( $wpbl_tabs as $wpbl_key => $wpbl_t ) : ?>
			<section class="wpbl-view" data-view="<?php echo esc_attr( $wpbl_key ); ?>" hidden>
				<div class="wpbl-skeleton"><i></i><i></i><i></i></div>
			</section>
		<?php endforeach; ?>
	</main>

	<div class="wpbl-toasts" aria-live="polite"></div>
</div>
