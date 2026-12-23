<?php

/**
 * Базовые функции плагина: работа с URL города, cookie и определение города.
 *
 * @package BelingoGeo
 */

/**
 * Добавляет слаг города в URL. Если город не передан, берётся из cookie `geo_city`.
 *
 * @param string $url  Исходный URL.
 * @param string $city Слаг города (необязательно).
 * @return string URL с префиксом города.
 * @uses belingogeo_insert_city_url()
 */
function belingoGeo_append_city_url($url, $city) {

	$city = sanitize_title( $city );

	if(preg_match('/\/'.$city.'\//', $url)) {
		return $url;
	}

	if(!empty($city)) {
		$url = belingogeo_insert_city_url($url, $city);
	}else{
		if(isset($_COOKIE['geo_city'])) {
			$city = sanitize_text_field($_COOKIE['geo_city']);
			$url = belingogeo_insert_city_url($url, $city);
		}
	}

	return $url;

}

/**
 * Вставляет слаг города после адреса сайта в URL.
 *
 * @param string $url  Исходный URL.
 * @param string $city Слаг города.
 * @return string Изменённый URL.
 */
function belingogeo_insert_city_url($url, $city) {

	$city = sanitize_title( $city );

	$charset = mb_detect_encoding($url);
	$url = iconv($charset, "UTF-8", $url);

	$url = str_replace(get_site_url(),get_site_url().'/'.$city,$url);

	$url = apply_filters('belingogeo_insert_city_url', $url, $city);

	return $url;

}

/**
 * Проверяет, содержит ли URL сегмент, совпадающий со слагом города.
 *
 * @param string $url Проверяемый URL.
 * @return BelingoGeo_City|false Объект города или false.
 * @uses belingogeo_get_city_by()
 */
function belingogeo_is_city_in_url($url) {

	$pathAr = explode("/", $url);
	if(is_array($pathAr)) {
		foreach($pathAr as $path) {
			if(!empty($path)) {
				$city = belingogeo_get_city_by('slug', $path);
				if($city) {
					return $city;
				}
			}
		}
	}

	return false;

}

/**
 * Удаляет слаг города из URL.
 *
 * @param string $url  URL с городом.
 * @param string $city Слаг города.
 * @return string URL без города.
 */
function belingogeo_remove_city_url($url, $city) {

	$charset = mb_detect_encoding($url);
	$url = iconv($charset, "UTF-8", $url);

	if(preg_match('/^\/'.$city.'\//', $url)) {
		return str_replace('/'.$city,'',$url);
	}

	$siteurl = preg_replace('/\/$/', '', get_option('siteurl'));

	$protocol = 'http://';

	if(is_ssl()) {
		$protocol = 'https://';
	}

	$host = str_replace( ['www.',$protocol], '', $siteurl );

	$url = str_replace($host.'/'.$city, $host, $url);

	$url = apply_filters('belingogeo_remove_city_url', $url, $city);

	return $url;

}

/**
 * Отдаёт CSV-файл на скачивание с корректными заголовками.
 *
 * @param string $file Абсолютный путь к файлу.
 * @return void
 */
function belingogeo_download_csv_file($file) {

	if ( function_exists( 'gc_enable' ) ) {
		gc_enable(); // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.gc_enableFound
	}
	if ( function_exists( 'apache_setenv' ) ) {
		@apache_setenv( 'no-gzip', 1 ); // @codingStandardsIgnoreLine
	}
	@ini_set( 'zlib.output_compression', 'Off' ); // @codingStandardsIgnoreLine
	@ini_set( 'output_buffering', 'Off' ); // @codingStandardsIgnoreLine
	@ini_set( 'output_handler', '' ); // @codingStandardsIgnoreLine
	ignore_user_abort( true );
	if ( function_exists( 'set_time_limit' ) && false === strpos( ini_get( 'disable_functions' ), 'set_time_limit' ) && ! ini_get( 'safe_mode' ) ) { // phpcs:ignore PHPCompatibility.IniDirectives.RemovedIniDirectives.safe_modeDeprecatedRemoved
		@set_time_limit( 0 ); // @codingStandardsIgnoreLine
	}
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=' . basename($file) );
	header( 'Pragma: no-cache' );
	header( 'Expires: 0' );
	readfile($file);

}

