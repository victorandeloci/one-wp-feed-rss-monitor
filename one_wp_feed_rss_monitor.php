<?php
/**
 * Plugin Name: One WP Feed RSS Monitor
 * Plugin URI: https://github.com/victorandeloci/one-wp-feed-rss-monitor
 * Description: Monitora feeds RSS e publica episódios de podcast como posts.
 * Version: 1.3.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: Victor Andeloci
 * Author URI: https://github.com/victorandeloci
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: one-wp-feed-rss-monitor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ONE_WP_FEED_RSS_MONITOR_VERSION', '1.3.0' );
define( 'ONE_WP_FEED_RSS_MONITOR_FILE', __FILE__ );
define( 'ONE_WP_FEED_RSS_MONITOR_CRON_HOOK', 'one_wp_feed_rss_monitor_cron' );
define( 'ONE_WP_FEED_RSS_MONITOR_LOCK_KEY', 'one_wp_feed_rss_monitor_lock' );

/**
 * Lê um atributo XML com segurança.
 *
 * @param SimpleXMLElement|array $object    Objeto.
 * @param string                 $attribute Atributo.
 * @return string
 */
function one_wp_feed_rss_monitor_xml_attribute( $object, $attribute ) {
	if ( isset( $object[ $attribute ] ) ) {
		return (string) $object[ $attribute ];
	}

	return '';
}

/**
 * Retorna a lista de feeds salva.
 *
 * @return array
 */
function one_wp_feed_rss_monitor_get_feed_list() {
	$raw   = (string) get_option( 'one_wp_feed_rss_monitor_feed_url_list', '' );
	$feeds = json_decode( $raw, true );

	return is_array( $feeds ) ? array_values( array_filter( array_map( 'esc_url_raw', $feeds ) ) ) : array();
}

/**
 * Retorna o mapa categoria => termo salvo.
 *
 * @return array
 */
function one_wp_feed_rss_monitor_get_ids_to_terms() {
	$raw = (string) get_option( 'one_wp_feed_rss_monitor_ids_to_terms', '' );
	$map = json_decode( $raw, true );

	return is_array( $map ) ? $map : array();
}

/**
 * Página de administração.
 */
function one_wp_feed_rss_monitor_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	wp_enqueue_script(
		'one_wp_feed_rss_monitor_main_js',
		plugin_dir_url( __FILE__ ) . 'js/main.js',
		array(),
		ONE_WP_FEED_RSS_MONITOR_VERSION,
		true
	);

	wp_localize_script(
		'one_wp_feed_rss_monitor_main_js',
		'oneRssMonitor',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'one_wp_feed_rss_monitor' ),
			'i18n'    => array(
				'genericError' => 'Não foi possível concluir a operação.',
				'saving'       => 'Salvando...',
				'running'      => 'Buscando episódios...',
			),
		)
	);

	$options = array(
		'feed_url_list'       => one_wp_feed_rss_monitor_get_feed_list(),
		'default_category_id' => (string) get_option( 'one_wp_feed_rss_monitor_default_cat', '' ),
		'ids_to_terms'        => one_wp_feed_rss_monitor_get_ids_to_terms(),
	);

	$categories = get_categories(
		array(
			'hide_empty' => false,
		)
	);

	$next_run = wp_next_scheduled( ONE_WP_FEED_RSS_MONITOR_CRON_HOOK );

	include_once plugin_dir_path( __FILE__ ) . 'templates/cron_exec.php';
	include_once plugin_dir_path( __FILE__ ) . 'templates/settings_form.php';
}

/**
 * Salva as configurações (AJAX autenticado).
 */
