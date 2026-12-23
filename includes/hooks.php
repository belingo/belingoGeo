<?php

/**
 * Подключение плагина к ядру WordPress: фильтры заголовков, ссылок,
 * правила перезаписи, скрипты и защита системного города.
 *
 * @package BelingoGeo
 */

add_filter('the_title', 'belingogeo_city_title', 99, 1);
add_filter('wp_title', 'belingogeo_city_title', 99, 1);
/**
 * Обрабатывает шорткоды в заголовках записей на фронтенде.
 *
 * @param string $title Заголовок.
 * @return string Заголовок с раскрытыми шорткодами.
 */
function belingogeo_city_title( $title ) {

	if(!is_admin() && !is_search()) {
		$title = do_shortcode($title);
	}
	
	return $title;

}

add_filter( 'redirect_canonical', 'belingogeo_redirect_canonical', 10, 2 );
/**
 * Корректирует канонический редирект для главной страницы, sitemap и 404.
 *
 * @param string|false $redirect_url  URL редиректа.
 * @param string       $requested_url Запрошенный URL.
 * @return string|false
 */
function belingogeo_redirect_canonical( $redirect_url, $requested_url ) {

	if( is_front_page() && get_option( 'belingo_geo_url_type' ) == 'subdirectory' ) {
		$parsed_requested_url = parse_url( $requested_url );
		if( !preg_match( '/\/$/', $parsed_requested_url['path'] ) ) {
			if( isset( $_SERVER['QUERY_STRING'] ) && !empty( $_SERVER['QUERY_STRING'] ) ) {
				$redirect_url = str_replace( '?', '/?', $requested_url );
			}else{
				$redirect_url = $requested_url . '/';
			}
		}else{
			$redirect_url = false;
		}
	}

	if( preg_match( '/sitemap.*\.xml/', $_SERVER['REQUEST_URI'] ) ) {
		$redirect_url = false;
	}

	if( is_404() ) {
		$redirect_url = false;
	}

	return $redirect_url;

}

add_action( 'wp_enqueue_scripts', 'belingogeo_ajax_data', 99 );
/**
 * Передаёт данные плагина в JS (`belingoGeo`) для AJAX-запросов.
 *
 * @return void
 */
function belingogeo_ajax_data() {

	if(isset($_SERVER['REQUEST_URI'])) {
		$request_uri = sanitize_url($_SERVER['REQUEST_URI']);
	}else{
		$request_uri = '';
	}

    $object = get_queried_object();
    if(is_object($object)) {
    	$object = get_class($object);
    }else{
    	$object = false;
    }

    $back_url = $request_uri;

    $city = belingoGeo_get_current_city();
    if($city) {
    	$back_url = belingogeo_remove_city_url($request_uri, $city->get_slug());
    }

	wp_localize_script( 'belingo-geo-scripts', 'belingoGeo',
		apply_filters( 'belingogeo_ajax_data', array(
			'ajaxurl' => admin_url('admin-ajax.php'),
			'object_id' => get_queried_object_id(),
			'object' => $object,
			'backurl' => $back_url
		))
	);

}

add_action( 'wp_enqueue_scripts', 'belingo_geo_scripts' );
/**
 * Подключает стили и скрипты плагина на фронтенде.
 *
 * @return void
 */
function belingo_geo_scripts() {

	wp_enqueue_style('belingo-geo', BELINGO_GEO_PLUGIN_URL . '/css/belingoGeo.css', array(), BELINGO_GEO_VERSION);

	//if(!wp_script_is('jquery', 'enqueued')) {
    //    wp_enqueue_script('jquery');
    //}
	wp_enqueue_script('belingo-geo-scripts', BELINGO_GEO_PLUGIN_URL . '/js/belingoGeo.js', array(), BELINGO_GEO_VERSION, true);

}

add_action( 'wp_footer', 'belingogeo_footer_action' );
/**
 * Выводит всплывающие окна выбора города в подвале сайта (если включено в настройках).
 *
 * @return void
 */