/**
 * Возвращает список всех уникальных мета-ключей записей типа `cities`.
 *
 * @return array Массив строк `meta_key`.
 */
function belingogeo_get_all_meta_keys() {
    global $wpdb;

    $type = 'cities';

    $res = $wpdb->get_results($wpdb->prepare(
        "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE post_id IN
        (SELECT ID FROM {$wpdb->posts} WHERE post_type = %s)", $type
    ), ARRAY_A);

    return $res;

}

/**
 * Возвращает список городов (без системного `default-city`).
 *
 * @param array $args Дополнительные параметры WP_Query.
 * @return BelingoGeo_City[] Массив объектов городов.
 */
function belingoGeo_get_cities($args = array()) {

	$cities = [];

	$default_args = [
		'post_type'   => 'cities',
		'post_status' => 'publish',
		'suppress_filters' => true
	];

	$args = array_merge($default_args, $args);

	$query = new WP_Query($args);
	if($query->have_posts()) {
		while($query->have_posts()) {
			$query->the_post();
			$city = new BelingoGeo_City(get_the_ID());
			if($city->get_slug() != 'default-city') {
				$cities[] = $city;
			}
		}
		wp_reset_postdata();
	}

	return $cities;

}

/**
 * Удаляет cookie `nogeo` (пользователь отказался от определения города).
 *
 * @return void
 */
function belingogeo_remove_nogeo_cookie() {
	if(isset($_COOKIE['nogeo'])) {
		unset($_COOKIE['nogeo']);
		setcookie('nogeo', 1, time()-1209600, COOKIEPATH, COOKIE_DOMAIN, false);
	}
}

/**
 * Сохраняет выбранный город в cookie `geo_city` на 14 дней.
 *
 * @param string $city_name Название города.
 * @param string $city_slug Слаг города.
 * @return void
 */
function belingogeo_save_geo_cookie($city_name, $city_slug) {
	setcookie('geo_city', $city_slug, time()+1209600, COOKIEPATH, COOKIE_DOMAIN, false);
	$city = belingogeo_get_city_by('slug', $city_slug);
	if(!$city) {
		setcookie('nogeo_name', $city_name, time()+1209600, COOKIEPATH, COOKIE_DOMAIN, false);
	}
}

/**
 * Удаляет cookie выбранного города `geo_city`.
 *
 * @return void
 */
function belingogeo_remove_geo_cookie() {
	if(isset($_COOKIE['geo_city'])) {
		$city_name = sanitize_text_field($_COOKIE['geo_city']);
		unset($_COOKIE['geo_city']);
		setcookie('geo_city', $city_name, time()-1209600, COOKIEPATH, COOKIE_DOMAIN, false);
	}
}

/**
 * Устанавливает cookie `nogeo`, чтобы не предлагать выбор города повторно.
 *
 * @return void
 */
function belingogeo_save_nogeo_cookie() {
	setcookie('nogeo', 1, time()+1209600, COOKIEPATH, COOKIE_DOMAIN, false);
}

/**
 * Сохраняет текущий определённый город в cookie.
 *
 * @return void
 * @uses belingoGeo_get_current_city()
 */
function belingogeo_save_current_city_in_cookie() {
	$city = belingoGeo_get_current_city();
	if($city) {
		belingogeo_remove_nogeo_cookie();
		belingogeo_save_geo_cookie($city->get_name(), $city->get_slug());
	}
}

/**
 * Возвращает город по умолчанию из настроек плагина.
 *
 * @return BelingoGeo_City|false
 */
function belingogeo_get_default_city() {

	$default_city_id = get_option('belingo_geo_basic_default_nonecity');
	if($default_city_id) {
		$city = belingogeo_get_city_by('id', $default_city_id[0]);
	}

	if(isset($city)) {
		return $city;
	}

	return false;

}

