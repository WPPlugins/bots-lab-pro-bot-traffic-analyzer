<?php
defined( 'ABSPATH' ) || exit;
/** @var object|null $latest */
/** @var array $status */
/** @var object|null $traffic */
/** @var string $mode */

$wpbl_mem  = $latest ? WPBL_Collector::best_memory_pct( $latest ) : array( 'pct' => 0 );
$wpbl_disk = ( $latest && $latest->disk_total > 0 ) ? ( ( $latest->disk_total - $latest->disk_free ) / $latest->disk_total ) * 100 : 0;
$wpbl_total = $traffic ? (int) $traffic->total : 0;
$wpbl_bots  = $traffic ? (int) $traffic->bots : 0;
$wpbl_modes = array(
	'off'     => __( 'Desactivado', 'bots-lab-pro-bot-traffic-analyzer' ),
	'monitor' => __( 'Modo monitor', 'bots-lab-pro-bot-traffic-analyzer' ),
	'protect' => __( 'Protegiendo', 'bots-lab-pro-bot-traffic-analyzer' ),
);
?>
<div class="wpbl-widget">
	<div class="wpbl-widget-row">
		<span class="wpbl-pill is-<?php echo esc_attr( $status['level'] ); ?>"><i></i><?php echo esc_html( $status['label'] ); ?></span>
		<span class="wpbl-pill is-mode-<?php echo esc_attr( $mode ); ?>"><i></i><?php echo esc_html( $wpbl_modes[ $mode ] ?? $mode ); ?></span>
	</div>
	<div class="wpbl-widget-grid">
		<div><small><?php esc_html_e( 'Memoria', 'bots-lab-pro-bot-traffic-analyzer' ); ?></small><strong><?php echo esc_html( number_format_i18n( $wpbl_mem['pct'], 1 ) ); ?>%</strong></div>
		<div><small><?php esc_html_e( 'Carga', 'bots-lab-pro-bot-traffic-analyzer' ); ?></small><strong><?php echo $latest ? esc_html( number_format_i18n( $latest->load_1, 2 ) ) : '—'; ?></strong></div>
		<div><small><?php esc_html_e( 'Disco', 'bots-lab-pro-bot-traffic-analyzer' ); ?></small><strong><?php echo esc_html( number_format_i18n( $wpbl_disk, 1 ) ); ?>%</strong></div>
		<div><small><?php esc_html_e( 'Peticiones 24 h', 'bots-lab-pro-bot-traffic-analyzer' ); ?></small><strong><?php echo esc_html( number_format_i18n( $wpbl_total ) ); ?></strong></div>
		<div><small><?php esc_html_e( 'De bots', 'bots-lab-pro-bot-traffic-analyzer' ); ?></small><strong><?php echo $wpbl_total ? esc_html( number_format_i18n( $wpbl_bots / $wpbl_total * 100, 0 ) ) . '%' : '—'; ?></strong></div>
		<div><small><?php esc_html_e( 'Bloqueadas', 'bots-lab-pro-bot-traffic-analyzer' ); ?></small><strong><?php echo esc_html( number_format_i18n( $traffic ? (int) $traffic->blocked : 0 ) ); ?></strong></div>
	</div>
	<p class="wpbl-widget-links">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpbl-shield' ) ); ?>"><?php esc_html_e( 'Bots y seguridad', 'bots-lab-pro-bot-traffic-analyzer' ); ?> →</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wpbl-server' ) ); ?>"><?php esc_html_e( 'Servidor', 'bots-lab-pro-bot-traffic-analyzer' ); ?> →</a>
	</p>
</div>