function belingogeo_footer_action(){

	$belingo_geo_basic_enable_windows_in_footer = get_option('belingo_geo_basic_enable_windows_in_footer');

	if($belingo_geo_basic_enable_windows_in_footer && $belingo_geo_basic_enable_windows_in_footer == 1) {
		echo do_shortcode('[belingogeo_popup_select_city]');
	}

}

add_filter( 'rewrite_rules_array', 'belingogeo_rewrite_rules_array' );
/**
 * Добавляет правила перезаписи URL с городом для всех маршрутов WordPress.
 *
 * @param array $rules Существующие правила перезаписи.
 * @return array Правила с добавленными маршрутами городов.
 */
function belingogeo_rewrite_rules_array( $rules ) {

	$allow = true;
	$allow = apply_filters('belingogeo_allow_rewrite_rules', $allow, $rules);

	if(!$allow) {
		return $rules;
	}

	$disable_urls = get_option('belingo_geo_basic_disable_url');

	if($disable_urls && $disable_urls == 1) {
		return $rules;
	}

	$belingoGeo_rules = [];
	$belingoGeo_rules_woo_categories = [];
	$belingoGeo_rules_last_woo_rule = 0;

	$args = [
		'posts_per_page' => -1
	];

	$default_city = belingogeo_get_default_city();
	if($default_city) {
		$exclude_default_city = array($default_city->get_id());
		$args['post__not_in'] = $exclude_default_city;
	}

	$cities = belingoGeo_get_cities($args);
	$i = 1;
	foreach($rules as $key => $rule) {
		if(belingogeo_check_disallow_rule($key, $rule)) {
			foreach($cities as $city) {
				if($rule == 'index.php?product_cat=$matches[1]' || $rule == 'index.php?product_cat=$matches[1]&paged=$matches[2]') {
					$belingoGeo_rules_woo_categories[$city->get_slug().'/'.$key] = $rule.'&geo_city='.$city->get_slug();
				}else{
					if($rule == 'index.php?product_cat=$matches[1]&cpage=$matches[2]') {
						$belingoGeo_rules_last_woo_rule = $i;
					}
					$belingoGeo_rules[$city->get_slug().'/'.$key] = $rule.'&geo_city='.$city->get_slug();
				}
				$i++;
			}
		}
	}

	if(count($belingoGeo_rules_woo_categories) > 0) {
		$belingoGeo_rules = array_slice($belingoGeo_rules, 0, $belingoGeo_rules_last_woo_rule, true) +
				   $belingoGeo_rules_woo_categories +
				   array_slice($belingoGeo_rules, $belingoGeo_rules_last_woo_rule, count($belingoGeo_rules), true);
	}

	$belingoGeo_frontpage_rules = belingogeo_rewrite_frontpage($cities);
	$belingoGeo_sitemaps_rules = belingogeo_rewrite_sitemaps($cities);

	$rules = array_merge($belingoGeo_sitemaps_rules,$belingoGeo_frontpage_rules, $belingoGeo_rules, $rules);

	$rules = apply_filters('belingogeo_rewrite_rules_array', $rules);

	return $rules;

}

/**
 * Добавляет город к ссылкам на записи, страницы и термины на фронтенде.
 *
 * @param string         $url    Исходная ссылка.
 * @param int|WP_Post|WP_Term $object Объект, для которого строится ссылка.
 * @return string Ссылка с городом.
 */