function one_wp_feed_rss_monitor_save() {
	if ( ! check_ajax_referer( 'one_wp_feed_rss_monitor', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => 'Nonce inválido. Recarregue a página.' ), 403 );
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permissão negada.' ), 403 );
	}

	$raw_feeds = isset( $_POST['feed_url_list'] ) ? json_decode( wp_unslash( $_POST['feed_url_list'] ), true ) : array();
	if ( ! is_array( $raw_feeds ) ) {
		wp_send_json_error( array( 'message' => 'Lista de feeds inválida.' ), 400 );
	}

	$feeds = array();
	foreach ( $raw_feeds as $feed_url ) {
		$feed_url = esc_url_raw( trim( (string) $feed_url ) );
		$scheme   = wp_parse_url( $feed_url, PHP_URL_SCHEME );
		if ( $feed_url && in_array( $scheme, array( 'http', 'https' ), true ) ) {
			$feeds[] = $feed_url;
		}
	}
	$feeds = array_values( array_unique( $feeds ) );

	if ( empty( $feeds ) ) {
		wp_send_json_error( array( 'message' => 'Informe ao menos uma URL de feed válida (HTTP/HTTPS).' ), 400 );
	}

	$default_category = isset( $_POST['default_category_id'] ) ? absint( $_POST['default_category_id'] ) : 0;
	if ( ! $default_category || ! term_exists( $default_category, 'category' ) ) {
		wp_send_json_error( array( 'message' => 'Selecione uma categoria padrão válida.' ), 400 );
	}

	$raw_map = isset( $_POST['ids_to_terms'] ) ? json_decode( wp_unslash( $_POST['ids_to_terms'] ), true ) : array();
	$map     = array();
	if ( is_array( $raw_map ) ) {
		foreach ( $raw_map as $term_id => $term ) {
			$term_id = absint( $term_id );
			$term    = sanitize_text_field( (string) $term );
			if ( $term_id && '' !== $term && term_exists( $term_id, 'category' ) ) {
				$map[ (string) $term_id ] = $term;
			}
		}
	}

	update_option( 'one_wp_feed_rss_monitor_feed_url_list', wp_json_encode( $feeds ) );
	update_option( 'one_wp_feed_rss_monitor_default_cat', (string) $default_category );
	update_option( 'one_wp_feed_rss_monitor_ids_to_terms', wp_json_encode( $map, JSON_UNESCAPED_UNICODE ) );

	wp_send_json_success( array( 'message' => 'Configurações salvas.' ) );
}
add_action( 'wp_ajax_one_wp_feed_rss_monitor_save', 'one_wp_feed_rss_monitor_save' );

/**
 * Registra o menu.
 */
function one_wp_feed_rss_monitor_menu() {
	add_menu_page(
		'One WP Feed RSS Monitor',
		'Feed RSS Monitor',
		'manage_options',
		'one_wp_feed_rss_monitor',
		'one_wp_feed_rss_monitor_page',
		'dashicons-media-code',
		28
	);
}
add_action( 'admin_menu', 'one_wp_feed_rss_monitor_menu' );

/**
 * Localiza um post existente pelo GUID ou, na transição, pelo título.
 *
 * @param string $guid   GUID/link do episódio.
 * @param array  $titles Títulos possíveis.
 * @return int
 */
function one_wp_feed_rss_monitor_find_existing_post( $guid, $titles ) {
	if ( ! empty( $guid ) ) {
		$found = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => 'episode_guid',
				'meta_value'     => $guid,
			)
		);

		if ( ! empty( $found ) ) {
			return (int) $found[0];
		}
	}

	foreach ( $titles as $title ) {
		$title = trim( (string) $title );
		if ( '' === $title ) {
			continue;
		}

		$found = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'title'          => $title,
			)
		);

		if ( ! empty( $found ) ) {
			if ( ! empty( $guid ) ) {
				update_post_meta( (int) $found[0], 'episode_guid', $guid );
			}
			return (int) $found[0];
		}
	}

	return 0;
}

/**
 * Busca e normaliza os episódios de um feed.
 *
 * @param string $feed_url URL do feed.
 * @return array|WP_Error
 */
