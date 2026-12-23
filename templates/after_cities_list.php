<?php

/**
 * Закрывающая разметка списка городов и хук `belingogeo_after_cities_list`.
 *
 * @package BelingoGeo
 */

defined( 'ABSPATH' ) || exit;

?>

</ul>

<?php

do_action('belingogeo_after_cities_list');

?>