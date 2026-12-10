<?php
/**
 * Formulário de configurações do RSS Monitor.
 *
 * @package One_WP_Feed_RSS_Monitor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h2>Configurações</h2>
	<form method="post" action="" id="one_wp_feed_rss_monitor_form">
		<?php wp_nonce_field( 'one_wp_feed_rss_monitor', 'nonce', false ); ?>
		<table class="form-table">
			<tr>
				<th scope="row"><label for="one_wp_feed_rss_monitor_feed_url">URLs dos feeds RSS:</label></th>
				<td id="one_wp_feed_rss_monitor_feeds_container">
					<?php if ( ! empty( $options['feed_url_list'] ) ) : ?>
						<?php foreach ( $options['feed_url_list'] as $feed_url ) : ?>
							<input
								type="text"
								name="one_wp_feed_rss_monitor_feed_url"
								value="<?php echo esc_url( $feed_url ); ?>"
								class="regular-text"
								style="margin-bottom: .25rem;"
							/>
							<br>
						<?php endforeach; ?>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<td></td>
				<td colspan="2">
					<button class="button-secondary" id="one_wp_feed_rss_monitor_add_btn" type="button">Adicionar feed</button>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="one_wp_feed_rss_monitor_alert_email">E-mail de alerta de takedown:</label></th>
				<td colspan="2">
					<input
						type="email"
						name="one_wp_feed_rss_monitor_alert_email"
						id="one_wp_feed_rss_monitor_alert_email"
						value="<?php echo esc_attr( isset( $options['alert_email'] ) ? $options['alert_email'] : '' ); ?>"
						class="regular-text"
					/>
					<p class="description">Recebe aviso quando um episódio sair do feed do Spotify. Vazio = e-mail do administrador do site.</p>
				</td>
			</tr>
			<?php if ( ! empty( $categories ) ) : ?>
				<?php $default_category_id = (string) $options['default_category_id']; ?>
				<tr>
					<td colspan="3"><strong>Categoria padrão</strong> (todos os episódios serão atribuídos a ela durante a publicação automática)</td>
				</tr>
				<tr>
					<td>Selecione a categoria padrão:</td>
					<td colspan="2">
						<select name="one_wp_feed_rss_monitor_default_cat" id="one_wp_feed_rss_monitor_default_cat">
							<option value="">Categorias</option>
							<?php foreach ( $categories as $cat ) : ?>
								<option value="<?php echo esc_attr( $cat->term_id ); ?>" <?php selected( $default_category_id, (string) $cat->term_id ); ?>>
									<?php echo esc_html( $cat->name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<td colspan="3">Atribua termos específicos <strong>(encontrados nos títulos dos episódios)</strong> a categorias durante a publicação automática.</td>
				</tr>
				<tr>
					<th>Categoria</th>
					<th colspan="2">Termo</th>
				</tr>
				<?php foreach ( $categories as $cat ) : ?>
					<tr>
						<td><?php echo esc_html( $cat->name ); ?></td>
						<td colspan="2">
							<input
								placeholder="Deixe em branco para não usar esta categoria"
								class="term regular-text"
								type="text"
								name="one_wp_feed_rss_monitor_<?php echo esc_attr( $cat->slug ); ?>_term"
								id="one_wp_feed_rss_monitor_<?php echo esc_attr( $cat->slug ); ?>_term"
								data-id="<?php echo esc_attr( $cat->term_id ); ?>"
								value="<?php echo esc_attr( isset( $options['ids_to_terms'][ $cat->term_id ] ) ? $options['ids_to_terms'][ $cat->term_id ] : '' ); ?>"
							/>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</table>
		<input
			type="hidden"
			name="one_wp_feed_rss_monitor_ids_to_terms"
			id="one_wp_feed_rss_monitor_ids_to_terms"
			value="<?php echo esc_attr( wp_json_encode( $options['ids_to_terms'] ) ); ?>"
		/>
		<p class="submit">
			<input type="submit" name="one_wp_feed_rss_monitor_submit" class="button-primary" value="Salvar configurações" />
		</p>
	</form>
</div>
