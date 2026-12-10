<?php
/**
 * Plugin Name: One WP Feed RSS Monitor
 * Plugin URI: https://github.com/victorandeloci/one-wp-feed-rss-monitor
 * Description: Monitora feeds RSS e publica episódios de podcast como posts.
 * Version: 1.4.0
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

define( 'ONE_WP_FEED_RSS_MONITOR_VERSION', '1.4.0' );
define( 'ONE_WP_FEED_RSS_MONITOR_FILE', __FILE__ );
define( 'ONE_WP_FEED_RSS_MONITOR_CRON_HOOK', 'one_wp_feed_rss_monitor_cron' );
define( 'ONE_WP_FEED_RSS_MONITOR_ARCHIVE_CRON_HOOK', 'one_wp_feed_rss_monitor_archive_cron' );
define( 'ONE_WP_FEED_RSS_MONITOR_LOCK_KEY', 'one_wp_feed_rss_monitor_lock' );
define( 'ONE_WP_FEED_RSS_MONITOR_ARCHIVE_LOCK_KEY', 'one_wp_feed_rss_monitor_archive_lock' );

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
 * Extrai o play-ID de uma URL de enclosure da Anchor (…/play/<id>/…).
 *
 * @param string $url URL.
 * @return string Play-ID ou ''.
 */
function one_wp_feed_rss_monitor_extract_play_id( $url ) {
	if ( preg_match( '#/play/(\d+)/#', (string) $url, $m ) ) {
		return $m[1];
	}

	return '';
}

/**
 * E-mail de alerta de takedown (opção configurável; fallback: admin_email).
 *
 * @return string
 */
function one_wp_feed_rss_monitor_get_alert_email() {
	$email = sanitize_email( (string) get_option( 'one_wp_feed_rss_monitor_alert_email', '' ) );

	return $email && is_email( $email ) ? $email : (string) get_option( 'admin_email', '' );
}

/**
 * Tamanho máximo (bytes) aceito no auto-arquivamento.
 *
 * @return int
 */
function one_wp_feed_rss_monitor_archive_max_bytes() {
	/**
	 * Filtra o tamanho máximo do MP3 no auto-arquivamento de takedowns.
	 *
	 * @param int $max_bytes Limite em bytes.
	 */
	return (int) apply_filters( 'one_wp_feed_rss_monitor_archive_max_bytes', 500 * MB_IN_BYTES );
}

/**
 * URL de áudio atual de um post (episode_mp3_url com fallback anchor_mp3_url).
 *
 * @param int $post_id ID do post.
 * @return string
 */