/**
 * Находит город по ID, слагу или названию (с кэшированием в рамках запроса).
 *
 * @param string $by    Поле поиска: `id`, `slug` или `title`.
 * @param mixed  $value Значение поля.
 * @return BelingoGeo_City|false
 */
function belingogeo_get_city_by($by, $value) {

	static $cache = [];

	$cache_key = $by . ':' . (is_scalar($value) ? (string) $value : serialize($value));

	if(array_key_exists($cache_key, $cache)) {
		return $cache[$cache_key] ? new BelingoGeo_City($cache[$cache_key]) : false;
	}

	if($by == 'id') {
		$city = get_post($value, ARRAY_A);
		if($city) {
			$city_id = $city['ID'];
		}
	}

	if($by == 'slug' || $by == 'title') {
		global $wpdb;

		if($by == 'slug') {
			$lookup_value = sanitize_title_for_query($value);
			$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'cities' AND post_status = 'publish' AND post_name = %s ORDER BY post_date DESC LIMIT 1";
		}else{
			$lookup_value = $value;
			$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'cities' AND post_status = 'publish' AND post_title = %s ORDER BY post_date DESC LIMIT 1";
		}

		$found_id = $wpdb->get_var( $wpdb->prepare( $sql, $lookup_value ) );
		if($found_id) {
			$city_id = (int) $found_id;
		}
	}

	$cache[$cache_key] = isset($city_id) ? (int) $city_id : false;

	if(isset($city_id)) {
		return new BelingoGeo_City($city_id);
	}

	return false;
}

/**
 * Определяет IP-адрес посетителя с учётом Cloudflare и X-Forwarded-For.
 *
 * @return string IP-адрес или пустая строка.
 */
function belingoGeo_getUserIP() {

	// 1) Cloudflare (доверяем только если реально за Cloudflare)
	if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
		$ip = trim( $_SERVER['HTTP_CF_CONNECTING_IP'] );
		if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return $ip;
		}
	}

	// 2) X-Forwarded-For — первый валидный адрес из списка
	if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
		foreach ( explode( ',', $_SERVER['HTTP_X_FORWARDED_FOR'] ) as $candidate ) {
			$candidate = trim( $candidate );
			if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
				return $candidate;
			}
		}
	}

	// 3) REMOTE_ADDR
	$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( $_SERVER['REMOTE_ADDR'] ) : '';
	return filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';
}

/**
 * Подключает шаблон плагина. Тема может переопределить его в `belingogeo/{template}`.
 *
 * @param string $template Имя файла шаблона.
 * @param array  $data     Данные, доступные внутри шаблона.
 * @return void
 */
function belingogeo_load_template($template, $data = []) {

	$template_dir_name = 'belingogeo';
	$template_dir_name = apply_filters( 'belingogeo_template_dir_name', $template_dir_name );

	if($overridden_template = locate_template($template_dir_name. '/'. $template)) {
	   require $overridden_template;
	}else{
	   require BELINGO_GEO_PLUGIN_DIR . '/templates/'. $template;
	}

}

/**
 * Определяет город посетителя по IP (SxGeo) с суточным кэшем.
 *
 * @return BelingoGeo_City|false
 */