function belingogeo_generate_links($url, $object) {

	$allow = true;
	$allow = apply_filters('belingogeo_allow_generate_links', $allow, $url, $object);

	if(is_admin()) {
		return $url;
	}

	if(!$allow) {
		return $url;
	}

	$disable_urls = get_option('belingo_geo_basic_disable_url');
	if( $disable_urls && get_option( 'belingo_geo_url_type' ) == 'subdirectory' ) {
		return $url;
	}

	if(is_object($object)) {
		$object_name = get_class($object);
		if($object_name == 'WP_Term') {
			$object_id = $object->term_id;
		}elseif($object_name == 'WP_Post') {
			$object_id = $object->ID;
		}else{
			$object_id = false;
		}
	}else{
		$object_name = 'WP_Post';
		$object_id = $object;
	}

	$belingo_geo_basic_filter_links_by_url = get_option('belingo_geo_basic_filter_links_by_url');

	if($belingo_geo_basic_filter_links_by_url) {
		if(!get_query_var('geo_city')) {
			return $url;
		}
		$city_slug = sanitize_title( get_query_var('geo_city') );
	}else{
		$city = belingoGeo_get_current_city();
		if(!$city) {
			return $url;
		}
		$city_slug = $city->get_slug();
	}

	$original_url = $url;

	if( !belingogeo_is_exclude( $object_id, $object_name ) && !preg_match( '/sitemap.*\.xml/', $_SERVER['REQUEST_URI'] ) ) {
		$url = belingoGeo_append_city_url($url, $city_slug);
	}

	return apply_filters( 'belingogeo_generate_link', $url, $original_url, $city_slug, $object, $object_id );

}
add_filter( 'page_link', 'belingogeo_generate_links', 10, 2 );
add_filter( 'post_link', 'belingogeo_generate_links', 10, 2 );
add_filter( 'term_link', 'belingogeo_generate_links', 10, 2 );
add_filter( 'post_type_link', 'belingogeo_generate_links', 10, 2 );
add_filter( 'month_link', 'belingogeo_generate_links', 10, 2 );
add_filter( 'year_link', 'belingogeo_generate_links', 10, 2 );

add_action( 'admin_footer-edit.php', function () {
	global $post_type_object;

	if ( current_user_can( $post_type_object->cap->create_posts ) && $post_type_object->name == 'cities') {
		?>
		<script>
			jQuery('a.page-title-action').after('<a href="admin.php?page=belingogeo_import" class="page-title-action"><?php _e('Import', 'belingogeo'); ?></a> <a href="admin.php?page=belingogeo_export" class="page-title-action"><?php _e('Export', 'belingogeo'); ?></a>');
		</script>
		<?php
	}
} );

add_filter( 'post_row_actions', 'belingogeo_default_row_actions', 10, 2 );
/**
 * Убирает действие «В корзину» для системного города.
 *
 * @param array   $actions Действия строки списка.
 * @param WP_Post $post    Текущая запись.
 * @return array
 */
function belingogeo_default_row_actions($actions, $post) {

	if($post->post_name == 'default-city') {
		unset($actions['trash']);
	}

	return $actions;

}

add_action( 'pre_trash_post', 'belingogeo_restrict_default_deletion', 10, 2 );
add_filter( 'pre_delete_post', 'belingogeo_restrict_default_deletion', 10, 2 );
/**
 * Запрещает удаление системного города.
 *
 * @param mixed   $delete Результат проверки удаления.
 * @param WP_Post $post   Запись.
 * @return mixed
 */
function belingogeo_restrict_default_deletion( $delete, $post ) {

	if($post->post_name == 'default-city') {
		wp_die( __('Can\'t delete default city', 'belingogeo') );
	}

	return $delete;
}

add_filter( 'display_post_states', 'belingogeo_mark_in_city_list_default', 10, 2 );
/**
 * Помечает системный город статусом «Системный город» в списке.
 *
 * @param array   $post_states Статусы записи.
 * @param WP_Post $post        Запись.
 * @return array
 */
function belingogeo_mark_in_city_list_default( $post_states, $post ) {

	if($post->post_name == 'default-city') {
		$post_states[] = __('System city', 'belingogeo');
	}

	return $post_states;

}

add_action( 'init', 'belingogeo_init' );
/**
 * Синхронизирует опцию отключения URL с выбранным типом ссылок.
 *
 * @return void
 */
function belingogeo_init() {

	$belingo_geo_url_type = get_option('belingo_geo_url_type');
	$belingo_geo_basic_disable_url = get_option('belingo_geo_basic_disable_url');

	if( $belingo_geo_url_type == 'disabled' || $belingo_geo_url_type == 'multisite' || $belingo_geo_url_type == 'existing' ) {
		if(!$belingo_geo_basic_disable_url) {
			update_option('belingo_geo_basic_disable_url', true);
		}
	}else{
		if($belingo_geo_basic_disable_url) {
			update_option('belingo_geo_basic_disable_url', false);
		}
	}

}

?>