function one_wp_feed_rss_monitor_get_audio_url( $post_id ) {
	$url = (string) get_post_meta( $post_id, 'episode_mp3_url', true );
	if ( '' === $url ) {
		$url = (string) get_post_meta( $post_id, 'anchor_mp3_url', true );
	}

	return $url;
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
				'archiving'    => 'Baixando e hospedando o episódio localmente...',
			),
		)
	);

	$options = array(
		'feed_url_list'       => one_wp_feed_rss_monitor_get_feed_list(),
		'default_category_id' => (string) get_option( 'one_wp_feed_rss_monitor_default_cat', '' ),
		'ids_to_terms'        => one_wp_feed_rss_monitor_get_ids_to_terms(),
		'alert_email'         => one_wp_feed_rss_monitor_get_alert_email(),
	);

	$takedown_posts       = one_wp_feed_rss_monitor_get_takedown_posts();
	$duplicate_play_ids   = one_wp_feed_rss_monitor_duplicate_play_ids();

	$categories = get_categories(
		array(
			'hide_empty' => false,
		)
	);

	$next_run = wp_next_scheduled( ONE_WP_FEED_RSS_MONITOR_CRON_HOOK );

	include_once plugin_dir_path( __FILE__ ) . 'templates/cron_exec.php';
	include_once plugin_dir_path( __FILE__ ) . 'templates/takedown_panel.php';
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

	$alert_email = isset( $_POST['alert_email'] ) ? sanitize_email( wp_unslash( $_POST['alert_email'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitizado acima.
	if ( '' !== $alert_email && ! is_email( $alert_email ) ) {
		wp_send_json_error( array( 'message' => 'E-mail de alerta inválido.' ), 400 );
	}

	update_option( 'one_wp_feed_rss_monitor_feed_url_list', wp_json_encode( $feeds ) );
	update_option( 'one_wp_feed_rss_monitor_default_cat', (string) $default_category );
	update_option( 'one_wp_feed_rss_monitor_ids_to_terms', wp_json_encode( $map, JSON_UNESCAPED_UNICODE ) );
	update_option( 'one_wp_feed_rss_monitor_alert_email', $alert_email );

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
 * Aplica a regra do GUID canônico (1-F): grava o GUID do episódio apenas
 * se a meta estiver vazia, ou sempre quando ele vem do feed primário
 * (o 1º da lista configurada). Episódios publicados nos dois canais
 * param de oscilar entre GUIDs a cada ciclo.
 *
 * @param int    $post_id    ID do post.
 * @param string $guid       GUID vindo do feed.
 * @param bool   $is_primary Feed é o primário?
 */
function one_wp_feed_rss_monitor_apply_guid_rule( $post_id, $guid, $is_primary ) {
	$guid = trim( (string) $guid );
	if ( '' === $guid ) {
		return;
	}

	$current = trim( (string) get_post_meta( $post_id, 'episode_guid', true ) );
	if ( '' === $current || $is_primary ) {
		if ( $current !== $guid ) {
			update_post_meta( $post_id, 'episode_guid', $guid );
		}
	}
}

/**
 * Preenche apenas metas vazias de um post já existente a partir do episódio
 * do feed (1-E). Nunca sobrescreve meta não-vazia; `episode_file_size` = 0
 * conta como vazio. Retorna quantas metas foram preenchidas.
 *
 * @param int   $post_id ID do post.
 * @param array $episode Episódio normalizado do feed.
 * @return int
 */
function one_wp_feed_rss_monitor_backfill_empty_meta( $post_id, $episode ) {
	$map = array(
		'episode_mp3_url'  => isset( $episode['mp3_url'] ) ? esc_url_raw( $episode['mp3_url'] ) : '',
		'episode_duration' => isset( $episode['duration'] ) ? sanitize_text_field( $episode['duration'] ) : '',
		'episode_cover'    => isset( $episode['image_url'] ) ? esc_url_raw( $episode['image_url'] ) : '',
		'episode_season'   => isset( $episode['season'] ) ? sanitize_text_field( $episode['season'] ) : '',
		'episode_number'   => isset( $episode['number'] ) ? sanitize_text_field( $episode['number'] ) : '',
		'episode_type'     => isset( $episode['type'] ) ? sanitize_text_field( $episode['type'] ) : '',
		'episode_explicit' => isset( $episode['explicit'] ) ? sanitize_text_field( $episode['explicit'] ) : '',
		'episode_link'     => isset( $episode['link'] ) ? esc_url_raw( $episode['link'] ) : '',
	);

	$filled = 0;
	foreach ( $map as $key => $value ) {
		if ( '' === trim( (string) $value ) ) {
			continue;
		}
		if ( '' === trim( (string) get_post_meta( $post_id, $key, true ) ) ) {
			update_post_meta( $post_id, $key, $value );
			$filled++;
		}
	}

	if ( ! empty( $episode['file_size'] ) && is_numeric( $episode['file_size'] ) && (int) $episode['file_size'] > 0 ) {
		if ( (int) get_post_meta( $post_id, 'episode_file_size', true ) <= 0 ) {
			update_post_meta( $post_id, 'episode_file_size', (int) $episode['file_size'] );
			update_post_meta( $post_id, 'episode_file_size_checked_at', time() );
			$filled++;
		}
	}

	return $filled;
}

/**
 * Localiza um post existente pelo GUID ou, na transição, pelo título.
 * Não grava nada: quem chama decide a regra de GUID (1-F) e o backfill (1-E).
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
			return (int) $found[0];
		}
	}

	return 0;
}

/**
 * Busca e normaliza TODOS os episódios de um feed (sem tocar no banco).
 * Quem chama decide: criar, fazer backfill ou marcar takedown.
 *
 * @param string $feed_url URL do feed.
 * @return array|WP_Error
 */
function one_wp_feed_rss_monitor_parse_feed( $feed_url ) {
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

		$episode['play_id'] = one_wp_feed_rss_monitor_extract_play_id( $episode['mp3_url'] );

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
 * Compatibilidade: retorna apenas os episódios que ainda não têm post.
 *
 * @param string $feed_url URL do feed.
 * @return array|WP_Error
 */
function one_wp_feed_rss_monitor_get_podcast_episodes( $feed_url ) {
	$episodes = one_wp_feed_rss_monitor_parse_feed( $feed_url );
	if ( is_wp_error( $episodes ) ) {
		return $episodes;
	}

	return array_values(
		array_filter(
			$episodes,
			function ( $episode ) {
				return ! one_wp_feed_rss_monitor_find_existing_post(
					$episode['guid'],
					array( $episode['default_title'], $episode['title'] )
				);
			}
		)
	);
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

	if ( ! empty( $episode['file_size'] ) && is_numeric( $episode['file_size'] ) && (int) $episode['file_size'] > 0 ) {
		$post_data['meta_input']['episode_file_size'] = (int) $episode['file_size'];
		$post_data['meta_input']['episode_file_size_checked_at'] = time();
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
 * Posts marcados como removidos do Spotify (para o painel admin).
 *
 * @return WP_Post[]
 */
function one_wp_feed_rss_monitor_get_takedown_posts() {
	return get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => array( 'publish', 'private' ),
			'posts_per_page' => 50,
			'meta_key'       => 'episode_spotify_removed',
			'orderby'        => 'meta_value_num',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		)
	);
}

/**
 * Play-IDs usados por mais de um post (caso editorial #9506/#9556).
 * Calculado sob demanda, sem fetch de rede. Não altera status de nada.
 *
 * @return array<string, int[]> play_id => post IDs.
 */
function one_wp_feed_rss_monitor_duplicate_play_ids() {
	$posts = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => 'episode_mp3_url',
			'meta_compare'   => 'EXISTS',
		)
	);

	$by_play = array();
	foreach ( $posts as $post_id ) {
		$play_id = one_wp_feed_rss_monitor_extract_play_id( one_wp_feed_rss_monitor_get_audio_url( $post_id ) );
		if ( '' !== $play_id ) {
			$by_play[ $play_id ][] = (int) $post_id;
		}
	}

	return array_filter( $by_play, function ( $ids ) { return count( $ids ) > 1; } );
}

/**
 * Agenda o processamento da fila de arquivamento (uma vez por vez).
 */
function one_wp_feed_rss_monitor_schedule_archive_queue() {
	if ( ! wp_next_scheduled( ONE_WP_FEED_RSS_MONITOR_ARCHIVE_CRON_HOOK ) ) {
		wp_schedule_single_event( time() + 30, ONE_WP_FEED_RSS_MONITOR_ARCHIVE_CRON_HOOK );
	}
}

/**
 * Alerta o admin sobre novos takedowns (2-L). Um e-mail por detecção.
 *
 * @param array $newly Posts recém-marcados: array de array{id, title, play_id}.
 * @return bool
 */
function one_wp_feed_rss_monitor_notify_takedowns( $newly ) {
	if ( empty( $newly ) ) {
		return false;
	}

	$to = one_wp_feed_rss_monitor_get_alert_email();
	if ( ! $to || ! is_email( $to ) ) {
		return false;
	}

	$lines = array(
		sprintf( '%d episódio(s) saíram do feed do Spotify e foram marcados para arquivamento local:', count( $newly ) ),
		'',
	);
	foreach ( $newly as $item ) {
		$lines[] = sprintf( '- #%d %s (play %s)', $item['id'], $item['title'], $item['play_id'] );
	}
	$lines[] = '';
	$lines[] = 'Painel de takedowns: ' . admin_url( 'admin.php?page=one_wp_feed_rss_monitor' );
	$lines[] = 'O download do MP3 da CDN começa automaticamente; se falhar, hospede manualmente pelo botão no painel.';

	return (bool) wp_mail(
		$to,
		sprintf( '[%s] %d episódio(s) removido(s) do Spotify', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), count( $newly ) ),
		implode( "\n", $lines )
	);
}

/**
 * Detector de takedown (2-H): compara os play-IDs dos feeds recém-fetches
 * com os posts publicados que ainda apontam para a Anchor. Deve ser chamado
 * apenas quando TODOS os feeds responderam OK nesta execução, para não
 * gerar falso-positivos em falha parcial de fetch.
 *
 * @param string[] $current_play_ids Play-IDs presentes nos feeds agora.
 * @return array Posts recém-marcados: array de array{id, title, play_id}.
 */
function one_wp_feed_rss_monitor_detect_takedowns( $current_play_ids ) {
	$current = array_fill_keys( $current_play_ids, true );

	$posts = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'     => 'episode_mp3_url',
					'value'   => '',
					'compare' => '!=',
				),
			),
		)
	);

	$newly = array();
	foreach ( $posts as $post_id ) {
		$play_id = one_wp_feed_rss_monitor_extract_play_id( one_wp_feed_rss_monitor_get_audio_url( $post_id ) );
		if ( '' === $play_id || isset( $current[ $play_id ] ) ) {
			continue;
		}
		if ( metadata_exists( 'post', $post_id, 'episode_spotify_removed' ) ) {
			continue;
		}

		update_post_meta( $post_id, 'episode_spotify_removed', time() );
		update_post_meta( $post_id, 'episode_archive_status', 'pending' );
		if ( ! metadata_exists( 'post', $post_id, 'episode_archive_attempts' ) ) {
			update_post_meta( $post_id, 'episode_archive_attempts', 0 );
		}
		update_post_meta( $post_id, 'episode_archive_next_try', time() );

		$newly[] = array(
			'id'      => (int) $post_id,
			'title'   => get_the_title( $post_id ),
			'play_id' => $play_id,
		);
	}

	if ( ! empty( $newly ) ) {
		one_wp_feed_rss_monitor_schedule_archive_queue();
	}

	return $newly;
}

