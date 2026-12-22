<?php
namespace Mordenhost_MCP\API\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Pages_Controller extends Base_Controller {
    public function register_routes() {
        $this->register( '/pages', [
            'GET' => 'get_pages',
            'POST' => 'create_page',
        ] );
        $this->register( '/pages/(?P<id>\d+)', [
            'GET' => 'get_page',
            'PUT' => 'update_page',
            'DELETE' => 'delete_page',
        ] );
    }
}
