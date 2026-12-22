<?php
namespace Mordenhost_MCP\API\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Site_Controller extends Base_Controller {
    public function register_routes() {
        $this->register( '/site', [ 'GET' => 'get_site_info' ] );
        $this->register( '/search', [ 'GET' => 'search_content' ] );
    }
}