/**
 * HEAD seguindo redirects manualmente (sem `redirection` do WP_HTTP).
 *
 * `wp_remote_head()` com `'redirection' => 5` faz o Requests baixar o corpo
 * inteiro do MP3 ao seguir o 302 da Anchor — OOM validado ao vivo num
 * episódio de ~122 MB. A cadeia manual de HEADs (`redirection => 0`) chega
 * ao status/content-length finais sem transferir o arquivo.
 *
 * @param string $url       URL inicial.
 * @param int    $timeout   Timeout por salto (s).
 * @param int    $max_hops  Máximo de redirects.
 * @return array{code:int, content_length:int, content_type:string, final_url:string}|WP_Error
 */
function one_wp_feed_rss_monitor_remote_head_follow( $url, $timeout = 15, $max_hops = 5 ) {
	$current = $url;

	for ( $hop = 0; $hop <= $max_hops; $hop++ ) {
		$response = wp_remote_head(
			$current,
			array(
				'timeout'     => $timeout,
				'redirection' => 0,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$location = (string) wp_remote_retrieve_header( $response, 'location' );

		if ( $code < 300 || $code >= 400 || '' === $location || $hop === $max_hops ) {
			return array(
				'code'           => $code,
				'content_length' => (int) wp_remote_retrieve_header( $response, 'content-length' ),
				'content_type'   => (string) wp_remote_retrieve_header( $response, 'content-type' ),
				'final_url'      => $current,
			);
		}

		$current = $location;
	}

	return new WP_Error( 'too_many_redirects', 'Redirecionamentos demais ao verificar o áudio.' );
}

/**
 * Status HTTP atual do áudio de um episódio (HEAD em cadeia, cache 1h).
 * Usado só no painel admin; nunca na geração do feed.
 *
 * @param int    $post_id ID do post.
 * @param string $url     URL do áudio.
 * @return int Código HTTP ou 0 se indisponível.
 */
function one_wp_feed_rss_monitor_audio_http_status( $post_id, $url ) {
	$cache_key = 'one_wp_audio_status_' . (int) $post_id;
	$cached    = get_transient( $cache_key );
	if ( false !== $cached ) {
		return (int) $cached;
	}

	$code = 0;
	$head = one_wp_feed_rss_monitor_remote_head_follow( $url, 3 );
	if ( ! is_wp_error( $head ) ) {
		$code = (int) $head['code'];
	}

	set_transient( $cache_key, $code, HOUR_IN_SECONDS );

	return $code;
}

/**
 * Arquiva UM episódio: baixa o MP3 da Anchor para a mídia local e troca
 * `episode_mp3_url`, mantendo GUID, duration e pubDate intactos (2-I).
 *
 * @param int $post_id ID do post.
 * @return true|WP_Error
 */
function one_wp_feed_rss_monitor_archive_one( $post_id ) {
	$post_id = (int) $post_id;
	$url     = one_wp_feed_rss_monitor_get_audio_url( $post_id );

	if ( '' === $url ) {
		return new WP_Error( 'no_audio', 'Post sem URL de áudio.' );
	}

	$play_id = one_wp_feed_rss_monitor_extract_play_id( $url );
	if ( '' === $play_id && false === strpos( $url, 'anchor.fm' ) ) {
		return new WP_Error( 'already_local', 'O áudio já não aponta para a Anchor.' );
	}

	$head = one_wp_feed_rss_monitor_remote_head_follow( $url, 15 );
	if ( is_wp_error( $head ) ) {
		return new WP_Error( 'head_failed', $head->get_error_message() );
	}
	$code = (int) $head['code'];
	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error( 'http_status', sprintf( 'A CDN respondeu HTTP %d.', $code ) );
	}
	$length = (int) $head['content_length'];
	if ( $length > 0 && $length > one_wp_feed_rss_monitor_archive_max_bytes() ) {
		return new WP_Error( 'too_large', sprintf( 'Arquivo de %d bytes excede o limite configurado.', $length ) );
	}

	if ( ! function_exists( 'media_handle_sideload' ) ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	// Stream para arquivo temporário: baixar o MP3 inteiro em memória
	// (download_url/wp_remote_get sem stream) estoura o limite de memória
	// do PHP em episódios grandes.
	$tmp_file = wp_tempnam( 'one-wp-feed-archive' );
	if ( ! $tmp_file ) {
		return new WP_Error( 'tmp_failed', 'Não foi possível criar o arquivo temporário para o download.' );
	}

	$download = wp_remote_get(
		$url,
		array(
			'timeout'     => 300,
			'redirection' => 5,
			'stream'      => true,
			'filename'    => $tmp_file,
		)
	);

	if ( is_wp_error( $download ) ) {
		@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return $download;
	}

	$download_code = (int) wp_remote_retrieve_response_code( $download );
	if ( $download_code < 200 || $download_code >= 300 || ! is_file( $tmp_file ) || (int) filesize( $tmp_file ) <= 0 ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_filesize
		@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return new WP_Error( 'download_failed', sprintf( 'O download do MP3 falhou (HTTP %d).', $download_code ) );
	}

	$filename       = sprintf( 'episode-%d-%s.mp3', $post_id, '' !== $play_id ? $play_id : 'anchor' );
	$attachment_id  = media_handle_sideload(
		array(
			'tmp_name' => $tmp_file,
			'name'     => $filename,
			'type'     => 'audio/mpeg',
		),
		$post_id
	);

	if ( is_wp_error( $attachment_id ) ) {
		@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return $attachment_id;
	}

	$local_path = (string) get_attached_file( $attachment_id );
	$local_url  = (string) wp_get_attachment_url( $attachment_id );
	$size       = $local_path && is_file( $local_path ) ? (int) filesize( $local_path ) : $length; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_filesize

	if ( '' === $local_url || $size <= 0 ) {
		return new WP_Error( 'archive_invalid', 'O arquivo baixado não pôde ser registrado na mídia.' );
	}

	update_post_meta( $post_id, 'episode_mp3_url', $local_url );
	update_post_meta( $post_id, 'episode_file_size', $size );
	update_post_meta( $post_id, 'episode_file_size_checked_at', time() );
	update_post_meta( $post_id, 'episode_archived_at', time() );
	update_post_meta( $post_id, 'episode_archive_status', 'archived' );
	update_post_meta( $post_id, 'episode_archive_attempts', 0 );
	delete_post_meta( $post_id, 'episode_archive_next_try' );
	delete_post_meta( $post_id, 'episode_archive_last_error' );

	if ( function_exists( 'onepodcast_clear_feed_cache' ) ) {
		onepodcast_clear_feed_cache();
	} else {
		delete_transient( 'onepodcast_feed_cache' );
	}

	return true;
}

/**
 * Processa a fila de arquivamento (2-I/3-O): poucos por vez (arquivos
 * grandes), lock próprio, backoff entre tentativas, máx. 3 tentativas.
 * Falhas ficam visíveis no painel (episode_archive_last_error).
 *
 * @param int $limit Máximo de episódios por execução.
 * @return array|WP_Error
 */
function one_wp_feed_rss_monitor_process_archive_queue( $limit = 2 ) {
	if ( get_transient( ONE_WP_FEED_RSS_MONITOR_ARCHIVE_LOCK_KEY ) ) {
		return new WP_Error( 'locked', 'Já existe um arquivamento em andamento.' );
	}

	set_transient( ONE_WP_FEED_RSS_MONITOR_ARCHIVE_LOCK_KEY, time(), 30 * MINUTE_IN_SECONDS );

	$archived = 0;
	$failed   = 0;
	$pending  = 0;

	try {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => 'episode_spotify_removed',
				'meta_compare'   => 'EXISTS',
				'orderby'        => 'meta_value_num',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$processed = 0;
		foreach ( $posts as $post_id ) {
			$status   = (string) get_post_meta( $post_id, 'episode_archive_status', true );
			$next_try = (int) get_post_meta( $post_id, 'episode_archive_next_try', true );

			if ( 'archived' === $status || 'failed' === $status ) {
				continue;
			}
			if ( $next_try > time() ) {
				$pending++;
				continue;
			}
			if ( $processed >= $limit ) {
				$pending++;
				continue;
			}

			$processed++;
			$result = one_wp_feed_rss_monitor_archive_one( $post_id );

			if ( true === $result ) {
				$archived++;
			} else {
				$attempts = (int) get_post_meta( $post_id, 'episode_archive_attempts', true ) + 1;
				update_post_meta( $post_id, 'episode_archive_attempts', $attempts );
				update_post_meta( $post_id, 'episode_archive_last_error', $result->get_error_message() );
				update_post_meta( $post_id, 'episode_archive_next_try', time() + HOUR_IN_SECONDS * $attempts );
				update_post_meta( $post_id, 'episode_archive_status', $attempts >= 3 ? 'failed' : 'pending' );
				$failed++;
			}
		}
	} finally {
		delete_transient( ONE_WP_FEED_RSS_MONITOR_ARCHIVE_LOCK_KEY );
	}

	if ( $pending > 0 ) {
		one_wp_feed_rss_monitor_schedule_archive_queue();
	}

	return array(
		'archived' => $archived,
		'failed'   => $failed,
		'pending'  => $pending,
	);
}
add_action(
	ONE_WP_FEED_RSS_MONITOR_ARCHIVE_CRON_HOOK,
	function () {
		one_wp_feed_rss_monitor_process_archive_queue();
	}
);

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

	$created          = 0;
	$updated          = 0;
	$errors           = 0;
	$messages         = array();
	$all_feeds_ok     = true;
	$current_play_ids = array();
	$newly_removed    = array();

	try {
		$feeds = one_wp_feed_rss_monitor_get_feed_list();

		if ( empty( $feeds ) ) {
			return new WP_Error( 'no_feeds', 'Nenhum feed configurado.' );
		}

		foreach ( $feeds as $index => $feed_url ) {
			$is_primary = ( 0 === $index );
			$episodes   = one_wp_feed_rss_monitor_parse_feed( $feed_url );

			if ( is_wp_error( $episodes ) ) {
				$errors++;
				$all_feeds_ok = false;
				$messages[]   = sprintf( 'Feed %d: %s', $index + 1, $episodes->get_error_message() );
				continue;
			}

			foreach ( $episodes as $episode ) {
				if ( ! empty( $episode['play_id'] ) ) {
					$current_play_ids[] = $episode['play_id'];
				}

				$existing_id = one_wp_feed_rss_monitor_find_existing_post(
					$episode['guid'],
					array( $episode['default_title'], $episode['title'] )
				);

				if ( $existing_id ) {
					one_wp_feed_rss_monitor_apply_guid_rule( $existing_id, $episode['guid'], $is_primary );

					if ( one_wp_feed_rss_monitor_backfill_empty_meta( $existing_id, $episode ) > 0 ) {
						$updated++;
					}

					// Voltou para o feed: limpa a marca de takedown.
					if ( metadata_exists( 'post', $existing_id, 'episode_spotify_removed' ) ) {
						delete_post_meta( $existing_id, 'episode_spotify_removed' );
						delete_post_meta( $existing_id, 'episode_archive_status' );
						delete_post_meta( $existing_id, 'episode_archive_next_try' );
						delete_post_meta( $existing_id, 'episode_archive_last_error' );
					}

					continue;
				}

				$result = one_wp_feed_rss_monitor_create_podcast_post( $episode );

				if ( is_wp_error( $result ) ) {
					$errors++;
					$messages[] = sprintf( '%s: %s', $episode['title'], $result->get_error_message() );
				} else {
					$created++;
				}
			}
		}

		// Detector de takedown (2-H): só com todos os feeds OK nesta execução.
		if ( $all_feeds_ok ) {
			$newly_removed = one_wp_feed_rss_monitor_detect_takedowns( array_unique( $current_play_ids ) );

			if ( ! empty( $newly_removed ) ) {
				one_wp_feed_rss_monitor_notify_takedowns( $newly_removed );
				foreach ( $newly_removed as $item ) {
					$messages[] = sprintf( 'Takedown detectado: #%d %s (play %s) — arquivamento agendado.', $item['id'], $item['title'], $item['play_id'] );
				}
			}
		} else {
			$messages[] = 'Um feed falhou nesta execução; detecção de takedown adiada para o próximo ciclo.';
		}
	} finally {
		delete_transient( ONE_WP_FEED_RSS_MONITOR_LOCK_KEY );
	}

	return array(
		'created'   => $created,
		'updated'   => $updated,
		'errors'    => $errors,
		'takedowns' => count( $newly_removed ),
		'messages'  => $messages,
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

	$message = sprintf(
		'%d post(s) criado(s), %d atualizado(s), %d takedown(s) detectado(s), %d erro(s).',
		$result['created'],
		isset( $result['updated'] ) ? $result['updated'] : 0,
		isset( $result['takedowns'] ) ? $result['takedowns'] : 0,
		$result['errors']
	);

	wp_send_json_success(
		array(
			'message'   => $message,
			'details'   => $result['messages'],
			'created'   => $result['created'],
			'updated'   => isset( $result['updated'] ) ? $result['updated'] : 0,
			'takedowns' => isset( $result['takedowns'] ) ? $result['takedowns'] : 0,
			'errors'    => $result['errors'],
		)
	);
}
add_action( 'wp_ajax_one_wp_feed_rss_monitor_update_posts_episodes', 'one_wp_feed_rss_monitor_update_posts_episodes' );

/**
 * Handler AJAX do arquivamento manual (2-J): baixa o MP3 da Anchor e
 * hospeda localmente, para episódios marcados (inclusive os que o
 * auto-download falhou). Nonce + manage_options, como os demais handlers.
 */
function one_wp_feed_rss_monitor_archive_episode_ajax() {
	if ( ! check_ajax_referer( 'one_wp_feed_rss_monitor', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => 'Nonce inválido. Recarregue a página.' ), 403 );
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permissão negada.' ), 403 );
	}

	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint aplicado.
	if ( ! $post_id || ! get_post( $post_id ) ) {
		wp_send_json_error( array( 'message' => 'Episódio inválido.' ), 400 );
	}

	if ( get_transient( ONE_WP_FEED_RSS_MONITOR_ARCHIVE_LOCK_KEY ) ) {
		wp_send_json_error( array( 'message' => 'Já existe um arquivamento em andamento. Aguarde e tente de novo.' ), 409 );
	}

	$result = one_wp_feed_rss_monitor_archive_one( $post_id );

	if ( is_wp_error( $result ) ) {
		update_post_meta( $post_id, 'episode_archive_last_error', $result->get_error_message() );
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
	}

	wp_send_json_success(
		array(
			'message'   => sprintf( 'Episódio #%d hospedado localmente.', $post_id ),
			'local_url' => (string) get_post_meta( $post_id, 'episode_mp3_url', true ),
		)
	);
}
add_action( 'wp_ajax_one_wp_feed_rss_monitor_archive_episode', 'one_wp_feed_rss_monitor_archive_episode_ajax' );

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
	// Limpeza 0.6: opção órfã singular, sem uso no código.
	delete_option( 'one_wp_feed_rss_monitor_feed_url' );
	one_wp_feed_rss_monitor_schedule_event();
}
register_activation_hook( __FILE__, 'one_wp_feed_rss_monitor_activate' );

/**
 * Desativação: remove o agendamento e o lock.
 */
function one_wp_feed_rss_monitor_deactivate() {
	wp_clear_scheduled_hook( ONE_WP_FEED_RSS_MONITOR_CRON_HOOK );
	wp_clear_scheduled_hook( ONE_WP_FEED_RSS_MONITOR_ARCHIVE_CRON_HOOK );
	delete_transient( ONE_WP_FEED_RSS_MONITOR_LOCK_KEY );
	delete_transient( ONE_WP_FEED_RSS_MONITOR_ARCHIVE_LOCK_KEY );
}
register_deactivation_hook( __FILE__, 'one_wp_feed_rss_monitor_deactivate' );