function belingoGeo_check_city() {

	$ip = belingoGeo_getUserIP();

	if ( empty( $ip ) || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return belingogeo_get_default_city();
	}

	// 1) Кэш по IP на сутки (пустая строка — валидный negative cache)
	$cache_key = 'bg_geo_' . md5( $ip );
	$city_name = get_transient( $cache_key );

	if ( false === $city_name ) {

		$city_name = '';
		$db_file   = BELINGO_GEO_PLUGIN_DIR . '/vendor/SxGeo/SxGeoCity.dat';

		if ( file_exists( $db_file ) ) {
			require_once BELINGO_GEO_PLUGIN_DIR . '/vendor/SxGeo/SxGeo.php';

			// 2) Синглтон в рамках запроса + 3) без SXGEO_MEMORY
			static $SxGeo = null;
			if ( null === $SxGeo ) {
				$SxGeo = new SxGeo( $db_file, SXGEO_BATCH );
			}

			$sg = $SxGeo->getCity( $ip );
			if ( ! empty( $sg['city']['name_ru'] ) ) {
				$city_name = $sg['city']['name_ru'];
			}
		}

		set_transient( $cache_key, $city_name, DAY_IN_SECONDS );
	}

	$city = false;

	if ( ! empty( $city_name ) ) {
		$city = belingogeo_get_city_by( 'title', $city_name );

		if ( ! $city && get_option( 'belingo_geo_basic_finding_nonecity' ) ) {
			$city = new BelingoGeo_City();
			$city->set_name( $city_name );
			$city->set_slug( strtolower( sanitize_title( $city_name ) ) );
		}
	}

	if ( ! $city ) {
		$city = belingogeo_get_default_city();
		if ( ! $city ) {
			if ( get_option( 'belingo_geo_basic_show_first_city_when_nonecity' ) ) {
				$first_city = belingoGeo_get_cities( array( 'posts_per_page' => 1 ) );
				$city = isset( $first_city[0] ) ? $first_city[0] : false;
			}
			if ( ! $city ) {
				$city = new BelingoGeo_City();
				$city->set_name( __( 'None city', 'belingogeo' ) );
				$city->set_slug( '' );
			}
		}
	}

	return $city;
}

/**
 * Проверяет, относится ли запись к произвольному типу записей.
 *
 * @param int|WP_Post|null $post Запись или её ID.
 * @return bool
 */
function belingoGeo_is_custom_post_type( $post = NULL ) {

    $all_custom_post_types = get_post_types( array ( '_builtin' => FALSE ) );

    if ( empty ( $all_custom_post_types ) )
        return FALSE;

    $custom_types      = array_keys( $all_custom_post_types );
    $current_post_type = get_post_type( $post );

    if ( ! $current_post_type )
        return FALSE;

    return in_array( $current_post_type, $custom_types );

}

/**
 * Проверяет, разрешено ли генерировать правило перезаписи для данного маршрута.
 * Исключает служебные маршруты (REST, sitemap, WooCommerce и т.д.).
 *
 * @param string $key  Ключ правила перезаписи.
 * @param string $rule Значение правила.
 * @return bool true — правило можно обрабатывать.
 */
