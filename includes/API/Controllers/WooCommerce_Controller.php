<?php
namespace Mordenhost_MCP\API\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WooCommerce_Controller extends Base_Controller {
    public function register_routes() {
        $this->register( '/products/attributes', [
            'GET' => 'get_product_attributes',
            'POST' => 'create_product_attribute',
        ] );
        $this->register( '/products/attributes/(?P<attribute_id>\d+)/terms', [
            'GET' => 'get_attribute_terms',
        ] );
        $this->register( '/products/(?P<id>\d+)/variations', [
            'GET' => 'get_product_variations',
            'POST' => 'create_variation',
        ] );
        $this->register( '/products/(?P<id>\d+)/variations/(?P<variation_id>\d+)', [
            'GET' => 'get_variation',
            'PUT' => 'update_variation',
            'DELETE' => 'delete_variation',
        ] );
        $this->register( '/products/(?P<id>\d+)/attributes', [
            'POST' => 'set_product_attributes',
        ] );
    }
}