function one_wp_feed_rss_monitor_get_podcast_episodes( $feed_url ) {
	$response = wp_remote_get(
		$feed_url,
		array(
			'timeout'     => 15,
			'redirection' => 3,
			'user-agent'  => 'One-WP-Feed-RSS-Monitor/' . ONE_WP_FEED_RSS_MONITOR_VERSION . '; ' . home_url( '/' ),
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$status_code = (int) wp_remote_retrieve_response_code( $response );
	if ( $status_code < 200 || $status_code >= 300 ) {
		return new WP_Error( 'http_status', sprintf( 'O feed respondeu HTTP %d.', $status_code ) );
	}

	$body = wp_remote_retrieve_body( $response );
	if ( '' === trim( $body ) ) {
		return new WP_Error( 'empty_body', 'O feed retornou conteúdo vazio.' );
	}

	$previous = libxml_use_internal_errors( true );
	$rss      = simplexml_load_string( $body );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );

	if ( false === $rss || ! isset( $rss->channel->item ) ) {
		return new WP_Error( 'invalid_feed', 'Feed RSS inválido ou sem itens.' );
	}

	$episodes = array();

	foreach ( $rss->channel->item as $item ) {
		$episode = array();
		$episode['default_title'] = trim( (string) $item->title );

		$unwanted = array(
			'”' => '"',
			'“' => '"',
			'‘' => "'",
			'…' => '...',
			'’' => "'",
			'–' => '-',
		);
		$episode['title'] = trim( strtr( (string) $item->title, $unwanted ) );

		$episode['description'] = (string) $item->description;
		$episode['link']        = (string) $item->link;
		$episode['mp3_url']     = one_wp_feed_rss_monitor_xml_attribute( $item->enclosure, 'url' );
		$episode['file_size']   = one_wp_feed_rss_monitor_xml_attribute( $item->enclosure, 'length' );

		$itunes              = $item->children( 'itunes', true );
		$episode['duration'] = isset( $itunes->duration ) ? (string) $itunes->duration : '';
		$episode['season']   = isset( $itunes->season ) ? (string) $itunes->season : '';
		$episode['number']   = isset( $itunes->episode ) ? (string) $itunes->episode : '';
		$episode['type']     = isset( $itunes->episodeType ) ? (string) $itunes->episodeType : '';
		$episode['explicit'] = isset( $itunes->explicit ) ? (string) $itunes->explicit : 'No';
		$episode['image_url'] = '';

		if ( isset( $itunes->image ) ) {
			$image_attributes    = $itunes->image->attributes();
			$episode['image_url'] = isset( $image_attributes->href ) ? (string) $image_attributes->href : '';
		}

		$episode['pub_date'] = (string) $item->pubDate;
		$episode['guid']     = trim( (string) $item->guid );
		if ( '' === $episode['guid'] ) {
			$episode['guid'] = $episode['link'];
		}

		$existing_id = one_wp_feed_rss_monitor_find_existing_post(
			$episode['guid'],
			array( $episode['default_title'], $episode['title'] )
		);

		if ( $existing_id ) {
			continue;
		}

		$episode['tags'] = array();
		if ( preg_match_all( '/#([^\s#]+)/u', $episode['description'], $matches ) ) {
			foreach ( array_slice( $matches[1], 0, 10 ) as $tag ) {
				$tag = trim( sanitize_text_field( $tag ), ".,;:!?()[]{}'\"" );
				if ( '' !== $tag ) {
					$episode['tags'][] = remove_accents( $tag );
				}
			}
		}

		$episodes[] = $episode;
	}

	return $episodes;
}

/**
 * Cria o post de um episódio.
 *
 * @param array $episode Dados do episódio.
 * @return int|WP_Error
 */
function one_wp_feed_rss_monitor_create_podcast_post( $episode ) {
	$timestamp = strtotime( $episode['pub_date'] );
	if ( ! $timestamp ) {
		$timestamp = time();
	}

	$post_date_gmt = gmdate( 'Y-m-d H:i:s', $timestamp );
	$post_date     = get_date_from_gmt( $post_date_gmt, 'Y-m-d H:i:s' );
	$author_id     = get_current_user_id() ? get_current_user_id() : 1;

	$post_data = array(
		'post_title'    => $episode['title'],
		'post_content'  => $episode['description'],
		'post_status'   => 'publish',
		'post_type'     => 'post',
		'post_date'     => $post_date,
		'post_date_gmt' => $post_date_gmt,
		'post_author'   => $author_id,
		'meta_input'    => array(
			'episode_link'      => esc_url_raw( $episode['link'] ),
			'episode_mp3_url'   => esc_url_raw( $episode['mp3_url'] ),
			'episode_duration'  => sanitize_text_field( $episode['duration'] ),
			'episode_season'    => sanitize_text_field( $episode['season'] ),
			'episode_number'    => sanitize_text_field( $episode['number'] ),
			'episode_type'      => sanitize_text_field( $episode['type'] ),
			'episode_explicit'  => sanitize_text_field( $episode['explicit'] ),
			'episode_cover'     => esc_url_raw( $episode['image_url'] ),
			'episode_guid'      => sanitize_text_field( $episode['guid'] ),
		),
	);

	if ( ! empty( $episode['file_size'] ) && is_numeric( $episode['file_size'] ) ) {
		$post_data['meta_input']['episode_file_size'] = (int) $episode['file_size'];
	}

	$post_id = wp_insert_post( $post_data, true );

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	if ( ! empty( $episode['image_url'] ) ) {
		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$image_id = media_sideload_image( esc_url_raw( $episode['image_url'] ), $post_id, null, 'id' );
		if ( ! is_wp_error( $image_id ) ) {
			set_post_thumbnail( $post_id, $image_id );
		}
	}

	if ( ! empty( $episode['tags'] ) ) {
		wp_set_post_tags( $post_id, $episode['tags'] );
	}

	$categories      = array();
	$default_category = absint( get_option( 'one_wp_feed_rss_monitor_default_cat', 0 ) );
	if ( $default_category && term_exists( $default_category, 'category' ) ) {
		$categories[] = $default_category;
	}

	$map = one_wp_feed_rss_monitor_get_ids_to_terms();
	foreach ( $map as $term_id => $term ) {
		$term_id = absint( $term_id );
		$term    = (string) $term;
		if ( $term_id && '' !== $term && false !== strpos( $episode['title'], $term ) ) {
			$categories[] = $term_id;
		}
	}

	$categories = array_values( array_unique( array_filter( $categories ) ) );
	if ( ! empty( $categories ) ) {
		wp_set_post_categories( $post_id, $categories );
	}

	return $post_id;
}

/**
 * Executa a importação de todos os feeds.
 *
 * @return array|WP_Error
 */
function one_wp_feed_rss_monitor_run_import() {
	if ( get_transient( ONE_WP_FEED_RSS_MONITOR_LOCK_KEY ) ) {
		return new WP_Error( 'locked', 'Já existe uma importação em andamento.' );
	}

	set_transient( ONE_WP_FEED_RSS_MONITOR_LOCK_KEY, time(), 15 * MINUTE_IN_SECONDS );

	$created  = 0;
	$errors   = 0;
	$messages = array();

	try {
		$feeds = one_wp_feed_rss_monitor_get_feed_list();

		if ( empty( $feeds ) ) {
			return new WP_Error( 'no_feeds', 'Nenhum feed configurado.' );
		}

		foreach ( $feeds as $index => $feed_url ) {
			$episodes = one_wp_feed_rss_monitor_get_podcast_episodes( $feed_url );

			if ( is_wp_error( $episodes ) ) {
				$errors++;
				$messages[] = sprintf( 'Feed %d: %s', $index + 1, $episodes->get_error_message() );
				continue;
			}

			if ( empty( $episodes ) ) {
				$messages[] = sprintf( 'Feed %d: nenhum episódio novo.', $index + 1 );
				continue;
			}

			foreach ( $episodes as $episode ) {
				$result = one_wp_feed_rss_monitor_create_podcast_post( $episode );

				if ( is_wp_error( $result ) ) {
					$errors++;
					$messages[] = sprintf( '%s: %s', $episode['title'], $result->get_error_message() );
				} else {
					$created++;
				}
			}
		}
	} finally {
		delete_transient( ONE_WP_FEED_RSS_MONITOR_LOCK_KEY );
	}

	return array(
		'created'  => $created,
		'errors'   => $errors,
		'messages' => $messages,
	);
}

/**
 * Handler AJAX da importação manual.
 */
function one_wp_feed_rss_monitor_update_posts_episodes() {
	if ( ! check_ajax_referer( 'one_wp_feed_rss_monitor', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => 'Nonce inválido. Recarregue a página.' ), 403 );
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permissão negada.' ), 403 );
	}

	$result = one_wp_feed_rss_monitor_run_import();

	if ( is_wp_error( $result ) ) {
		wp_send_json_error(
			array(
				'message' => $result->get_error_message(),
			),
			409
		);
	}

	$message = sprintf( '%d post(s) criado(s), %d erro(s).', $result['created'], $result['errors'] );

	wp_send_json_success(
		array(
			'message'  => $message,
			'details'  => $result['messages'],
			'created'  => $result['created'],
			'errors'   => $result['errors'],
		)
	);
}
add_action( 'wp_ajax_one_wp_feed_rss_monitor_update_posts_episodes', 'one_wp_feed_rss_monitor_update_posts_episodes' );

