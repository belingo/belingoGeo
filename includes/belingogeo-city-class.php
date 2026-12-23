<?php

/**
 * Модель города Belingo.GeoCity.
 *
 * @package BelingoGeo
 */

/**
 * Обёртка над записью типа `cities`.
 *
 * Предоставляет доступ к идентификатору, названию, слагу и мета-полям города
 * (падежи, телефон, адрес и т.д.).
 *
 * @package BelingoGeo
 */
class BelingoGeo_City {

	private $city_id;
	private $city_name;
	private $city_slug;
	private $city_meta;

	/**
	 * Конструктор модели.
	 *
	 * @param int|string|WP_Post $post ID записи города, слаг или объект записи. Пустое значение создаёт «пустой» город.
	 * @return void
	 */
	public function __construct($post = '') {

		if(!empty($post)) {
			$city = get_post($post, ARRAY_A);

			$this->city_id 	 = $city['ID'];
			$this->city_name = $city['post_title'];
			$this->city_slug = $city['post_name'];
			$this->city_meta = get_post_meta($city['ID']);
		}

	}

	/**
	 * Возвращает ID записи города.
	 *
	 * @return int|null
	 */
	public function get_id() {

		return $this->city_id;

	}

	/**
	 * Возвращает название города.
	 *
	 * @return string|null
	 */
	public function get_name() {

		return $this->city_name;

	}

	/**
	 * Возвращает слаг (часть URL) города.
	 *
	 * @return string|null
	 */
	public function get_slug() {

		return $this->city_slug;

	}

	/**
	 * Возвращает все мета-поля города.
	 *
	 * @return array Массив вида `[meta_key => [value]]`.
	 */
	public function get_meta() {

		return $this->city_meta;

	}

	/**
	 * Задаёт название города (используется для города, найденного по IP).
	 *
	 * @param string $name Название города.
	 * @return void
	 */
	public function set_name($name) {

		$this->city_name = $name;

	}

	/**
	 * Задаёт слаг города (используется для города, найденного по IP).
	 *
	 * @param string $slug Слаг города.
	 * @return void
	 */
	public function set_slug($slug) {

		$this->city_slug = $slug;

	}

}


?>