<?php
/**
 * Painel admin: episódios removidos do Spotify + duplicidade por play-ID.
 *
 * @package One_WP_Feed_RSS_Monitor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h2>Episódios removidos do Spotify</h2>
	<?php if ( empty( $takedown_posts ) ) : ?>
		<p>Nenhum episódio marcado como removido do Spotify no momento.</p>
	<?php else : ?>
		<table class="widefat striped" style="max-width:1000px;">
			<thead>
				<tr>
					<th>Episódio</th>
					<th>Removido há</th>
					<th>Áudio na CDN</th>
					<th>Arquivamento</th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php $head_checks = 0; ?>
				<?php foreach ( $takedown_posts as $takedown_post ) : ?>
					<?php
					$post_id    = $takedown_post->ID;
					$removed_at = (int) get_post_meta( $post_id, 'episode_spotify_removed', true );
					$status     = (string) get_post_meta( $post_id, 'episode_archive_status', true );
					$attempts   = (int) get_post_meta( $post_id, 'episode_archive_attempts', true );
					$last_error = (string) get_post_meta( $post_id, 'episode_archive_last_error', true );
					$archived_at = (int) get_post_meta( $post_id, 'episode_archived_at', true );
					$audio_url  = one_wp_feed_rss_monitor_get_audio_url( $post_id );
					$is_anchor  = '' !== one_wp_feed_rss_monitor_extract_play_id( $audio_url );

					$status_label = array(
						''         => 'pendente',
						'pending'  => 'pendente',
						'archived' => $archived_at ? 'arquivado em ' . wp_date( 'd/m/Y H:i', $archived_at ) : 'arquivado',
						'failed'   => 'falhou (' . $attempts . ' tentativas)',
					);
					$status_text  = isset( $status_label[ $status ] ) ? $status_label[ $status ] : $status;

					$http_label = '—';
					if ( $is_anchor && $head_checks < 10 ) {
						$head_checks++;
						$code       = one_wp_feed_rss_monitor_audio_http_status( $post_id, $audio_url );
						$http_label = $code ? sprintf( 'HTTP %d', $code ) : 'sem resposta';
					} elseif ( ! $is_anchor ) {
						$http_label = 'local';
					}
					?>
					<tr>
						<td>
							<a href="<?php echo esc_url( get_edit_post_link( $post_id ) ); ?>">
								#<?php echo esc_html( $post_id ); ?> <?php echo esc_html( get_the_title( $post_id ) ); ?>
							</a>
						</td>
						<td><?php echo esc_html( $removed_at ? sprintf( '%s (%s)', human_time_diff( $removed_at ), wp_date( 'd/m/Y H:i', $removed_at ) ) : '—' ); ?></td>
						<td><?php echo esc_html( $http_label ); ?></td>
						<td>
							<?php echo esc_html( $status_text ); ?>
							<?php if ( '' !== $last_error ) : ?>
								<br><em><?php echo esc_html( $last_error ); ?></em>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( $is_anchor && 'archived' !== $status ) : ?>
								<button
									type="button"
									class="button one_wp_feed_rss_monitor_archive_btn"
									data-post-id="<?php echo esc_attr( $post_id ); ?>"
								>Hospedar localmente</button>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h3>Play-IDs duplicados</h3>
	<?php if ( empty( $duplicate_play_ids ) ) : ?>
		<p>Nenhum play-ID aparece em mais de um post.</p>
	<?php else : ?>
		<ul style="list-style:disc;margin-left:1.5em;">
			<?php foreach ( $duplicate_play_ids as $play_id => $post_ids ) : ?>
				<li>
					Play <?php echo esc_html( $play_id ); ?>:
					<?php foreach ( $post_ids as $dup_id ) : ?>
						<a href="<?php echo esc_url( get_edit_post_link( $dup_id ) ); ?>">#<?php echo esc_html( $dup_id ); ?> (<?php echo esc_html( get_post_status( $dup_id ) ); ?>)</a>
					<?php endforeach; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