/**
 * Garante o agendamento horário.
 */
function one_wp_feed_rss_monitor_schedule_event() {
	if ( ! wp_next_scheduled( ONE_WP_FEED_RSS_MONITOR_CRON_HOOK ) ) {
		wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', ONE_WP_FEED_RSS_MONITOR_CRON_HOOK );
	}
}
add_action( 'init', 'one_wp_feed_rss_monitor_schedule_event' );

/**
 * Executa a importação agendada.
 */
function one_wp_feed_rss_monitor_cron_run() {
	one_wp_feed_rss_monitor_run_import();
}
add_action( ONE_WP_FEED_RSS_MONITOR_CRON_HOOK, 'one_wp_feed_rss_monitor_cron_run' );

/**
 * Ativação: agenda o evento e limpa locks antigos.
 */
function one_wp_feed_rss_monitor_activate() {
	delete_transient( ONE_WP_FEED_RSS_MONITOR_LOCK_KEY );
	one_wp_feed_rss_monitor_schedule_event();
}
register_activation_hook( __FILE__, 'one_wp_feed_rss_monitor_activate' );

/**
 * Desativação: remove o agendamento e o lock.
 */
function one_wp_feed_rss_monitor_deactivate() {
	wp_clear_scheduled_hook( ONE_WP_FEED_RSS_MONITOR_CRON_HOOK );
	delete_transient( ONE_WP_FEED_RSS_MONITOR_LOCK_KEY );
}
register_deactivation_hook( __FILE__, 'one_wp_feed_rss_monitor_deactivate' );
