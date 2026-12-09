<?php
/**
 * Bloco de execução manual/agendada.
 *
 * @package One_WP_Feed_RSS_Monitor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$next_run_label = $next_run ? wp_date( 'd/m/Y H:i:s', $next_run ) : 'não agendado';
?>
<div class="wrap">
	<h2>Feed RSS Monitor</h2>
	<div id="one_wp_feed_rss_monitor_notice" class="notice notice-info" style="display:none;"></div>
	<p>Use o botão abaixo para rodar a atualização com base nas configurações salvas. O plugin também executa automaticamente a cada hora via WP-Cron.</p>
	<p><strong>Próxima execução agendada:</strong> <?php echo esc_html( $next_run_label ); ?></p>
	<p id="one_wp_feed_rss_monitor_job_response"></p>
	<button class="button-primary" id="one_wp_feed_rss_monitor_job_btn" type="button">Atualizar posts/episódios</button>
</div>
