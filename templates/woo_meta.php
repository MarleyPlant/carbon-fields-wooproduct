<?php
/**
 * Template for WooCommerce Product Meta Container
 */

$container_id = $this->get_id();
if (!isset($container_css_class)) {
    $container_css_class = 'generic-container';
}
?>

<fieldset class="inside <?php echo $container_css_class; ?>-container container-<?php echo $this->get_id(); ?>"></fieldset>