function belingogeo_check_disallow_rule($key, $rule) {

	$disallow_rules = [
		[
			"compare" => "key",
			"value" => "wc-auth"
		],
		[
			"value" => "wc-api",
			"compare" => "key"
		],
		[
			"value" => "sitemap",
			"compare" => "key"
		],
		[
			"value" => "wp-json",
			"compare" => "key"
		],
		[
			"value" => "attachment",
			"compare" => "key"
		],
		[
			"value" => "feed",
			"compare" => "key"
		],
		[
			"value" => "embed",
			"compare" => "key"
		],
		[
			"value" => "trackback",
			"compare" => "key"
		],
		[
			"value" => "\.txt",
			"compare" => "key"
		],
		[
			"value" => "\.ico",
			"compare" => "key"
		],
		[
			"value" => "wp-app",
			"compare" => "key"
		],
		[
			"value" => "wp-register.php",
			"compare" => "key"
		],
		[
			"value" => "search",
			"compare" => "key"
		],
		[
			"value" => "author",
			"compare" => "key"
		],
		[
			"value" => "\.kml",
			"compare" => "key"
		],
		[
			"value" => "wbcr-snippets",
			"compare" => "key"
		],
		[
			"value" => "wc\/file\/transient",
			"compare" => "key"
		],
		[
			"value" => "broken-link-checker",
			"compare" => "key"
		],
		[
			"value" => "wbcr-snippet-tags",
			"compare" => "key"
		],
		[
			"value" => "order-pay",
			"compare" => "key"
		],
		[
			"value" => "order-received",
			"compare" => "key"
		],
		[
			"value" => "view-order",
			"compare" => "key"
		],
		[
			"value" => "\/orders\(",
			"compare" => "key"
		],
		[
			"value" => "downloads",
			"compare" => "key"
		],
		[
			"value" => "edit-account",
			"compare" => "key"
		],
		[
			"value" => "edit-address",
			"compare" => "key"
		],
		[
			"value" => "payment-methods",
			"compare" => "key"
		],
		[
			"value" => "lost-password",
			"compare" => "key"
		],
		[
			"value" => "customer-logout",
			"compare" => "key"
		],
		[
			"value" => "add-payment-method",
			"compare" => "key"
		],
		[
			"value" => "delete-payment-method",
			"compare" => "key"
		],
		[
			"value" => "set-default-payment-method",
			"compare" => "key"
		],
		[
			"value" => "yfym_collection",
			"compare" => "key"
		],
		[
			"value" => "spectra-popup",
			"compare" => "key"
		]
	];

	$disallow_rules = apply_filters( 'belingogeo_disallow_rules', $disallow_rules );

	$exclude_post_types = get_option( 'belingo_geo_exclude_post_types' );
	if( $exclude_post_types && is_array( $exclude_post_types ) ) {
		foreach( $exclude_post_types as $exclude_post_type_key => $exclude_post_type ) {
			if( preg_match( '/\?'.$exclude_post_type_key.'=/', $rule ) ) {
				$disallow_rules[] = [
					"value" => $exclude_post_type_key,
					"compare" => "rule"
				];
			}
		}
	}

	$exclude_taxonomies = get_option( 'belingo_geo_exclude_taxonomies' );
	if( $exclude_taxonomies && is_array( $exclude_taxonomies ) ) {
		foreach( $exclude_taxonomies as $exclude_taxonomy_key => $exclude_taxonomy ) {
			if( preg_match( '/\?'.$exclude_taxonomy_key.'=/', $rule ) ) {
				$disallow_rules[] = [
					"value" => $exclude_taxonomy_key,
					"compare" => "rule"
				];
			}
		}
	}

	foreach($disallow_rules as $disallow_rule) {
		if( $disallow_rule['compare'] == 'key' ) {
			if( preg_match( '/'.$disallow_rule['value'].'/', $key ) ) {
				return false;
			}
		}
		if( $disallow_rule['compare'] == 'rule' ) {
			if( preg_match( '/[\?\&]{1}'.$disallow_rule['value'].'=/', $rule ) ) {
				return false;
			}
		}
	}

	return true;

}

/**
 * Определяет, исключён ли текущий объект (запись, термин, тип, таксономия)
 * из генерации URL города.
 *
 * @param int|string $object_id    ID объекта.
 * @param string     $object       Класс объекта (`WP_Post`, `WP_Term`, …).
 * @param string     $current_city Слаг проверяемого города.
 * @return bool true — объект исключён.
 */
function belingogeo_is_exclude($object_id = '', $object = '', $current_city = '') {

	if($current_city === '') {
		$city = belingoGeo_get_current_city();
	}else{
		$city = belingogeo_get_city_by('slug', $current_city);
	}

	if(!$city) {
		return true;
	}
	
	if($city && $city->get_slug() == 'default-city') {
		return true;
	}

	if(isset($_SERVER['REQUEST_URI'])) {
		$request_uri = sanitize_url($_SERVER['REQUEST_URI']);
	}else{
		$request_uri = '';
	}
	
	//if(preg_match('/sitemap.*\.xml/', $request_uri) && get_option('belingo_geo_url_type') != 'subdomain') {
		//return true;
	//}

	$default_city = belingogeo_get_default_city();
	if($default_city && $city) {
		if($default_city->get_slug() == $city->get_slug()) {
			return true;
		}
	}

	if($object_id === '') {
		$object_id = get_queried_object_id();
	}

	if($object === '') {
		$object = get_queried_object();
	    if(is_object($object)) {
	    	$object = get_class($object);
	    }else{
	    	$object = false;
	    }
	}

	$pages_exclude = get_option('belingo_geo_exclude_pages');
	$posts_exclude = get_option('belingo_geo_exclude_posts');
	$terms_exclude = get_option('belingo_geo_exclude_terms');
	$exclude_nonobject = get_option('belingo_geo_exclude_nonobject');
	$exclude_taxonomies = get_option('belingo_geo_exclude_taxonomies');
	$exclude_tags = get_option('belingo_geo_exclude_tags');
	$exclude_post_types = get_option('belingo_geo_exclude_post_types');
	$belingo_geo_exclude_all_posts = get_option('belingo_geo_exclude_all_posts');
	$belingo_geo_exclude_all_pages = get_option('belingo_geo_exclude_all_pages');

	$is_exclude = false;

	if($object == 'WP_Post_Type') {
		$post_type = '';
		if( get_queried_object() ) {
			$post_type = get_queried_object()->name;
		}
		if(array_key_exists($post_type, (array)$exclude_post_types)) {
			$is_exclude = true;
		}
	}

	if($object == 'WP_Taxonomy') {
		$taxonomy = '';
		if( get_queried_object() ) {
			$taxonomy = get_queried_object()->name;
		}
		if(array_key_exists($taxonomy, (array)$exclude_taxonomies)) {
			$is_exclude = true;
		}
	}

	if($object == 'WP_Post') {

		if(in_array($object_id, (array)$posts_exclude)) {
			$is_exclude = true;
		}

		if(in_array($object_id, (array)$pages_exclude)) {
			$is_exclude = true;
		}

		$post_terms = get_the_terms($object_id, 'category');
		if($post_terms) {
			foreach($post_terms as $term) {
				if(in_array($term->term_id, (array)$terms_exclude)) {
					$is_exclude = true;
				}
			}
		}

		$post_obj = get_post( $object_id );
		if($post_obj && $post_obj->post_type) {
			if(array_key_exists($post_obj->post_type, (array)$exclude_post_types)) {
				$is_exclude = true;
			}
		}

		if ( $post_obj->post_type == 'post' ) {
			if($belingo_geo_exclude_all_posts) {
				$is_exclude = true;
			}
		}

		if ( $post_obj->post_type == 'page' ) {
			if($belingo_geo_exclude_all_pages) {
				$is_exclude = true;
			}
		}

	}

	if($object == 'WP_Term') {

		if(in_array($object_id, (array)$terms_exclude)) {
			$is_exclude = true;
		}

		if(in_array($object_id, (array)$exclude_tags)) {
			$is_exclude = true;
		}

		$term = get_term($object_id);
		if($term && $term->taxonomy) {
			if(array_key_exists($term->taxonomy, (array)$exclude_taxonomies)) {
				$is_exclude = true;
			}
			if($belingo_geo_exclude_all_posts) {
				if($term->taxonomy == 'category' || $term->taxonomy == 'post_tag') {
					$is_exclude = true;
				}
			}
		}

	}

	if(!$object) {
		if($exclude_nonobject) {
			$is_exclude = true;
		}
	}

	return apply_filters( 'belingogeo_is_exclude', $is_exclude, $object_id, $city, $object );

}

if(!function_exists('belingoGeo_get_current_city')) {
	/**
	 * Возвращает текущий город посетителя.
	 *
	 * @return BelingoGeo_City|false
	 */
	function belingoGeo_get_current_city() {
		global $belingogeo_cityObj;

		if(!empty($belingogeo_cityObj)) {
			$city = $belingogeo_cityObj;
		}

		if(!isset($city)) {
			if(isset($_COOKIE['geo_city']) && !get_query_var('geo_city')) {
				$city = belingogeo_get_city_by('slug', sanitize_text_field($_COOKIE['geo_city']));
			}

			if(!isset($_COOKIE['geo_city']) && get_query_var('geo_city')) {
				$city = belingogeo_get_city_by('slug', get_query_var('geo_city'));
			}

			if(isset($_COOKIE['geo_city']) && get_query_var('geo_city')) {
				$city = belingogeo_get_city_by('slug', get_query_var('geo_city'));
			}
		}

		if(!isset($city)) {
			$city = belingogeo_get_default_city();
		}

		if(isset($city)) {
			return apply_filters( 'belingogeo_current_city', $city, $belingogeo_cityObj );
		}

		return false;

	}
}

?>